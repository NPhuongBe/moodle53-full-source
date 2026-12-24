<?php
// This file is part of Moodle - https://moodle.org/
namespace local_deptdashboard\local;
defined('MOODLE_INTERNAL') || die();

/** Revisioned annotations; Moodle's original event is never modified. */
final class log_annotation {
    public static function revision(int $logid): int {
        global $DB;
        return (int)$DB->get_field_sql('SELECT MAX(revision) FROM {local_deptdash_notever} WHERE logid = ?', [$logid]);
    }

    public static function save(int $logid, string $body, bool $remove, int $expected): int {
        global $DB, $USER;
        require_capability('moodle/site:config', \context_system::instance());
        $body = trim($body);
        if (!$remove && ($body === '' || \core_text::strlen($body) > 2000)) {
            throw new \moodle_exception('activitylognoteerror', 'local_deptdashboard');
        }
        $DB->get_record('logstore_standard_log', ['id' => $logid], 'id', MUST_EXIST);
        $lock = \core\lock\lock_config::get_lock_factory('local_deptdashboard')->get_lock('lognote_' . $logid, 5);
        if (!$lock) {
            throw new \moodle_exception('activitylognoteerror', 'local_deptdashboard');
        }
        try {
            $revision = self::revision($logid);
            if ($revision !== $expected) {
                throw new \moodle_exception('tt83stale', 'local_deptdashboard');
            }
            $old = $DB->get_record('local_deptdash_lognote', ['logid' => $logid]);
            if ($remove && (!$old || $old->body === '')) {
                throw new \moodle_exception('activitylognoteerror', 'local_deptdashboard');
            }
            $tx = $DB->start_delegated_transaction();
            // Capture a pre-existing annotation before its first change after this upgrade.
            if (!$revision && $old && $old->body !== '') {
                $revision++;
                $DB->insert_record('local_deptdash_notever', (object)[
                    'logid' => $logid, 'revision' => $revision, 'action' => 'baseline',
                    'body' => $old->body, 'editorid' => $old->editorid, 'timecreated' => $old->timemodified,
                ]);
            }
            $now = time();
            $DB->insert_record('local_deptdash_notever', (object)[
                'logid' => $logid, 'revision' => ++$revision, 'action' => $remove ? 'withdraw' : 'save',
                'body' => $remove ? '' : $body, 'editorid' => $USER->id, 'timecreated' => $now,
            ]);
            $current = (object)['logid' => $logid, 'body' => $remove ? '' : $body,
                'editorid' => $USER->id, 'timemodified' => $now];
            if ($old) {
                $current->id = $old->id;
                $DB->update_record('local_deptdash_lognote', $current);
            } else {
                $current->timecreated = $now;
                $DB->insert_record('local_deptdash_lognote', $current);
            }
            $tx->allow_commit();
            return $revision;
        } finally {
            $lock->release();
        }
    }
}
