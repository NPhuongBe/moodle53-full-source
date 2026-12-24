<?php
// Explicit local-only integration check. All synthetic changes are rolled back.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--run-local-rollback') {
    exit(1);
}
define('CLI_SCRIPT', true);
require('D:/LMS/Moodle3113Stage/moodle-5.3-release/config.php');
if ($CFG->wwwroot !== 'http://127.0.0.1:8082') {
    throw new RuntimeException('This check is only for the configured local instance.');
}
\core\session\manager::set_user(get_admin());
$tables = ['user', 'course', 'course_categories', 'local_mytlu_course', 'user_enrolments',
    'enrol', 'role_assignments', 'context', 'course_sections', 'user_preferences', 'logstore_standard_log'];
$counts = static function() use ($tables, $DB): array {
    $out = [];
    foreach ($tables as $table) {
        $out[$table] = $DB->count_records($table);
    }
    return $out;
};
$assert = static function(bool $ok, string $name): void {
    if (!$ok) {
        throw new RuntimeException('FAILED ' . $name);
    }
    echo 'PASS ', $name, PHP_EOL;
};
$baseline = $counts();
$transaction = $DB->start_delegated_transaction();
$finished = false;
$failure = null;
try {
    $suffix = bin2hex(random_bytes(5));
    $code = 'mtlutest' . $suffix;
    $inactive = $code . 'off';
    $inactiveid = \core\user::create_user((object)[
        'username' => $inactive, 'idnumber' => $inactive, 'firstname' => 'Synthetic', 'lastname' => 'Inactive',
        'email' => $inactive . '@example.invalid', 'auth' => 'manual', 'confirmed' => 1, 'suspended' => 1,
        'mnethostid' => $CFG->mnet_localhost_id, 'password' => generate_password(40) . 'aA7!',
    ]);
    $payload = [
        'course' => ['dtsUuidKey' => 'test-' . $suffix, 'semesterCode' => 'test_2026_2027',
            'courseClassCode' => 'TEST-' . $suffix, 'displayName' => 'Synthetic myTLU class',
            'startDate' => '2026-09-01T00:00:00+07:00', 'endDate' => '2027-01-15T00:00:00+07:00',
            'numberStudents' => 3, 'studentIds' => [$code, $code . 'missing', $inactive]],
        'students' => [
            ['code' => $code, 'name' => 'Sinh viên Kiểm thử', 'firstname' => 'Kiểm thử', 'lastname' => 'Sinh viên',
                'email' => $code . '@example.invalid'],
            ['code' => $code . 'missing', 'name' => '', 'email' => ''],
            ['code' => $inactive, 'name' => 'Synthetic Inactive', 'email' => $inactive . '@example.invalid'],
        ],
        'expected' => 3,
    ];
    $sync = new \local_mytlu\synchronizer();
    $beforepreview = $counts();
    $plan = $sync->plan($payload);
    $assert($counts() === $beforepreview, 'preview writes no business records');
    $assert($plan['rows'][0]['action'] === 'create' && $plan['rows'][1]['reason'] === 'missingprofile' &&
        $plan['rows'][2]['reason'] === 'inactiveuser', 'plan creates and skips correct accounts');
    $first = $sync->apply($payload);
    $assert($first['createdcourse'] && $first['createdusers'] === 1 && $first['enrolled'] === 1 &&
        count($first['skipped']) === 2, 'create course, account and student enrolment');
    $course = $DB->get_record('course', ['id' => $first['courseid']], '*', MUST_EXIST);
    $assert((int)$course->visible === 0, 'new course hidden by default');
    $assert((int)$course->startdate === strtotime($payload['course']['startDate']) &&
        (int)$course->enddate === strtotime($payload['course']['endDate']), 'course dates taken from source');
    $user = $DB->get_record('user', ['username' => $code], '*', MUST_EXIST);
    $beforesecond = $counts();
    $second = $sync->apply($payload);
    $assert(!$second['createdcourse'] && $second['createdusers'] === 0 && $second['enrolled'] === 0 &&
        $second['existing'] === 1, 'rerun reuses course, account and enrolment');
    $assert($counts() === $beforesecond, 'rerun creates no duplicate business records');
    $summary = \local_mytlu\bulk_service::summarize($payload['course']);
    $snapshot = \local_mytlu\bulk_service::create_snapshot([$summary], 'test_2026_2027', (int)$course->category);
    $selected = \local_mytlu\bulk_service::selected($snapshot['snapshot'], $payload['course']['dtsUuidKey']);
    $fixture = new class('test.header.signature') extends \local_mytlu\api_client {
        public array $payload;
        public function students(string $semester, string $uuid, bool $provisioning = false): array {
            return $this->payload;
        }
    };
    $fixture->payload = $payload;
    $beforebulk = $counts();
    $bulkpreview = \local_mytlu\bulk_service::process($fixture, $selected, false);
    $assert($bulkpreview['existing'] === 1 && $counts() === $beforebulk, 'bulk preview is read only');
    $bulkresult = \local_mytlu\bulk_service::process($fixture, $selected, true);
    $assert(!$bulkresult['createdcourse'] && $bulkresult['createdusers'] === 0 && $counts() === $beforebulk,
        'bulk apply uses existing course and accounts by default');
    $fixture->payload['course']['displayName'] = 'Changed source metadata';
    try {
        \local_mytlu\bulk_service::process($fixture, $selected, true);
        throw new RuntimeException('Changed source was accepted');
    } catch (moodle_exception $e) {
        $assert($e->errorcode === 'bulkchanged', 'bulk source changes blocked before writes');
    }
    try {
        \local_mytlu\bulk_service::selected('wrong-snapshot', $payload['course']['dtsUuidKey']);
        throw new RuntimeException('Wrong snapshot was accepted');
    } catch (moodle_exception $e) {
        $assert($e->errorcode === 'bulksnapshot', 'wrong bulk snapshot blocked');
    }
    $enrol = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
    $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['enrolid' => $enrol->id, 'userid' => $user->id]);
    mark_user_dirty($user->id);
    $third = $sync->apply($payload);
    $assert($third['enrolled'] === 0 && count($third['skipped']) === 3 &&
        (int)$DB->get_field('user_enrolments', 'status', ['enrolid' => $enrol->id, 'userid' => $user->id]) === ENROL_USER_SUSPENDED,
        'suspended enrolment preserved');
    $assert((bool)$DB->get_field('user', 'suspended', ['id' => $inactiveid]), 'suspended account preserved');
    $bad = $payload;
    array_pop($bad['students']);
    try {
        $sync->plan($bad);
        throw new RuntimeException('Incomplete payload was accepted');
    } catch (moodle_exception $e) {
        $assert($e->errorcode === 'incompleteclass', 'incomplete source blocked');
    }
    $bad = $payload;
    $bad['course']['dtsUuidKey'] .= '-other';
    try {
        $sync->plan($bad, (int)$course->id);
        throw new RuntimeException('Conflicting mapping was accepted');
    } catch (moodle_exception $e) {
        $assert($e->errorcode === 'mappingconflict', 'conflicting course mapping blocked');
    }
    $newid = $DB->get_field('user', 'id', ['username' => $code]);
    $passwordbefore = $DB->get_field('user', 'password', ['id' => $newid]);
    $existingcourse = create_course((object)[
        'category' => $course->category, 'fullname' => 'Existing synthetic content',
        'shortname' => 'ORIGINAL-' . $suffix, 'idnumber' => 'ORIGINAL-' . $suffix, 'visible' => 1,
    ]);
    $reused = $payload;
    $reused['course']['dtsUuidKey'] .= '-reuse';
    $reused['students'] = [$payload['students'][0]];
    $reused['course']['studentIds'] = [$code];
    $reused['course']['numberStudents'] = 1;
    $reused['expected'] = 1;
    $res = $sync->apply($reused, (int)$existingcourse->id);
    $after = $DB->get_record('course', ['id' => $existingcourse->id]);
    $assert(!$res['createdcourse'] && $res['createdusers'] === 0 && $res['enrolled'] === 1 &&
        $after->fullname === $existingcourse->fullname && $after->idnumber === $existingcourse->idnumber,
        'link existing course preserves content identifiers');
    $assert($DB->get_field('user', 'password', ['id' => $newid]) === $passwordbefore, 'existing password unchanged');
    $finished = true;
} catch (Throwable $e) {
    $failure = $e;
} finally {
    try {
        $transaction->rollback(new RuntimeException('SYNTHETIC_TEST_ROLLBACK'));
    } catch (Throwable $ignored) {
        // Rollback throws its marker after reverting all synthetic changes.
    }
    \core\context_helper::reset_caches();
    cache_helper::purge_all();
}
$assert($counts() === $baseline, 'all synthetic database changes rolled back');
if (!$finished) {
    throw $failure;
}
echo "Integration checks completed. No external API calls were made.\n";
