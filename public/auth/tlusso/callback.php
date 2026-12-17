<?php
// SPDX-License-Identifier: GPL-3.0-or-later
require_once(__DIR__ . '/../../config.php');
if (!is_enabled_auth('tlusso')) {
    throw new moodle_exception('disabled', 'auth_tlusso');
}
$state = required_param('state', PARAM_RAW);
$pending = \auth_tlusso\login::consume_state($state);
if (optional_param('error', '', PARAM_RAW) !== '') {
    throw new moodle_exception('providererror', 'auth_tlusso');
}
$code = required_param('code', PARAM_RAW);
$profile = \auth_tlusso\login::exchange($code, $pending);
if ($pending['userid'] && (!isloggedin() || isguestuser() || (int)$USER->id !== $pending['userid'])) {
    throw new moodle_exception('invalidstate', 'auth_tlusso');
}
$user = \auth_tlusso\accounts::resolve($profile, $pending['userid']);
if ($pending['userid']) {
    redirect(new moodle_url('/auth/tlusso/link.php'));
}
if (isloggedin() && !isguestuser()) {
    throw new moodle_exception('invalidstate', 'auth_tlusso');
}
complete_user_login($user);
redirect(new moodle_url($pending['returnurl']));
