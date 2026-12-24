<?php
defined('MOODLE_INTERNAL') || die();
$tasks = [[
    'classname' => '\local_mytlu\task\sync_enrolments',
    'blocking' => 0,
    'minute' => '0',
    'hour' => '*',
    'day' => '*',
    'month' => '*',
    'dayofweek' => '*',
    'disabled' => 1,
]];
