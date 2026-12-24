<?php
// Pure arithmetic checks; no Moodle database, network or grade writes.
define('MOODLE_INTERNAL', true);
require(__DIR__.'/../classes/formula_calculator.php');
use local_mytlu\formula_calculator as calc;
$count=0;
$check=static function(bool $ok,string $label)use(&$count):void{if(!$ok){throw new RuntimeException('FAIL '.$label);} $count++; echo 'PASS ',$label,PHP_EOL;};
$reject=static function(callable $call):bool{try{$call();}catch(InvalidArgumentException $e){return true;}return false;};
$d=['maxscore'=>10,'decimals'=>2,'missing'=>'block','components'=>[
    ['itemid'=>1,'label'=>'A','weight'=>3000,'min'=>0,'max'=>100],
    ['itemid'=>2,'label'=>'B','weight'=>7000,'min'=>0,'max'=>10]]];
$check(calc::calculate($d,[1=>['value'=>80],2=>['value'=>6]])['score']===6.6,'mixed source scales');
$check(calc::calculate($d,[1=>['value'=>0],2=>['value'=>0]])['status']==='complete','zero is a valid grade');
$check(calc::calculate($d,[1=>['value'=>80]])['score']===null,'missing default blocks result');
$zero=$d;$zero['missing']='zero';$z=calc::calculate($zero,[1=>['value'=>80]]);
$check($z['score']===2.4 && $z['status']==='provisional','missing zero provisional');
$omit=$d;$omit['missing']='omit';$o=calc::calculate($omit,[1=>['value'=>80]]);
$check($o['score']===8.0 && $o['status']==='provisional','omit reweights filled sources');
$check(calc::calculate($omit,[])['score']===null,'omit all missing cannot calculate');
$check(calc::calculate($zero,[])['status']==='provisional','zero all missing explicitly provisional');
$check(calc::calculate($d,[1=>['value'=>101],2=>['value'=>6]])['status']==='invalid','out of bounds rejected');
$check(calc::calculate($zero,[1=>['value'=>null,'blocked'=>'excluded'],2=>['value'=>6]])['score']===null,'excluded overrides missing policy');
$check(calc::calculate($zero,[1=>['value'=>INF],2=>['value'=>6]])['score']===null,'nonfinite grade rejected');
$check(calc::weight('33,33')===3333 && calc::weight('0.01')===1,'exact decimal percentage');
foreach(['0','100.01','33.333','-1','1e2','1+2','NaN',''] as $bad){$check($reject(fn()=>calc::weight($bad)),'invalid weight rejected: '.$bad);}
$bad=$d;$bad['components'][1]['weight']=6999;$check($reject(fn()=>calc::validate($bad)),'sum must equal 100 percent');
$bad=$d;$bad['components'][1]['itemid']=1;$check($reject(fn()=>calc::validate($bad)),'duplicate source rejected');
$offset=$d;$offset['components'][0]['min']=50;$check(calc::calculate($offset,[1=>['value'=>75],2=>['value'=>10]])['score']===8.5,'nonzero source minimum');
$hundred=$d;$hundred['maxscore']=100;$check(calc::calculate($hundred,[1=>['value'=>80],2=>['value'=>6]])['score']===66.0,'output scale 100');
$round=$d;$round['components'][0]['weight']=5000;$round['components'][1]['weight']=5000;
$check(calc::calculate($round,[1=>['value'=>10.44],2=>['value'=>1.044]])['score']===1.04,'round final only');
echo $count,' calculator checks passed',PHP_EOL;
