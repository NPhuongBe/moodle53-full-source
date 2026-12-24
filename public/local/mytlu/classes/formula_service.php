<?php
namespace local_mytlu;
defined('MOODLE_INTERNAL') || die();

/** Course-local formula configuration and read-only gradebook preview. No external API calls. */
final class formula_service {
    public static function context(int $courseid, bool $manage = false): \context_course {
        if ($courseid <= SITEID) { throw new \moodle_exception('invalidtarget', 'local_mytlu'); }
        $context = \context_course::instance($courseid);
        require_capability('moodle/grade:viewall', $context);
        if ($manage) { require_capability('moodle/grade:manage', $context); }
        return $context;
    }

    public static function items(int $courseid): array {
        global $DB;
        $context = self::context($courseid);
        require_once($GLOBALS['CFG']->libdir.'/gradelib.php');
        $records = $DB->get_records('grade_items', ['courseid'=>$courseid], 'sortorder ASC, id ASC');
        $categories = $DB->get_records('grade_categories', ['courseid'=>$courseid], '', 'id,parent,path,fullname');
        $categoryitems = [];
        foreach ($records as $item) {
            if ($item->itemtype === 'category') { $categoryitems[(int)$item->iteminstance] = $item; }
        }
        $canhidden = has_capability('moodle/grade:viewhidden', $context);
        $items = [];
        foreach ($records as $item) {
            if ((int)$item->gradetype !== GRADE_TYPE_VALUE || $item->grademax <= $item->grademin ||
                    !in_array($item->itemtype, ['manual','mod','category'], true) || !empty($item->outcomeid)) { continue; }
            $categoryid = $item->itemtype === 'category' ? (int)$item->iteminstance : (int)$item->categoryid;
            $path = $categories[$categoryid]->path ?? '';
            $hidden = self::hidden((int)$item->hidden);
            foreach (array_filter(explode('/', $path)) as $ancestor) {
                if (isset($categoryitems[(int)$ancestor]) && self::hidden((int)$categoryitems[(int)$ancestor]->hidden)) { $hidden = true; }
            }
            if ($hidden && !$canhidden) { continue; }
            // Category totals may include hidden descendants. Only readers of hidden grades may use them.
            if ($item->itemtype === 'category' && !$canhidden) { continue; }
            if ($item->itemtype === 'mod') {
                $cm = get_coursemodule_from_instance($item->itemmodule, $item->iteminstance, $courseid, false, IGNORE_MISSING);
                if (!$cm || $cm->deletioninprogress) { continue; }
            }
            $item->sourcepath = $path;
            $item->sourcename = $item->itemtype === 'category' ?
                'Tổng nhóm: '.($categories[$categoryid]->fullname ?? $item->itemname) : ($item->itemname ?: 'Cột điểm #'.$item->id);
            $items[(int)$item->id] = $item;
        }
        return $items;
    }

    private static function hidden(int $value): bool { return $value === 1 || $value > time(); }

    public static function compile(int $courseid, array $input): array {
        $items = self::items($courseid);
        $definition = ['maxscore'=>(int)($input['maxscore'] ?? 10), 'decimals'=>(int)($input['decimals'] ?? 2),
            'missing'=>(string)($input['missing'] ?? 'block'), 'components'=>[]];
        if (count($input['rows'] ?? []) > 20) { throw new \InvalidArgumentException('Chỉ hỗ trợ tối đa 20 thành phần.'); }
        foreach ($input['rows'] ?? [] as $row) {
            $id = (int)($row['itemid'] ?? 0); $label = trim((string)($row['label'] ?? ''));
            $weight = trim((string)($row['weight'] ?? ''));
            if (!$id && $label === '' && $weight === '') { continue; }
            if (!isset($items[$id])) { throw new \InvalidArgumentException('Chọn nguồn điểm hợp lệ trong bảng điểm của lớp này.'); }
            if ($label === '' || \core_text::strlen($label) > 120 || preg_match('/[\x00-\x1F\x7F]/', $label)) {
                throw new \InvalidArgumentException('Tên thành phần phải có từ 1 đến 120 ký tự, trên một dòng.');
            }
            $item = $items[$id];
            $definition['components'][] = ['itemid'=>$id,'label'=>$label,'weight'=>formula_calculator::weight($weight),
                'min'=>(float)$item->grademin,'max'=>(float)$item->grademax,'type'=>$item->itemtype,
                'source'=>$item->sourcename];
        }
        formula_calculator::validate($definition);
        foreach ($definition['components'] as $a) {
            if ($a['type'] !== 'category') { continue; }
            $categoryid = (int)$items[$a['itemid']]->iteminstance;
            foreach ($definition['components'] as $b) {
                if ($a['itemid'] !== $b['itemid'] && in_array((string)$categoryid,
                        explode('/', $items[$b['itemid']]->sourcepath), true)) {
                    throw new \InvalidArgumentException('Không chọn đồng thời tổng nhóm điểm và một cột nằm trong nhóm đó.');
                }
            }
        }
        return $definition;
    }

    public static function load(int $courseid): ?\stdClass {
        global $DB;
        self::context($courseid);
        $record = $DB->get_record('local_mytlu_formula', ['courseid'=>$courseid]);
        if (!$record) { return null; }
        $record->config = json_decode($record->definition, true, 64, JSON_THROW_ON_ERROR);
        formula_calculator::validate($record->config);
        return $record;
    }

    public static function save(int $courseid, array $input, int $expectedversion): \stdClass {
        global $DB, $USER;
        self::context($courseid, true);
        $lock = \core\lock\lock_config::get_lock_factory('local_mytlu_formula')->get_lock('course_'.$courseid, 5);
        if (!$lock) { throw new \InvalidArgumentException('Lớp đang được cập nhật công thức. Hãy thử lại.'); }
        try {
            $definition = self::prepare($courseid, $input);
            $record = $DB->get_record('local_mytlu_formula', ['courseid'=>$courseid]);
            if (($record ? (int)$record->revision : 0) !== $expectedversion) {
                throw new \InvalidArgumentException('Công thức đã được người khác cập nhật. Tải lại trang trước khi lưu.');
            }
            $transaction = $DB->start_delegated_transaction();
            $now = time();
            $record = $record ?: (object)['courseid'=>$courseid,'revision'=>0,'timecreated'=>$now];
            $record->revision++;
            $record->definition = json_encode($definition, JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            $record->userid = $USER->id; $record->timemodified = $now;
            if (empty($record->id)) { $record->id = $DB->insert_record('local_mytlu_formula', $record); }
            else { $DB->update_record('local_mytlu_formula', $record); }
            $DB->insert_record('local_mytlu_formver', (object)['formulaid'=>$record->id,'revision'=>$record->revision,
                'definition'=>$record->definition,'userid'=>$USER->id,'timecreated'=>$now]);
            $transaction->allow_commit();
            return self::load($courseid);
        } catch (\Throwable $e) {
            if (isset($transaction) && !$transaction->is_disposed()) { $transaction->rollback($e); }
            throw $e;
        } finally { $lock->release(); }
    }

    /** Teachers map sources; administrator-owned template weights are never taken from posted fields. */
    public static function prepare(int $courseid, array $input): array {
        if (!empty($input['templateid'])) {
            $input = formula_templates::input($courseid, $input);
            return self::compile($courseid, $input) + ['templateid'=>(int)$input['templateid'],
                'templaterevision'=>(int)$input['templaterevision']];
        }
        if (!formula_templates::admin() || formula_templates::assignment($courseid)) {
            throw new \InvalidArgumentException('Hãy chọn công thức mẫu do admin cấu hình và ghép các cột điểm.');
        }
        return self::compile($courseid, $input);
    }

    private static function checked(int $courseid, array $definition): array {
        formula_calculator::validate($definition);
        formula_templates::check($courseid, $definition);
        $items = self::items($courseid);
        $input = ['maxscore'=>$definition['maxscore'],'decimals'=>$definition['decimals'],'missing'=>$definition['missing'],'rows'=>[]];
        foreach ($definition['components'] as $part) {
            if (!isset($items[$part['itemid']]) || $items[$part['itemid']]->itemtype !== $part['type'] ||
                    abs((float)$items[$part['itemid']]->grademin-$part['min']) > 0.0000001 ||
                    abs((float)$items[$part['itemid']]->grademax-$part['max']) > 0.0000001) {
                throw new \InvalidArgumentException('Nguồn điểm đã bị xóa, bị ẩn hoặc thay đổi thang điểm. Kiểm tra và lưu lại công thức trước khi xem trước.');
            }
            $input['rows'][] = ['itemid'=>$part['itemid'],'label'=>$part['label'],'weight'=>number_format($part['weight']/100,2,'.','')];
        }
        self::compile($courseid, $input); // Recheck category overlap and current source visibility.
        return $items;
    }

    /** Mirrors the Moodle gradebook role roster, limited to active enrolments and allowed groups. */
    private static function roster(int $courseid): array {
        global $DB, $CFG, $USER;
        $context = self::context($courseid); $course = get_course($courseid);
        $roles = array_values(array_filter(array_map('intval', explode(',', $CFG->gradebookroles ?? ''))));
        if (!$roles) { throw new \InvalidArgumentException('Moodle chưa cấu hình vai trò xuất hiện trong bảng điểm.'); }
        [$enrolled,$params] = get_enrolled_sql($context, '', 0, true);
        [$rolein,$rp] = $DB->get_in_or_equal($roles, SQL_PARAMS_NAMED, 'dqtrole');
        [$ctxin,$cp] = $DB->get_in_or_equal($context->get_parent_context_ids(true), SQL_PARAMS_NAMED, 'dqtctx');
        $where = "u.deleted=0 AND u.suspended=0 AND EXISTS(SELECT 1 FROM {role_assignments} ra
            WHERE ra.userid=u.id AND ra.roleid $rolein AND ra.contextid $ctxin)";
        $params += $rp + $cp;
        $grouped = (int)groups_get_course_groupmode($course) === SEPARATEGROUPS && !has_capability('moodle/site:accessallgroups',$context);
        if ($grouped) {
            $groups = groups_get_all_groups($courseid, $USER->id, $course->groupingid);
            if (!$groups) { $where .= ' AND 1=0'; }
            else {
                [$groupin,$gp] = $DB->get_in_or_equal(array_keys($groups), SQL_PARAMS_NAMED, 'dqtgroup');
                $where .= " AND EXISTS(SELECT 1 FROM {groups_members} gm WHERE gm.userid=u.id AND gm.groupid $groupin)";
                $params += $gp;
            }
        }
        return ["FROM {user} u JOIN ($enrolled) enrolled ON enrolled.id=u.id WHERE $where",$params,$grouped];
    }

    /** Used by local mock audit access to recheck current group and enrolment scope. */
    public static function roster_user_ids(int $courseid): array {
        global $DB;
        [$sql,$params] = self::roster($courseid);
        return array_map('intval', $DB->get_fieldset_sql("SELECT u.id $sql", $params));
    }

    public static function preview(int $courseid, array $definition, int $page = 0, int $pagesize = 50): array {
        global $DB;
        $items = self::checked($courseid, $definition);
        $context = self::context($courseid); $canhidden = has_capability('moodle/grade:viewhidden',$context);
        [$sql,$params,$grouped] = self::roster($courseid);
        $total = $DB->count_records_sql("SELECT COUNT(u.id) $sql",$params);
        $pagesize = min(100,max(1,$pagesize)); $page = min(max(0,$page),max(0,(int)ceil($total/$pagesize)-1));
        $users = $DB->get_records_sql("SELECT u.id,u.username,u.idnumber,u.firstname,u.lastname $sql ORDER BY u.lastname,u.firstname,u.id",
            $params,$page*$pagesize,$pagesize);
        $grades = [];
        // Newly created manual columns have no scores to recalculate. Keep Moodle's dirty flag,
        // but report them as missing rather than stale; never clear flags or regrade here.
        $emptymanual = [];
        foreach ($definition['components'] as $part) {
            $item = $items[$part['itemid']];
            if (!empty($item->needsupdate) && $item->itemtype === 'manual' && empty($item->calculation) &&
                    !$DB->record_exists_select('grade_grades', 'itemid=:item AND (rawgrade IS NOT NULL OR finalgrade IS NOT NULL)',
                        ['item'=>$item->id])) {
                $emptymanual[$part['itemid']] = true;
            }
        }
        if ($users) {
            [$ui,$up] = $DB->get_in_or_equal(array_keys($users),SQL_PARAMS_NAMED,'dqtuser');
            [$ii,$ip] = $DB->get_in_or_equal(array_column($definition['components'],'itemid'),SQL_PARAMS_NAMED,'dqtitem');
            foreach ($DB->get_records_sql("SELECT id,userid,itemid,finalgrade,hidden,excluded FROM {grade_grades}
                    WHERE userid $ui AND itemid $ii",$up+$ip) as $grade) {
                $grades[$grade->userid][$grade->itemid] = ['value'=>$grade->finalgrade,
                    'blocked'=>!$canhidden&&self::hidden((int)$grade->hidden)?'hidden':(!empty($grade->excluded)?'excluded':'')];
            }
        }
        $rows = [];
        foreach ($users as $user) {
            $values = $grades[$user->id] ?? [];
            foreach ($definition['components'] as $part) {
                if (!empty($items[$part['itemid']]->needsupdate) && empty($emptymanual[$part['itemid']])) {
                    $values[$part['itemid']] = ['value'=>null,'blocked'=>'stale'];
                }
            }
            $rows[] = ['user'=>$user,'result'=>formula_calculator::calculate($definition,$values)];
        }
        return ['total'=>$total,'page'=>$page,'pagesize'=>$pagesize,'rows'=>$rows,'grouped'=>$grouped,'calculatedat'=>time()];
    }

    public static function history(int $courseid): array {
        global $DB;
        self::context($courseid);
        return array_values($DB->get_records_sql('SELECT v.id,v.revision,v.timecreated,u.firstname,u.lastname
            FROM {local_mytlu_formver} v JOIN {local_mytlu_formula} f ON f.id=v.formulaid
            LEFT JOIN {user} u ON u.id=v.userid WHERE f.courseid=:cid ORDER BY v.revision DESC',['cid'=>$courseid],0,20));
    }
}
