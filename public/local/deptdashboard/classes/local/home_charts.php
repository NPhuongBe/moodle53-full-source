<?php
// This file is part of Moodle - https://moodle.org/

namespace local_deptdashboard\local;

/** Present the same department overview on the site home and detailed report. */
final class home_charts {
    public static function content(array $snapshot, array $scope, \DateTimeZone $timezone): array {
        $totals = $snapshot['totals'];
        $scorecards = [
            self::indicator('courses', $totals['courses']),
            self::indicator($scope['categoryid'] === 0 ? 'institutionlecturers' : 'lecturers', $totals['lecturers']),
            self::indicator('materialcount', $totals['materialcount']),
        ];
        $donuts = [
            self::donut('activelecturers', $totals['activelecturers'], $totals['lecturers'], '#1b4590') +
                ['activityurl' => (new \moodle_url('/local/deptdashboard/activity.php', $scope + ['type' => 'teacher']))->out(false)],
            self::donut('learningstudents', $totals['learningstudents'], $totals['enrolledstudents'], '#2a756f') +
                ['activityurl' => (new \moodle_url('/local/deptdashboard/activity.php', $scope + ['type' => 'student']))->out(false)],
        ];
        $progress = [
            self::progress('courseswithteachers', $totals['withteachers'], $totals['courses']),
            self::progress('courseswithmaterials', $totals['completecourses'], $totals['courses'], !$totals['completecourses']),
        ];
        [$start, $end] = $snapshot['datebounds'];
        $traffic = [];
        $monthly = false;
        if ($start && $end >= $start) {
            $first = (new \DateTimeImmutable('@' . $start))->setTimezone($timezone)->setTime(0, 0);
            $last = (new \DateTimeImmutable('@' . $end))->setTimezone($timezone)->setTime(0, 0);
            $today = new \DateTimeImmutable('today', $timezone);
            $lastday = max([$today->format('Y-m-d'), ...array_keys($snapshot['daily']['visits'] + $snapshot['daily']['materials'])]);
            $last = min($last, new \DateTimeImmutable($lastday, $timezone));
        }
        if (isset($first) && $first <= $last) {
            $monthly = $first->diff($last)->days > 730;
            $cursor = $monthly ? $first->modify('first day of this month') : $first;
            $step = $monthly ? '+1 month' : '+1 day';
            $dateformat = $monthly ? 'Y-m' : 'Y-m-d';
            $labels = [];
            for (; $cursor <= $last; $cursor = $cursor->modify($step)) {
                $labels[$cursor->format($dateformat)] = $cursor->format($monthly ? 'm/Y' : 'd/m/Y');
            }
            foreach ([['visits', 'studentcourseviews', '#1b4590'], ['materials', 'materialviews', '#2a756f']] as [$key, $label, $color]) {
                $seriesvalues = array_fill_keys(array_keys($labels), 0);
                foreach ($snapshot['daily'][$key] as $date => $count) {
                    $bucket = $monthly ? substr($date, 0, 7) : $date;
                    $seriesvalues[$bucket] += $count;
                }
                $traffic[] = self::indicator($label, $totals[$label]) + self::chart_data(
                    'line', array_values($labels), array_values($seriesvalues), [$color],
                );
            }
        }
        return ['scorecards' => $scorecards, 'donuts' => $donuts, 'progress' => $progress, 'traffic' => $traffic,
            'hastraffic' => !empty($traffic), 'monthly' => $monthly,
            'daterange' => get_string('reportdaterange', 'local_deptdashboard', dashboard::report_date_range($start, $end)),
            'exportteachers' => (new \moodle_url('/local/deptdashboard/export.php', $scope + ['type' => 'teacher']))->out(false),
            'exportstudents' => (new \moodle_url('/local/deptdashboard/export.php', $scope + ['type' => 'student']))->out(false)];
    }

    private static function indicator(string $label, int $value): array {
        return ['title' => get_string($label, 'local_deptdashboard'), 'value' => self::format_count($value)];
    }

    private static function donut(string $label, int $count, int $total, string $color): array {
        $result = self::progress($label, $count, $total);
        if ($total <= 0 || $count > $total) {
            return $result;
        }
        return $result + self::chart_data('doughnut', [
            get_string('homechartactive', 'local_deptdashboard'),
            get_string('homechartremaining', 'local_deptdashboard'),
        ], [$count, $total - $count], [$color, '#d9e4f2']);
    }

    private static function progress(string $label, int $count, int $total, bool $alert = false): array {
        $percentage = $total > 0 ? format_float(100 * $count / $total, 2) . '%' : '—';
        $value = $total > 0 ? self::format_count($count) . ' / ' . self::format_count($total) : '—';
        return ['title' => get_string($label, 'local_deptdashboard'), 'value' => $value, 'hastotal' => $total > 0,
            'percentage' => $percentage,
            'percent' => $total > 0 ? min(100, round(100 * $count / $total, 2)) : 0, 'alert' => $alert && $total > 0];
    }

    private static function chart_data(string $type, array $labels, array $values, array $colors): array {
        return ['chartdata' => json_encode(compact('type', 'labels', 'values', 'colors'), JSON_THROW_ON_ERROR)];
    }

    private static function format_count(int $value): string {
        return number_format($value, 0, '', get_string('thousandssep', 'langconfig'));
    }
}
