<?php
// This file is part of Moodle - https://moodle.org/

namespace local_deptdashboard\local;

/** Read class and semester data from the university's DataProvider API. */
final class mytlu_client {
    private const TOKEN_URL = 'https://api8.tlu.edu.vn/realms/tlu-web/protocol/openid-connect/token';
    private const API_URL = 'https://api7.tlu.edu.vn/dataproviderapiservice/api/v1/';
    private string $servicetoken = '';
    private int $refreshat = 0;

    public function __construct(
        private readonly string $clientsecret = '',
        private readonly string $accesstoken = '',
    ) {
        if ($clientsecret === '' && $accesstoken === '') {
            throw new \RuntimeException('No myTLU service credential configured.');
        }
    }

    /** Return the current semester page. */
    public function current_semesters(): array {
        return $this->list_page('Semester', 'IsCurrent', 'true', 1, 10);
    }

    /** Store the dated academic calendar used by Moodle's catalog. */
    public function semester_calendar(): array {
        $calendar = [];
        $seen = 0;
        $page = 1;
        do {
            $response = $this->list_page('Semester', '', '', $page++, 100, ['Sorts=SemesterCode']);
            if (!$response['items'] && $seen < $response['totalItems']) {
                throw new \RuntimeException('Incomplete myTLU academic calendar.');
            }
            foreach ($response['items'] as $item) {
                $code = $item['semesterCode'] ?? '';
                $start = strtotime($item['startDate'] ?? '');
                $end = strtotime($item['endDate'] ?? '');
                if (preg_match('/\A[123]_\d{4}_\d{4}\z/', $code) && $start && $end && $start < $end) {
                    $calendar[$code] = ['start' => $start, 'end' => $end];
                }
            }
            $seen += count($response['items']);
        } while ($seen < $response['totalItems']);
        if (!$calendar) {
            throw new \RuntimeException('No dated semesters were returned by myTLU.');
        }
        return $calendar;
    }

    public function refresh_semester_calendar(): int {
        $calendar = $this->semester_calendar();
        set_config('mytlu_semester_calendar', json_encode($calendar, JSON_THROW_ON_ERROR), 'local_deptdashboard');
        set_config('calendar_refreshed_at', time(), 'local_deptdashboard');
        return count($calendar);
    }

    /** Return a client using credentials from the Moodle server environment. */
    public static function from_server(): self {
        global $CFG;
        if (class_exists('\\local_mytlu\\credentials') && \local_mytlu\credentials::available()) {
            return new self(accesstoken: \local_mytlu\credentials::get());
        }
        $secret = trim((string) getenv('MYTLU_CLIENT_SECRET'));
        $token = trim((string) getenv('MYTLU_ACCESS_TOKEN'));
        $path = $CFG->local_deptdashboard_mytlu_token_file ?? '';
        if ($secret === '' && $token === '' && $path !== '' && is_file($path) && is_readable($path)) {
            $contents = file_get_contents($path, false, null, 0, 16385);
            if ($contents !== false && strlen($contents) <= 16384) {
                $token = trim(str_starts_with($contents, "\xEF\xBB\xBF") ? substr($contents, 3) : $contents);
            }
        }
        return new self($secret, $token);
    }

    /** Find up to ten classes for the administrative preview. */
    public function preview_classes(string $semester, string $name): array {
        $options = ['Sorts=DtsId', 'Includes=DtsUuidKey', 'Includes=StudentIds'];
        if ($name !== '') {
            $options[] = http_build_query([
                'filters[1].field' => 'DisplayName',
                'filters[1].operator' => 'Contains',
                'filters[1].value' => $name,
            ], '', '&', PHP_QUERY_RFC3986);
        }
        return $this->list_page('CourseClass', 'SemesterCode', $semester, 1, 10, $options);
    }

    /** Read the profiles for a single preview page of student codes. */
    public function student_profiles(array $codes): array {
        if (!$codes || count($codes) > 100) {
            throw new \InvalidArgumentException('Invalid number of student codes.');
        }
        return $this->list_page('Student', 'StudentCode', implode(',', $codes), 1, 100, ['Includes=EnrollmentClass'], 'In')['items'];
    }

    /** Read one ordered page of profiles for the given administrative class codes. */
    public function students_in_home_classes(array $codes, int $page): array {
        return $this->list_page('Student', 'EnrollmentClass.ClassCode', implode(',', $codes), $page, 100,
            ['Includes=EnrollmentClass', 'Sorts=StudentCode'], 'In');
    }

    /** Return one class page, optionally with student membership and child classes. */
    public function course_classes(string $semester, int $page, int $pagesize = 100, bool $withmembers = true): array {
        if ($semester === '' || $page < 1 || !in_array($pagesize, [10, 20, 50, 100], true)) {
            throw new \InvalidArgumentException('Invalid myTLU semester or page.');
        }
        $options = ['Sorts=DtsId', 'Includes=DtsUuidKey'];
        if ($withmembers) {
            array_push($options, 'Includes=StudentIds', 'Includes=ChildClasses');
        }
        return $this->list_page('CourseClass', 'SemesterCode', $semester, $page, $pagesize, $options);
    }

    /** Use the provided access token or fetch and reuse a service token in this process. */
    private function token(): string {
        if ($this->clientsecret === '') {
            return $this->accesstoken;
        }
        if ($this->refreshat > time()) {
            return $this->servicetoken;
        }
        $data = $this->request('Keycloak', self::TOKEN_URL, [
            'grant_type' => 'client_credentials',
            'client_id' => 'lms-integration',
            'client_secret' => $this->clientsecret,
        ]);
        $token = $data['access_token'] ?? null;
        $expires = filter_var($data['expires_in'] ?? null, FILTER_VALIDATE_INT);
        if (!is_string($token) || $token === '' || !$expires || $expires < 1) {
            throw new \RuntimeException('Keycloak returned an invalid token response.');
        }
        $this->servicetoken = $token;
        $this->refreshat = time() + max(1, $expires - 60);
        return $token;
    }

    /** Preserve repeated Includes parameters as required by DataProvider. */
    private function list_page(
        string $resource,
        string $field,
        string $value,
        int $page,
        int $size,
        array $options = [],
        string $operator = '==',
    ): array {
        $filters = $field === '' ? [] : ['filters[0].field' => $field, 'filters[0].operator' => $operator,
            'filters[0].value' => $value];
        $query = http_build_query($filters + [
            'PageSize' => $size,
            'Page' => $page,
        ], '', '&', PHP_QUERY_RFC3986);
        $url = self::API_URL . $resource . '?' . $query;
        if ($options) {
            $url .= '&' . implode('&', $options);
        }
        $response = $this->request($resource, $url, null, $this->token());
        $data = $response['data'] ?? null;
        if (($response['isError'] ?? true) !== false || !is_array($data) || !is_array($data['items'] ?? null) ||
                !is_int($data['totalItems'] ?? null) || $data['totalItems'] < count($data['items'])) {
            throw new \RuntimeException("myTLU $resource returned an invalid list response.");
        }
        return $data;
    }

    /** Return parsed JSON and report errors without exposing request or response contents. */
    private function request(string $stage, string $url, ?array $form = null, string $token = ''): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $curl = new \curl(['cache' => false]);
        $curl->setHeader('Accept: application/json');
        $options = ['CURLOPT_CONNECTTIMEOUT' => 10, 'CURLOPT_TIMEOUT' => 30,
            'CURLOPT_FOLLOWLOCATION' => false, 'CURLOPT_SSL_VERIFYPEER' => true, 'CURLOPT_SSL_VERIFYHOST' => 2];
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            $options['CURLOPT_SSL_OPTIONS'] = CURLSSLOPT_NATIVE_CA;
        }
        if ($form !== null) {
            $curl->setHeader('Content-Type: application/x-www-form-urlencoded');
            $body = $curl->post($url, http_build_query($form, '', '&', PHP_QUERY_RFC3986), $options);
        } else {
            if (preg_match('/\A[A-Za-z0-9._~-]+\z/', $token) !== 1) {
                throw new \RuntimeException('Invalid myTLU access token format.');
            }
            $curl->setHeader('Authorization: Bearer ' . $token);
            $body = $curl->get($url, [], $options);
        }
        $status = (int) ($curl->get_info()['http_code'] ?? 0);
        $errno = $curl->get_errno();
        if ($status !== 200 || $errno) {
            throw new \RuntimeException("myTLU $stage failed (HTTP $status, cURL $errno).");
        }
        $response = json_decode($body, true);
        if (!is_array($response)) {
            throw new \RuntimeException("myTLU $stage returned an invalid JSON response.");
        }
        return $response;
    }
}
