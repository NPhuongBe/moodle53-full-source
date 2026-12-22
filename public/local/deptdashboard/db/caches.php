<?php
// This file is part of Moodle - https://moodle.org/

defined('MOODLE_INTERNAL') || die();

$definitions = [
    'homemetrics' => [
        'mode' => \core_cache\store::MODE_APPLICATION,
        'simplekeys' => true,
        'ttl' => 300,
    ],
];
