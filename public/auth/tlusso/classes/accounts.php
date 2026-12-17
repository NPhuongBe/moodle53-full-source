<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace auth_tlusso;
defined('MOODLE_INTERNAL') || die();

/** Maps Microsoft tenant/object identifiers to existing Moodle user IDs. */
class accounts {
    public static function identity(array $profile): array {
        $email = \core_text::strtolower(trim($profile['userPrincipalName'] ?? ''));
        if (!login::uuid($profile['id'] ?? '') || !validate_email($email) || \core_text::strlen($email) > 100) {
            throw new \moodle_exception('invalididentity', 'auth_tlusso');
        }
        [$localpart, $domain] = explode('@', $email, 2);
        if (!in_array($domain, ['e.tlu.edu.vn', 'tlu.edu.vn'], true)) {
            throw new \moodle_exception('domainblocked', 'auth_tlusso');
        }
        return ['objectid' => strtolower($profile['id']), 'email' => $email,
            'studentid' => $domain === 'e.tlu.edu.vn' ? $localpart : null];
    }

    public static function resolve(array $profile, int $linkuserid = 0): \stdClass {
        global $DB, $CFG;
        $identity = self::identity($profile);
        $config = get_config('auth_tlusso');
        if (!login::uuid($config->tenantid ?? '')) {
            throw new \moodle_exception('notconfigured', 'auth_tlusso');
        }
        $tenant = strtolower($config->tenantid);
        $lock = \core\lock\lock_config::get_lock_factory('auth_tlusso')->get_lock($tenant, 10);
        if (!$lock) {
            throw new \moodle_exception('retry', 'auth_tlusso');
        }
        try {
            $transaction = $DB->start_delegated_transaction();
            $link = $DB->get_record('auth_tlusso_link', ['tenantid' => $tenant, 'objectid' => $identity['objectid']]);
            if ($link) {
                if ($linkuserid && $linkuserid !== (int)$link->userid) {
                    throw new \moodle_exception('linkconflict', 'auth_tlusso');
                }
                $user = $DB->get_record('user', ['id' => $link->userid], '*', MUST_EXIST);
            } else {
                $user = $linkuserid ? $DB->get_record('user', ['id' => $linkuserid], '*', MUST_EXIST) :
                    self::find_existing($identity, $config->matching ?? 'none');
                if (!$user) {
                    if (empty($config->autocreate) || !empty($CFG->authpreventaccountcreation)) {
                        throw new \moodle_exception('accountmissing', 'auth_tlusso');
                    }
                    $user = self::create($identity, $profile);
                }
                self::check_user($user);
                if (!$linkuserid && is_siteadmin($user)) {
                    throw new \moodle_exception('adminlink', 'auth_tlusso');
                }
                if ($DB->record_exists('auth_tlusso_link', ['tenantid' => $tenant, 'userid' => $user->id])) {
                    throw new \moodle_exception('linkconflict', 'auth_tlusso');
                }
                $DB->insert_record('auth_tlusso_link', (object)[
                    'userid' => $user->id, 'tenantid' => $tenant, 'objectid' => $identity['objectid'],
                    'email' => $identity['email'], 'timecreated' => time(),
                ]);
            }
            self::check_user($user);
            $transaction->allow_commit();
            return get_complete_user_data('id', $user->id);
        } catch (\Throwable $e) {
            if (isset($transaction) && !$transaction->is_disposed()) {
                $transaction->rollback($e);
            }
            throw $e;
        } finally {
            $lock->release();
        }
    }

    private static function check_user(\stdClass $user): void {
        global $CFG;
        if ($user->deleted || $user->suspended || !$user->confirmed || isguestuser($user) ||
                (int)$user->mnethostid !== (int)$CFG->mnet_localhost_id ||
                $user->auth === 'nologin' || !is_enabled_auth($user->auth)) {
            throw new \moodle_exception('accountblocked', 'auth_tlusso');
        }
    }

    private static function find_existing(array $identity, string $mode): ?\stdClass {
        global $DB, $CFG;
        if ($mode === 'none') {
            return null;
        }
        $emailusers = $DB->get_records('user', ['email' => $identity['email'], 'deleted' => 0,
            'mnethostid' => $CFG->mnet_localhost_id]);
        $emailusers = array_filter($emailusers, static fn($user) =>
            \core_text::strtolower(trim($user->email)) === $identity['email']);
        $users = $emailusers;
        if ($mode === 'studentid' && $identity['studentid'] !== null) {
            $idusers = $DB->get_records('user', ['idnumber' => $identity['studentid'], 'deleted' => 0,
                'mnethostid' => $CFG->mnet_localhost_id]);
            $idusers = array_filter($idusers, static fn($user) =>
                \core_text::strtolower($user->idnumber) === $identity['studentid']);
            $users += $idusers;
        }
        if (count($users) > 1) {
            throw new \moodle_exception('ambiguous', 'auth_tlusso');
        }
        return $users ? reset($users) : null;
    }

    private static function create(array $identity, array $profile): \stdClass {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/user/lib.php');
        // Existing email accounts must be linked explicitly when automatic matching is disabled.
        if ($DB->record_exists('user', ['email' => $identity['email'], 'deleted' => 0]) ||
                ($identity['studentid'] !== null && $DB->record_exists('user',
                    ['idnumber' => $identity['studentid'], 'deleted' => 0]))) {
            throw new \moodle_exception('accountmissing', 'auth_tlusso');
        }
        $username = 'tlu_' . hash('sha256', strtolower(get_config('auth_tlusso', 'tenantid')) . ':' . $identity['objectid']);
        if ($DB->record_exists('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id])) {
            throw new \moodle_exception('linkconflict', 'auth_tlusso');
        }
        $user = (object)[
            'username' => $username, 'auth' => 'tlusso', 'password' => AUTH_PASSWORD_NOT_CACHED,
            'email' => $identity['email'], 'confirmed' => 1, 'mnethostid' => $CFG->mnet_localhost_id,
            'firstname' => clean_param($profile['givenName'] ?? '', PARAM_NOTAGS) ?: $identity['email'],
            'lastname' => clean_param($profile['surname'] ?? '', PARAM_NOTAGS) ?: 'TLU',
            'lang' => 'vi',
        ];
        $user->id = user_create_user($user, false);
        return $DB->get_record('user', ['id' => $user->id], '*', MUST_EXIST);
    }
}
