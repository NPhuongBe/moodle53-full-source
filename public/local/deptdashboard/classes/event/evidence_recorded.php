<?php
namespace local_deptdashboard\event;
defined('MOODLE_INTERNAL') || die();
/** Snapshot creation or internal review, without payloads or credentials in standard logs. */
class evidence_recorded extends \core\event\base {
    protected function init(): void {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'local_deptdash_tt83';
    }
    public static function get_name(): string { return get_string('tt83recorded', 'local_deptdashboard'); }
    public function get_description(): string {
        return 'User ' . $this->userid . ' recorded TT83 evidence ' . $this->objectid . ' (' . ($this->other['operation'] ?? '') . ').';
    }
    public function get_url(): \moodle_url { return new \moodle_url('/local/deptdashboard/tt83.php', ['packid' => $this->objectid]); }
}
