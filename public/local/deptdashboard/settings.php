<?php
defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_deptdashboard_managegroups',
        'Quản lý nhóm Khoa – Bộ môn',
        new moodle_url('/local/deptdashboard/managegroups.php')
    ));
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_deptdashboard_manageheads',
        'Quản lý quyền Head of Department',
        new moodle_url('/local/deptdashboard/manageheads.php')
    ));
}
