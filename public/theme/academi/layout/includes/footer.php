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
 * Footer layout
 * @package    theme_academi
 * @copyright  2015 onwards LMSACE Dev Team (http://www.lmsace.com)
 * @author    LMSACE Dev Team
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();
require_once($CFG->dirroot . "/theme/academi/classes/helper.php");

/**
 * Provide shared footer data from the LMS configuration.
 *
 * @return array Footer template context.
 */
function footer() {
    global $PAGE;
    $PAGE->requires->css(new moodle_url('/theme/academi/tlu-footer.css', ['rev' => theme_get_revision()]));
    $phone = (string) theme_academi_get_setting('phoneno');
    return [
        'tlufooteryear' => date('Y'),
        'emailid' => theme_academi_get_setting('emailid'),
        'phoneno' => $phone,
        'phonelink' => preg_match('/^\+?[\d .()-]+$/', $phone) ? preg_replace('/[^+\d]/', '', $phone) : '',
        'backtotopbtn' => theme_academi_get_setting('backToTop_status'),
    ];
}
