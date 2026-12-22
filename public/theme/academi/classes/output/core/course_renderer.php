<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Course renderer.
 *
 * @package theme_academi
 * @copyright 2023 onwards LMSACE Dev Team (http://www.lmsace.com)
 * @author LMSACE Dev Team
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace theme_academi\output\core;

use core_course_category;
use html_writer;
use moodle_url;
use lang_string;
use stdClass;
use context_course;
use theme_academi\local\course_catalog;
use local_deptdashboard\local\course_scope;

/**
 * The core course renderer.
 *
 * Can be retrieved with the following:
 * $renderer = $PAGE->get_renderer('core','course');
 */
class course_renderer extends \core_course_renderer {
    #[\Override]
    public function course_category($category) {
        if ($this->page->pagetype !== 'course-index-category' ||
                (!empty($category) && !course_scope::is_personal())) {
            return parent::course_category($category);
        }
        if (!isloggedin() || isguestuser()) {
            return $this->notification(get_string('catalogloginrequired', 'theme_academi'), 'info');
        }
        return $this->render_academic_catalog() ?? parent::course_category($category);
    }

    /**
     * Render the same catalog on the course index and the signed-in site home.
     *
     * @param bool $onhome Keep form submissions and pagination on the site home.
     * @return ?string
     */
    private function render_academic_catalog(bool $onhome = false): ?string {
        $root = core_course_category::user_top();
        $catalog = new course_catalog($root);
        if (!$catalog->years) {
            if (course_scope::is_personal()) {
                return $this->notification(get_string('catalognopersonal', 'theme_academi'), 'info') .
                    html_writer::link(new moodle_url('/my/courses.php'), get_string('mycourses'), ['class' => 'btn btn-primary']);
            }
            return null;
        }

        $defaultyear = $catalog->currentyearid ?: (int) array_key_first($catalog->years);
        $yearid = optional_param('yearid', $defaultyear, PARAM_INT);
        if (!isset($catalog->years[$yearid])) {
            $yearid = $defaultyear;
        }
        $branches = $catalog->branches($yearid);
        $availableterms = [];
        foreach ($branches as $branch) {
            $term = $branch['term'];
            if ($term !== '') {
                $availableterms[$term] = true;
            } else if ($branch['category']->get_courses_count()) {
                $availableterms['undated'] = true;
            }
        }
        $defaultterm = $yearid === $catalog->currentyearid ? $catalog->currentterm : '';
        if ($defaultterm !== '') {
            $availableterms[$defaultterm] = true;
        }
        $terms = [];
        foreach (['1', '2', '3', 'extra', 'summer', 'parallel', 'undated'] as $term) {
            if (isset($availableterms[$term])) {
                $terms[$term] = get_string('catalogterm_' . $term, 'theme_academi');
            }
        }
        $semester = optional_param('semester', $defaultterm, PARAM_ALPHANUM);
        $semester = isset($terms[$semester]) ? $semester : $defaultterm;
        $current = $defaultterm !== '' && $semester === $defaultterm;
        $personal = course_scope::is_personal();
        $activebranches = $semester === '' ? [] : array_filter($branches, static fn($branch) =>
            ($branch['term'] ?: 'undated') === $semester);
        $intakes = [];
        foreach ($activebranches as $branch) {
            if ($branch['intake'] !== '') {
                $intakes[$branch['intake']] = self::intake_label($branch['intake']);
            }
        }
        uasort($intakes, 'strnatcasecmp');
        $intake = optional_param('intake', '', PARAM_ALPHANUM);
        if (!isset($intakes[$intake])) {
            $intake = '';
        }

        $courses = $semester === '' ? [] : $catalog->courses(
            $activebranches,
            $semester === 'undated' ? '' : $semester,
            $intake,
            !$current,
        );
        $majors = [];
        foreach ($courses as $row) {
            foreach ($row['majors'] as $label) {
                $majors[$label] = $label;
            }
        }
        uasort($majors, 'strnatcasecmp');
        $major = optional_param('major', '', PARAM_TEXT);
        if (!isset($majors[$major])) {
            $major = '';
        }
        if ($major !== '') {
            $courses = array_values(array_filter($courses, static fn($row) => in_array($major, $row['majors'], true)));
        }
        $subjects = self::labels($courses, 'subject');
        $subject = optional_param('subject', '', PARAM_TEXT);
        if (!isset($subjects[$subject])) {
            $subject = '';
        }
        if ($subject !== '') {
            $courses = array_values(array_filter($courses, static fn($row) => $row['subject'] === $subject));
        }

        $action = new moodle_url($onhome ? '/' : '/course/index.php');
        if ($onhome) {
            $action->set_anchor('tlu-course-catalog');
        }
        $url = new moodle_url($action, [
            'yearid' => $yearid, 'semester' => $semester, 'intake' => $intake, 'major' => $major, 'subject' => $subject,
        ]);
        $reset = new moodle_url($action);
        if ($onhome) {
            $url->param('redirect', 0);
            $reset->param('redirect', 0);
        } else {
            $this->page->add_body_class('tlu-catalog-page');
            $this->page->set_url($url);
            $this->page->set_title(get_string('catalogtitle', 'theme_academi'));
            $this->page->set_heading(get_string('catalogtitle', 'theme_academi'));
        }
        $currentlink = !$current && $catalog->currentyearid ? $reset->out(false) : '';
        if ($yearid !== $defaultyear || $semester !== $defaultterm) {
            $reset->params(['yearid' => $yearid, 'semester' => $semester]);
        }
        $this->page->requires->js(new moodle_url('/theme/academi/tlu-catalog.js'));

        $pagesize = 20;
        $total = count($courses);
        $page = min(max(0, optional_param('page', 0, PARAM_INT)), max(0, (int) ceil($total / $pagesize) - 1));
        $items = [];
        foreach (array_slice($courses, $page * $pagesize, $pagesize) as $row) {
            $course = $row['course'];
            $items[] = [
                'name' => $course->get_formatted_fullname(),
                'url' => $row['canopen'] ? new moodle_url('/course/view.php', ['id' => $course->id]) : '',
                'intake' => $row['intake'] !== '' ? self::intake_label($row['intake']) : '',
                'major' => implode(' · ', $row['majors']),
            ];
        }
        $filters = [
            self::field('yearid', array_map(static fn($year) => $year->name, $catalog->years), (string) $yearid),
            self::field('semester', $terms, $semester, 'catalogchooseterm'),
            self::field('intake', $intakes, $intake),
            self::field('major', $majors, $major, 'catalogall', $semester !== '' && !$majors ? 'catalognomajor' : ''),
            self::field('subject', $subjects, $subject),
        ];

        $actions = [];
        if (!$onhome && !$personal) {
            $actionbar = new \core_course\output\category_action_bar($this->page, $root);
            $actions = $actionbar->export_for_template($this);
        }
        return $this->render_from_template('theme_academi/tlu_catalog', [
            'action' => $action->out(false),
            'reset' => $reset->out(false),
            'onhome' => $onhome,
            'filters' => $filters,
            'search' => !empty($actions['search']) ? $this->render_from_template('core/search_input', $actions['search']) : '',
            'additionaloptions' => $actions['additionaloptions'] ?? '',
            'hasactions' => !empty($actions['search']) || !empty($actions['additionaloptions']),
            'hassemester' => $semester !== '',
            'resulttitle' => get_string($current ? ($personal ? 'catalogmycurrentresults' : 'catalogcurrentresults') :
                'catalogresults', 'theme_academi', $total),
            'emptytext' => get_string($current && $personal && !$intake && $major === '' && $subject === '' ?
                'catalogemptycurrent' : 'catalognomatch', 'theme_academi'),
            'currentlink' => $currentlink,
            'items' => $items,
            'total' => $total,
            'paging' => $this->paging_bar($total, $page, $pagesize, $url),
            'other' => array_map(static fn($item) => [
                'name' => $item->name,
                'url' => new moodle_url('/course/index.php', ['categoryid' => $item->id]),
            ], $catalog->other),
            'hasother' => (bool) $catalog->other,
        ]);
    }

    #[\Override]
    public function coursecat_ajax() {
        if (course_scope::is_personal()) {
            $type = required_param('type', PARAM_INT);
            if ($type !== self::COURSECAT_TYPE_COURSE) {
                return '';
            }
            $courseid = required_param('courseid', PARAM_INT);
            if (!isset(course_scope::personal_courses()[$courseid])) {
                throw new \moodle_exception('invalidcourseid');
            }
        }
        return parent::coursecat_ajax();
    }

    #[\Override]
    public function search_courses($searchcriteria) {
        if (!course_scope::is_personal()) {
            return parent::search_courses($searchcriteria);
        }
        if (!isloggedin() || isguestuser()) {
            return $this->notification(get_string('catalogloginrequired', 'theme_academi'), 'info');
        }
        $search = trim($searchcriteria['search'] ?? '');
        $content = $this->course_search_form($search);
        if (!$searchcriteria) {
            return $content;
        }
        $matches = [];
        $terms = preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY);
        if ($terms) {
            foreach (course_scope::personal_courses() as $course) {
                $name = \core_text::strtolower($course->fullname . ' ' . $course->shortname . ' ' . ($course->idnumber ?? ''));
                foreach ($terms as $term) {
                    if (!str_contains($name, \core_text::strtolower($term))) {
                        continue 2;
                    }
                }
                $matches[] = $course;
            }
        }
        if (!$matches) {
            return $content . $this->notification(get_string('catalognomatch', 'theme_academi'), 'info');
        }
        $pagesize = 20;
        $page = min(max(0, optional_param('page', 0, PARAM_INT)), (int) floor((count($matches) - 1) / $pagesize));
        $links = [];
        foreach (array_slice($matches, $page * $pagesize, $pagesize) as $course) {
            $links[] = html_writer::link(new moodle_url('/course/view.php', ['id' => $course->id]),
                format_string($course->fullname, true, ['context' => context_course::instance($course->id)]));
        }
        return $content . html_writer::alist($links, ['class' => 'tlu-catalog-courses']) .
            $this->paging_bar(count($matches), $page, $pagesize, new moodle_url('/course/search.php', ['search' => $search]));
    }

    /**
     * Format a numeric intake or a postgraduate intake.
     *
     * @param string $intake Intake key.
     * @return string
     */
    private static function intake_label(string $intake): string {
        return $intake === 'graduate' ? get_string('cataloggraduate', 'theme_academi') :
            get_string('catalogintakelabel', 'theme_academi', $intake);
    }

    /**
     * Collect unique choices from the courses visible within the previous filters.
     *
     * @param array $rows Course rows in scope.
     * @param string $key Metadata key.
     * @return array
     */
    private static function labels(array $rows, string $key): array {
        $labels = [];
        foreach ($rows as $row) {
            if ($row[$key] !== '') {
                $labels[$row[$key]] = $row[$key];
            }
        }
        uasort($labels, 'strnatcasecmp');
        return $labels;
    }

    /**
     * Prepare a dependent select for the template.
     *
     * @param string $name Form field name.
     * @param array $labels Option labels by value.
     * @param string $selected Selected value.
     * @param string $emptylabel String key for the empty choice.
     * @param string $note String key for an optional availability explanation.
     * @return array
     */
    private static function field(
        string $name,
        array $labels,
        string $selected,
        string $emptylabel = 'catalogall',
        string $note = '',
    ): array {
        $options = [];
        if ($name !== 'yearid') {
            $options[] = [
                'value' => '', 'label' => get_string($emptylabel, 'theme_academi'), 'selected' => $selected === '',
            ];
        }
        foreach ($labels as $value => $label) {
            $options[] = ['value' => $value, 'label' => $label, 'selected' => (string) $value === $selected];
        }
        return [
            'name' => $name,
            'label' => get_string('catalogfilter_' . $name, 'theme_academi'),
            'disabled' => !$labels,
            'options' => $options,
            'note' => $note ? get_string($note, 'theme_academi') : '',
        ];
    }

    /**
     * Call the frontpage slider js.
     * @param string $blockid
     * @return void
     */
    public function include_frontslide_js($blockid) {
        $this->page->requires->js_call_amd('theme_academi/frontpage', $blockid, []);
    }


    /**
     * Returns HTML to print list of available courses for the frontpage.
     *
     * @return string
     */
    public function frontpage_available_courses() {
        global $CFG;
        $displayoption = theme_academi_get_setting('availablecoursetype');
        if ($displayoption != '1') {
            return parent::frontpage_available_courses();
        }

        $chelper = new \coursecat_helper();
        $chelper->set_show_courses(self::COURSECAT_SHOW_COURSES_EXPANDED)->set_courses_display_options(
            [
                'recursive' => true,
                'limit' => $CFG->frontpagecourselimit,
                'viewmoreurl' => new moodle_url('/course/index.php'),
                'viewmoretext' => new lang_string('fulllistofcourses'),
            ]
        );

        $chelper->set_attributes(['class' => 'frontpage-course-list-all']);
        $courses = \core_course_category::top()->get_courses($chelper->get_courses_display_options());
        $totalcount = \core_course_category::top()->get_courses_count($chelper->get_courses_display_options());
        if (
            !$totalcount
            && !$this->page->user_is_editing()
            && has_capability('moodle/course:create', \context_system::instance())
        ) {
            // Print link to create a new course, for the 1st available category.
            return $this->add_new_course_button();
        }
        if (!empty($courses)) {
            $data = [];
            $attributes = $chelper->get_and_erase_attributes('courses');
            $content = \html_writer::start_tag('div', $attributes);
            foreach ($courses as $course) {
                $data[] = $this->available_coursebox($chelper, $course);
            }
            $totalcourse = count($data);
            $content .= $this->render_template('availablecourses', ['courses' => $data, 'totalavacount' => $totalcourse]);
            $content .= \html_writer::end_tag('div');
            $this->include_frontslide_js('availablecourses');
            return $content;
        }
    }

    /**
     * Return contents for the available course block on the frontpage.
     *
     * @param coursecat_helper $chelper course helper.
     * @param array $course course detials.
     *
     * @return array $data available course data.
     */
    public function available_coursebox(\coursecat_helper $chelper, $course) {
        global $CFG;
        $coursename = $chelper->get_course_formatted_name($course);
        $data['name'] = $coursename;
        $data['link'] = new \moodle_url('/course/view.php', ['id' => $course->id]);
        $noimgurl = $this->output->image_url('no-image', 'theme');
        foreach ($course->get_course_overviewfiles() as $file) {
            $isimage = $file->is_valid_image();
            $imgurl = moodle_url::make_file_url(
                "$CFG->wwwroot/pluginfile.php",
                '/'
                    . $file->get_contextid() . '/'
                    . $file->get_component() . '/'
                    . $file->get_filearea()
                    . $file->get_filepath()
                    . $file->get_filename(),
                !$isimage
            );
            if (!$isimage) {
                $imgurl = $noimgurl;
            }
        }
        if (empty($imgurl)) {
            $imgurl = $noimgurl;
        }
        $data['imgurl'] = $imgurl;
        return $data;
    }

    /**
     * Render the template.
     *
     * @param string $template name of the template.
     * @param array $data Data.
     *
     * @return string.
     */
    public function render_template($template, $data) {
        $data[$template] = 1;
        $data['ouput'] = $this->output;
        return $this->output->render_from_template('theme_academi/course_blocks', $data);
    }

    /**
     * Promoted course content for the theme front page.
     *
     * @return string
     */
    public function promoted_courses() {
        global $CFG, $DB;

        $pcoursestatus = theme_academi_get_setting('pcoursestatus');
        $promotedtitle = theme_academi_get_setting('promotedtitle', 'format_html');
        $promotedtitle = theme_academi_lang($promotedtitle);
        $promotedcoursedesc = theme_academi_lang(theme_academi_get_setting('promotedcoursedesc'));
        $featuredids = theme_academi_get_setting('promotedcourses');
        if (isloggedin() && !isguestuser()) {
            $featured = [];
            if ($pcoursestatus) {
                foreach (array_unique(array_map('intval', explode(',', (string) $featuredids))) as $id) {
                    $course = $DB->get_record('course', ['id' => $id, 'visible' => 1], 'id, category, fullname');
                    if ($course && $course->id !== SITEID && core_course_category::get($course->category, IGNORE_MISSING)) {
                        $featured[] = [
                            'url' => new moodle_url('/course/view.php', ['id' => $course->id]),
                            'name' => format_string($course->fullname, true, ['context' => context_course::instance($course->id)]),
                        ];
                    }
                }
            }
            return $featured ? $this->render_from_template('theme_academi/tlu_featured', ['courses' => $featured]) : '';
        }
        $promotedcontent = empty($promotedtitle) && empty($promotedcoursedesc) ? false : true;
        $blockisempty = empty($promotedtitle) && empty($promotedcoursedesc) && empty($featuredids) ? false : $pcoursestatus;
        $blocks = [];
        if (!empty($featuredids)) {
            /* Get Featured courses id from DB */
            $rcourseids = (!empty($featuredids)) ? explode(",", $featuredids) : [];
            $helperobj = new \theme_academi\helper();
            $hcourseids = $helperobj->hidden_courses_ids();

            if (!empty($hcourseids)) {
                foreach ($rcourseids as $key => $val) {
                    if (in_array($val, $hcourseids)) {
                        unset($rcourseids[$key]);
                    }
                }
            }

            foreach ($rcourseids as $key => $val) {
                $ccourse = $DB->get_record('course', ['id' => $val]);
                if (empty($ccourse)) {
                    unset($rcourseids[$key]);
                    continue;
                }
            }

            $fcourseids = $rcourseids;
            $totalfcourse = count($fcourseids);
            if (!empty($fcourseids)) {
                $i = 0;
                foreach ($fcourseids as $courseid) {
                    $info = [];
                    $course = get_course($courseid);
                    $noimgurl = $this->output->image_url('no-image', 'theme');
                    $courseurl = new moodle_url('/course/view.php', ['id' => $courseid]);

                    if ($course instanceof stdClass) {
                        $course = new \core_course_list_element($course);
                    }

                    $imgurl = '';
                    $summary = $helperobj->strip_html_tags($course->summary);
                    $summary = $helperobj->course_trim_char($summary, 75);
                    foreach ($course->get_course_overviewfiles() as $file) {
                        $isimage = $file->is_valid_image();
                        $imgurl = \moodle_url::make_file_url(
                            "$CFG->wwwroot/pluginfile.php",
                            '/' . $file->get_contextid() . '/' .
                            $file->get_component() . '/' .
                            $file->get_filearea() .
                            $file->get_filepath() .
                            $file->get_filename(),
                            !$isimage
                        );
                        if (!$isimage) {
                            $imgurl = $noimgurl;
                        }
                    }
                    if (empty($imgurl)) {
                        $imgurl = $noimgurl;
                    }
                    $info['courseurl'] = $courseurl;
                    $info['imgurl'] = $imgurl;
                    $info['coursename'] = $course->get_formatted_name();
                    $info['active'] = ($i == 1) ? true : false;
                    $blocks[] = $info;
                    $i++;
                }
            }
            $template['totalfcourse'] = $totalfcourse;
        }
        $template['coursestatus'] = !empty($featuredids) ? true : false;
        $template['courses'] = array_chunk($blocks, 5);
        $template['promatedcourse'] = $pcoursestatus;
        $template['blockisempty'] = $blockisempty;
        if (!$blockisempty) {
            $template['isblockempty'] = is_siteadmin() || $this->page->user_is_editing() ? true : false;
        }
        $template['promotedcontent'] = $promotedcontent;
        $template['promotedtitle'] = $promotedtitle;
        $template['promotedcoursedesc'] = $promotedcoursedesc;
        $this->include_frontslide_js('promotedcourse');
        return $this->output->render_from_template("theme_academi/course_blocks", $template);
    }

    /**
     * Outputs contents for frontpage as configured in $CFG->frontpage or $CFG->frontpageloggedin
     *
     * @return string
     */
    public function frontpage() {
        global $CFG, $SITE;

        $output = '';
        $signedin = isloggedin() && !isguestuser();
        $themeblocks = new \theme_academi\academi_blocks();
        $beforelayout = [FRONTPAGEPROMOTEDCOURSE, FRONTPAGESITEFEATURES, FRONTPAGEMARKETINGSPOT];
        $afterlayout = [FRONTPAGEJUMBOTRON];
        if ($signedin && isset($CFG->frontpageloggedin)) {
            $frontpagelayout = explode(",", $CFG->frontpageloggedin);
            $afterlayout = array_merge($beforelayout, $afterlayout);
            $beforelayout = [];
        } else {
            $frontpagelayout = explode(",", $CFG->frontpage);
        }
        $academifrontpagelayout = array_merge($beforelayout, $frontpagelayout, $afterlayout);
        if (!$signedin) {
            $academifrontpagelayout = array_diff($academifrontpagelayout, [
                FRONTPAGEENROLLEDCOURSELIST,
                FRONTPAGEALLCOURSELIST,
                FRONTPAGECATEGORYNAMES,
                FRONTPAGECATEGORYCOMBO,
                FRONTPAGECOURSESEARCH,
                FRONTPAGEPROMOTEDCOURSE,
            ]);
        } else if (course_scope::is_personal()) {
            $academifrontpagelayout = array_diff($academifrontpagelayout, [FRONTPAGEALLCOURSELIST, FRONTPAGEPROMOTEDCOURSE]);
        }
        $catalogshown = false;
        foreach ($academifrontpagelayout as $a) {
            switch ($a) {
                // Display the main part of the front page.
                case FRONTPAGENEWS:
                    if ($SITE->newsitems) {
                        // Print forums only when needed.
                        require_once($CFG->dirroot . '/mod/forum/lib.php');
                        if (
                            ($newsforum = forum_get_course_forum($SITE->id, 'news'))
                            && ($forumcontents = $this->frontpage_news($newsforum))
                        ) {
                            $newsforumcm = get_fast_modinfo($SITE)->instances['forum'][$newsforum->id];
                            $output .= $this->frontpage_part(
                                'skipsitenews',
                                'site-news-forum',
                                $newsforumcm->get_formatted_name(),
                                $forumcontents
                            );
                        }
                    }
                    break;

                case FRONTPAGEENROLLEDCOURSELIST:
                    $mycourseshtml = $this->frontpage_my_courses();
                    if (!empty($mycourseshtml)) {
                        $output .= $this->frontpage_part(
                            'skipmycourses',
                            'frontpage-course-list',
                            get_string('mycourses'),
                            $mycourseshtml
                        );
                    }
                    break;

                case FRONTPAGEALLCOURSELIST:
                    $availablecourseshtml = $this->frontpage_available_courses();
                    $output .= $this->frontpage_part(
                        'skipavailablecourses',
                        'frontpage-available-course-list',
                        get_string('availablecourses'),
                        $availablecourseshtml
                    );
                    break;

                case FRONTPAGECATEGORYNAMES:
                case FRONTPAGECATEGORYCOMBO:
                    if ($catalogshown) {
                        break;
                    }
                    $catalog = isloggedin() && !isguestuser() ? $this->render_academic_catalog(true) : null;
                    if ($catalog !== null) {
                        $output .= $this->frontpage_part(
                            'skipacademycatalog',
                            'frontpage-academic-catalog',
                            get_string('catalogtitle', 'theme_academi'),
                            $catalog,
                        );
                        $catalogshown = true;
                    } else if ((string) $a === FRONTPAGECATEGORYNAMES) {
                        $output .= $this->frontpage_part(
                            'skipcategories',
                            'frontpage-category-names',
                            get_string('categories'),
                            $this->frontpage_categories_list(),
                        );
                    } else {
                        $output .= $this->frontpage_part(
                            'skipcourses',
                            'frontpage-category-combo',
                            get_string('courses'),
                            $this->frontpage_combo_list(),
                        );
                    }
                    break;

                case FRONTPAGECOURSESEARCH:
                    $output .= $this->box($this->course_search_form(''), 'd-flex justify-content-center');
                    break;
                case FRONTPAGEPROMOTEDCOURSE:
                    $output .= $this->promoted_courses();
                    break;
                case FRONTPAGESITEFEATURES:
                    $output .= $themeblocks->sitefeatures();
                    break;
                case FRONTPAGEMARKETINGSPOT:
                    $output .= $themeblocks->marketingspot();
                    break;
                case FRONTPAGEJUMBOTRON:
                    $output .= $themeblocks->jumbotron();
                    break;
            }
        }
        return $output;
    }

    /**
     * Returns HTML to display a course category as a part of a tree
     *
     * This is an internal function, to display a particular category and all its contents.
     *
     * @param coursecat_helper $chelper various display options
     * @param core_course_category $coursecat
     * @param int $depth depth of this category in the current tree
     * @return string
     */
    protected function coursecat_category(\coursecat_helper $chelper, $coursecat, $depth) {
        // Open category tag.
        $classes = ['category'];
        if (empty($coursecat->visible)) {
            $classes[] = 'dimmed_category';
        }
        if (
            $chelper->get_subcat_depth() > 0
            && $depth >= $chelper->get_subcat_depth()
        ) {
            // Do not load content.
            $categorycontent = '';
            $classes[] = 'notloaded';
            if (
                $coursecat->get_children_count()
                || (
                    $chelper->get_show_courses() >= self::COURSECAT_SHOW_COURSES_COLLAPSED
                    && $coursecat->get_courses_count()
                )
            ) {
                $classes[] = 'with_children';
                $classes[] = 'collapsed';
            }
        } else {
            // Load category content.
            $categorycontent = $this->coursecat_category_content($chelper, $coursecat, $depth);
            $classes[] = 'loaded';
            if (!empty($categorycontent)) {
                $classes[] = 'with_children';
                // Category content loaded with children.
                $this->categoryexpandedonload = true;
            }
        }
        $combolistboxtype = (theme_academi_get_setting('comboListboxType') == 1) ? true : false;
        if ($combolistboxtype) {
            $classes[] = 'collapsed';
        }

        // Make sure JS file to expand category content is included.
        $this->coursecat_include_js();

        $content = html_writer::start_tag('div', [
            'class' => join(' ', $classes),
            'data-categoryid' => $coursecat->id,
            'data-depth' => $depth,
            'data-showcourses' => $chelper->get_show_courses(),
            'data-type' => self::COURSECAT_TYPE_CATEGORY,
        ]);

        // Category name.
        $categoryname = $coursecat->get_formatted_name();
        $categoryname = html_writer::link(
            new moodle_url(
                '/course/index.php',
                ['categoryid' => $coursecat->id]
            ),
            $categoryname
        );
        if (
            $chelper->get_show_courses() == self::COURSECAT_SHOW_COURSES_COUNT
            && ($coursescount = $coursecat->get_courses_count())
        ) {
            $categoryname .= html_writer::tag(
                'span',
                ' (' . $coursescount . ')',
                [
                    'title' => get_string('numberofcourses'),
                    'class' => 'numberofcourse',
                ]
            );
        }
        $content .= html_writer::start_tag('div', ['class' => 'info']);

        $content .= html_writer::tag(($depth > 1) ? 'h4' : 'h3', $categoryname, ['class' => 'categoryname aabtn']);
        $content .= html_writer::end_tag('div'); // Info.

        // Add category content to the output.
        $content .= html_writer::tag('div', $categorycontent, ['class' => 'content']);

        $content .= html_writer::end_tag('div'); // Category.

        // Return the course category tree HTML.
        return $content;
    }

    /**
     * Returns HTML to display a tree of subcategories and courses in the given category
     *
     * @param coursecat_helper $chelper various display options
     * @param core_course_category $coursecat top category (this category's name and description will NOT be added to the tree)
     * @return string
     */
    protected function coursecat_tree(\coursecat_helper $chelper, $coursecat) {
        // Reset the category expanded flag for this course category tree first.
        $this->categoryexpandedonload = false;
        $categorycontent = $this->coursecat_category_content($chelper, $coursecat, 0);
        if (empty($categorycontent)) {
            return '';
        }

        // Start content generation.
        $content = '';
        $attributes = $chelper->get_and_erase_attributes('course_category_tree clearfix');
        $content .= html_writer::start_tag('div', $attributes);

        if ($coursecat->get_children_count()) {
            $classes = [
                'collapseexpand',
                'aabtn',
            ];

            // Check if the category content contains subcategories with children's content loaded.
            $combolistboxtype = (theme_academi_get_setting('comboListboxType') == 1) ? true : false;
            if ($this->categoryexpandedonload && !$combolistboxtype) {
                $classes[] = 'collapse-all';
                $linkname = get_string('collapseall');
            } else {
                $linkname = get_string('expandall');
            }

            // Only show the collapse/expand if there are children to expand.
            $content .= html_writer::start_tag('div', ['class' => 'collapsible-actions']);
            $content .= html_writer::link('#', $linkname, ['class' => implode(' ', $classes)]);
            $content .= html_writer::end_tag('div');
            $this->page->requires->strings_for_js(['collapseall', 'expandall'], 'moodle');
        }

        $content .= html_writer::tag('div', $categorycontent, ['class' => 'content']);

        $content .= html_writer::end_tag('div');

        return $content;
    }
}
