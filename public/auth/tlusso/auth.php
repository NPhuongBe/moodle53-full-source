<?php
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();
require_once($CFG->libdir . '/authlib.php');

/** Microsoft sign-in for TLU accounts. */
class auth_plugin_tlusso extends auth_plugin_base {
    public function __construct() {
        $this->authtype = 'tlusso';
        $this->config = get_config('auth_tlusso');
    }

    public function user_login($username, $password) {
        return false;
    }

    public function is_internal() {
        return false;
    }

    public function prevent_local_passwords() {
        return true;
    }

    public function loginpage_idp_list($wantsurl) {
        if (!\auth_tlusso\login::configured()) {
            return [];
        }
        return [['name' => get_string('providername', 'auth_tlusso'),
            'url' => new moodle_url('/auth/tlusso/login.php')]];
    }
}
