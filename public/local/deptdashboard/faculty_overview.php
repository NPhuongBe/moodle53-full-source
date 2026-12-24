<?php
defined('MOODLE_INTERNAL') || die();

use local_deptdashboard\local\dashboard;
use local_deptdashboard\local\group_scope;

/** Render the faculty overview on the personal dashboard for scoped deans. */
function local_deptdashboard_faculty_overview(): string {
    global $DB, $USER;
    if (!isloggedin() || isguestuser() || is_siteadmin()) {
        return '';
    }
    $roleid = $DB->get_field('role', 'id', ['shortname' => 'deptdashboarddean']);
    if (!$roleid || !$DB->record_exists('role_assignments', [
        'roleid' => $roleid, 'userid' => $USER->id, 'contextid' => context_system::instance()->id,
        'component' => 'local_deptdashboard', 'itemid' => 0,
    ])) {
        return '';
    }
    $state = group_scope::state();
    $faculties = [];
    foreach ($state['deans'] as $faculty => $ids) {
        if (isset($state['faculties'][$faculty]) && in_array((int)$USER->id, array_map('intval', (array)$ids), true)) {
            $faculties[$faculty] = $state['faculties'][$faculty];
        }
    }
    if (!$faculties) {
        return '';
    }
    $departments = [];
    foreach (dashboard::department_categories() as $category) {
        $faculty = $state['departments'][group_scope::key($category->name)] ?? '';
        if (isset($faculties[$faculty])) {
            $departments[$faculty][] = $category;
        }
    }
    $all = $DB->get_records('course_categories', null, '', 'id,name,parent,path');
    $years = [];
    foreach ($all as $cat) {
        if (preg_match('/^n[aă]m\s*h[oọ]c\b/iu', trim($cat->name))) {
            $years[$cat->id] = $cat;
        }
    }
    uasort($years, static fn($a, $b) => strnatcasecmp($a->name, $b->name));
    $year = $years ? end($years) : null;
    $roots = [];
    if ($year) {
        foreach ($all as $cat) {
            $parent = $all[$cat->parent] ?? null;
            if (!$parent || !preg_match('/^(?:kh[oó]a\s*\d{2,4}|k\d{2,4})$/iu', trim($parent->name)) ||
                    !str_starts_with(rtrim($cat->path, '/') . '/', rtrim($year->path, '/') . '/')) {
                continue;
            }
            $key = group_scope::key($cat->name);
            $faculty = $state['departments'][$key] ?? '';
            if (isset($faculties[$faculty])) {
                $roots[$cat->id] = [$faculty, $key, $cat->path];
            }
        }
    }
    $categorymap = [];
    foreach ($all as $cat) {
        foreach (array_filter(explode('/', $cat->path)) as $ancestor) {
            if (isset($roots[(int)$ancestor])) {
                [$faculty, $key] = $roots[(int)$ancestor];
                $categorymap[(int)$cat->id] = $faculty . ':' . $key;
                break;
            }
        }
    }
    $counts = [];
    foreach (array_chunk(array_keys($categorymap), 500) as $chunk) {
        [$in, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'facultycat');
        $rows = $DB->get_records_sql("SELECT category, COUNT(1) AS total FROM {course}
            WHERE category $in AND id <> " . SITEID . " GROUP BY category", $params);
        foreach ($rows as $row) {
            $key = $categorymap[(int)$row->category];
            $counts[$key] = ($counts[$key] ?? 0) + (int)$row->total;
        }
    }
    $html = html_writer::start_div('local-deptdashboard-faculty-overview mb-4');
    foreach ($faculties as $faculty => $name) {
        $list = $departments[$faculty] ?? [];
        $total = 0;
        foreach ($list as $department) {
            $total += $counts[$faculty . ':' . group_scope::key($department->name)] ?? 0;
        }
        $html .= html_writer::start_div('card mb-3');
        $html .= html_writer::div(html_writer::tag('h3', get_string('facultyheading', 'local_deptdashboard', \local_deptdashboard\local\group_scope::display_name($name))), 'card-header');
        $html .= html_writer::start_div('card-body');
        $html .= html_writer::div(get_string('yearlabel', 'local_deptdashboard') . ($year ? \local_deptdashboard\local\group_scope::display_name($year->name) : get_string('noneavailable', 'local_deptdashboard')) .
            ' · ' . get_string('departmentlabel', 'local_deptdashboard') . count($list) . ' · ' . get_string('courselabel', 'local_deptdashboard') . $total, 'mb-3');
        $table = new html_table();
        $table->head = [get_string('department', 'local_deptdashboard'), get_string('coursecount', 'local_deptdashboard'), get_string('report', 'local_deptdashboard')];
        foreach ($list as $department) {
            $count = $counts[$faculty . ':' . group_scope::key($department->name)] ?? 0;
            $url = new moodle_url('/local/deptdashboard/index.php', [
                'categoryid' => $department->id, 'yearid' => $year ? $year->id : 0, 'departmentonly' => 1,
            ]);
            $table->data[] = [\local_deptdashboard\local\group_scope::display_name($department->name), $count,
                html_writer::link($url, get_string('viewcoursesstats', 'local_deptdashboard'), ['class' => 'btn btn-secondary'])];
        }
        $html .= $list ? html_writer::table($table) : get_string('nogroup', 'local_deptdashboard');
        $html .= html_writer::end_div() . html_writer::end_div();
    }
    return $html . html_writer::end_div();
}
