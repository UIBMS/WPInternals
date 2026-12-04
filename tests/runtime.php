<?php
// Local contract tests, no WordPress server or credentials.
define('ABSPATH', dirname(__DIR__).'/');
require dirname(__DIR__).'/wp-internals/src/Diagnostics/Engine.php';
require dirname(__DIR__).'/wp-internals/src/Diagnostics/Runtime.php';
use UIBMS\WPInternals\Diagnostics\RuntimeDiagnostics as R;
use UIBMS\WPInternals\Diagnostics\Lifecycle as L;
use UIBMS\WPInternals\Diagnostics\RuntimeCheck;
use UIBMS\WPInternals\Diagnostics\Registry;
use UIBMS\WPInternals\Diagnostics\Runner;
use UIBMS\WPInternals\Diagnostics\Finding;
function ok($c,$m){if(!$c){fwrite(STDERR,'FAIL: '.$m.PHP_EOL);exit(1);}}
function day($s){return new DateTimeImmutable($s,new DateTimeZone('UTC'));}
function get_bloginfo($key){return '7.1.5';}
foreach(array('128M'=>134217728,'1g'=>1073741824,'512K'=>524288,'0'=>0,'4096'=>4096) as $in=>$out){ok(R::bytes($in)===$out,'Byte parser '.$in);}
foreach(array(false,null,'1T','1.5M','-2','128M junk','999999999999999G','9223372036854775808') as $bad){ok(R::bytes($bad)===null,'Invalid bytes rejected');}
ok(R::bytes('-1',true)===-1&&R::bytes('-1')===null,'Explicit unlimited interpretation');
foreach(array(70433=>'runtime_php_eol',80030=>'runtime_php_eol',80134=>'runtime_php_eol',80235=>'runtime_php_near_eol',80337=>'runtime_php_security_only',80428=>'runtime_php_active',80513=>'runtime_php_active',80600=>'runtime_php_active',80700=>'runtime_lifecycle_unknown') as $v=>$code){ok(L::php($v,day('2026-12-03'))[1]===$code,'PHP lifecycle '.$v);}
ok(L::php(80235,day('2026-12-31'))[1]==='runtime_php_near_eol'&&L::php(80235,day('2027-01-01'))[1]==='runtime_php_eol','Inclusive security end');
ok(L::php(80428,day('2027-01-01'))[1]==='runtime_php_security_only','Active support boundary');
ok(L::php(80513,day('2026-12-02'))[1]==='runtime_reference_stale'&&L::php(80513,day('2027-06-02'))[1]==='runtime_reference_stale','Reference clock and expiry');
ok(L::database(array('major'=>10,'minor'=>6,'mariadb_reported'=>true),day('2026-12-03'))[1]==='runtime_mariadb_eol','MariaDB community EOL');
ok(L::database(array('major'=>10,'minor'=>11,'mariadb_reported'=>true),day('2026-12-03'))[1]==='runtime_mariadb_maintained','MariaDB maintained');
ok(L::database(array('major'=>8,'minor'=>0,'mariadb_reported'=>false),day('2026-12-03'))[1]==='runtime_database_below_baseline','MySQL-compatible baseline only');
ok(L::database(array('major'=>8,'minor'=>4,'mariadb_reported'=>false),day('2026-12-03'))[1]==='runtime_database_vendor_unknown','Vendor not inferred');
class FixtureDB {public $prefix='test_'; public $last_error=''; public $queries=0; public $suppressed=false; public $value='10.11.20-MariaDB';
 public function __get($key){return $this->prefix.$key;}
 public function suppress_errors($v){$old=$this->suppressed;$this->suppressed=$v;return $old;}
 public function get_var($sql){ok($sql==='SELECT VERSION()','Only version read');++$this->queries;return $this->value;}}
$db=new FixtureDB();$reg=new Registry();$reg->add(new RuntimeCheck());foreach(R::IDS as $id){$reg->add(new R($id,$db));}
$ids=array_merge(array(RuntimeCheck::ID),R::IDS);$r=Runner::execute($reg,$ids,function()use($db){return $db->queries;});
ok(count($r)===7&&$db->queries===1&&!$db->suppressed,'Seven bounded checks, one SQL read, mode restored');
foreach($r as $i=>$f){$d=$f->data();ok($d['check_id']===$ids[$i]&&Finding::fromRow($d)->data()===$d,'Stable numeric/boolean evidence contract');ok(!in_array($d['code'],array('check_failed','budget_exhausted'),true),'No runtime failure: '.$d['check_id']);}
$ext=json_decode($r[2]->data()['evidence'],true);ok(array_keys($ext)===R::EXTENSIONS,'Exact extension allowlist');foreach($ext as $k=>$v){ok(is_bool($v)&&$v===extension_loaded($k),'Actual extension observation');}
$db->value='invalid private host detail';$f=(new R('runtime.database_advisor',$db))->run()->data();ok($f['code']==='runtime_database_unknown'&&$f['evidence']==='{}','Invalid version remains private');
echo "PASS: DIA-05 lifecycle dates, stale/unknown reference, numeric limits, extension allowlist, seven bounded measurements and one DB read.\n";
