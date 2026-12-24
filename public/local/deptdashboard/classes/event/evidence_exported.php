<?php
namespace local_deptdashboard\event;
defined('MOODLE_INTERNAL') || die();
class evidence_exported extends \core\event\base {
    protected function init(): void {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }
    public static function get_name(): string { return get_string('tt83exported', 'local_deptdashboard'); }
    public function get_description(): string {
        return 'User ' . $this->userid . ' exported TT83 evidence ' . (int)($this->other['packid'] ?? 0) .
            ' as ' . ($this->other['format'] ?? '') . '.';
    }
    public function get_url(): \moodle_url { return new \moodle_url('/local/deptdashboard/tt83.php'); }
}
