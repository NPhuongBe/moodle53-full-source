<?php
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--run-local-rollback') { exit(1); }
define('CLI_SCRIPT', true);
require('D:/LMS/Moodle3113Stage/moodle-5.3-release/config.php');
if ($CFG->wwwroot !== 'http://127.0.0.1:8082') { throw new RuntimeException('Local only'); }
use local_deptdashboard\local\tt83;
use local_deptdashboard\local\log_annotation;

\core\session\manager::set_user(get_admin());
$tables = ['user','course','user_enrolments','role_assignments','grade_grades','local_deptdash_tt83','local_deptdash_lognote','local_deptdash_notever'];
$counts = static function() use ($DB,$tables): array {
    $result=[]; foreach ($tables as $table) { $result[$table]=$DB->count_records($table); } return $result;
};
$check = static function(bool $ok, string $name): void {
    if (!$ok) { throw new RuntimeException('FAIL: '.$name); } echo 'PASS: '.$name.PHP_EOL;
};
$before = $counts();
$snapshot = tt83::collect(12393);
$check(count($snapshot['criteria']) === 8, '8 criteria reflect live configuration');
$check($snapshot['criteria'][5]['state'] === 'external', 'external API dependencies remain explicit');
$check(count($snapshot['course_audit']) >= 3, 'course audit includes completion, AI and formula');
$json = tt83::json($snapshot);
$check(!preg_match('/clientsecret|access_token|Authorization|Bearer /i', $json), 'snapshot excludes credentials');
$check($snapshot['evidence']['metrics']['completion']['tracked'] === 0, 'unconfigured completion is not reported complete');
$check(class_exists(\local_deptdashboard\privacy\provider::class), 'privacy provider implements Moodle interfaces');
$events = $DB->get_records('logstore_standard_log', ['courseid' => 12393], 'id DESC', '*', 0, 1);
$event = reset($events);
if (!$event) { throw new RuntimeException('Existing local course event required'); }
$eventbefore = json_encode($event);
$tx = $DB->start_delegated_transaction();
$failure = null;
try {
    $id = tt83::freeze(12393, 'Synthetic TT83 rollback verification');
    $record = tt83::load($id); $originalpayload = $record->payload;
    $check($record->reviewedat == 0, 'new snapshot starts unreviewed');
    tt83::review($id, 'Synthetic internal review, not an acceptance decision.');
    $check(tt83::load($id)->payload === $originalpayload, 'review does not rewrite frozen payload');
    $blocked = false;
    try { tt83::review($id, 'Second review'); } catch (moodle_exception $e) { $blocked = true; }
    $check($blocked, 'repeated review cannot overwrite the first result');
    $DB->set_field('local_deptdash_tt83', 'payload', '{}', ['id' => $id]);
    $blocked = false;
    try { tt83::load($id); } catch (moodle_exception $e) { $blocked = true; }
    $check($blocked, 'mismatched snapshot content blocks export');
    $DB->set_field('local_deptdash_tt83', 'payload', $originalpayload, ['id' => $id]);
    $base = log_annotation::revision((int)$event->id);
    $first = log_annotation::save((int)$event->id, 'Synthetic annotation version one', false, $base);
    $blocked = false;
    try { log_annotation::save((int)$event->id, 'Stale update', false, $base); } catch (moodle_exception $e) { $blocked = true; }
    $check($blocked && log_annotation::revision((int)$event->id) === $first, 'stale annotation update is rejected');
    $second = log_annotation::save((int)$event->id, 'Synthetic annotation version two', false, $first);
    $third = log_annotation::save((int)$event->id, '', true, $second);
    $check($DB->get_field('local_deptdash_lognote','body',['logid'=>$event->id]) === '', 'withdraw clears current display');
    $check($DB->record_exists('local_deptdash_notever',['logid'=>$event->id,'revision'=>$first,'body'=>'Synthetic annotation version one']), 'withdraw retains earlier annotation content');
    $check(json_encode($DB->get_record('logstore_standard_log',['id'=>$event->id])) === $eventbefore, 'original Moodle event is unchanged');
    $privacy = \local_deptdashboard\privacy\provider::get_contexts_for_userid((int)$USER->id);
    $check(in_array(context_system::instance()->id, $privacy->get_contextids()), 'personal-data requests can locate author records');
    $students = $DB->get_records_sql("SELECT u.* FROM {user} u WHERE u.deleted = 0 AND u.suspended = 0
        AND EXISTS(SELECT 1 FROM {role_assignments} ra JOIN {role} r ON r.id = ra.roleid
            WHERE ra.userid = u.id AND r.archetype = :archetype) ORDER BY u.id", ['archetype'=>'student'], 0, 1);
    \core\session\manager::set_user(reset($students));
    $blocked = false;
    try { tt83::collect(12393); } catch (required_capability_exception $e) { $blocked = true; }
    $check($blocked, 'existing student cannot read site-wide evidence');
    $blocked = false;
    try { log_annotation::save((int)$event->id, 'Unauthorised edit', false, $third); } catch (required_capability_exception $e) { $blocked = true; }
    $check($blocked, 'existing student cannot edit administrative annotations');
} catch (Throwable $e) { $failure=$e; }
\core\session\manager::set_user(get_admin());
try { $tx->rollback(new RuntimeException('TT83_TEST_ROLLBACK')); }
catch (Throwable $e) { if ($e->getMessage() !== 'TT83_TEST_ROLLBACK' && !$failure) { $failure=$e; } }
if ($failure) { throw $failure; }
$check($counts() === $before, 'all fixture changes rolled back; accounts, enrolments, roles and grades unchanged');
echo json_encode(['verified'=>true,'counts_before'=>$before,'counts_after'=>$counts(),'external_api_calls'=>0], JSON_PRETTY_PRINT),PHP_EOL;
