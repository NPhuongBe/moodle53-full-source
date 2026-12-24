<?php
// This file is part of Moodle - https://moodle.org/

define('AJAX_SCRIPT', true);
require(__DIR__ . '/../../config.php');

use local_deptdashboard\local\dashboard;
use local_deptdashboard\local\home_charts;

require_login(null, false);
if (isguestuser() || !dashboard::can_access_dashboard()) {
    throw new moodle_exception('nopermissions', 'error', '', get_string('dashboard', 'local_deptdashboard'));
}
$PAGE->set_context(context_system::instance());
[$dateparams, $datebounds] = dashboard::date_filter();
$scope = dashboard::homepage_scope($datebounds);
\core\session\manager::write_close();

$context = [];
if ($scope) {
    $timezone = core_date::get_user_timezone_object();
    $key = implode('_', [(int)$USER->id, dashboard::scope_fingerprint(...array_values($scope)), ...array_values($scope), ...$datebounds, hash('sha256', $timezone->getName())]);
    $cache = \core_cache\cache::make('local_deptdashboard', 'homemetrics');
    $snapshot = $cache->get($key);
    if ($snapshot === false || !isset($snapshot['daily'])) {
        $report = dashboard::report($scope['categoryid'], $scope['yearid'], $scope['semesterid'],
            datebounds: $datebounds, dailytimezone: $timezone, summaryonly: true);
        $snapshot = ['totals' => $report['totals'], 'department' => $scope['categoryid'] ? $report['category']->name : '',
            'year' => $report['year']->name, 'semester' => ($report['semester']?->name ?? get_string('allyear', 'local_deptdashboard')), 'datebounds' => $report['datebounds'],
            'daily' => $report['daily']];
        $cache->set($key, $snapshot);
    }
    $datevalue = static fn(int $timestamp): string => $timestamp ?
        (new DateTimeImmutable('@' . $timestamp))->setTimezone($timezone)->format('Y-m-d') : '';
    $reportparams = $scope + $dateparams;
    $context = home_charts::content($snapshot, $reportparams, $timezone) + [
        'department' => $snapshot['department'] ?: get_string('allinstitution', 'local_deptdashboard'),
        'year' => $snapshot['year'],
        'semester' => $snapshot['semester'],
        'reporturl' => (new moodle_url('/local/deptdashboard/index.php', $reportparams))->out(false),
        'datefrom' => $dateparams['datefrom'] ?? $datevalue($snapshot['datebounds'][0]),
        'dateto' => $dateparams['dateto'] ?? $datevalue($snapshot['datebounds'][1]),
    ];
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
echo json_encode($context ?: (object) [], JSON_THROW_ON_ERROR);
