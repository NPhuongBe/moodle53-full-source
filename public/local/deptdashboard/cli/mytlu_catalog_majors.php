<?php
// This file is part of Moodle - https://moodle.org/

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_deptdashboard\local\catalog_majors;
use local_deptdashboard\local\mytlu_client;

[$options, $unknown] = cli_get_params(['yearid' => 0, 'help' => false], ['h' => 'help']);
if ($options['help']) {
    cli_writeln('Import verified myTLU majors for Moodle course names with administrative class codes.
Usage: php public/local/deptdashboard/cli/mytlu_catalog_majors.php --yearid=126');
    exit(0);
}
$yearid = filter_var($options['yearid'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($unknown || !$yearid) {
    cli_error('Specify a Moodle academic-year category with --yearid.');
}

$year = $DB->get_record('course_categories', ['id' => $yearid], 'id, path, name', MUST_EXIST);
$conditions = $DB->sql_like('cat.path', ':childpath');
$courses = $DB->get_records_sql("SELECT c.id, c.fullname FROM {course} c
                                JOIN {course_categories} cat ON cat.id = c.category
                               WHERE cat.id = :yearid OR $conditions", ['yearid' => $yearid, 'childpath' => $year->path . '/%']);
$classcodes = [];
foreach ($courses as $course) {
    foreach (catalog_majors::class_codes($course->fullname) as $code) {
        $classcodes[$code] = [];
    }
}
if (!$classcodes) {
    cli_error('No administrative class codes found in this category.');
}

$client = mytlu_client::from_server();
cli_writeln('Checking ' . count($classcodes) . ' administrative class codes.');
try {
    foreach (array_chunk(array_keys($classcodes), 20) as $batch) {
        $seen = 0;
        $page = 1;
        do {
            $response = $client->students_in_home_classes($batch, $page++);
            $records = $response['items'];
            if (!$records && $seen < $response['totalItems']) {
                throw new RuntimeException('myTLU returned an incomplete page. Run the import again.');
            }
            foreach ($records as $record) {
                $class = $record['enrollmentClass'] ?? [];
                $code = core_text::strtoupper(trim($class['classCode'] ?? ''));
                $major = trim($class['specialityName'] ?? '');
                if ($major !== '' && isset($classcodes[$code])) {
                    $classcodes[$code][$major] = $major;
                }
            }
            $seen += count($records);
        } while ($seen < $response['totalItems']);
    }
} catch (RuntimeException $error) {
    cli_error($error->getMessage());
}

$factory = \core\lock\lock_config::get_lock_factory('local_deptdashboard');
$lock = $factory->get_lock('mytlu_catalog_majors', 10);
if (!$lock) {
    cli_error('Could not lock the catalogue major index.');
}
try {
    $index = array_replace(catalog_majors::index(), array_map('array_values', $classcodes));
    set_config('mytlu_catalog_majors', json_encode($index, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'local_deptdashboard');
} finally {
    $lock->release();
}
cli_writeln('Verified majors for ' . count(array_filter($classcodes)) . ' of ' . count($classcodes) . ' class codes.');
