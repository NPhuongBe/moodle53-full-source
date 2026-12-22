<?php
// This file is part of Moodle - https://moodle.org/

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_deptdashboard\local\mytlu_client;

[$options, $unknown] = cli_get_params(
    ['help' => false, 'semester' => '', 'secret-file' => '', 'token-file' => '', 'refresh-calendar' => false],
    ['h' => 'help'],
);

if ($unknown) {
    cli_error('Unknown option. Run with --help.');
}
if ($options['help']) {
    cli_writeln('Check the myTLU connection and read one page of classes without changing Moodle enrolments.

Options:
  --secret-file=PATH   Read the lms-integration client secret from a private file.
  --token-file=PATH    Read a temporary access token from a private file.
  --semester=CODE     Check this semester. Defaults to the current semester from myTLU.
  --refresh-calendar  Save dated semesters for the Moodle course catalog.
  -h, --help          Show this help.

Alternatively set MYTLU_CLIENT_SECRET or MYTLU_ACCESS_TOKEN in the server environment.');
    exit(0);
}

try {
    if ($options['secret-file'] !== '' && $options['token-file'] !== '') {
        throw new RuntimeException('Select either --secret-file or --token-file.');
    }
    $secret = trim((string) getenv('MYTLU_CLIENT_SECRET'));
    $token = trim((string) getenv('MYTLU_ACCESS_TOKEN'));
    foreach (['secret-file', 'token-file'] as $option) {
        $path = $options[$option];
        if ($path === '') {
            continue;
        }
        $contents = is_file($path) && is_readable($path) ? file_get_contents($path, false, null, 0, 16385) : false;
        if ($contents === false || strlen($contents) > 16384) {
            throw new RuntimeException('Cannot read the myTLU credential file.');
        }
        $value = trim(str_starts_with($contents, "\xEF\xBB\xBF") ? substr($contents, 3) : $contents);
        if ($value === '' || strpbrk($value, "\r\n") !== false) {
            throw new RuntimeException('The myTLU credential file must contain one nonempty line.');
        }
        $secret = $option === 'secret-file' ? $value : '';
        $token = $option === 'token-file' ? $value : '';
    }

    $client = new mytlu_client($secret, $token);
    $semester = trim((string) $options['semester']);
    if ($semester === '') {
        $items = $client->current_semesters()['items'];
        $semester = $items[0]['semesterCode'] ?? '';
        if (count($items) !== 1 || !is_string($semester) || trim($semester) === '') {
            throw new RuntimeException('Could not identify one current myTLU semester. Use --semester=CODE.');
        }
    }
    $classes = $client->course_classes($semester, 1, 10, false);
    cli_writeln('myTLU connection OK. CourseClass total for the selected semester: ' . $classes['totalItems']);
    if ($options['refresh-calendar']) {
        cli_writeln('Stored ' . $client->refresh_semester_calendar() . ' dated semesters.');
    }
} catch (RuntimeException $exception) {
    cli_error($exception->getMessage());
}
