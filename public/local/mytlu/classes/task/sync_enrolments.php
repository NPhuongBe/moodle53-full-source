<?php
namespace local_mytlu\task;
defined('MOODLE_INTERNAL') || die();

class sync_enrolments extends \core\task\scheduled_task {
    public function get_name(): string {
        return get_string('scheduledtask', 'local_mytlu');
    }

    public function execute(): void {
        if (!get_config('local_mytlu', 'syncenabled')) {
            return;
        }
        $run = (new \local_mytlu\periodic_sync())->run(true);
        mtrace('myTLU run ' . $run->id . ': ' . $run->status . ', enrolled=' . $run->enrolled .
            ', existing=' . $run->already . ', skipped=' . $run->skipped . ', errors=' . $run->errors);
        if ($run->errorcode !== '' || $run->errors) {
            throw new \moodle_exception('scheduledfailed', 'local_mytlu', '', $run->id);
        }
    }
}
