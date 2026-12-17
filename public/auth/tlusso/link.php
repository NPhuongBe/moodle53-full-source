<?php
// SPDX-License-Identifier: GPL-3.0-or-later
require_once(__DIR__ . '/../../config.php');
require_login();
if (isguestuser() || !is_enabled_auth('tlusso')) {
    throw new moodle_exception('disabled', 'auth_tlusso');
}
$PAGE->set_context(context_user::instance($USER->id));
$PAGE->set_url('/auth/tlusso/link.php');
$PAGE->set_title(get_string('linkaccount', 'auth_tlusso'));
$PAGE->set_heading(get_string('linkaccount', 'auth_tlusso'));
if (optional_param('connect', false, PARAM_BOOL)) {
    require_sesskey();
    redirect(\auth_tlusso\login::begin((int)$USER->id));
}
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('linkaccount', 'auth_tlusso'));
if ($DB->record_exists('auth_tlusso_link', ['userid' => $USER->id])) {
    echo $OUTPUT->notification(get_string('linked', 'auth_tlusso'), 'success');
} else {
    echo html_writer::tag('p', get_string('linkhelp', 'auth_tlusso'));
    echo $OUTPUT->single_button(new moodle_url('/auth/tlusso/link.php', ['connect' => 1]),
        get_string('loginbutton', 'auth_tlusso'), 'post');
}
echo $OUTPUT->footer();
