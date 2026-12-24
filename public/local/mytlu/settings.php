<?php
defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $ADMIN->add('localplugins', new admin_externalpage('local_mytlu_templates', 'Công thức mẫu điểm quá trình',
        new moodle_url('/local/mytlu/templates.php'), 'moodle/site:config'));
    $ADMIN->add('localplugins', new admin_externalpage('local_mytlu_template_apply', 'Áp dụng công thức mẫu cho nhiều lớp',
        new moodle_url('/local/mytlu/template_apply.php'), 'moodle/site:config'));
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_mytlu_formula', 'Công thức và xem trước điểm quá trình',
        new moodle_url('/local/mytlu/formula.php'), 'moodle/site:config'
    ));
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_mytlu',
        get_string('pluginname', 'local_mytlu'),
        new moodle_url('/local/mytlu/index.php'),
        'moodle/site:config'
    ));
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_mytlu_bulk',
        get_string('bulkname', 'local_mytlu'),
        new moodle_url('/local/mytlu/bulk.php'),
        'moodle/site:config'
    ));
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_mytlu_schedule', get_string('schedulename', 'local_mytlu'),
        new moodle_url('/local/mytlu/schedule.php'), 'moodle/site:config'
    ));
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_mytlu_logs', get_string('logsname', 'local_mytlu'),
        new moodle_url('/local/mytlu/logs.php'), 'moodle/site:config'
    ));
}
