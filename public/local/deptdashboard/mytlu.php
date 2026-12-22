<?php
// This file is part of Moodle - https://moodle.org/

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_deptdashboard\local\mytlu_client;

admin_externalpage_setup('local_deptdashboard_mytlu');
$PAGE->set_cacheable(false);

$name = core_text::substr(trim(optional_param('classname', '', PARAM_TEXT)), 0, 100);
$classkey = optional_param('classkey', '', PARAM_ALPHANUMEXT);
$data = [
    'url' => $PAGE->url->out(false),
    'sesskey' => sesskey(),
    'classname' => $name,
];

if (data_submitted()) {
    require_sesskey();
    try {
        $client = mytlu_client::from_server();
        $semesters = $client->current_semesters()['items'];
        $semester = $semesters[0]['semesterCode'] ?? '';
        if (count($semesters) !== 1 || !is_string($semester) || $semester === '') {
            throw new RuntimeException('Could not identify one current myTLU semester.');
        }
        $page = $client->preview_classes($semester, $name);
        $classes = [];
        foreach ($page['items'] as $item) {
            if (!empty($item['dtsUuidKey'])) {
                $classes[$item['dtsUuidKey']] = $item;
            }
        }
        $selected = $classes[$classkey] ?? reset($classes);
        if (!isset($classes[$classkey])) {
            foreach ($classes as $item) {
                if (!empty($item['studentIds'])) {
                    $selected = $item;
                    break;
                }
            }
        }
        $data['connectionok'] = true;
        $data['summary'] = get_string('mytlusummary', 'local_deptdashboard', [
            'semester' => $semester,
            'total' => $page['totalItems'],
        ]);
        $data['limitedclasses'] = $page['totalItems'] > count($page['items']);
        if ($selected) {
            $label = static fn(array $item): string => (string) ($item['displayName'] ?? $item['courseClassName'] ??
                $item['courseClassCode'] ?? $item['dtsUuidKey']);
            $data['classes'] = array_values(array_map(static fn(array $item): array => [
                'key' => $item['dtsUuidKey'],
                'label' => $label($item),
                'selected' => $item['dtsUuidKey'] === $selected['dtsUuidKey'],
            ], $classes));
            $data['selectedclass'] = $label($selected);
            $codes = array_unique(array_filter(array_map('strval', $selected['studentIds'] ?? []),
                static fn(string $code): bool => preg_match('/\A[A-Za-z0-9_.-]+\z/', $code) === 1));
            $preview = array_slice($codes, 0, 50);
            $data['noroster'] = !$preview;
            if ($preview) {
                $profiles = [];
                foreach ($client->student_profiles($preview) as $record) {
                    if (isset($record['studentCode'])) {
                        $profiles[$record['studentCode']] = $record;
                    }
                }
                $found = 0;
                foreach ($preview as $code) {
                    $profile = $profiles[$code]['profile'] ?? [];
                    $enrollmentclass = $profiles[$code]['enrollmentClass'] ?? [];
                    $found += !empty($profile);
                    $data['students'][] = [
                        'code' => $code,
                        'name' => $profile['fullName'] ?? '',
                        'enrollmentclass' => trim($enrollmentclass['className'] ?? '') ?: ($enrollmentclass['classCode'] ?? ''),
                        'speciality' => trim($enrollmentclass['specialityName'] ?? '') ?: ($enrollmentclass['specialityCode'] ?? ''),
                        'hasemail' => !empty($profile['email']) || !empty($profile['extra']['officialEmail']),
                    ];
                }
                $data['profilecount'] = get_string('mytluprofilecount', 'local_deptdashboard', [
                    'found' => $found,
                    'requested' => count($preview),
                    'total' => count($codes),
                ]);
            }
        } else {
            $data['noclasses'] = true;
        }
    } catch (RuntimeException $error) {
        $status = preg_match('/\bHTTP ([45]\d\d)\b/', $error->getMessage(), $matches) ? (int) $matches[1] : 0;
        $key = match ($status) {
            401 => 'mytluauthfailed',
            403 => 'mytluforbidden',
            default => 'mytlufailed',
        };
        $data['error'] = get_string($key, 'local_deptdashboard');
    }
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_deptdashboard/mytlu', $data);
echo $OUTPUT->footer();
