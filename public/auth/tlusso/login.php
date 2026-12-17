<?php
// SPDX-License-Identifier: GPL-3.0-or-later
require_once(__DIR__ . '/../../config.php');
if (!is_enabled_auth('tlusso')) {
    throw new moodle_exception('disabled', 'auth_tlusso');
}
if (isloggedin() && !isguestuser()) {
    redirect(new moodle_url('/my/'));
}
redirect(\auth_tlusso\login::begin());
