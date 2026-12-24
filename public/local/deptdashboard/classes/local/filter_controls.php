<?php
namespace local_deptdashboard\local;
defined('MOODLE_INTERNAL') || die();

/** Immediate dependent choices using only the current user's permitted catalog. */
final class filter_controls {
    public static function script(string $formid, array $catalog, int $categoryid, bool $block = false): string {
        $data = [];
        $semesterlabels = [];
        foreach ($catalog as $id => $scope) {
            $item = ['years'=>[], 'semesters'=>[], 'cohorts'=>[]];
            foreach ($scope['years'] as $year) {
                $item['years'][] = ['value'=>(string)$year->id, 'label'=>format_string($year->name)];
            }
            foreach ($scope['semesters'] as $yearid => $semesters) {
                foreach ($semesters as $semester) {
                    $semesterlabels[$semester->id] ??= dashboard::semester_label($semester);
                    $item['semesters'][(string)$yearid][] = [
                        'value'=>(string)$semester->id, 'label'=>$semesterlabels[$semester->id],
                    ];
                }
            }
            foreach ($scope['cohorts'] ?? [] as $yearid => $cohorts) {
                foreach ($cohorts as $key => $name) {
                    $item['cohorts'][(string)$yearid][] = ['value'=>(string)$key, 'label'=>format_string($name)];
                }
            }
            $data[(string)$id] = $item;
        }
        $prefix = $block ? 'deptdashboard_' : '';
        $config = [
            'category'=>(string)$categoryid,
            'fields'=>['category'=>$prefix.'categoryid', 'year'=>$prefix.'yearid',
                'semester'=>$prefix.'semesterid', 'cohort'=>$prefix.'cohortkey', 'page'=>$prefix.'page'],
            'pendingId'=>$block ? 'deptdashboard-block-filter-pending' : 'deptdashboard-filter-pending',
            'promptId'=>$block ? 'deptdashboard-block-choose-prompt' : 'deptdashboard-choose-prompt',
            'labels'=>[
                'chooseYear'=>get_string('chooseyear','local_deptdashboard'),
                'allSemesters'=>get_string('allyear','local_deptdashboard'),
                'allCohorts'=>get_string('allcohorts','local_deptdashboard'),
                'changed'=>get_string('filterpending','local_deptdashboard'),
                'loading'=>get_string('homechartloading','local_deptdashboard'),
            ],
        ];
        $flags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR;
        $source = file_get_contents(__DIR__.'/../../filters.js');
        return \html_writer::script($source . "\nwindow.localDeptDashboardFilters.init(" .
            json_encode($formid,$flags) . ',' . json_encode((object)$data,$flags) . ',' . json_encode($config,$flags) . ');');
    }
}
