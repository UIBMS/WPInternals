<?php
// Render exact plugin UI against deterministic, clearly synthetic snapshots.
$mode=$argv[1]??'empty';
$sample=(int)($argv[2]??0);
define('ABSPATH',dirname(__DIR__).'/');
function current_user_can($cap){return true;}
function is_multisite(){return false;}
function is_super_admin(){return true;}
function __($s,$d){return $s;}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function esc_url($s){return esc_html($s);}
function number_format_i18n($v,$n=0){return number_format($v,$n);}
function admin_url($p){return 'https://example.invalid/wp-admin/'.$p;}
function wp_nonce_field($a,$n,$r){echo '<input type="hidden" name="'.esc_html($n).'" value="fixture-nonce">';}
require ABSPATH.'wp-internals/src/Admin/Infrastructure.php';
use UIBMS\WPInternals\Admin\Infrastructure as UI;
use UIBMS\WPInternals\Diagnostics\Infrastructure as C;
use UIBMS\WPInternals\Admin\InfrastructureSettings as S;
$format=$argv[3]??'page';
$prefs=S::defaults();$prefs['live']=$format==='live';if($format==='missing-open')$prefs['missing_open']=true;
$s=array();
if(in_array($mode,array('sample','vps','limited','cache-unlimited','cache-zero','scope-high','scope-cgroup-high'),true)){
    $s=array('time'=>'2026-12-03 12:00:'.str_pad((string)($sample%60),2,'0',STR_PAD_LEFT).' UTC','os'=>'Linux','php'=>'8.4.28','web'=>'LiteSpeed','sapi'=>'litespeed','php_limit'=>'512M','php_peak'=>33554432,'cg_visible'=>in_array($mode,array('sample','scope-cgroup-high'),true),
        'cache'=>array('external'=>true,'dropin'=>true,'redis'=>true,'predis'=>false,'memcached'=>false,'memcache'=>false,'apcu'=>true,'opcache'=>true,'integration'=>array('Redis Object Cache'),'op_scripts'=>1240,'op_hits'=>97.2,'op_memory'=>C::metric('PHP OPcache instance','fixture',42*1048576,128*1048576,32.8125)));
    if(in_array($mode,array('sample','cache-unlimited','cache-zero'),true)){
        $s['cache']+=C::opcacheMeasurements(array('memory_usage'=>array('used_memory'=>40*1048576,'free_memory'=>86*1048576,'wasted_memory'=>2*1048576),'opcache_statistics'=>array('num_cached_scripts'=>1240,'num_cached_keys'=>1270,'max_cached_keys'=>16229,'hits'=>972,'misses'=>28,'oom_restarts'=>0,'hash_restarts'=>0,'manual_restarts'=>0),'restart_pending'=>false,'restart_in_progress'=>false,'cache_full'=>false,'jit'=>array('enabled'=>true,'on'=>false)));
        $s['cache']['services']=array('redis'=>array('status'=>'stats_partial','connection'=>'verified','authentication'=>'verified','sections'=>array('server'=>'reported','memory'=>'partial','stats'=>'partial','clients'=>'reported','keyspace'=>'reported'),'time'=>$s['time'],'latency'=>0.42,'stats'=>array('engine'=>'Redis-compatible','version'=>'7.0.15','memory'=>18*1048576,'limit'=>256*1048576,'hits'=>972,'misses'=>28,'items'=>420,'with_expiry'=>140,'evictions'=>0,'clients'=>3,'uptime'=>86400,'peak'=>24.6*1048576,'fragmentation'=>1.23,'ops'=>46,'blocked'=>0,'input_kbps'=>2.4,'output_kbps'=>1.8)),'memcached'=>array('status'=>'connected','time'=>$s['time'],'latency'=>0.53,'stats'=>array('engine'=>'Memcached','version'=>'1.6.25','memory'=>24*1048576,'limit'=>128*1048576,'hits'=>850,'misses'=>150,'items'=>1200,'evictions'=>0,'clients'=>4,'uptime'=>86400,'reclaimed'=>2,'total_items'=>1450)));
        if($mode==='cache-unlimited')$s['cache']['services']['redis']['stats']['limit']=0;
        if($mode==='cache-zero'){
            foreach(array('hits','misses','items','with_expiry') as $key)$s['cache']['services']['redis']['stats'][$key]=0;
            $s['cache']['op_details']['hits']=0;$s['cache']['op_details']['misses']=0;
        }
    }
    if($mode!=='limited'){
        $s['cpu']=C::metric('Visible OS','fixture',null,null,44.0+$sample);
        $s['memory']=C::metric('Visible OS','fixture',410*1048576,2*1073741824,20.0);
        $s['disk']=C::metric('WordPress filesystem','fixture',7.2*1073741824,20*1073741824,36.0);
        $s['swap']=C::metric('Visible OS','fixture',0,0,null,'not_configured');
        $s['load']=array(.84,.72,.69);$s['cores']=4;$s['uptime']=604800;
        $s['network']=array(800000,300000);
        if($mode==='sample'){
            $s['cg_cpu']=C::metric('Current cgroup','fixture',.88+$sample/100,2,44.0+$sample);
            $s['cg_memory']=C::metric('Current cgroup','fixture',410*1048576,2*1073741824,20.0);
            $s['cg_processes']=C::metric('Current cgroup','fixture',3,20,15.0);
            $s['io']=array(2.4*1048576,31.0);$s['throttles']=12;
        }
        if(in_array($mode,array('scope-high','scope-cgroup-high'),true)){
            $s['cpu']=C::metric('Visible OS','fixture',null,null,88.0);
            $s['memory']=C::metric('Visible OS','fixture',90*1073741824,100*1073741824,90.0);
            $s['disk']=C::metric('WordPress filesystem','fixture',90*1073741824,100*1073741824,90.0);
            $s['cores']=32;
            if($mode==='scope-cgroup-high'){
                $s['cg_cpu']=C::metric('Current cgroup','fixture',1.7,2,85.0);
                $s['cg_memory']=C::metric('Current cgroup','fixture',.9*1073741824,1073741824,90.0);
            }
        }
        if($format==='storage'||$format==='page') $s['survey']=array('files'=>142,'entries'=>200,'partial'=>true,'categories'=>array(
            'uploads'=>array('bytes'=>3.2*1073741824,'files'=>100,'state'=>'partial'),
            'plugins'=>array('bytes'=>.5*1073741824,'files'=>42,'state'=>'reported'),
            'cache'=>array('bytes'=>0,'files'=>0,'state'=>'not_measured')));
    }
}
if(in_array($format,array('full','fast','storage'),true)){echo json_encode(array('success'=>true,'data'=>UI::payload($s,$format,S::defaults())),JSON_THROW_ON_ERROR);exit;}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Infrastructure fixture</title><link rel="stylesheet" href="wp-internals/assets/css/uibms.scoped.min.css"><link rel="stylesheet" href="wp-internals/assets/css/uibms-custom.css"><link rel="stylesheet" href="wp-internals/assets/css/admin.css"><style>body{margin:0;background:#f0f0f1;font:13px system-ui,sans-serif}.wrap{margin:20px}.fixture{padding:10px 20px;color:#535353;font-size:13px}@media(max-width:480px){.wrap{margin:8px}}</style></head><body><p class="fixture">WP Internals infrastructure &middot; Synthetic fixture, not live data</p><div class="wrap"><div id="wpi-dashboard" class="stack" data-uibms data-theme="light" data-palette="custom" data-density="compact" data-shape="sharp" data-border="subtle" data-shadow="default" data-typography="default" data-effects="minimal" data-material="default"><header class="wpi-header panel"><div class="wpi-identity"><span class="wpi-brand">W</span><div><h1>WP Internals</h1><p>Website intelligence by UIBMS</p></div></div><div class="wpi-header-meta">Read-only observability</div><nav class="wpi-nav" aria-label="WP Internals sections"><?php foreach(array('Overview','WordPress','Database','PHP','Site Health','Site information','Infrastructure','Findings','Settings') as $n):?><a href="#"<?php if($n===(in_array($mode,array('settings','settings-test'),true)?'Settings':'Infrastructure'))echo ' aria-current="page"';?>><?php echo esc_html($n);?></a><?php endforeach;?></nav></header><?php if($mode==='settings')S::workspace(S::defaults());elseif($mode==='settings-test')S::workspace(S::defaults(),'integrations',true,'Connection test completed.',array(),array('redis'=>array('status'=>'stats_partial','connection'=>'verified','authentication'=>'verified','sections'=>array('server'=>'reported','memory'=>'reported','stats'=>'reported','clients'=>'denied','keyspace'=>'timeout'),'stats'=>array('engine'=>'Redis-compatible','version'=>'7.0.15','memory'=>18*1048576,'limit'=>256*1048576,'hits'=>90,'misses'=>10,'evictions'=>0),'time'=>'2026-12-03 12:00:00 UTC','latency'=>0.42)));else UI::workspace($s,'overview',$mode!=='denied',$prefs);?></div></div><script src="wp-internals/assets/js/infrastructure.js"></script></body></html>
