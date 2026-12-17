<?php
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();
if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_heading('auth_tlusso/setup', '',
        get_string('setup', 'auth_tlusso', (new moodle_url('/auth/tlusso/callback.php'))->out(false))));
    foreach (['tenantid', 'clientid'] as $key) {
        $settings->add(new admin_setting_configtext('auth_tlusso/' . $key,
            get_string($key, 'auth_tlusso'), get_string($key . '_desc', 'auth_tlusso'), '', PARAM_RAW_TRIMMED));
    }
    $settings->add(new admin_setting_configpasswordunmask('auth_tlusso/clientsecret',
        get_string('clientsecret', 'auth_tlusso'), '', ''));
    $settings->add(new admin_setting_configselect('auth_tlusso/matching',
        get_string('matching', 'auth_tlusso'), get_string('matching_desc', 'auth_tlusso'), 'none', [
            'none' => get_string('matchnone', 'auth_tlusso'),
            'email' => get_string('matchemail', 'auth_tlusso'),
            'studentid' => get_string('matchstudentid', 'auth_tlusso'),
        ]));
    $settings->add(new admin_setting_configcheckbox('auth_tlusso/autocreate',
        get_string('autocreate', 'auth_tlusso'), get_string('autocreate_desc', 'auth_tlusso'), 0));
}
