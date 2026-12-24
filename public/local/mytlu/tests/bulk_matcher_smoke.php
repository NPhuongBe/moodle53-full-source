<?php
if (PHP_SAPI !== 'cli') { exit(1); }
define('MOODLE_INTERNAL', true);
require(__DIR__ . '/../classes/bulk_matcher.php');
use local_mytlu\bulk_matcher;

function check(bool $ok, string $name): void {
    if (!$ok) { throw new RuntimeException('FAILED ' . $name); }
    echo 'PASS ', $name, PHP_EOL;
}
function source(string $uuid, string $code, string $name): array {
    return ['dtsUuidKey'=>$uuid,'semesterCode'=>'1_2026_2027','courseClassCode'=>$code,
        'displayName'=>$name,'courseClassName'=>$name];
}
function course(int $id, string $name, string $code = ''): array {
    return ['id'=>$id,'fullname'=>$name,'shortname'=>$code ?: $name,'idnumber'=>'','category'=>127];
}
$sem = '1_2026_2027';
$api = [source('uuid-1','CODE1','Giải tích-1-26 (68CK1)')];
$local = [course(100,'Giải tích (68CK1)')];
$rows = bulk_matcher::match($api,$local,[],$sem);
check($rows[0]['status']==='ready' && $rows[0]['courseid']===100,'semester marker and group match');
$rows=bulk_matcher::match($api,[course(101,'Giải tích (68CK2)')],[],$sem);
check($rows[0]['status']==='unmatched','different groups never merged');
$rows=bulk_matcher::match($api,[course(100,'Giải tích (68CK1)'),course(101,'Giải tích (68CK1)')],[],$sem);
check($rows[0]['status']==='ambiguous','duplicate Moodle name blocked');
$rows=bulk_matcher::match([source('uuid-1','CODE1','A'),source('uuid-2','CODE2','A')],[course(100,'A')],[],$sem);
check($rows[0]['status']==='ambiguous' && $rows[1]['status']==='ambiguous','duplicate API name blocked');
$rows=bulk_matcher::match([source('uuid-1','CODE','A'),source('uuid-2','CODE','B')],
    [course(100,'A'),course(101,'B')],[],$sem);
check($rows[0]['courseid']===100 && $rows[1]['courseid']===101,'duplicate business code resolved by unique names');
$rows=bulk_matcher::match([source('uuid-1','CODE1','A'),source('uuid-2','CODE2','B')],
    [course(100,'A','CODE2')],[],$sem);
check($rows[0]['reason']==='manytoone' && $rows[1]['reason']==='manytoone','many-to-one claim blocked');
$rows=bulk_matcher::match($api,[course(100,'Unrelated','CODE1'),course(101,'Giải tích (68CK1)')],[],$sem);
check($rows[0]['status']==='ambiguous','conflicting code and name blocked');
$rows=bulk_matcher::match($api,$local,[['classuuid'=>'uuid-1','courseid'=>100,'semester'=>$sem]],$sem);
check($rows[0]['reason']==='savedmapping','saved UUID mapping reused');
$rows=bulk_matcher::match($api,$local,[['classuuid'=>'other','courseid'=>100,'semester'=>$sem]],$sem);
check($rows[0]['status']==='conflict','course reserved by another class blocked');
$rows=bulk_matcher::match($api,[],[['classuuid'=>'uuid-1','courseid'=>100,'semester'=>$sem]],$sem);
check($rows[0]['reason']==='mappingoutside','saved mapping outside scope blocked');
check(bulk_matcher::normalize('Giải tích-2-26 (68CK1)',$sem)!==bulk_matcher::normalize('Giải tích (68CK1)',$sem),
    'other semester marker retained');
check(bulk_matcher::normalize('Hóa học (68CK1)',$sem)!==bulk_matcher::normalize('Hoa học (68CK1)',$sem),
    'Vietnamese accents preserved');
echo "All matching checks passed. No external requests or database writes.\n";
