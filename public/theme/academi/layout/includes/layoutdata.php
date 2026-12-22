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
 * Columns 2 Layout
 * @package    theme_academi
 * @copyright  2015 onwards LMSACE Dev Team (http://www.lmsace.com)
 * @author    LMSACE Dev Team
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/behat/lib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once(dirname(__FILE__) . '/themedata.php');

$istluworkspace = isloggedin() && !isguestuser() && $PAGE->pagelayout !== 'login';
if ($istluworkspace) {
    $PAGE->requires->css(new moodle_url('/theme/academi/tlu-workspace.css', ['rev' => theme_get_revision()]));
    $templatecontext['themestyleheader'] = false;
    $sitelogo = $OUTPUT->get_logo_url(240, 100);
    if ($sitelogo) {
        $templatecontext['logourl'] = $sitelogo->out(false);
    }
    $templatecontext['showlogo'] = true;
    $templatecontext['showsitename'] = false;
    $templatecontext['tluquicklinks'] = in_array($PAGE->pagelayout, ['frontpage', 'mydashboard'], true);
    if (current_language() === 'vi' && $PAGE->course->format === 'topics' && !$PAGE->user_is_editing()) {
        $PAGE->requires->js(new moodle_url('/theme/academi/tlu-vi-topics.js', ['rev' => theme_get_revision()]));
    }
}

// Add block button in editing mode.
$addblockbutton = $OUTPUT->addblockbutton();

if (isloggedin()) {
    $courseindexopen = (get_user_preferences('drawer-open-index', true) == true);
    $blockdraweropen = (get_user_preferences('drawer-open-block') == true);
} else {
    $courseindexopen = false;
    $blockdraweropen = false;
}

if (defined('BEHAT_SITE_RUNNING') && get_user_preferences('behat_keep_drawer_closed') != 1) {
    $blockdraweropen = true;
}

$extraclasses = ['uses-drawers'];
if ($istluworkspace) {
    $extraclasses[] = 'tlu-workspace';
}
if ($courseindexopen) {
    $extraclasses[] = 'drawer-open-index';
}

$blockshtml = $OUTPUT->blocks('side-pre');
$hasblocks = (strpos($blockshtml, 'data-block=') !== false || !empty($addblockbutton));
if (!$hasblocks) {
    $blockdraweropen = false;
}
$courseindex = core_course_drawer();
if (!$courseindex) {
    $courseindexopen = false;
}

$themestyleheader = $templatecontext['themestyleheader'];
$extraclasses[] = ($themestyleheader) ? 'theme-based-header' : 'moodle-based-header';

$forceblockdraweropen = $OUTPUT->firstview_fakeblocks();

$secondarynavigation = false;
$overflow = '';
if ($PAGE->has_secondary_navigation()) {
    $tablistnav = $PAGE->has_tablist_secondary_navigation();
    $moremenu = new \core\navigation\output\more_menu($PAGE->secondarynav, 'nav-tabs', true, $tablistnav);
    $secondarynavigation = $moremenu->export_for_template($OUTPUT);
    $overflowdata = $PAGE->secondarynav->get_overflow_menu_data();
    if (!is_null($overflowdata)) {
        $overflow = $overflowdata->export_for_template($OUTPUT);
    }
}

if ($istluworkspace) {
    if (\local_deptdashboard\local\activity_log::is_admin() || \local_deptdashboard\local\activity_log::teaching_courses()) {
        $logurl = new moodle_url('/local/deptdashboard/logs.php');
        $loglink = $PAGE->primarynav->add(get_string('activitylog', 'local_deptdashboard'), $logurl,
            navigation_node::TYPE_CUSTOM, null, 'tlu-activity-log');
        if ($PAGE->url->compare($logurl, URL_MATCH_BASE)) {
            $loglink->make_active();
        }
    }
    $catalogurl = new moodle_url('/course/index.php');
    $cataloglink = $PAGE->primarynav->add(
        get_string('catalogtitle', 'theme_academi'),
        $catalogurl,
        navigation_node::TYPE_CUSTOM,
        null,
        'tlu-catalog',
    );
    if ($PAGE->url->compare($catalogurl, URL_MATCH_BASE)) {
        $homeitem = $PAGE->primarynav->get('home');
        if ($homeitem) {
            $homeitem->isactive = false;
        }
        $cataloglink->make_active();
    }
}
$primary = new core\navigation\output\primary($PAGE);
$renderer = $PAGE->get_renderer('core');
$primarymenu = $primary->export_for_template($renderer);
$buildregionmainsettings = !$PAGE->include_region_main_settings_in_header_actions() && !$PAGE->has_secondary_navigation();
// If the settings menu will be included in the header then don't add it here.
$regionmainsettingsmenu = $buildregionmainsettings ? $OUTPUT->region_main_settings_menu() : false;

$header = $PAGE->activityheader;
$headercontent = $header->export_for_template($renderer);

$coursefullname = ($PAGE->course?->fullname) ? format_string(
    $PAGE->course->fullname,
    true,
    ['context' => context_course::instance($PAGE->course->id), 'escape' => false],
) : '';
$courseurl = $PAGE->course ? new \core\url('/course/view.php', ['id' => $PAGE->course->id]) : null;

$templatecontext += [
    'sitename' => format_string($SITE->fullname, true, ['context' => context_course::instance(SITEID), "escape" => false]),
    'coursefullname' => $coursefullname,
    'courseurl' => $courseurl ? $courseurl->out(false) : null,
    'output' => $OUTPUT,
    'sidepreblocks' => $blockshtml,
    'hasblocks' => $hasblocks,
    'courseindexopen' => $courseindexopen,
    'blockdraweropen' => $blockdraweropen,
    'courseindex' => $courseindex,
    'primarymoremenu' => $primarymenu['moremenu'],
    'secondarymoremenu' => $secondarynavigation ?: false,
    'mobileprimarynav' => $primarymenu['mobileprimarynav'],
    'usermenu' => $primarymenu['user'],
    'langmenu' => $primarymenu['lang'],
    'forceblockdraweropen' => $forceblockdraweropen,
    'regionmainsettingsmenu' => $regionmainsettingsmenu,
    'hasregionmainsettingsmenu' => !empty($regionmainsettingsmenu),
    'overflow' => $overflow,
    'headercontent' => $headercontent,
    'addblockbutton' => $addblockbutton,
];
