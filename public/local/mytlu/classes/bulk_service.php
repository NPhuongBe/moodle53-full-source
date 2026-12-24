<?php
namespace local_mytlu;

defined('MOODLE_INTERNAL') || die();

/** Bounded, existing-course-only batch operations. No credential persistence. */
class bulk_service {
    public static function scope(int $root): array {
        global $DB;
        $category = $DB->get_record('course_categories', ['id' => $root]);
        if (!$category) {
            throw new \moodle_exception('bulkscope', 'local_mytlu');
        }
        $categories = $DB->get_records_select('course_categories', 'path = :root OR path LIKE :child',
            ['root' => $category->path, 'child' => $category->path . '/%'], '', 'id');
        [$sql, $params] = $DB->get_in_or_equal(array_keys($categories), SQL_PARAMS_NAMED);
        $params['siteid'] = SITEID;
        return array_values($DB->get_records_select('course', 'category ' . $sql . ' AND id <> :siteid', $params,
            'id ASC', 'id, category, fullname, shortname, idnumber'));
    }

    public static function summarize(array $course): array {
        $out = [];
        foreach (['dtsUuidKey', 'courseClassCode', 'courseClassName', 'displayName', 'subjectCode', 'semesterCode'] as $key) {
            $value = $course[$key] ?? '';
            if (!is_string($value) || mb_strlen($value) > 1000) {
                throw new \moodle_exception('apierror', 'local_mytlu');
            }
            $out[$key] = $value;
        }
        $out['numberStudents'] = (int)($course['numberStudents'] ?? 0);
        $out['studentCount'] = isset($course['studentIds']) ? count($course['studentIds']) : (int)($course['studentCount'] ?? 0);
        return $out;
    }

    public static function create_snapshot(array $sources, string $semester, int $root): array {
        global $DB, $SESSION;
        $courses = self::scope($root);
        $mappings = array_values($DB->get_records('local_mytlu_course'));
        $rows = bulk_matcher::match($sources, $courses, $mappings, $semester);
        $id = bin2hex(random_bytes(16));
        $snapshot = ['id' => $id, 'semester' => $semester, 'root' => $root, 'created' => time(), 'rows' => []];
        $public = [];
        foreach ($rows as $row) {
            if ($row['status'] === 'ready') {
                $snapshot['rows'][$row['source']['dtsUuidKey']] = $row;
            }
            unset($row['target']);
            $row['reasonlabel'] = get_string('bulk_reason_' . $row['reason'], 'local_mytlu');
            $row['statuslabel'] = get_string('bulk_status_' . $row['status'], 'local_mytlu');
            $public[] = $row;
        }
        // Only class/course matching metadata is kept in the user's Moodle session.
        // Tokens and student profiles are never kept here.
        $SESSION->local_mytlu_bulk = $snapshot;
        return ['snapshot' => $id, 'rows' => $public, 'localcount' => count($courses)];
    }

    public static function selected(string $snapshotid, string $uuid): array {
        global $SESSION;
        $snapshot = $SESSION->local_mytlu_bulk ?? null;
        if (!$snapshot || !hash_equals($snapshot['id'], $snapshotid) || empty($snapshot['rows'][$uuid])) {
            throw new \moodle_exception('bulksnapshot', 'local_mytlu');
        }
        return ['snapshot' => $snapshot, 'row' => $snapshot['rows'][$uuid]];
    }

    public static function process(api_client $client, array $selected, bool $apply, bool $createusers = false): array {
        global $DB;
        $snapshot = $selected['snapshot'];
        $row = $selected['row'];
        $target = $DB->get_record('course', ['id' => $row['courseid']]);
        if (!$target) {
            throw new \moodle_exception('bulkchanged', 'local_mytlu');
        }
        foreach (['fullname', 'shortname', 'idnumber', 'category'] as $field) {
            if ((string)$target->$field !== (string)$row['target'][$field]) {
                throw new \moodle_exception('bulkchanged', 'local_mytlu');
            }
        }
        $allowed = array_column(self::scope((int)$snapshot['root']), 'id');
        if (!in_array((int)$target->id, array_map('intval', $allowed), true)) {
            throw new \moodle_exception('bulkscope', 'local_mytlu');
        }
        $payload = $client->students($snapshot['semester'], $row['source']['dtsUuidKey'], $createusers);
        foreach (['dtsUuidKey', 'semesterCode', 'courseClassCode', 'displayName', 'courseClassName', 'subjectCode'] as $field) {
            if ((string)($payload['course'][$field] ?? '') !== (string)$row['source'][$field]) {
                throw new \moodle_exception('bulkchanged', 'local_mytlu');
            }
        }
        $sync = new synchronizer();
        if ($apply) {
            // A positive validated target is mandatory. This path cannot create courses.
            return $sync->apply($payload, (int)$target->id, $createusers);
        }
        $plan = $sync->plan($payload, (int)$target->id, $createusers);
        $counts = array_count_values(array_column($plan['rows'], 'action'));
        $reasons = [];
        foreach ($plan['rows'] as $entry) {
            if ($entry['action'] === 'skip') {
                $reasons[$entry['reason']] = ($reasons[$entry['reason']] ?? 0) + 1;
            }
        }
        return ['courseid' => (int)$target->id, 'createdusers' => $counts['create'] ?? 0,
            'enrolled' => ($counts['enrol'] ?? 0) + ($counts['create'] ?? 0),
            'existing' => $counts['existing'] ?? 0, 'skipcount' => $counts['skip'] ?? 0, 'reasons' => $reasons];
    }
}
