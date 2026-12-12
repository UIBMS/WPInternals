<?php
/** POL-05: explicit route, strict allowlist, native query budget and restricted fallback. */
define('ABSPATH',dirname(__DIR__).'/');
define('ARRAY_A','ARRAY_A');
define('NONCE_KEY',str_repeat('k',48));
define('NONCE_SALT',str_repeat('s',48));
function current_user_can($cap){return $GLOBALS['allowed']&&in_array($cap,array('manage_options','view_site_health_checks'),true);}
function is_multisite(){return $GLOBALS['multi'];}
function is_super_admin(){return $GLOBALS['super'];}
function nocache_headers(){}
function wp_verify_nonce($n,$a){return $n==='fixture'&&$a==='wpi_database_observation';}
function wp_send_json_error($data,$status){throw new RuntimeException($data['code'],$status);}
function wp_send_json_success($data){$GLOBALS['response']=$data;}
require ABSPATH.'wp-internals/src/Admin/Menu.php';
require ABSPATH.'wp-internals/src/Admin/DatabaseTaskManager.php';
require ABSPATH.'wp-internals/src/Diagnostics/DatabasePerformance.php';
use UIBMS\WPInternals\Admin\DatabaseTaskManager as UI;
use UIBMS\WPInternals\Diagnostics\DatabasePerformance as Collector;
function dbp($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
class wpdb {
    public $last_error='',$queries=array(),$suppressed=false,$denied=false,$failed=false;
    public function suppress_errors($v){$old=$this->suppressed;$this->suppressed=$v;return $old;}
    public function get_var($sql){
        $this->queries[]=$sql;dbp($sql==='SELECT 1','Only fixed latency probe');
        $this->last_error=$this->failed?'PRIVATE_ERROR':'';
        return $this->failed?null:'1';
    }
    public function get_results($sql,$mode){
        $this->queries[]=$sql;dbp($mode===ARRAY_A,'Array rows only');
        $vars=strpos($sql,'SHOW GLOBAL VARIABLES WHERE Variable_name IN (')===0;
        dbp($vars||strpos($sql,'SHOW GLOBAL STATUS WHERE Variable_name IN (')===0,'Fixed allowlisted metadata query');
        $names=$vars?Collector::VARIABLES:Collector::STATUS;
        $expected='SHOW GLOBAL '.($vars?'VARIABLES':'STATUS').' WHERE Variable_name IN ('.implode(',',array_map(static function($x){return "'".$x."'";},$names)).')';
        dbp($sql===$expected,'Exact query names; no arbitrary SQL');
        $this->last_error=$this->denied?'PRIVATE_ERROR':'';
        if($this->denied)return null;
        $map=$vars?array('max_connections'=>'151','long_query_time'=>'2.000000','innodb_buffer_pool_size'=>'134217728',
            'hostname'=>'PRIVATE_HOST','port'=>'3306','server_id'=>'1','version'=>'8.4.0','server_uuid'=>'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'):
            array('Questions'=>'1234','Threads_connected'=>'3','Threads_running'=>'1','Slow_queries'=>'0','Uptime'=>'100',
            'Uptime_since_flush_status'=>'50','Innodb_buffer_pool_pages_total'=>'8192','Innodb_buffer_pool_pages_free'=>'1024');
        $rows=array();foreach($map as $k=>$v)$rows[]=array('Variable_name'=>$k,'Value'=>$v);return $rows;
    }
}
$allowed=false;$multi=false;$super=false;$wpdb=new wpdb();
$_GET=array('page'=>'wp-internals','wpi_view'=>'database');$_POST=array();$_SERVER['REQUEST_METHOD']='POST';$_SERVER['HTTP_X_WPI_DATABASE_NONCE']='fixture';
$deny=static function($status){try{UI::handle();throw new LogicException('Expected denial');}catch(RuntimeException $e){dbp($e->getCode()===$status,'Expected '.$status.', got '.$e->getCode());}};
$deny(403);$allowed=true;$multi=true;$deny(403);$super=true;
$_SERVER['REQUEST_METHOD']='GET';$deny(405);$_SERVER['REQUEST_METHOD']='POST';
$_SERVER['HTTP_X_WPI_DATABASE_NONCE']='bad';$deny(403);$_SERVER['HTTP_X_WPI_DATABASE_NONCE']='fixture';
$_POST=array('sql'=>'DROP TABLE');$deny(400);$_POST=array();
$_GET['wpi_view']='core';$deny(400);$_GET['wpi_view']='database';dbp(!$wpdb->queries,'Denied routes never query');
UI::handle();$s=$response['sample'];
dbp($response['version']===\UIBMS\WPInternals\Admin\Menu::VERSION&&$s['state']==='observed'&&isset($s['latency_ms']),'Native read-only sample envelope');
dbp(count($wpdb->queries)===3&&!$wpdb->suppressed,'Three reads and restored error setting');
dbp($s['status']['slow_queries']===0.0&&$s['status']['questions']===1234.0&&!isset($s['status']['aborted_connects']),'Genuine zero and absent counter distinct');
dbp($s['limits']['max_connections']===151.0&&strlen($s['server_token'])===64&&!preg_match('/PRIVATE|hostname|server_id|server_uuid|8\.4\.0/',json_encode($s)),'No raw identifiers or error text');
$wpdb->queries=array();$wpdb->denied=true;$partial=Collector::collect($wpdb);
dbp($partial['state']==='partial'&&isset($partial['latency_ms'])&&!$partial['status']&&!$partial['limits']&&count($wpdb->queries)===3&&!$wpdb->suppressed,'Restricted status preserves measured latency only');
$wpdb->failed=true;$wpdb->queries=array();$unavailable=Collector::collect($wpdb);
dbp($unavailable['state']==='unavailable'&&!isset($unavailable['latency_ms'])&&count($wpdb->queries)===1,'Failed probe stops further queries');
$custom=new class extends wpdb {};
dbp(Collector::collect($custom)['state']==='unsupported'&&!$custom->queries,'Custom routing not queried');
foreach(array('-1','1.2','1e9','9007199254740992','PRIVATE',null,true) as $v)dbp(Collector::integer($v)===null,'Invalid or unsafe counter rejected');
$a=Collector::normalize(array('questions'=>'1','unexpected'=>'PRIVATE','slow_queries'=>'0'),array('hostname'=>'private','port'=>'3306','server_id'=>'1','version'=>'v1'),'secret');
$b=Collector::normalize(array(),array('hostname'=>'different','port'=>'3306','server_id'=>'1','version'=>'v1'),'secret');
dbp($a['server_token']!==$b['server_token']&&$a['status']['slow_queries']===0.0&&!isset($a['status']['unexpected']),'Server identity changes and fixed counters');
dbp(!isset(Collector::normalize(array(),array('hostname'=>'private'),'secret')['server_token']),'No unverifiable server token');
echo "PASS: POL-05 database observation permissions, exact read-only query budget, partial data, numeric bounds, identity and privacy.\n";
