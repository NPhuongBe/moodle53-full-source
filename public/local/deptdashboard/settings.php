<?php
// This file is part of Moodle - https://moodle.org/

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $ADMIN->add('reports', new admin_externalpage(
        'local_deptdashboard_learningrecords',
        get_string('learningrecords', 'local_deptdashboard'),
        new moodle_url('/local/deptdashboard/records.php'),
        'moodle/site:config',
    ));
    $ADMIN->add('reports', new admin_externalpage(
        'local_deptdashboard_activitylog',
        get_string('activitylog', 'local_deptdashboard'),
        new moodle_url('/local/deptdashboard/logs.php'),
        'moodle/site:config',
    ));
    $ADMIN->add('reports', new admin_externalpage(
        'local_deptdashboard_mytlu',
        get_string('mytluconnection', 'local_deptdashboard'),
        new moodle_url('/local/deptdashboard/mytlu.php'),
        'moodle/site:config',
    ));
}
