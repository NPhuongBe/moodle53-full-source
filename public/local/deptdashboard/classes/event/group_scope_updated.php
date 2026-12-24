<?php
namespace local_deptdashboard\event;

defined('MOODLE_INTERNAL') || die();

/** Audit record for dashboard group and scope changes. */
class group_scope_updated extends \core\event\base {
    protected function init(): void {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    public static function get_name(): string {
        return get_string('groupevent', 'local_deptdashboard');
    }

    public function get_description(): string {
        return 'User ' . $this->userid . ' updated department dashboard group scopes (' .
            ($this->other['operation'] ?? '') . ').';
    }

    public function get_url(): \moodle_url {
        return new \moodle_url('/local/deptdashboard/managegroups.php');
    }
}
