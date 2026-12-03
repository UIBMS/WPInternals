<?php
// Isolated contracts. No live WordPress, network or database access.
define('ABSPATH', dirname(__DIR__).'/');
$allowed=true; $hooks=array(); $executed=0; $behavior='good';
function current_user_can($cap) { return $GLOBALS['allowed'] && in_array($cap,array('manage_options','view_site_health_checks'),true); }
function get_transient($key){return $GLOBALS['cached']??false;}
function __($s,$domain) { return $s; }
function wp_strip_all_tags($s,$breaks=false) { return strip_tags($s); }
function number_format_i18n($v,$n=0) { return number_format($v,$n); }
function size_format($v,$n=0) { return number_format($v/1048576,$n).' MB'; }
function wp_parse_url($u) { return parse_url($u); }
function admin_url() { return 'https://example.test/wp-admin/'; }
function site_url($path) { return 'https://example.test/'.$path; }
function rest_url($path) { return ($GLOBALS['behavior']==='cross'?'https://other.invalid/':'https://example.test/').'wp-json/'.$path; }
function add_query_arg($args,$url) { return $url.'?'.http_build_query($args); }
function add_filter($hook,$callback,$priority,$accepted) { $GLOBALS['hooks'][$hook]=array($callback,$accepted); }
function remove_filter($hook,$callback,$priority) { if($GLOBALS['hooks'][$hook][0]===$callback){unset($GLOBALS['hooks'][$hook]);} }
class WP_Error { public function __construct(...$args) {} }
class WP_Site_Health {
    public static function get_instance() { return new self(); }
    private function reply($test,$target=null) {
        ++$GLOBALS['executed'];
        $schedule=$GLOBALS['hooks']['pre_schedule_event'][0];
        expect($schedule(null,(object)array('hook'=>'wp_site_health_scheduled_check'))===false,'No new native scheduled event');
        if($target!==null) {
            $args=$GLOBALS['hooks']['http_request_args'][0];$guard=$GLOBALS['hooks']['pre_http_request'][0];
            $a=$args(array('redirection'=>5,'sslverify'=>false,'timeout'=>10,'cookies'=>array('secret'=>'cookie')),$target);
            expect($a['timeout']===3&&$a['redirection']===0&&$a['sslverify']===true&&$a['limit_response_size']===1048576,'Bounded HTTP policy');
            if($target==='https://api.wordpress.org'){expect($a['cookies']===array(),'No external auth cookies');}
            $pre=$guard($GLOBALS['behavior']==='intercepted'?array():false,$a,$target);
            if($GLOBALS['behavior']==='second') { expect($guard(false,$a,$target) instanceof WP_Error,'Second request blocked'); }
        }
        return array('test'=>$test,'status'=>in_array($GLOBALS['behavior'],array('critical','recommended'),true)?$GLOBALS['behavior']:'good','description'=>'SECRET_ERROR_VALUE','actions'=>'<script>do not retain</script>');
    }
    public function get_test_rest_availability(){return $this->reply('rest_availability',add_query_arg(array('context'=>'edit'),rest_url('wp/v2/types/post')));}
    public function get_test_loopback_requests(){return $this->reply('loopback_requests',site_url('wp-cron.php'));}
    public function get_test_dotorg_communication(){return $this->reply('dotorg_communication','https://api.wordpress.org');}
    public function get_test_scheduled_events(){return $this->reply('scheduled_events');}
    public function get_test_ssl_support(){return $this->reply('ssl_support');}
}
class WP_Debug_Data {
    public static function debug_data() {
        ++$GLOBALS['executed'];
        $guard=$GLOBALS['hooks']['pre_http_request'][0];expect($guard(false) instanceof WP_Error,'Info refresh blocks WP HTTP API');
        return array('wp-core'=>array('fields'=>array('version'=>array('label'=>'Version','value'=>'7.1.5'),'site_language'=>array('label'=>'Language','value'=>'en_US'),'timezone'=>array('label'=>'Private value','value'=>'SECRET','private'=>true),'unexpected'=>array('label'=>'Credential','value'=>'SECRET'))),'wp-database'=>array('fields'=>array('server_version'=>array('label'=>'Database version','value'=>'10.11.20'),'database_user'=>array('label'=>'User','value'=>'SECRET'),'database_host'=>array('label'=>'Host','value'=>'SECRET'))),'third_party'=>array('fields'=>array('token'=>array('label'=>'Token','value'=>'SECRET'))),'wp-plugins-active'=>array('fields'=>array_fill(0,51,array('label'=>'Plugin','value'=>'Version 1.0'))));
    }
}
function expect($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL: $msg\n");exit(1);}}
require dirname(__DIR__).'/wp-internals/src/Diagnostics/SiteHealth.php';
require dirname(__DIR__).'/wp-internals/src/Admin/SiteInformation.php';
require dirname(__DIR__).'/wp-internals/src/Admin/EvidenceText.php';
require dirname(__DIR__).'/wp-internals/src/Admin/HealthText.php';
use UIBMS\WPInternals\Diagnostics\SiteHealthCheck;
use UIBMS\WPInternals\Diagnostics\Registry;
use UIBMS\WPInternals\Diagnostics\Runner;
use UIBMS\WPInternals\Admin\SiteInformation;
use UIBMS\WPInternals\Admin\EvidenceText;
foreach (SiteHealthCheck::METHODS as $id=>$method) {
 $f=(new SiteHealthCheck($id))->run()->data();
 expect(in_array($f['status'],array('healthy','information'),true),$id.' normalized');
 expect(strpos(json_encode($f),'SECRET')===false&&strpos(json_encode($f),'<script>')===false,'No raw native descriptions');
 expect($hooks===array(),'Scoped filters restored');
}
$behavior='critical';expect((new SiteHealthCheck('health.scheduled_events'))->run()->data()['status']==='not_verified','Unknown schedule not falsely critical');
expect((new SiteHealthCheck('health.rest_availability'))->run()->data()['status']==='critical','Native critical preserved');
$behavior='recommended';expect((new SiteHealthCheck('health.loopback_requests'))->run()->data()['status']==='warning','Native recommendation mapped');
foreach(array('intercepted','second') as $behavior){expect((new SiteHealthCheck('health.rest_availability'))->run()->data()['status']==='not_verified','No fabricated live result');}
$behavior='cross';$before=$executed;expect((new SiteHealthCheck('health.rest_availability'))->run()->data()['status']==='restricted'&&$executed===$before,'Cross-origin refused before call');
$behavior='good';$allowed=false;$before=$executed;expect((new SiteHealthCheck('health.rest_availability'))->run()->data()['status']==='restricted'&&SiteInformation::collect()===array()&&$executed===$before,'Unauthorized access denied before collection');
$allowed=true;$info=SiteInformation::collect();expect(count($info)===3&&count($info[2]['rows'])===50&&$info[2]['limited'],'Selected capped native Info');expect(strpos(json_encode($info),'SECRET')===false,'Private and unapproved info excluded');expect($hooks===array(),'Info filters restored');
$overview=SiteInformation::overview($info);
expect($overview===array(array('WordPress version','7.1.5'),array('Database version','10.11.20')),'Only available approved summary fields');
$groups=SiteInformation::groups($info);
expect(count($groups)===3&&$groups[0]['title']==='WordPress'&&$groups[1]['title']==='Hosting and database'&&$groups[2]['title']==='Themes and plugins','Semantic group ordering');
expect($groups[2]['count']===50&&$groups[2]['sections'][0]['limited'],'Displayed count not total inventory');
expect(array_sum(array_column($groups,'count'))===array_sum(array_map(static function($section){return count($section['rows']);},$info)),'All selected information retained in groups');
expect(SiteInformation::overview(array())===array()&&SiteInformation::groups(array())===array(),'No fabricated empty summary');
expect(strpos(json_encode(array($overview,$groups)),'SECRET')===false,'Presentation does not recover excluded fields');

$e=EvidenceText::rows(array('check_id'=>'core.connectivity','evidence'=>'{"rest_url_available":true,"site_health_available":true}'));
expect($e[0][1]==='Available'&&$e[1][1]==='Available'&&$e[2][1]==='Not tested by this check','Connectivity semantics');
$e=EvidenceText::rows(array('check_id'=>'runtime.memory','evidence'=>'{"php_memory_bytes":268435456,"wp_memory_bytes":-1,"unknown_token":12}'));
expect(count($e)===2&&$e[0][1]==='256.0 MB'&&$e[1][1]==='Unlimited by this setting','Bytes and unknown evidence');
$e=EvidenceText::rows(array('check_id'=>'runtime.php_version','evidence'=>'{"php_version_id":80428}'));expect($e[0][1]==='8.4.28','Version formatting');
$r=new Registry();$r->add(new SiteHealthCheck('health.rest_availability'));$r->add(new SiteHealthCheck('health.ssl_support'));
try{Runner::execute($r,array('health.ssl_support'),static function(){return 0;},false,true);expect(false,'Extended budget only explicit network');}catch(InvalidArgumentException $e){}
expect(count(Runner::execute($r,array('health.rest_availability'),static function(){return 0;},false,true))===1,'One native network check allowed');
$cached='{"good":"14","recommended":2,"critical":1}';expect(\UIBMS\WPInternals\Admin\HealthText::cachedSummary()===array('good'=>14,'recommended'=>2,'critical'=>1),'Cached summary counts');
$cached='{"good":-1,"recommended":2,"critical":0}';expect(\UIBMS\WPInternals\Admin\HealthText::cachedSummary()===null,'Invalid cached summary unavailable');
echo "PASS: native status mapping, privacy, permissions, same-origin HTTPS, timeout/response cap, request interception, scoped filters, info selection and evidence formatting.\n";
