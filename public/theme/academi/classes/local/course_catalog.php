<?php
// This file is part of Moodle - http://moodle.org/

namespace theme_academi\local;

use core_course_category;
use local_deptdashboard\local\catalog_majors;
use local_deptdashboard\local\course_scope;
use local_deptdashboard\local\dashboard;

/**
 * Resolve year, term and intake from the local Moodle category hierarchy.
 *
 * @package theme_academi
 */
final class course_catalog {
    /** @var array Academic years available to the current user. */
    public array $years = [];
    /** @var array Other top-level categories available to the current user. */
    public array $other = [];
    public int $currentyearid = 0;
    public string $currentterm = '';
    /** @var array|null Personal courses indexed by category and course ID. Null is the management catalog. */
    private ?array $personal = null;
    /** @var array Courses with an expired enrolment and no active membership. */
    private array $past = [];

    /**
     * Classify top-level categories using their year labels.
     *
     * @param core_course_category $root Catalog entry point.
     */
    public function __construct(core_course_category $root) {
        $period = dashboard::current_period();
        $categorypaths = [];
        if (course_scope::is_personal()) {
            $this->personal = [];
            $active = course_scope::personal_courses();
            $this->past = array_diff_key(course_scope::past_courses(), $active);
            foreach ($active + $this->past as $course) {
                $category = core_course_category::get($course->category, IGNORE_MISSING);
                if ($category) {
                    $this->personal[$course->category][$course->id] = new \core_course_list_element($course);
                    foreach ($category->get_parents() as $parentid) {
                        $categorypaths[$parentid] = true;
                    }
                    $categorypaths[$category->id] = true;
                }
            }
        }
        foreach ($root->get_children() as $category) {
            if (preg_match('/^năm\s+học\s+(\d{4})\s*[-–]\s*(\d{4})$/iu', trim($category->name), $year)) {
                $iscurrent = $period && $period[1] === $year[1] && $period[2] === $year[2];
                if ($iscurrent) {
                    $this->currentyearid = $category->id;
                    $this->currentterm = $period[0];
                }
                if ($iscurrent || $this->personal === null || isset($categorypaths[$category->id])) {
                    $this->years[$category->id] = $category;
                }
            } else if ($this->personal === null) {
                $this->other[] = $category;
            }
        }
        uasort($this->years, static fn($a, $b) => strnatcmp($b->name, $a->name));
    }

    /**
     * Build the list of category branches for a selected year.
     *
     * @param int $yearid Selected year.
     * @return array The category, canonical term and student intake for every branch.
     */
    public function branches(int $yearid): array {
        $branches = isset($this->years[$yearid]) ? self::walk($this->years[$yearid], '', '') : [];
        return $this->personal === null ? $branches : array_filter(
            $branches,
            fn($branch) => isset($this->personal[$branch['category']->id]),
        );
    }

    /**
     * Carry each term and intake through grouping nodes such as teaching phases.
     *
     * @param core_course_category $category Current category.
     * @param string $term Term inherited from its ancestors.
     * @param string $intake Intake inherited from its ancestors.
     * @return array
     */
    private static function walk(core_course_category $category, string $term, string $intake): array {
        $name = trim($category->name);
        $term = self::term($name) ?: $term;
        if (preg_match('/^kh(?:óa|oá)\s+k?(\d+)\b/iu', $name, $matches) ||
                preg_match('/^K(\d+)(?=[-_]|$)/i', trim($category->idnumber), $matches)) {
            $intake = $matches[1];
        } else if (preg_match('/^kh(?:óa|oá)\s+cao\s+học/iu', $name)) {
            $intake = 'graduate';
        }
        $result = [['category' => $category, 'term' => $term, 'intake' => $intake]];
        foreach ($category->get_children() as $child) {
            array_push($result, ...self::walk($child, $term, $intake));
        }
        return $result;
    }

    /**
     * Group spelling variants and repeated terms under the same key.
     *
     * @param string $name Category name.
     * @return string
     */
    private static function term(string $name): string {
        if (preg_match('/^học\s+kỳ\s+(phụ|hè|song\s+song)\b/iu', $name, $matches)) {
            return ['phụ' => 'extra', 'hè' => 'summer', 'song song' => 'parallel'][
                preg_replace('/\s+/u', ' ', \core_text::strtolower($matches[1]))
            ];
        }
        if (preg_match('/^(?:học\s+kỳ\s+|hk\s*)(III|II|I|[123])(?=$|[\s_(\-])/iu', $name, $matches)) {
            return ['I' => '1', 'II' => '2', 'III' => '3', '1' => '1', '2' => '2', '3' => '3'][strtoupper($matches[1])];
        }
        return '';
    }

    /**
     * Retrieve only Moodle-visible classes in the selected term and intake.
     *
     * @param array $branches Year branches.
     * @param string $term Selected term.
     * @param string $intake Selected intake.
     * @param bool $includepast Whether to show courses with expired enrolments.
     * @return array Classes and public custom field labels.
     */
    public function courses(array $branches, string $term, string $intake, bool $includepast = true): array {
        $handler = \core_course\customfield\course_handler::create();
        $fields = array_filter($handler->get_fields(), static fn($field) =>
            in_array($field->get('shortname'), ['nganhhoc', 'monhoc'], true));
        $majorindex = catalog_majors::index();
        $rows = [];
        foreach ($branches as $branch) {
            if ($branch['term'] !== $term || ($intake !== '' && $branch['intake'] !== $intake)) {
                continue;
            }
            $courses = $this->personal === null
                ? $branch['category']->get_courses()
                : ($this->personal[$branch['category']->id] ?? []);
            if (!$includepast) {
                $courses = array_diff_key($courses, $this->past);
            }
            foreach (array_chunk($courses, 250, true) as $batch) {
                $data = $fields ? $handler->get_instances_data(array_keys($batch)) : [];
                foreach ($batch as $course) {
                    $values = [];
                    foreach ($data[$course->id] ?? [] as $value) {
                        $key = $value->get_field()->get('shortname');
                        if (in_array($key, ['nganhhoc', 'monhoc'], true)) {
                            $values[$key] = trim(strip_tags((string)$value->export_value()));
                        }
                    }
                    $rows[] = [
                        'course' => $course,
                        'canopen' => !isset($this->past[$course->id]),
                        'intake' => $branch['intake'],
                        'majors' => !empty($values['nganhhoc']) ? [$values['nganhhoc']] :
                            catalog_majors::for_course($course->fullname, $majorindex),
                        'subject' => ($values['monhoc'] ?? '') ?: trim(strip_tags($course->fullname)),
                    ];
                }
            }
        }
        usort($rows, static fn($a, $b) =>
            strnatcasecmp($a['course']->fullname, $b['course']->fullname) ?: $a['course']->id <=> $b['course']->id);
        return $rows;
    }
}
