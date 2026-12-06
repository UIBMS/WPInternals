<?php
/** Native MySQL/MariaDB fixture. No access to non-disposable sites. */
if (!defined('ABSPATH')||getenv('WPI_DISPOSABLE_TEST_SITE')!=='yes')throw new RuntimeException('Disposable only');
require_once WP_PLUGIN_DIR.'/wp-internals/src/Monitoring/PhpStats.php';
use UIBMS\WPInternals\Monitoring\PhpStats as Stats;
Stats::excludeCurrent();
global $wpdb,$args;
$mode=$args[0]??'';
$user=get_user_by('login','ci_admin');if(!$user)throw new RuntimeException('Missing admin');
wp_set_current_user($user->ID);
function wpi_passive_expect($v,$msg){if(!$v)throw new RuntimeException($msg);}
$table=$wpdb->prefix.'uibms_wpi_php_stats';
if(!preg_match('/\A[A-Za-z0-9_]+\z/D',$table))throw new RuntimeException('Bad prefix');
$q=chr(96).$table.chr(96);
if($mode==='before'){
    wpi_passive_expect(Stats::configured()===0&&get_option(Stats::SCHEMA,false)===false,'Opt-in not inherited from personal defaults');
    wpi_passive_expect($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))===null,'No table creation on disabled requests');
    echo "PASS: passive monitoring inert before consent.\n";return;
}
if($mode==='cleanup'){
    wpi_passive_expect(Stats::configured()===0,'Disabled before fixture cleanup');
    wpi_passive_expect($wpdb->query('DROP TABLE '.$q)!==false,'Disposable table removed');
    delete_option(Stats::SCHEMA);
    return;
}
if($mode!=='exercise')throw new RuntimeException('Unknown test mode');
wpi_passive_expect(Stats::configured()===100,'Explicit native HTTP opt-in');
$base=intdiv(time(),300)*300;
$times=array();$before=$wpdb->num_queries;$memory=memory_get_usage();
for($i=13;$i>=0;--$i){
    $o=array('at'=>$base-$i*300,'duration'=>1000+$i*100,'memory'=>2097152,'peak'=>4194304,'limit'=>268435456);
    $started=hrtime(true);
    wpi_passive_expect(Stats::record($wpdb,5,$o)==='recorded','Native prepared aggregate upsert');
    $times[]=(hrtime(true)-$started)/1000000;
}
$queries=$wpdb->num_queries-$before;$delta=max(0,memory_get_usage()-$memory);sort($times);
wpi_passive_expect($queries===42,'Three native SQL statements per recorded observation');
wpi_passive_expect((int)$wpdb->get_var('SELECT COUNT(*) FROM '.$q.' WHERE lane=5')===13,'12 slots and one historical record');
$late=array('at'=>$base-12*300,'duration'=>99999,'memory'=>2097152,'peak'=>4194304,'limit'=>268435456);
wpi_passive_expect(Stats::record($wpdb,5,$late)==='recorded','Late observation does not replace newer slot');
$slot=intdiv($base,300)%12;
$r=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.$q.' WHERE lane=5 AND slot=%d',$slot),ARRAY_A);
wpi_passive_expect((int)$r['bucket']===intdiv($base,300)&&(int)$r['duration_max']===1000&&(int)$r['n']===1,'New slot retained');
$o=$late;$o['at']=$base;$o['duration']=3000;
wpi_passive_expect(Stats::record($wpdb,5,$o)==='recorded','Same bucket aggregation');
$r=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.$q.' WHERE lane=5 AND slot=%d',$slot),ARRAY_A);
wpi_passive_expect((int)$r['n']===2&&(int)$r['duration_sum']===4000&&(int)$r['duration_min']===1000&&(int)$r['duration_max']===3000,'Sum/count/min/max');
$record=$wpdb->get_row('SELECT * FROM '.$q.' WHERE lane=5 AND slot=12',ARRAY_A);
wpi_passive_expect((int)$record['duration_min']===1000&&(int)$record['duration_max']===99999&&(int)$record['duration_sum']===0,'Historical extrema only');
$other=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
$lock='wpi-p:'.substr(hash('sha256',DB_NAME.':'.$wpdb->prefix),0,58);
try{
    wpi_passive_expect((string)$other->get_var($other->prepare('SELECT GET_LOCK(%s,0)',$lock))==='1','Separate connection lock');
    wpi_passive_expect(Stats::record($wpdb,5,$o)==='busy','Competing writer does not wait');
}finally{$other->get_var($other->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
// A real sampled writer must not participate in or commit the application's transaction.
$temp=$wpdb->prefix.'wpi_passive_tx_fixture';
$t=chr(96).$temp.chr(96);
wpi_passive_expect($wpdb->query('CREATE TEMPORARY TABLE '.$t.' (n INT) ENGINE=InnoDB')!==false,'Create disposable transaction fixture');
wpi_passive_expect($wpdb->query('START TRANSACTION')!==false,'Application transaction');
try{
    wpi_passive_expect($wpdb->query('INSERT INTO '.$t.' VALUES (7)')!==false,'Uncommitted application row');
    $isolated=array('at'=>$base,'duration'=>42,'memory'=>2097152,'peak'=>4194304,'limit'=>268435456);
    $prior=$wpdb->num_queries;
    $started=hrtime(true);
    wpi_passive_expect(Stats::recordIsolated($wpdb,6,$isolated)==='recorded','Isolated sampled writer');
    printf("PASS: isolated selected observation including connection %.3f ms.\n",(hrtime(true)-$started)/1000000);
    wpi_passive_expect($wpdb->num_queries===$prior,'No sampled SQL on application connection');
}finally{$wpdb->query('ROLLBACK');}
wpi_passive_expect((int)$wpdb->get_var('SELECT COUNT(*) FROM '.$t)===0,'Application rollback remains intact');
wpi_passive_expect((int)$wpdb->get_var('SELECT COUNT(*) FROM '.$q.' WHERE lane=6 AND slot=12')===1,'Sample committed independently');
$wpdb->query('DROP TEMPORARY TABLE '.$t);
$report=Stats::report();
wpi_passive_expect($report['state']==='ready'&&count($report['recent'])<=84&&count($report['records'])<=7,'Bounded read-only report');
wpi_passive_expect((int)$wpdb->get_var('SELECT COUNT(*) FROM '.$q)<=91,'Fixed table cap');
printf("PASS: native aggregate storage, reuse, late observation, sums, extrema and contention; selected SQL path median %.3f ms, max %.3f ms, %d queries / 14 observations, retained PHP delta %d bytes (fixture only).\n",$times[7],max($times),$queries,$delta);
