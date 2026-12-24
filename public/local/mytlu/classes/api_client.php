<?php
namespace local_mytlu;

defined('MOODLE_INTERNAL') || die();

/** Read-only, uncached client for the fixed myTLU DataProvider gateway. */
class api_client {
    private const API = 'https://api7.tlu.edu.vn/dataproviderapiservice/api/v1/';
    private string $token;

    public function __construct(string $token) {
        $token = trim($token);
        if (!preg_match('/\A[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\z/D', $token)) {
            throw new \moodle_exception('invalidtoken', 'local_mytlu');
        }
        $this->token = $token;
    }

    /** Build a query with repeated Includes parameters required by the API. */
    protected function url(string $resource, array $filters, array $includes, int $page): string {
        if (!in_array($resource, ['Semester', 'CourseClass', 'Student'], true) || $page < 1) {
            throw new \moodle_exception('invalidinput', 'local_mytlu');
        }
        $params = [];
        foreach ($filters as $i => [$field, $operator, $value]) {
            $params['filters[' . $i . '].field'] = $field;
            $params['filters[' . $i . '].operator'] = $operator;
            $params['filters[' . $i . '].value'] = $value;
        }
        $params['Page'] = $page;
        $params['PageSize'] = 100;
        if ($resource === 'CourseClass') {
            $params['Sorts'] = 'DtsId';
        }
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        foreach ($includes as $include) {
            $query .= '&Includes=' . rawurlencode($include);
        }
        return self::API . $resource . '?' . $query;
    }

    /** No redirects, disk cache, cookies, POST or TLS bypass. */
    protected function request(string $url): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $http = new \curl(['cache' => false]);
        $http->setHeader(['Authorization: Bearer ' . $this->token, 'Accept: application/json']);
        $options = [
            'CURLOPT_FOLLOWLOCATION' => false,
            'CURLOPT_MAXREDIRS' => 0,
            'CURLOPT_CONNECTTIMEOUT' => 10,
            'CURLOPT_TIMEOUT' => 30,
            'CURLOPT_SSL_VERIFYPEER' => true,
            'CURLOPT_SSL_VERIFYHOST' => 2,
        ];
        // Windows PHP/OpenSSL has no native CA bundle by default. Use the trusted
        // Windows store when libcurl supports it, while keeping TLS checks enabled.
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            $options['CURLOPT_SSL_OPTIONS'] = CURLSSLOPT_NATIVE_CA;
        }
        $raw = $http->get($url, [], $options);
        $errno = $http->get_errno();
        $info = $http->get_info();
        if ($errno) {
            throw new \moodle_exception('networkerror', 'local_mytlu', '', (int)$errno);
        }
        $status = (int)($info['http_code'] ?? 0);
        if ($status !== 200) {
            throw new \moodle_exception('httperror', 'local_mytlu', '', $status);
        }
        try {
            $result = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \moodle_exception('apierror', 'local_mytlu');
        }
        if (!is_array($result) || ($result['isError'] ?? null) !== false ||
                !is_array($result['data']['items'] ?? null) ||
                !is_numeric($result['data']['totalItems'] ?? null)) {
            throw new \moodle_exception('apierror', 'local_mytlu');
        }
        return $result['data'];
    }

    public function semesters(string $semester): array {
        return $this->request($this->url('Semester', [['SemesterCode', '==', $semester]], [], 1));
    }

    public function classes(string $semester, int $page = 1): array {
        return $this->request($this->url('CourseClass', [['SemesterCode', '==', $semester]],
            ['DtsUuidKey', 'StudentIds'], $page));
    }

    /** Read only class identifiers when account creation and profiles are unnecessary. */
    public function roster(string $semester, string $uuid): array {
        $classes = $this->request($this->url('CourseClass', [
            ['SemesterCode', '==', $semester], ['DtsUuidKey', '==', $uuid],
        ], ['DtsUuidKey', 'StudentIds'], 1));
        if ((int)$classes['totalItems'] !== 1 || count($classes['items']) !== 1) {
            throw new \moodle_exception('classnotunique', 'local_mytlu');
        }
        $course = $classes['items'][0];
        if (($course['dtsUuidKey'] ?? '') !== $uuid || ($course['semesterCode'] ?? '') !== $semester) {
            throw new \moodle_exception('classnotunique', 'local_mytlu');
        }
        $ids = $course['studentIds'] ?? [];
        if (!is_array($ids) || count($ids) > 10000) {
            throw new \moodle_exception('apierror', 'local_mytlu');
        }
        foreach ($ids as $id) {
            if (!is_string($id) || $id === '' || str_contains($id, ',') || preg_match('/[\x00-\x20\x7f]/', $id)) {
                throw new \moodle_exception('apierror', 'local_mytlu');
            }
        }
        if (count(array_unique($ids)) !== count($ids)) {
            throw new \moodle_exception('duplicatekey', 'local_mytlu');
        }
        return ['course' => $course, 'expected' => count($ids), 'students' => array_map(
            static fn($code) => ['code' => $code, 'name' => '', 'hasemail' => false], $ids
        )];
    }

    public function students(string $semester, string $uuid, bool $provisioning = false): array {
        $roster = $this->roster($semester, $uuid);
        $course = $roster['course'];
        $ids = $course['studentIds'] ?? [];
        $students = [];
        foreach (array_chunk($ids, 100) as $batch) {
            $data = $this->request($this->url('Student', [['StudentCode', 'In', implode(',', $batch)]], [], 1));
            if ((int)$data['totalItems'] !== count($data['items'])) {
                throw new \moodle_exception('apierror', 'local_mytlu');
            }
            foreach ($data['items'] as $student) {
                $code = $student['studentCode'] ?? '';
                if (!in_array($code, $batch, true)) {
                    throw new \moodle_exception('apierror', 'local_mytlu');
                }
                if (isset($students[$code])) {
                    throw new \moodle_exception('duplicatekey', 'local_mytlu');
                }
                // Discard all unnecessary profile fields immediately after this request.
                $profile = $student['profile'] ?? [];
                $students[$code] = [
                    'code' => $code,
                    'name' => (string)($profile['fullName'] ?? ''),
                    'hasemail' => trim((string)($profile['email'] ?? '')) !== '',
                ];
                if ($provisioning) {
                    $students[$code]['email'] = trim((string)($profile['email'] ?? ''));
                    $students[$code]['firstname'] = trim((string)($profile['firstName'] ?? ''));
                    $students[$code]['lastname'] = trim((string)($profile['lastName'] ?? ''));
                }
            }
            unset($data, $student, $profile);
        }
        return ['course' => $course, 'students' => array_values($students), 'expected' => count($ids)];
    }
}
