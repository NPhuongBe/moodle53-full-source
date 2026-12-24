<?php
namespace local_mytlu;
defined('MOODLE_INTERNAL') || die();

/** Stores the API credential using Moodle's established server-side encryption. */
class credentials {
    public static function save(string $token): void {
        $token = trim($token);
        new api_client($token);
        set_config('encryptedtoken', \core\encryption::encrypt($token), 'local_mytlu');
        set_config('tokenexpiry', self::expiry($token), 'local_mytlu');
    }

    public static function available(): bool {
        return (string)get_config('local_mytlu', 'encryptedtoken') !== '';
    }

    public static function get(): string {
        $value = (string)get_config('local_mytlu', 'encryptedtoken');
        if ($value === '') {
            throw new \moodle_exception('schedulednotoken', 'local_mytlu');
        }
        try {
            $token = \core\encryption::decrypt($value);
        } catch (\Throwable $e) {
            throw new \moodle_exception('schedulednotoken', 'local_mytlu');
        }
        new api_client($token);
        $expiry = self::expiry($token);
        if ($expiry && $expiry <= time()) {
            throw new \moodle_exception('scheduledtokenexpired', 'local_mytlu');
        }
        return $token;
    }

    public static function clear(): void {
        unset_config('encryptedtoken', 'local_mytlu');
        unset_config('tokenexpiry', 'local_mytlu');
    }

    /** Expiry is a scheduling hint. The Gateway remains responsible for authentication. */
    public static function expiry(string $token): int {
        $parts = explode('.', $token);
        $payload = isset($parts[1]) ? base64_decode(strtr($parts[1], '-_', '+/'), true) : false;
        $data = $payload === false ? null : json_decode($payload, true);
        return is_array($data) && is_numeric($data['exp'] ?? null) ? max(0, (int)$data['exp']) : 0;
    }
}
