<?php
// Pure collection/SQL contract test, no live database or real request traffic.
define('ABSPATH',dirname(__DIR__).'/');define('DB_NAME','fixture');
require ABSPATH.'wp-internals/src/Monitoring/PhpStats.php';
use UIBMS\WPInternals\Monitoring\PhpStats as Stats;
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
check(Stats::rate('1')===1&&Stats::rate(100)===100&&Stats::rate('01')===0&&Stats::rate(array(1))===0,'Strict rate');
check(Stats::category(false,false,false,false,false,false)===0,'Frontend');
check(Stats::category(false,false,false,true,false,true)===2,'AJAX before admin');
check(Stats::category(false,false,false,false,true,true)===3,'REST before admin');
check(Stats::category(true,true,true,true,true,true)===5,'CLI before Cron');
check(Stats::category(false,true,true,true,true,true)===4,'Cron before other contexts');
check(Stats::category(false,false,true,true,true,true)===6,'Own plugin context');
$o=Stats::observation(1000.0,1000.125,2097152,4194304);
check($o===array('at'=>1000,'duration'=>125000,'memory'=>2097152,'peak'=>4194304,'limit'=>-2),'Native metrics');
check(Stats::observation(1000,999,1,1)===null&&Stats::observation(1000,1001,2,1)===null&&Stats::observation(NAN,1000,1,1)===null,'Invalid measurements withheld');
check(Stats::observation(1000,1000,0,0)['duration']===0,'Real zero retained');
check(Stats::memoryLimit('256M')===268435456&&Stats::memoryLimit('-1')===-1&&Stats::memoryLimit('bad')===-2,'Same-request memory limit');
check(count(Stats::LANES)*(Stats::SLOTS+1)===91,'Fixed 91 rows');
$db=new class {
    public $prefix='fixture_'; public $last_error='';public $log=array();public $busy=false;public $fail=false;public $hidden=false;
    public function prepare($sql,...$params){
        if(count($params)===1&&is_array($params[0]))$params=$params[0];
        $this->log[]=array($sql,$params);
        return $sql;
    }
    public function suppress_errors($v){$old=$this->hidden;$this->hidden=$v;return $old;}
    public function get_var($sql){if(strpos($sql,'GET_LOCK')!==false)return $this->busy?'0':'1';return '1';}
    public function query($sql){$this->log[]=array('write',$sql);return $this->fail?false:1;}
};
$sql=Stats::statement($db,0,$o);
check(is_string($sql)&&strpos($sql,'INSERT INTO '.chr(96).'fixture_uibms_wpi_php_stats'.chr(96))===0,'Fixed safe table');
check(substr_count($sql,'%d')===36,'Exactly two rows of 18 numeric fields');
$params=$db->log[0][1];check($params[1]===3&&$params[19]===12&&$params[20]===0,'Recent slot and fixed lifetime slot');
check(strpos($sql,'VALUES(bucket)>bucket')!==false&&strpos($sql,'n<100000')!==false,'Late writer and capacity guards');
check(strpos($sql,'bucket=IF')>strpos($sql,'duration_sum=IF'),'Update bucket after all fields');
check(Stats::statement($db,7,$o)===null&&Stats::statement($db,0,array('at'=>1))===null,'Invalid input rejected');
$db->log=array();$db->busy=true;check(Stats::record($db,0,$o)==='busy','Skip competing writer');
check(count(array_filter($db->log,static function($x){return $x[0]==='write';}))===0&&!$db->hidden,'No write on lock contention');
$db->busy=false;$db->log=array();check(Stats::record($db,0,$o)==='recorded','One locked write');
check(count(array_filter($db->log,static function($x){return $x[0]==='write';}))===1&&strpos(end($db->log)[0],'RELEASE_LOCK')!==false&&!$db->hidden,'Release lock and restore errors');
$db->fail=true;check(Stats::record($db,0,$o)==='unavailable'&&!$db->hidden,'Fail closed and release');
$db->prefix='unsafe;';check(Stats::statement($db,0,$o)===null,'Invalid table prefix');
echo "PASS: POL-03 passive PHP observation, category, fixed-cap SQL, zero, invalid inputs, advisory contention, single statement and failure contracts.\n";
