<?php
namespace local_mytlu;
defined('MOODLE_INTERNAL') || die();

/** Aggregate audit data only. Never stores tokens, profiles, emails or student identifiers. */
class run_log {
    public static function start(string $origin, bool $apply, array $settings, string $status = 'running'): int {
        global $DB;
        return $DB->insert_record('local_mytlu_run', (object)[
            'origin' => $origin, 'mode' => $apply ? 'apply' : 'preview',
            'semester' => $settings['semester'], 'categoryid' => $settings['categoryid'],
            'scope' => $settings['scope'], 'status' => $status, 'timestarted' => time(),
        ]);
    }

    public static function entry(int $runid, int $courseid, string $uuid, array $result = [], string $error = ''): void {
        global $DB;
        $reasons = $result['reasons'] ?? [];
        foreach ($reasons as $reason => $count) {
            if (!preg_match('/\A[a-z0-9_]{1,64}\z/D', $reason) || !is_int($count)) {
                throw new \coding_exception('Invalid audit reason count');
            }
        }
        $skipped = (int)($result['skipcount'] ?? count($result['skipped'] ?? []));
        $DB->insert_record('local_mytlu_entry', (object)[
            'runid' => $runid, 'courseid' => $courseid, 'classuuid' => $uuid,
            'status' => $error !== '' ? 'error' : ($skipped ? 'partial' : 'success'),
            'enrolled' => (int)($result['enrolled'] ?? 0), 'already' => (int)($result['existing'] ?? 0),
            'createdusers' => (int)($result['createdusers'] ?? 0),
            'skipped' => $skipped, 'errorcode' => self::safe_code($error),
            'reasons' => json_encode($reasons), 'timecreated' => time(),
        ]);
    }

    public static function finish(int $id, string $fatal = ''): \stdClass {
        global $DB;
        $run = $DB->get_record('local_mytlu_run', ['id' => $id], '*', MUST_EXIST);
        $sum = $DB->get_record_sql('SELECT COUNT(id) AS processed, COALESCE(SUM(enrolled),0) AS enrolled,
            COALESCE(SUM(already),0) AS already, COALESCE(SUM(skipped),0) AS skipped,
            COALESCE(SUM(createdusers),0) AS createdusers
            FROM {local_mytlu_entry} WHERE runid=:rid', ['rid' => $id]);
        $errors = $DB->count_records('local_mytlu_entry', ['runid' => $id, 'status' => 'error']);
        $run->processed = (int)$sum->processed;
        $run->enrolled = (int)$sum->enrolled;
        $run->createdusers = (int)$sum->createdusers;
        $run->already = (int)$sum->already;
        $run->skipped = (int)$sum->skipped;
        $run->errors = $errors;
        $run->errorcode = self::safe_code($fatal);
        $run->timefinished = time();
        $successful = $run->processed - $errors;
        $run->status = $fatal !== '' ? ($successful > 0 ? 'partial' : 'failed') :
            (($errors && !$successful) ? 'failed' : (($errors || $run->skipped) ? 'partial' : 'success'));
        $DB->update_record('local_mytlu_run', $run);
        return $run;
    }

    public static function safe_code(string $code): string {
        return $code === '' || preg_match('/\A[a-zA-Z0-9_]{1,64}\z/D', $code) ? $code : 'unexpectederror';
    }

    public static function error(\Throwable $error): string {
        return $error instanceof \moodle_exception && $error->module === 'local_mytlu'
            ? self::safe_code($error->errorcode) .
                (in_array($error->errorcode, ['httperror', 'networkerror'], true) && is_numeric($error->a)
                    ? '_' . (int)$error->a : '')
            : 'unexpectederror';
    }

    public static function purge(int $days): void {
        global $DB;
        $cutoff = time() - max(1, $days) * DAYSECS;
        do {
            $runs = $DB->get_records_select('local_mytlu_run', 'timestarted < :cutoff AND status <> :running AND status <> :queued',
                ['cutoff' => $cutoff, 'running' => 'running', 'queued' => 'queued'], 'id ASC', 'id', 0, 200);
            if ($runs) {
                $ids = array_keys($runs);
                $transaction = $DB->start_delegated_transaction();
                $DB->delete_records_list('local_mytlu_entry', 'runid', $ids);
                $DB->delete_records_list('local_mytlu_run', 'id', $ids);
                $transaction->allow_commit();
            }
        } while (count($runs) === 200);
        $DB->set_field_select('local_mytlu_run', 'status', 'interrupted', 'status=:status AND timestarted<:cutoff',
            ['status' => 'running', 'cutoff' => time() - DAYSECS]);
    }
}
