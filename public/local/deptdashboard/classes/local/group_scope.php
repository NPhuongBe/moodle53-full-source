<?php
namespace local_deptdashboard\local;

defined('MOODLE_INTERNAL') || die();

/** Faculty/department scopes used only by the department dashboard. */
final class group_scope {
    /** Match the dashboard's existing department-name normalisation. */
    public static function display_name(string $name): string {
        if (!str_starts_with(current_language(), 'en')) {
            return format_string($name);
        }
        foreach (['/^Năm học\s*/iu' => 'periodyear', '/^Học kỳ\s*/iu' => 'periodsemester',
                '/^Khóa\s*/iu' => 'periodcohort'] as $pattern => $label) {
            if (preg_match($pattern, trim($name))) {
                return format_string(preg_replace($pattern, get_string($label, 'local_deptdashboard') . ' ', trim($name)));
            }
        }
        $key = 'name_' . sha1(\core_text::strtolower(trim($name)));
        if (get_string_manager()->string_exists($key, 'local_deptdashboard')) {
            return get_string($key, 'local_deptdashboard');
        }
        return format_string($name);
    }

    public static function key(string $name): string {
        $name = \core_text::strtolower(trim($name));
        $name = preg_replace('/^bộ môn\s*/u', '', $name);
        return preg_replace('/[^\p{L}\p{N}]+/u', '', $name);
    }

    /** Load the saved scope, or the reviewed initial mapping on first use. */
    public static function state(): array {
        static $state = null;
        if ($state !== null) {
            return $state;
        }
        $saved = get_config('local_deptdashboard', 'group_scope');
        if ($saved === false) {
            $raw = file_get_contents(__DIR__ . '/../../groups_seed.json');
        } else {
            $raw = $saved;
        }
        $data = json_decode((string)$raw, true);
        if (!is_array($data) || !isset($data['faculties'], $data['departments']) ||
                !is_array($data['faculties']) || !is_array($data['departments'])) {
            // Fail closed if a saved configuration is damaged.
            return $state = ['faculties' => [], 'departments' => [], 'heads' => [], 'deans' => []];
        }
        $departments = [];
        foreach ($data['departments'] as $name => $faculty) {
            if (isset($data['faculties'][$faculty]) && self::key($name) !== '') {
                $departments[self::key($name)] = $faculty;
            }
        }
        return $state = [
            'faculties' => $data['faculties'],
            'departments' => $departments,
            'heads' => is_array($data['heads'] ?? null) ? $data['heads'] : [],
            'deans' => is_array($data['deans'] ?? null) ? $data['deans'] : [],
        ];
    }

    /** List department category names across cohorts, using the same hierarchy as the dashboard. */
    public static function known_departments(): array {
        global $DB;
        $cats = $DB->get_records('course_categories', null, 'sortorder ASC', 'id, name, parent, path');
        $names = [];
        foreach ($cats as $cat) {
            $parent = $cats[$cat->parent] ?? null;
            if (!$parent || !preg_match('/^(?:kh[oó]a\s*|k)\d{2,4}$/iu', trim($parent->name))) {
                continue;
            }
            $year = $semester = false;
            foreach (array_filter(explode('/', $parent->path)) as $ancestorid) {
                $ancestor = $cats[(int)$ancestorid] ?? null;
                if (!$ancestor) {
                    continue;
                }
                $year = $year || (bool)preg_match('/^n[aă]m\s*h[oọ]c\b/iu', trim($ancestor->name));
                $semester = $semester || (bool)preg_match('/^h[oọ]c\s*k[yỳ]\b/iu', trim($ancestor->name));
            }
            if (!$year || !$semester) {
                continue;
            }
            $key = self::key($cat->name);
            if ($key !== '') {
                $names[$key] = $cat->name;
            }
        }
        asort($names, SORT_NATURAL | SORT_FLAG_CASE);
        return $names;
    }

    /** Test the current user's explicit plugin grants for this department. */
    public static function can_view(string $name): bool {
        global $USER, $DB;
        $userid = (int)($USER->id ?? 0);
        if (!$userid || isguestuser()) {
            return false;
        }
        $state = self::state();
        $key = self::key($name);
        $faculty = $state['departments'][$key] ?? null;
        if (!$faculty || !isset($state['faculties'][$faculty])) {
            return false;
        }
        if (in_array($userid, array_map('intval', (array)($state['heads'][$key] ?? [])), true)) {
            return true;
        }
        if (!in_array($userid, array_map('intval', (array)($state['deans'][$faculty] ?? [])), true)) {
            return false;
        }
        static $byuser = [];
        $hasdeanrole = $byuser[$userid] ?? null;
        if ($hasdeanrole === null) {
            $roleid = $DB->get_field('role', 'id', ['shortname' => 'deptdashboarddean']);
            $hasdeanrole = $roleid && $DB->record_exists('role_assignments', [
                'roleid' => $roleid, 'userid' => $userid, 'contextid' => \context_system::instance()->id,
                'component' => 'local_deptdashboard', 'itemid' => 0,
            ]);
        }
        return $byuser[$userid] = $hasdeanrole;
    }

    /** Evaluate an explicit group scope without using Moodle role inheritance. */
    public static function allows(array $state, int $userid, string $name): bool {
        if ($userid <= 0) {
            return false;
        }
        $key = self::key($name);
        $faculty = $state['departments'][$key] ?? null;
        if (!$faculty || !isset($state['faculties'][$faculty])) {
            return false;
        }
        return in_array($userid, array_map('intval', (array)($state['heads'][$key] ?? [])), true) ||
            in_array($userid, array_map('intval', (array)($state['deans'][$faculty] ?? [])), true);
    }

    /** Persist changes from the site-administrator form. */
    public static function save(array $state, string $operation): void {
        global $DB;
        if (!is_siteadmin()) {
            throw new \moodle_exception('nopermissions', 'error', '', 'manage department groups');
        }
        $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        require_once(__DIR__ . '/../../db/roles.php');
        $transaction = $DB->start_delegated_transaction();
        local_deptdashboard_sync_deans($state['deans']);
        set_config('group_scope', $json, 'local_deptdashboard');
        \local_deptdashboard\event\group_scope_updated::create([
            'context' => \context_system::instance(),
            'other' => ['operation' => $operation],
        ])->trigger();
        $transaction->allow_commit();
    }
}
