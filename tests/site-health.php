<?php
// Isolated contracts. No live WordPress, network or database access.
define('ABSPATH', dirname(__DIR__).'/');
$allowed=true; $hooks=array(); $executed=0; $behavior='good'; $multisite=false; $super=false;
define('WP_CONTENT_DIR','/var/www/example/wp-content');
define('WP_PLUGIN_DIR','/var/www/example/wp-content/plugins');
define('WP_DEBUG_LOG','/var/log/SECRET-debug.log');
define('DB_PASSWORD','SECRET_PASSWORD');
function is_multisite(){return $GLOBALS['multisite'];}
function is_super_admin(){return $GLOBALS['super'];}
function home_url($path=''){return 'https://example.test/';}
function wp_login_url($path=''){return 'https://example.test/wp-login.php';}
function content_url($path=''){return 'https://example.test/wp-content';}
function wp_get_upload_dir(){return array('baseurl'=>'https://example.test/wp-content/uploads','basedir'=>'/var/www/example/wp-content/uploads','error'=>false);}
function get_theme_root(){return '/var/www/example/wp-content/themes';}
function get_stylesheet_directory(){return '/var/www/example/wp-content/themes/example';}
function wp_using_ext_object_cache(){return false;}
$wpdb=(object)array('charset'=>'utf8mb4','collate'=>'utf8mb4_unicode_ci','dbuser'=>'SECRET_USER','dbhost'=>'SECRET_HOST','dbname'=>'SECRET_DB');
function current_user_can($cap) { return $GLOBALS['allowed'] && in_array($cap,array('manage_options','view_site_health_checks'),true); }
function get_transient($key){return $GLOBALS['cached']??false;}
function __($s,$domain) { return $s; }
function wp_strip_all_tags($s,$breaks=false) { return strip_tags($s); }
function number_format_i18n($v,$n=0) { return number_format($v,$n); }
function size_format($v,$n=0) { return number_format($v/1048576,$n).' MB'; }
function wp_parse_url($u) { return parse_url($u); }
function admin_url() { return 'https://example.test/wp-admin/'; }
function site_url($path) { return 'https://example.test/'.$path; }
function rest_url($path) { if($GLOBALS['behavior']==='unsafe_url'){return 'https://example.test/wp-json/?token=SECRET_TOKEN';} if($GLOBALS['behavior']==='plain_rest'){return 'https://example.test/?rest_route=/';} return ($GLOBALS['behavior']==='cross'?'https://other.invalid/':'https://example.test/').'wp-json/'.$path; }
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
$allowed=true;$info=SiteInformation::collect();
$index=array_column($info,null,'key');
expect(count($index['wp-plugins-active']['rows'])===50&&$index['wp-plugins-active']['limited'],'Selected capped native Info');
expect(strpos(json_encode($info),'SECRET')===false,'Private and unapproved info excluded, including debug log path and DB identifiers');
expect($hooks===array(),'Info filters restored');
expect(isset($index['wp-site-links'],$index['wp-installation'],$index['wp-directories'],$index['wp-php-runtime'],$index['wp-php-limits'],$index['wp-php-extensions'],$index['wp-db-encoding']),'Expanded local information');
expect(array_column($index['wp-site-links']['rows'],1,2)['home_url']==='https://example.test/','Current-site address from native API');
expect(array_column($index['wp-installation']['rows'],1,2)['wordpress_path']===ABSPATH,'Installation path is actual ABSPATH');
expect(array_column($index['wp-php-runtime']['rows'],1,2)['php_version']===PHP_VERSION,'Actual local runtime version');
expect(array_column($index['wp-db-encoding']['rows'],1,2)['charset']==='utf8mb4','Current site connection encoding');
$groups=SiteInformation::groups($info);
expect(array_column($groups,'id')===array('wordpress','themes','plugins','php','database','server','media','configuration','filesystem'),'Nine independent category ordering');
expect($groups[2]['count']===50&&$groups[2]['sections'][0]['limited'],'Displayed count not total inventory');
expect(array_sum(array_column($groups,'count'))===array_sum(array_map(static function($section){return count($section['rows']);},$info)),'All selected information retained in groups');
expect(SiteInformation::groups(array())===array(),'No fabricated empty summary');
expect(strpos(json_encode($groups),'SECRET')===false,'Presentation does not recover excluded fields');
$multisite=true;$super=false;$info=SiteInformation::collect();$index=array_column($info,null,'key');
expect(!isset($index['wp-installation'])&&!isset($index['wp-directories'])&&!isset($index['wp-php-files']),'Ordinary multisite administrators cannot see shared host paths');
$super=true;$index=array_column(SiteInformation::collect(),null,'key');expect(isset($index['wp-installation'],$index['wp-directories']),'Super admin can see approved locations');
$multisite=false;$super=false;$behavior='unsafe_url';$index=array_column(SiteInformation::collect(),null,'key');
expect(!isset(array_column($index['wp-site-links']['rows'],1,2)['rest_url'])&&strpos(json_encode($index),'SECRET_TOKEN')===false,'Reject URL query tokens');
$behavior='plain_rest';$index=array_column(SiteInformation::collect(),null,'key');expect(array_column($index['wp-site-links']['rows'],1,2)['rest_url']==='https://example.test/?rest_route=/','Public REST routing query accepted');
$behavior='good';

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
