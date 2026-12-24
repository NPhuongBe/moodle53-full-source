<?php
// Standalone, synthetic checks. Never connects to myTLU or a Moodle database.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
define('MOODLE_INTERNAL', true);
class moodle_exception extends RuntimeException {
    public function __construct($code, ...$unused) {
        parent::__construct($code);
    }
}
require(__DIR__ . '/../classes/api_client.php');

class fixture_client extends \local_mytlu\api_client {
    public array $requests = [];
    public array $fixtures = [];
    public function __construct() {
        parent::__construct('test.header.signature');
    }
    protected function request(string $url): array {
        $this->requests[] = $url;
        if (!$this->fixtures) {
            throw new RuntimeException('Unexpected request');
        }
        return array_shift($this->fixtures);
    }
}
function check(bool $value, string $name): void {
    if (!$value) {
        throw new RuntimeException($name);
    }
    echo "PASS $name\n";
}
function fails(callable $fn, string $code): void {
    try {
        $fn();
    } catch (moodle_exception $e) {
        check($e->getMessage() === $code, $code);
        return;
    }
    throw new RuntimeException('Expected ' . $code);
}
fails(fn() => new \local_mytlu\api_client("a.b.c\ninjected"), 'invalidtoken');
$client = new fixture_client();
$client->fixtures = [['items' => [], 'totalItems' => 0]];
$client->classes('1_2026_2027', 2);
$url = $client->requests[0];
check(str_starts_with($url, 'https://api7.tlu.edu.vn/dataproviderapiservice/api/v1/CourseClass?'), 'fixed gateway');
check(substr_count($url, '&Includes=') === 2, 'repeated Includes');
check(str_contains($url, 'Page=2') && str_contains($url, 'Sorts=DtsId'), 'stable class paging');
check(!str_contains($url, 'signature'), 'no credential in URL');

$ids = array_map(fn($i) => 'TEST' . $i, range(1, 101));
$course = ['dtsUuidKey' => 'test-class', 'semesterCode' => '1_2026_2027', 'studentIds' => $ids];
$rows = array_map(fn($id) => ['studentCode' => $id, 'profile' => [
    'fullName' => 'Synthetic student', 'email' => 'test@example.invalid', 'identityNumber' => 'DO-NOT-KEEP',
]], $ids);
$client = new fixture_client();
$client->fixtures = [
    ['items' => [$course], 'totalItems' => 1],
    ['items' => array_slice($rows, 0, 100), 'totalItems' => 100],
    ['items' => array_slice($rows, 100), 'totalItems' => 1],
];
$result = $client->students('1_2026_2027', 'test-class');
check(count($client->requests) === 3 && count($result['students']) === 101, 'student batches of at most 100');
check(array_keys($result['students'][0]) === ['code', 'name', 'hasemail'], 'minimal profile fields');
check(!str_contains(json_encode($result), 'DO-NOT-KEEP'), 'discard sensitive profile fields');

$client = new fixture_client();
$course['studentIds'] = ['TEST1'];
$client->fixtures = [
    ['items' => [$course], 'totalItems' => 1],
    ['items' => [['studentCode' => 'TEST1', 'profile' => null]], 'totalItems' => 1],
];
$result = $client->students('1_2026_2027', 'test-class');
check($result['students'][0]['name'] === '' && !$result['students'][0]['hasemail'], 'missing profile');

$client = new fixture_client();
$course['dtsUuidKey'] = 'wrong-class';
$client->fixtures = [['items' => [$course], 'totalItems' => 1]];
fails(fn() => $client->students('1_2026_2027', 'test-class'), 'classnotunique');

$client = new fixture_client();
$course['dtsUuidKey'] = 'test-class';
$client->fixtures = [
    ['items' => [$course], 'totalItems' => 1],
    ['items' => [['studentCode' => 'OTHER', 'profile' => null]], 'totalItems' => 1],
];
fails(fn() => $client->students('1_2026_2027', 'test-class'), 'apierror');
echo "All checks passed. No external requests were made.\n";
