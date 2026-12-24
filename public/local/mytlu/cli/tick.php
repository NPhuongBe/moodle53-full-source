<?php
// Called by the local Windows runner. Executes only this plugin's work.
define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
raise_memory_limit(MEMORY_EXTRA);
if (moodle_needs_upgrading()) {
    mtrace('myTLU skipped: Moodle upgrade pending.');
    exit(0);
}
set_config('lasttick', time(), 'local_mytlu');
if (time() - (int)get_config('local_mytlu', 'lastlogcleanup') > DAYSECS) {
    \local_mytlu\run_log::purge((int)(get_config('local_mytlu', 'logretention') ?: 30));
    set_config('lastlogcleanup', time(), 'local_mytlu');
}
\core\cron::setup_user();
$queued = $DB->get_records('local_mytlu_run', ['status' => 'queued'], 'id ASC', '*', 0, 1);
if ($queued) {
    $run = reset($queued);
    $result = (new \local_mytlu\periodic_sync())->run($run->mode === 'apply', 'manual', (int)$run->id);
    mtrace('myTLU queued run ' . $result->id . ': ' . $result->status);
    exit($result->errorcode === '' && !$result->errors ? 0 : 1);
}
if (!get_config('local_mytlu', 'syncenabled')) {
    exit(0);
}
$class = '\local_mytlu\task\sync_enrolments';
$task = \core\task\manager::get_scheduled_task($class);
if (!$task || $task->get_disabled() || $task->get_next_run_time() > time()) {
    exit(0);
}
$factory = \core\lock\lock_config::get_lock_factory('cron');
$global = $factory->get_lock('core_cron', 5);
if (!$global) {
    exit(0);
}
$lock = $factory->get_lock($class, 0);
$global->release();
if (!$lock) {
    exit(0);
}
$task = \core\task\manager::get_scheduled_task($class);
if ($task->get_disabled() || $task->get_next_run_time() > time()) {
    $lock->release();
    exit(0);
}
$task->set_lock($lock);
\core\cron::run_inner_scheduled_task($task);
exit((int)$DB->get_field('task_scheduled', 'faildelay', ['classname' => $class]) > 0 ? 1 : 0);
