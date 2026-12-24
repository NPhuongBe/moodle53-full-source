<?php
// This file is part of Moodle - https://moodle.org/

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $ADMIN->add('reports', new admin_externalpage('local_deptdashboard_tt83',
        'Rà soát và hồ sơ minh chứng TT83', new moodle_url('/local/deptdashboard/tt83.php'), 'moodle/site:config'));
    $ADMIN->add('reports', new admin_externalpage('local_deptdashboard_calendar',
        'Lịch học kỳ đào tạo', new moodle_url('/local/deptdashboard/calendar.php'), 'moodle/site:config'));
    $ADMIN->add('localplugins', new admin_externalpage('local_deptdashboard_managegroups',
        get_string('managegroups', 'local_deptdashboard'), new moodle_url('/local/deptdashboard/managegroups.php')));
    $ADMIN->add('localplugins', new admin_externalpage('local_deptdashboard_manageheads',
        get_string('manageheads', 'local_deptdashboard'), new moodle_url('/local/deptdashboard/manageheads.php')));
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
