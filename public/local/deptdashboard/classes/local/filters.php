<?php
namespace local_deptdashboard\local;

defined('MOODLE_INTERNAL') || die();

/** Shared filters for the dashboard block and the report page. */
class filters {
    /** Provide readable progress labels even before Moodle refreshes its language cache. */
    private static function batch_string(string $key, string $vi, string $en): string {
        $value = get_string($key, 'local_deptdashboard');
        return str_starts_with($value, '[[') ? (str_starts_with(current_language(), 'vi') ? $vi : $en) : $value;
    }

    /** Render a progressive loader for the all-cohorts report. */
    public static function pending(int $categoryid, int $yearid, int $semesterid, int $page): string {
        global $CFG;
        $id = 'deptdashboard-batch-' . uniqid();
        $loading = self::batch_string('batchloading', 'Đang tổng hợp báo cáo theo từng khóa…', 'Aggregating the report by cohort…');
        $failed = self::batch_string('batchfailed', 'Chưa tổng hợp được báo cáo. Vui lòng thử lại.',
            'The report could not be aggregated. Please try again.');
        $retry = self::batch_string('batchretry', 'Thử lại', 'Retry');
        $config = json_encode([
            'id' => $id, 'url' => $CFG->wwwroot . '/local/deptdashboard/batch.php',
            'params' => ['categoryid' => $categoryid, 'yearid' => $yearid, 'semesterid' => $semesterid,
                'page' => max(0, $page), 'sesskey' => sesskey()],
            'loading' => $loading,
            'failed' => $failed,
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $html = \html_writer::start_div('alert alert-info', ['id' => $id, 'role' => 'status']);
        $html .= \html_writer::tag('span', $loading, ['data-status' => '1']);
        $html .= ' ' . \html_writer::tag('button', $retry, [
            'type' => 'button', 'class' => 'btn btn-secondary', 'data-retry' => '1', 'hidden' => 'hidden',
        ]);
        $html .= \html_writer::end_div();
        $html .= \html_writer::script("(function(){const c=$config,box=document.getElementById(c.id),status=box.querySelector('[data-status]'),retry=box.querySelector('[data-retry]');async function run(){retry.hidden=true;status.textContent=c.loading;try{for(;;){const response=await fetch(c.url,{method:'POST',credentials:'same-origin',body:new URLSearchParams(c.params)});if(!response.ok)throw new Error('request');const result=await response.json();if(result.done){window.location.reload();return;}status.textContent=c.loading+' '+result.completed+' / '+result.total;}}catch(e){status.textContent=c.failed;retry.hidden=false;}}retry.addEventListener('click',run);run();})();");
        return $html;
    }

    /** Omit false HTML boolean attributes entirely. */
    private static function option(string $label, array $attributes): string {
        $attributes = array_filter($attributes, static fn($value) => $value !== false && $value !== null);
        return \html_writer::tag('option', $label, $attributes);
    }

    public static function render(int $categoryid, int $yearid, int $semesterid, string $cohortkey, array $categories,
            array $catalog, bool $viewall, string $prefix, \moodle_url $action, bool $departmentonly = false): string {
        $categoryname = $prefix . 'categoryid';
        $yearname = $prefix . 'yearid';
        $semestername = $prefix . 'semesterid';
        $cohortname = $prefix . 'cohortkey';
        $entry = $catalog[$categoryid] ?? ['years' => [], 'semesters' => [], 'cohorts' => []];
        $html = \html_writer::start_tag('form', ['method' => 'get', 'action' => $action,
            'class' => 'local-deptdashboard-filters']);
        $html .= \html_writer::start_div('local-deptdashboard-filter-field');
        $html .= \html_writer::label(get_string('choosecategory', 'local_deptdashboard'), $categoryname);
        $options = $viewall ? self::option(get_string('allinstitution', 'local_deptdashboard'),
            ['value' => 0, 'selected' => $categoryid === 0]) : '';
        foreach ($categories as $category) {
            $options .= self::option(format_string($category->name),
                ['value' => $category->id, 'selected' => (int)$category->id === $categoryid]);
        }
        if ($departmentonly && isset($categories[$categoryid])) {
            $html .= \html_writer::div(format_string($categories[$categoryid]->name), 'form-control');
            $html .= \html_writer::empty_tag('input', ['type' => 'hidden', 'id' => $categoryname,
                'name' => $categoryname, 'value' => $categoryid]);
            $html .= \html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'departmentonly', 'value' => 1]);
        } else {
            $html .= \html_writer::tag('select', $options, ['id' => $categoryname, 'name' => $categoryname]);
        }
        $html .= \html_writer::end_div();
        $html .= \html_writer::start_div('local-deptdashboard-filter-field');
        $html .= \html_writer::label(get_string('academicyear', 'local_deptdashboard'), $yearname);
        $options = self::option(get_string('chooseyear', 'local_deptdashboard'),
            ['value' => 0, 'selected' => !$yearid]);
        foreach ($entry['years'] as $year) {
            $options .= self::option(format_string($year->name),
                ['value' => $year->id, 'selected' => (int)$year->id === $yearid]);
        }
        $html .= \html_writer::tag('select', $options, ['id' => $yearname, 'name' => $yearname]);
        $html .= \html_writer::end_div();
        $html .= \html_writer::start_div('local-deptdashboard-filter-field');
        $html .= \html_writer::label(get_string('semester', 'local_deptdashboard'), $semestername);
        $options = self::option(get_string('allyear', 'local_deptdashboard'),
            ['value' => 0, 'selected' => !$semesterid]);
        foreach ($entry['semesters'] as $id => $semesters) {
            foreach ($semesters as $semester) {
                $options .= self::option(dashboard::semester_label($semester), [
                    'value' => $semester->id, 'data-yearid' => $id,
                    'selected' => (int)$semester->id === $semesterid,
                    'disabled' => (int)$id !== $yearid, 'hidden' => (int)$id !== $yearid,
                ]);
            }
        }
        $attrs = ['id' => $semestername, 'name' => $semestername];
        if (!$yearid) { $attrs['disabled'] = 'disabled'; }
        $html .= \html_writer::tag('select', $options, $attrs);
        $html .= \html_writer::end_div();
        $html .= \html_writer::start_div('local-deptdashboard-filter-field');
        $html .= \html_writer::label(get_string('cohort', 'local_deptdashboard'), $cohortname);
        $options = self::option(get_string('allcohorts', 'local_deptdashboard'),
            ['value' => '', 'selected' => $cohortkey === '']);
        foreach ($entry['cohorts'] as $cohortyearid => $cohorts) {
            foreach ($cohorts as $key => $name) {
                $matchesyear = (int)$cohortyearid === $yearid;
                $options .= self::option(format_string($name), [
                    'value' => $key, 'data-yearid' => $cohortyearid,
                    'selected' => $matchesyear && $key === $cohortkey,
                    'disabled' => !$matchesyear, 'hidden' => !$matchesyear,
                ]);
            }
        }
        $attrs = ['id' => $cohortname, 'name' => $cohortname];
        if (!$yearid) { $attrs['disabled'] = 'disabled'; }
        $html .= \html_writer::tag('select', $options, $attrs);
        $html .= \html_writer::end_div();
        $html .= \html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary',
            'value' => get_string('filter')]);
        $html .= \html_writer::end_tag('form');
        if (!$yearid) {
            $html .= \html_writer::div(get_string('chooseyearsemester', 'local_deptdashboard'), 'alert alert-info');
        }
        $ids = json_encode([$categoryname, $yearname, $semestername, $cohortname]);
        $html .= \html_writer::script("(function(){const ids=$ids,c=document.getElementById(ids[0]),y=document.getElementById(ids[1]),s=document.getElementById(ids[2]),h=document.getElementById(ids[3]);if(!c||!y||!s||!h)return;function update(){s.disabled=y.value==='0';h.disabled=y.value==='0';for(const o of s.options){if(o.value==='0')continue;const match=o.dataset.yearid===y.value;o.disabled=!match;o.hidden=!match;}for(const o of h.options){if(o.value==='')continue;const match=o.dataset.yearid===y.value;o.disabled=!match;o.hidden=!match;}if(s.selectedOptions[0]&&s.selectedOptions[0].disabled)s.value='0';if(h.selectedOptions[0]&&h.selectedOptions[0].disabled)h.value='';}c.addEventListener('change',function(){y.value='0';s.value='0';h.value='';c.form.submit();});y.addEventListener('change',function(){s.value='0';h.value='';update();});update();})();");
        return $html;
    }
}
