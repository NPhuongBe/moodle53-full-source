<?php
defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => '\\core\\event\\role_assigned',
        'callback' => '\\block_deptdashboard\\observer::role_assigned',
        'internal' => false,
    ],
];
