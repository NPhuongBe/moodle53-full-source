<?php
// Local integration checks. No external calls or account creation. All test writes roll back.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--run-local-rollback') {
    exit(1);
}
define('CLI_SCRIPT', true);
require('D:/LMS/Moodle3113Stage/moodle-5.3-release/config.php');
require_once($CFG->dirroot . '/course/lib.php');
if ($CFG->wwwroot !== 'http://127.0.0.1:8082') {
    throw new RuntimeException('Local test only');
}
\core\session\manager::set_user(get_admin());
$check = static function(bool $value, string $name): void {
    if (!$value) { throw new RuntimeException('FAILED ' . $name); }
    echo 'PASS ', $name, PHP_EOL;
};
$tables = ['user', 'course', 'user_enrolments', 'enrol', 'role_assignments', 'context',
    'local_mytlu_course', 'local_mytlu_run', 'local_mytlu_entry', 'user_preferences'];
$counts = static function() use ($DB, $tables): array {
    $out = [];
    foreach ($tables as $t) { $out[$t] = $DB->count_records($t); }
    return $out;
};
$baseline = $counts();
$originalcipher = get_config('local_mytlu', 'encryptedtoken');
$transaction = $DB->start_delegated_transaction();
$failure = null;
try {
    $users = $DB->get_records_sql('SELECT u.id,u.username,u.idnumber FROM {user} u
        WHERE u.deleted=0 AND u.suspended=0 AND u.confirmed=1 AND u.auth=:auth
        AND u.idnumber<>:blank AND u.username=u.idnumber
        AND EXISTS (SELECT 1 FROM {role_assignments} ra JOIN {role} r ON r.id=ra.roleid
            WHERE ra.userid=u.id AND r.archetype=:student) ORDER BY u.id ASC',
        ['auth' => 'manual', 'blank' => '', 'student' => 'student'], 0, 30);
    $codes = [];
    foreach ($users as $user) {
        if (is_siteadmin($user) || isguestuser($user) || \core_text::strtolower($user->idnumber) !== $user->username) { continue; }
        $n = $DB->count_records_select('user', 'deleted=0 AND mnethostid=:host AND (username=:username OR idnumber=:code)',
            ['host' => $CFG->mnet_localhost_id, 'username' => $user->username, 'code' => $user->idnumber]);
        if ($n === 1) { $codes[] = (string)$user->idnumber; }
        if (count($codes) === 2) { break; }
    }
    $check(count($codes) === 2, 'reuse existing active accounts for fixtures');
    $suffix = bin2hex(random_bytes(5));
    $semester = 'audit_' . $suffix;
    $uuid = 'periodic-' . $suffix;
    $root = $DB->get_record('course_categories', ['name' => 'Học kỳ I (2026-2027)'], '*', MUST_EXIST);
    $course = create_course((object)['category' => $root->id, 'fullname' => 'Synthetic periodic test',
        'shortname' => 'PERIODIC-' . $suffix, 'visible' => 0, 'newsitems' => 0]);
    $DB->insert_record('local_mytlu_course', (object)['classuuid' => $uuid, 'semester' => $semester,
        'courseid' => $course->id, 'timecreated' => time()]);
    foreach (['syncsemester' => $semester, 'synccategory' => $root->id, 'syncscope' => 'linked', 'logretention' => 30] as $key => $value) {
        set_config($key, $value, 'local_mytlu');
    }
    $fixture = new class('test.header.signature') extends \local_mytlu\api_client {
        public array $payload;
        public bool $fail = false;
        public function roster(string $semester, string $uuid): array {
            if ($this->fail) { throw new moodle_exception('httperror', 'local_mytlu', '', 502); }
            return $this->payload;
        }
    };
    $ids = [$codes[0], $codes[1], 'missing' . $suffix];
    $fixture->payload = ['course' => ['dtsUuidKey' => $uuid, 'semesterCode' => $semester,
        'studentIds' => $ids, 'displayName' => 'Synthetic periodic test'], 'expected' => 3,
        'students' => array_map(static fn($code) => ['code' => $code, 'name' => '', 'hasemail' => false], $ids)];
    $runner = new \local_mytlu\periodic_sync();
    $business = ['users' => $DB->count_records('user'), 'enrolments' => $DB->count_records('user_enrolments')];
    $preview = $runner->run(false, 'test', 0, $fixture);
    $check($preview->mode === 'preview' && $preview->enrolled === 2 && $preview->skipped === 1,
        'preview counts enrolments and missing accounts');
    $check($DB->count_records('user') === $business['users'] && $DB->count_records('user_enrolments') === $business['enrolments'],
        'preview changes no accounts or enrolments');
    $entry = $DB->get_record('local_mytlu_entry', ['runid' => $preview->id], '*', MUST_EXIST);
    $reasons = json_decode($entry->reasons, true);
    $check(($reasons['creationdisabled'] ?? 0) === 1 && !str_contains($entry->reasons, $codes[0]),
        'log stores aggregate reasons without student identifiers');
    $first = $runner->run(true, 'test', 0, $fixture);
    $check($first->enrolled === 2 && $first->skipped === 1 && $first->createdusers === 0 &&
        $DB->count_records('user') === $business['users'], 'apply enrols existing accounts only');
    $second = $runner->run(true, 'test', 0, $fixture);
    $check($second->enrolled === 0 && $second->already === 2 && $second->skipped === 1,
        'periodic rerun is idempotent');
    $fixture->fail = true;
    $failed = $runner->run(true, 'test', 0, $fixture);
    $check($failed->errors === 1 && $failed->errorcode === 'httperror_502', 'Gateway failure is logged safely');
    $fixture->fail = false;
    \local_mytlu\credentials::save('test.header.signature');
    $check(\local_mytlu\credentials::get() === 'test.header.signature' &&
        str_starts_with(get_config('local_mytlu', 'encryptedtoken'), 'sodium:'), 'encrypted credential roundtrip');
    $queued = \local_mytlu\periodic_sync::queue(false);
    $check($queued === \local_mytlu\periodic_sync::queue(false) && $queued !== \local_mytlu\periodic_sync::queue(true),
        'queue deduplicates equal requests and separates preview from apply');
    $expired = 'eyJ0ZXN0IjoxfQ.' . rtrim(strtr(base64_encode(json_encode(['exp' => time() - 60])), '+/', '-_'), '=') . '.signature';
    \local_mytlu\credentials::save($expired);
    try {
        \local_mytlu\credentials::get();
        throw new RuntimeException('Expired token accepted');
    } catch (moodle_exception $e) {
        $check($e->errorcode === 'scheduledtokenexpired', 'expired token produces clear safe error');
    }
    $old = \local_mytlu\run_log::start('test', false, \local_mytlu\periodic_sync::settings());
    \local_mytlu\run_log::entry($old, (int)$course->id, $uuid);
    \local_mytlu\run_log::finish($old);
    $DB->set_field('local_mytlu_run', 'timestarted', time() - 31 * DAYSECS, ['id' => $old]);
    \local_mytlu\run_log::purge(30);
    $check(!$DB->record_exists('local_mytlu_run', ['id' => $old]) &&
        !$DB->record_exists('local_mytlu_entry', ['runid' => $old]) &&
        $DB->record_exists('local_mytlu_run', ['id' => $first->id]), 'retention removes old logs and keeps recent logs');
} catch (Throwable $e) {
    $failure = $e;
} finally {
    try { $transaction->rollback(new RuntimeException('PERIODIC_TEST_ROLLBACK')); } catch (Throwable $ignored) {}
    \core\context_helper::reset_caches();
    cache_helper::purge_all();
    cache::make('core', 'config')->delete('local_mytlu');
}
$check($counts() === $baseline, 'all fixture data and audit logs rolled back');
$restored = $DB->get_field('config_plugins', 'value', ['plugin' => 'local_mytlu', 'name' => 'encryptedtoken']);
$check($restored === $originalcipher, 'original encrypted credential restored');
if ($failure) { throw $failure; }
echo "Periodic integration checks passed. No external requests or account creation.\n";
