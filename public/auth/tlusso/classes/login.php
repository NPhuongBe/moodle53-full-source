<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace auth_tlusso;
defined('MOODLE_INTERNAL') || die();

/** Session-bound authorization code flow with PKCE and delegated Graph profile retrieval. */
class login {
    public static function configured(): bool {
        $config = get_config('auth_tlusso');
        return self::uuid($config->tenantid ?? '') && self::uuid($config->clientid ?? '') &&
            !empty($config->clientsecret);
    }

    public static function uuid(string $value): bool {
        return (bool)preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/iD', $value);
    }

    private static function redirect_uri(): string {
        return (new \moodle_url('/auth/tlusso/callback.php'))->out(false);
    }

    public static function begin(int $userid = 0): \moodle_url {
        global $SESSION, $CFG;
        if (!self::configured()) {
            throw new \moodle_exception('notconfigured', 'auth_tlusso');
        }
        $parts = parse_url($CFG->wwwroot);
        if ($parts['scheme'] !== 'https' && !in_array($parts['host'], ['127.0.0.1', 'localhost', '[::1]'], true)) {
            throw new \moodle_exception('httpsrequired', 'auth_tlusso');
        }
        $config = get_config('auth_tlusso');
        $state = bin2hex(random_bytes(32));
        $verifier = bin2hex(random_bytes(32));
        $returnurl = clean_param($SESSION->wantsurl ?? $CFG->wwwroot . '/my/', PARAM_LOCALURL);
        $SESSION->auth_tlusso = [
            'state' => $state, 'verifier' => $verifier, 'expires' => time() + 600,
            'tenantid' => strtolower($config->tenantid), 'clientid' => strtolower($config->clientid),
            'userid' => $userid, 'returnurl' => $returnurl ?: $CFG->wwwroot . '/my/',
        ];
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        return new \moodle_url('https://login.microsoftonline.com/' . $config->tenantid . '/oauth2/v2.0/authorize', [
            'client_id' => $config->clientid, 'response_type' => 'code', 'response_mode' => 'query',
            'redirect_uri' => self::redirect_uri(), 'scope' => 'https://graph.microsoft.com/User.Read',
            'state' => $state, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ]);
    }

    public static function consume_state(string $state): array {
        global $SESSION;
        $pending = $SESSION->auth_tlusso ?? [];
        unset($SESSION->auth_tlusso);
        $config = get_config('auth_tlusso');
        if (!$state || empty($pending['state']) || !hash_equals($pending['state'], $state) ||
                $pending['expires'] < time() || !self::configured() ||
                $pending['tenantid'] !== strtolower($config->tenantid) ||
                $pending['clientid'] !== strtolower($config->clientid)) {
            throw new \moodle_exception('invalidstate', 'auth_tlusso');
        }
        return $pending;
    }

    /** Verified HTTPS transport for both the token endpoint and Microsoft Graph. */
    private static function http_options(): array {
        $options = ['CURLOPT_TIMEOUT' => 30, 'CURLOPT_FOLLOWLOCATION' => false,
            'CURLOPT_SSL_VERIFYPEER' => true, 'CURLOPT_SSL_VERIFYHOST' => 2];
        // Windows OpenSSL builds may have no CA file configured. Use the existing
        // operating-system trust store while retaining certificate and host checks.
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            $options['CURLOPT_SSL_OPTIONS'] = CURLSSLOPT_NATIVE_CA;
        }
        return $options;
    }

    public static function exchange(string $code, array $pending): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $config = get_config('auth_tlusso');
        $curl = new \curl();
        $curl->setHeader('Content-Type: application/x-www-form-urlencoded');
        $options = self::http_options();
        $token = $curl->post('https://login.microsoftonline.com/' . $pending['tenantid'] . '/oauth2/v2.0/token', http_build_query([
            'client_id' => $pending['clientid'], 'client_secret' => $config->clientsecret,
            'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::redirect_uri(),
            'code_verifier' => $pending['verifier'], 'scope' => 'https://graph.microsoft.com/User.Read',
        ], '', '&', PHP_QUERY_RFC3986), $options);
        $token = self::response($token, $curl, 'token');
        if (empty($token['access_token']) || !is_string($token['access_token'])) {
            throw new \moodle_exception('providererror', 'auth_tlusso');
        }
        $curl = new \curl();
        $curl->setHeader('Authorization: Bearer ' . $token['access_token']);
        $profile = $curl->get('https://graph.microsoft.com/v1.0/me',
            ['$select' => 'id,userPrincipalName,mail,givenName,surname,displayName'], $options);
        return self::response($profile, $curl, 'graph');
    }

    private static function response($body, \curl $curl, string $stage): array {
        $data = json_decode($body, true);
        if ($curl->get_errno() || (int)($curl->get_info()['http_code'] ?? 0) !== 200 ||
                !is_array($data) || isset($data['error'])) {
            $error = $data['error'] ?? 'invalid_response';
            $code = is_array($error) ? ($error['code'] ?? 'unknown') : $error;
            $code = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$code);
            $http = (int)($curl->get_info()['http_code'] ?? 0);
            $detail = $stage . ' HTTP ' . $http . ', ' . substr($code, 0, 80) . ', cURL ' . $curl->get_errno();
            if (isset($data['error_codes'][0]) && is_numeric($data['error_codes'][0])) {
                $detail .= ', AADSTS' . (int)$data['error_codes'][0];
            }
            error_log('[auth_tlusso] ' . $detail);
            throw new \moodle_exception('providerdiagnostic', 'auth_tlusso', '', $detail);
        }
        return $data;
    }
}
