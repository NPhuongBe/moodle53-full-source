<?php
defined('MOODLE_INTERNAL') || die();

$capabilities = [
    'local/deptdashboard:view' => [
        'captype' => 'read',
        'contextlevel' => CONTEXT_COURSECAT,
        'archetypes' => [],
    ],
    'local/deptdashboard:viewall' => [
        'captype' => 'read',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => [],
    ],
    'local/deptdashboard:manage' => [
        'captype' => 'write',
        'contextlevel' => CONTEXT_COURSECAT,
        'archetypes' => [],
    ],
];
