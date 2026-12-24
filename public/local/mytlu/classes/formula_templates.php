<?php
namespace local_mytlu;
defined('MOODLE_INTERNAL') || die();

/** Versioned, administrator-owned rules. No grade or external API writes. */
final class formula_templates {
    public static function admin(): bool { return has_capability('moodle/site:config', \context_system::instance()); }
    public static function require_admin(): void { require_capability('moodle/site:config', \context_system::instance()); }
    public static function active(): array {
        global $DB;
        return $DB->get_records('local_mytlu_tpl', ['active'=>1], 'name,id');
    }
    public static function assignment(int $courseid): ?\stdClass {
        global $DB;
        formula_service::context($courseid);
        return $DB->get_record('local_mytlu_tplcourse',['courseid'=>$courseid]) ?: null;
    }
    public static function version(int $id, int $revision): \stdClass {
        global $DB;
        $record=$DB->get_record('local_mytlu_tplver',['templateid'=>$id,'revision'=>$revision]);
        if(!$record){throw new \InvalidArgumentException('Không tìm thấy phiên bản công thức mẫu.');}
        $record->config=json_decode($record->definition,true,64,JSON_THROW_ON_ERROR);
        return $record;
    }
    public static function definition(array $input): array {
        $config=['maxscore'=>(int)($input['maxscore']??10),'decimals'=>(int)($input['decimals']??2),
            'missing'=>(string)($input['missing']??'block'),'components'=>[]];
        $seen=[];
        foreach($input['rows']??[] as $row){
            $label=trim((string)($row['label']??''));$weight=trim((string)($row['weight']??''));
            if($label===''&&$weight===''){continue;}
            if($label===''||\core_text::strlen($label)>120||preg_match('/[\x00-\x1F\x7F]/',$label)){
                throw new \InvalidArgumentException('Tên thành phần phải có từ 1 đến 120 ký tự, trên một dòng.');
            }
            $key=\core_text::strtolower($label);
            if(isset($seen[$key])){throw new \InvalidArgumentException('Tên các thành phần trong mẫu phải khác nhau.');}
            $seen[$key]=true;
            $config['components'][]=['label'=>$label,'weight'=>formula_calculator::weight($weight)];
        }
        $probe=$config;
        foreach($probe['components'] as $i=>&$part){$part+=['itemid'=>$i+1,'min'=>0,'max'=>10];}unset($part);
        formula_calculator::validate($probe);
        return $config;
    }
    public static function save(int $id, int $expected, string $name, int $active, array $input): \stdClass {
        global $DB,$USER;
        self::require_admin();$name=trim($name);
        if($name===''||\core_text::strlen($name)>120||preg_match('/[\x00-\x1F\x7F]/',$name)||!in_array($active,[0,1],true)){
            throw new \InvalidArgumentException('Tên mẫu hoặc trạng thái chưa hợp lệ.');
        }
        $definition=self::definition($input);
        $lock=\core\lock\lock_config::get_lock_factory('local_mytlu_formula')->get_lock('template_'.$id,5);
        if(!$lock){throw new \InvalidArgumentException('Mẫu đang được cập nhật. Hãy thử lại.');}
        try{
            $record=$id?$DB->get_record('local_mytlu_tpl',['id'=>$id]):false;
            if(($id&&!$record)||($record?(int)$record->revision:0)!==$expected){throw new \InvalidArgumentException('Mẫu đã thay đổi. Tải lại trang trước khi lưu.');}
            $tx=$DB->start_delegated_transaction();$now=time();
            $record=$record?:(object)['revision'=>0,'timecreated'=>$now];
            $record->name=$name;$record->active=$active;$record->revision++;$record->userid=$USER->id;$record->timemodified=$now;
            $record->definition=json_encode($definition,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
            if($id){$DB->update_record('local_mytlu_tpl',$record);}else{$record->id=$DB->insert_record('local_mytlu_tpl',$record);}
            $DB->insert_record('local_mytlu_tplver',(object)['templateid'=>$record->id,'revision'=>$record->revision,
                'name'=>$name,'definition'=>$record->definition,'userid'=>$USER->id,'timecreated'=>$now]);
            $tx->allow_commit();return $record;
        }catch(\Throwable $e){if(isset($tx)&&!$tx->is_disposed()){$tx->rollback($e);}throw $e;}
        finally{$lock->release();}
    }
    /** Pinned assignments and already saved mappings keep their original immutable version. */
    public static function resolve(int $courseid, int $id, int $revision): \stdClass {
        global $DB;
        $assignment=self::assignment($courseid);
        if($assignment){
            if((int)$assignment->templateid!==$id||(int)$assignment->templaterevision!==$revision){
                throw new \InvalidArgumentException('Lớp đã được admin áp dụng một mẫu cụ thể. Hãy tải lại trang để ghép cột theo mẫu đó.');
            }
        }else{
            $current=$DB->get_record('local_mytlu_tpl',['id'=>$id,'active'=>1]);
            $saved=$DB->get_field('local_mytlu_formula','definition',['courseid'=>$courseid]);
            $saved=$saved?json_decode($saved,true,64,JSON_THROW_ON_ERROR):[];
            if((!$current||(int)$current->revision!==$revision)&&
                    ((int)($saved['templateid']??0)!==$id||(int)($saved['templaterevision']??0)!==$revision)){
                throw new \InvalidArgumentException('Mẫu đã thay đổi hoặc ngừng cho phép chọn mới. Chọn lại mẫu đang hoạt động.');
            }
        }
        return self::version($id,$revision);
    }
    public static function input(int $courseid, array $input): array {
        $id=(int)($input['templateid']??0);$revision=(int)($input['templaterevision']??0);
        $version=self::resolve($courseid,$id,$revision);$config=$version->config;
        $rows=array_values($input['rows']??[]);
        if(count($rows)!==count($config['components'])){throw new \InvalidArgumentException('Cần ghép đủ các thành phần của mẫu.');}
        $config['rows']=[];
        foreach($config['components'] as $i=>$part){$config['rows'][]=['itemid'=>(int)($rows[$i]['itemid']??0),
            'label'=>$part['label'],'weight'=>number_format($part['weight']/100,2,'.','')];}
        unset($config['components']);
        return $config+['templateid'=>$id,'templaterevision'=>$revision];
    }
    public static function check(int $courseid, array $definition): void {
        $assignment=self::assignment($courseid);$id=(int)($definition['templateid']??0);$rev=(int)($definition['templaterevision']??0);
        if($assignment&&((int)$assignment->templateid!==$id||(int)$assignment->templaterevision!==$rev)){
            throw new \InvalidArgumentException('Admin đã áp dụng mẫu khác cho lớp. Hãy ghép và lưu các cột điểm theo mẫu hiện tại trước khi xem trước.');
        }
        if(!$id){return;}
        $version=self::version($id,$rev);$actual=$definition;
        $actual['components']=array_map(static fn($p)=>['label'=>$p['label'],'weight'=>$p['weight']],$definition['components']);
        foreach(['maxscore','decimals','missing','components'] as $key){
            if($actual[$key]!==$version->config[$key]){throw new \InvalidArgumentException('Công thức không khớp phiên bản mẫu. Hãy ghép lại cột điểm.');}
        }
    }
    public static function state(int $courseid): string {
        global $DB;
        $a=self::assignment($courseid);$revision=(int)$DB->get_field('local_mytlu_formula','revision',['courseid'=>$courseid]);
        return ($a?((int)$a->templateid.':'.(int)$a->templaterevision):'0:0').':'.$revision;
    }
    public static function plan(int $id, int $revision, array $courseids): array {
        global $DB;
        self::require_admin();$current=$DB->get_record('local_mytlu_tpl',['id'=>$id,'active'=>1]);
        if(!$current||(int)$current->revision!==$revision){throw new \InvalidArgumentException('Mẫu đã thay đổi hoặc ngừng sử dụng. Xem trước lại danh sách áp dụng.');}
        $courseids=array_values(array_unique(array_map('intval',$courseids)));
        if(!$courseids||count($courseids)>200){throw new \InvalidArgumentException('Chọn từ 1 đến 200 lớp mỗi lượt.');}
        sort($courseids);$rows=[];
        foreach($courseids as $cid){
            formula_service::context($cid,true);$course=get_course($cid);$a=self::assignment($cid);
            $same=$a&&(int)$a->templateid===$id&&(int)$a->templaterevision===$revision;
            $rows[$cid]=['course'=>$course,'state'=>self::state($cid),'same'=>$same,
                'hasmapping'=>$DB->record_exists('local_mytlu_formula',['courseid'=>$cid])];
        }
        return $rows;
    }
    /** Atomic application. A changed class aborts the batch; same-version reapplication is a no-op. */
    public static function apply(int $id, int $revision, array $expected): int {
        global $DB,$USER;
        self::require_admin();$locks=[];
        try{
            $lock=\core\lock\lock_config::get_lock_factory('local_mytlu_formula')->get_lock('template_'.$id,5);
            if(!$lock){throw new \InvalidArgumentException('Mẫu đang được cập nhật. Hãy thử lại.');}$locks[]=$lock;
            $ids=array_keys($expected);sort($ids,SORT_NUMERIC);
            if(!$ids||count($ids)>200){throw new \InvalidArgumentException('Danh sách áp dụng không hợp lệ.');}
            foreach($ids as $cid){
                $lock=\core\lock\lock_config::get_lock_factory('local_mytlu_formula')->get_lock('course_'.(int)$cid,5);
                if(!$lock){throw new \InvalidArgumentException('Có lớp đang cập nhật. Hãy xem trước lại danh sách.');}$locks[]=$lock;
            }
            $plan=self::plan($id,$revision,$ids);
            foreach($plan as $cid=>$row){if($row['state']!==(string)$expected[$cid]){throw new \InvalidArgumentException('Một lớp đã thay đổi sau lần xem trước. Hãy xem trước lại danh sách.');}}
            $tx=$DB->start_delegated_transaction();$changed=0;
            foreach($plan as $cid=>$row){
                if($row['same']){continue;}
                $a=self::assignment($cid);$record=(object)['courseid'=>$cid,'templateid'=>$id,'templaterevision'=>$revision,
                    'userid'=>$USER->id,'timemodified'=>time()];
                $DB->insert_record('local_mytlu_tplaudit',$record);
                if($a){$record->id=$a->id;$DB->update_record('local_mytlu_tplcourse',$record);}
                else{$DB->insert_record('local_mytlu_tplcourse',$record);}
                $changed++;
            }
            $tx->allow_commit();return $changed;
        }catch(\Throwable $e){if(isset($tx)&&!$tx->is_disposed()){$tx->rollback($e);}throw $e;}
        finally{foreach(array_reverse($locks) as $lock){$lock->release();}}
    }
}
