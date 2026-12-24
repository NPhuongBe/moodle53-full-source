<?php
namespace local_mytlu;
defined('MOODLE_INTERNAL') || die();

/** Background enrolment of existing accounts into existing courses. */
class periodic_sync {
    public static function settings(): array {
        return [
            'semester' => get_config('local_mytlu', 'syncsemester') ?: '1_2026_2027',
            'categoryid' => (int)get_config('local_mytlu', 'synccategory'),
            'scope' => get_config('local_mytlu', 'syncscope') === 'matched' ? 'matched' : 'linked',
            'retention' => (int)(get_config('local_mytlu', 'logretention') ?: 30),
        ];
    }

    public static function queue(bool $apply): int {
        global $DB;
        if (!credentials::available()) {
            throw new \moodle_exception('schedulednotoken', 'local_mytlu');
        }
        $settings = self::settings();
        $existing = $DB->get_records('local_mytlu_run', ['status' => 'queued', 'mode' => $apply ? 'apply' : 'preview',
            'semester' => $settings['semester'], 'categoryid' => $settings['categoryid'], 'scope' => $settings['scope']],
            'id ASC', '*', 0, 1);
        if ($existing) {
            return (int)reset($existing)->id;
        }
        return run_log::start('manual', $apply, $settings, 'queued');
    }

    /** An injected client is used only by local integration checks. */
    public function run(bool $apply, string $origin = 'scheduled', int $runid = 0, ?api_client $client = null): \stdClass {
        global $DB, $CFG;
        $lock = \core\lock\lock_config::get_lock_factory('local_mytlu')->get_lock('periodic_sync', 0);
        if (!$lock) {
            throw new \moodle_exception('syncbusy', 'local_mytlu');
        }
        $settings = self::settings();
        try {
            if ($runid) {
                $run = $DB->get_record('local_mytlu_run', ['id' => $runid, 'status' => 'queued'], '*', MUST_EXIST);
                $settings['semester'] = $run->semester;
                $settings['categoryid'] = (int)$run->categoryid;
                $settings['scope'] = $run->scope;
                $run->status = 'running';
                $run->timestarted = time();
                $DB->update_record('local_mytlu_run', $run);
            } else {
                $runid = run_log::start($origin, $apply, $settings);
            }
            try {
                if (!preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $settings['semester'])) {
                    throw new \moodle_exception('invalidinput', 'local_mytlu');
                }
                $client = $client ?? new api_client(credentials::get());
                $courses = bulk_service::scope($settings['categoryid']);
                $local = [];
                foreach ($courses as $course) {
                    $local[(int)$course->id] = (array)$course;
                }
                $mappings = array_values($DB->get_records('local_mytlu_course', ['semester' => $settings['semester']]));
                $targets = [];
                if ($settings['scope'] === 'linked') {
                    foreach ($mappings as $mapping) {
                        $targets[] = ['courseid' => (int)$mapping->courseid, 'uuid' => $mapping->classuuid];
                    }
                } else {
                    $catalog = []; $total = null;
                    for ($page = 1; $page <= 200; $page++) {
                        $data = $client->classes($settings['semester'], $page);
                        $total = $total ?? (int)$data['totalItems'];
                        if ($total !== (int)$data['totalItems'] || $total > 20000) {
                            throw new \moodle_exception('bulkbadcatalog', 'local_mytlu');
                        }
                        foreach ($data['items'] as $item) {
                            $catalog[] = bulk_service::summarize($item);
                        }
                        if (count($catalog) === $total) {
                            break;
                        }
                        if (!$data['items'] || count($catalog) > $total) {
                            throw new \moodle_exception('bulkbadcatalog', 'local_mytlu');
                        }
                    }
                    if (count($catalog) !== $total) {
                        throw new \moodle_exception('bulkbadcatalog', 'local_mytlu');
                    }
                    foreach (bulk_matcher::match($catalog, $courses, $mappings, $settings['semester']) as $row) {
                        if ($row['status'] === 'ready') {
                            $targets[] = ['courseid' => (int)$row['courseid'], 'uuid' => $row['source']['dtsUuidKey']];
                        }
                    }
                    unset($catalog, $data, $row);
                }
                $DB->set_field('local_mytlu_run', 'classcount', count($targets), ['id' => $runid]);
                $sync = new synchronizer();
                foreach ($targets as $target) {
                    $cid = $target['courseid'];
                    $uuid = $target['uuid'];
                    try {
                        if (!isset($local[$cid]) || $cid === SITEID) {
                            throw new \moodle_exception('bulkscope', 'local_mytlu');
                        }
                        // No Student profile endpoint is needed for existing accounts.
                        $payload = $client->roster($settings['semester'], $uuid);
                        $plan = $sync->plan($payload, $cid, false);
                        $counts = array_count_values(array_column($plan['rows'], 'action'));
                        $reasons = [];
                        foreach ($plan['rows'] as $row) {
                            if ($row['action'] === 'skip') {
                                $reasons[$row['reason']] = ($reasons[$row['reason']] ?? 0) + 1;
                            }
                        }
                        if ($apply) {
                            $result = $sync->apply($payload, $cid, false);
                            if ($result['createdusers'] || $result['createdcourse']) {
                                throw new \coding_exception('Periodic sync attempted unexpected creation');
                            }
                            $reasons = [];
                            foreach ($result['skipped'] as $row) {
                                $reasons[$row['reason']] = ($reasons[$row['reason']] ?? 0) + 1;
                            }
                        } else {
                            $result = ['enrolled' => $counts['enrol'] ?? 0, 'existing' => $counts['existing'] ?? 0,
                                'skipcount' => $counts['skip'] ?? 0];
                        }
                        $result['reasons'] = $reasons;
                        run_log::entry($runid, $cid, $uuid, $result);
                    } catch (\Throwable $e) {
                        $error = run_log::error($e);
                        run_log::entry($runid, $cid, $uuid, [], $error);
                        if ($e instanceof \moodle_exception && in_array($e->errorcode, ['networkerror', 'httperror'], true)) {
                            return run_log::finish($runid, $error);
                        }
                    } finally {
                        unset($payload, $plan, $result, $row);
                    }
                }
                return run_log::finish($runid);
            } catch (\Throwable $e) {
                return run_log::finish($runid, run_log::error($e));
            }
        } finally {
            $lock->release();
            run_log::purge($settings['retention']);
        }
    }
}
