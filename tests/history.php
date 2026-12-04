<?php
define('ABSPATH',dirname(__DIR__).'/');
require ABSPATH.'wp-internals/src/History/Service.php';
use UIBMS\WPInternals\History\Contract as C;
use UIBMS\WPInternals\History\Service as H;
use UIBMS\WPInternals\Diagnostics\Finding;
function he($ok,string $label): void {if(!$ok){fwrite(STDERR,"FAIL: $label\n");exit(1);}}
function hr(string $id,string $code,array $e,string $status='information',string $at='2026-12-04 12:00:00'): array {
    $method=strpos($id,'database.')===0?'database':(strpos($id,'runtime.')===0?'runtime':'site');
    $source=array('database'=>'wordpress_database','runtime'=>'php_runtime','site'=>'wordpress')[$method];
    return (new Finding($id,$status,$code,$source,$method,'limited',$e,$at))->data();
}
function hp(array $row,int $seq,string $lane='manual_web',string $sapi='fpm-fcgi',?string $method=null,?bool $complete=null): array {
    $method=$method??(strpos($row['check_id'],'database.')===0?'database':(strpos($row['check_id'],'runtime.')===0?'runtime':'core_local'));
    return C::point($row,str_pad(dechex($seq),32,'0',STR_PAD_LEFT),(string)$seq,$lane,$sapi,$method,1,$complete??C::complete($row,$method));
}
$ver=array('major'=>7,'minor'=>1,'patch'=>5,'stable_release'=>true,'fresh_update_metadata'=>true,'metadata_age_seconds'=>0);
$config=array('environment_code'=>4,'wp_debug'=>false,'debug_display'=>false,'debug_log'=>false,'wp_limit_bytes'=>0);
$tables=array('expected_tables'=>10,'visible_tables'=>10,'tables_with_size'=>10,'not_visible_tables'=>0,'unknown_engines'=>0,'unknown_collations'=>0,
    'estimated_data_index_bytes'=>1024.0,'non_innodb_tables'=>0,'collation_variants'=>1,'non_utf8mb4_tables'=>0);
$sample=array('sampled_rows'=>256,'sample_limit'=>256,'limit_reached'=>true);
$options=$sample+array('payload_bytes'=>4096.0,'largest_option_bytes'=>1024.0,'autoload_rows'=>1,'autoload_bytes'=>1024.0,'largest_autoload_bytes'=>1024.0,'autoload_selection_mask'=>15);
$transients=$sample+array('timeout_markers'=>0,'expired_markers'=>0,'external_object_cache'=>false);
$extensions=array_fill_keys(array('curl','dom','exif','fileinfo','gd','imagick','intl','json','mbstring','mysqli','openssl','sodium','xml','zip'),false);
$rows=array(
    hr('core.audit_version','core_no_update_reported',$ver),
    hr('core.audit_configuration','core_audit_configuration_observed',$config),
    hr('database.version','database_version_observed',array('major'=>8,'minor'=>4,'patch'=>0,'mariadb_reported'=>false)),
    hr('database.connection','database_connection_observed',array('successful'=>true,'round_trip_ms'=>0.0)),
    hr('database.tables','database_tables_observed',$tables),
    hr('database.options','database_options_observed',$options),
    hr('database.transients','database_transients_observed',$transients),
    hr('database.revisions','database_revisions_observed',$sample+array('revisions'=>0)),
    hr('runtime.php_version','runtime_version_observed',array('php_version_id'=>80400)),
    hr('runtime.lifecycle','runtime_php_active',array('php_version_id'=>80400,'reference_date'=>20261203,'security_end'=>20281231)),
    hr('runtime.extensions','runtime_extensions_observed',$extensions),
    hr('runtime.memory','runtime_memory_observed',array('php_memory_bytes'=>-1,'wp_memory_bytes'=>0,'wp_max_memory_bytes'=>268435456)),
    hr('runtime.request_limits','runtime_request_limits_observed',array('upload_bytes'=>0,'post_bytes'=>0,'execution_seconds'=>0,'input_variables'=>1000)),
    hr('runtime.wordpress','runtime_wordpress_versions',array('wp_major'=>7,'wp_minor'=>1,'wp_patch'=>5,'php_version_id'=>80400,'reference_date'=>20261203)),
    hr('runtime.database_advisor','runtime_mariadb_maintained',array('major'=>10,'minor'=>11,'patch'=>0,'mariadb_reported'=>true,'reference_date'=>20261203,'community_end'=>20280216))
);
he(count($rows)===15,'All initial registered checks');
foreach($rows as $row){
    $p=hp($row,1);$q=hp($row,2);
    he($p['complete'],'Eligible fixture '.$row['check_id']);
    he(C::compare($p,$q)['state']==='unchanged','Comparable same-second distinct source identity '.$row['check_id']);
    he(C::compare($q,$p)['state']==='chronology','Reverse identity rejected '.$row['check_id']);
    he(C::compare($p,hp($row,3,'scheduled_cli','cli'))['state']==='incompatible','Cross-lane refused '.$row['check_id']);
    he(C::compare($p,hp($row,3,'manual_web','cli-server'))['state']==='incompatible','Different SAPI refused '.$row['check_id']);
    he(C::compare($p,hp($row,3,'manual_web','fpm-fcgi',null,false))['state']==='unverified','Incomplete attempt '.$row['check_id']);
}
$before=hp($rows[4],1);
$after=hp(hr('database.tables','database_tables_observed',array_replace($tables,array('estimated_data_index_bytes'=>2048.0))),2);
$r=C::compare($before,$after);he($r['state']==='changed'&&$r['changes'][0]['delta']===1024.0,'Exact finite byte difference');
$partial=hp(hr('database.tables','database_tables_partial',array_replace($tables,array('visible_tables'=>9,'not_visible_tables'=>1)),'not_verified'),3);
he(C::compare($after,$partial)['state']==='unverified','Partial metadata cannot prove change');
$changedMask=hp(hr('database.options','database_options_observed',array_replace($options,array('autoload_selection_mask'=>1))),2);
he(C::compare(hp($rows[5],1),$changedMask)['state']==='coverage','Actual native autoload policy mismatch');
$changedSample=hp(hr('database.revisions','database_revisions_observed',array('sampled_rows'=>255,'sample_limit'=>256,'limit_reached'=>false,'revisions'=>0)),2);
he(C::compare(hp($rows[7],1),$changedSample)['state']==='coverage','Rolling sample denominator mismatch');
$changedCache=hp(hr('database.transients','database_transients_observed',array_replace($transients,array('external_object_cache'=>true))),2);
he(C::compare(hp($rows[6],1),$changedCache)['state']==='coverage','External object cache context mismatch');
$issue=hp(hr('core.audit_version','core_update_reported',$ver,'warning'),2);
he(C::compare(hp($rows[0],1),$issue)['state']==='issue','Observed new issue');
he(C::compare($issue,hp($rows[0],3))['state']==='recovery','Specific comparable recovery');
$stale=hp(hr('core.audit_version','core_updates_unknown',array_replace($ver,array('fresh_update_metadata'=>false)),'not_verified'),3);
he(C::compare($issue,$stale)['state']==='unverified','Unknown update result not recovery');
$official=hp($rows[0],3,'manual_web','fpm-fcgi','core_official',false);
he(C::compare($issue,$official)['state']==='incompatible','Official and cached methods separate');
$legacy=C::point($rows[0],str_repeat('f',32),'4','legacy','unknown','unknown',0,false);
he(C::compare($issue,$legacy)['state']==='incompatible','Legacy provenance not guessed');
$debug=hp(hr('core.audit_configuration','core_audit_debug_attention',array_replace($config,array('wp_debug'=>true,'debug_display'=>true)),'warning'),2);
he(C::compare(hp($rows[1],1),$debug)['state']==='issue','Debug condition observed');
he(C::compare($debug,hp($rows[1],3))['state']==='recovery','False boolean is observed recovery evidence');
$bad=hr('core.audit_configuration','core_audit_configuration_observed',array_replace($config,array('wp_debug'=>true,'debug_display'=>true)));
he(!C::complete($bad,'core_local'),'Inconsistent condition refused');
$memory=hp(hr('runtime.memory','runtime_memory_observed',array('php_memory_bytes'=>1073741824,'wp_memory_bytes'=>0,'wp_max_memory_bytes'=>268435456)),2);
$r=C::compare(hp($rows[11],1),$memory);he($r['state']==='changed'&&$r['changes'][0]['delta']===null,'Unlimited is never subtracted');
$version=hp(hr('runtime.php_version','runtime_version_observed',array('php_version_id'=>80500)),2);
$r=C::compare(hp($rows[8],1),$version);he($r['changes'][0]['delta']===null&&$r['changes'][0]['after']===array(8,5,0),'Versions are tuples, not scalar differences');
$ref=hp(hr('runtime.lifecycle','runtime_php_active',array('php_version_id'=>80400,'reference_date'=>20261204,'security_end'=>20281231)),2);
he(C::compare(hp($rows[9],1),$ref)['state']==='coverage','Reference changes not site changes');
$earlier=hp(hr('database.tables','database_tables_observed',$tables,'information','2026-12-03 12:00:00'),3);
he(C::compare($after,$earlier)['state']==='chronology','Reversed clock refused');
$zero=hp($rows[3],1);$r=C::compare($zero,hp(hr('database.connection','database_connection_observed',array('successful'=>true,'round_trip_ms'=>1.125)),2));
he($r['changes'][0]['before']===0.0&&$r['changes'][0]['delta']===1.125,'Zero is real observed value');
he(C::sequence('18446744073709551615')&&C::order('9223372036854775807','18446744073709551615')<0,'Large source IDs compared without integer overflow');
he(!C::utc('2026-02-31 00:00:00')&&!C::token(str_repeat('x',32)),'Invalid timestamps and source IDs');
$trend=H::trend(array($after,$before),'estimated_data_index_bytes');he(count($trend)===2&&$trend[0]['value']===1024.0&&$trend[1]['value']===2048.0,'Finite trend uses recorded points');
$trend=H::trend(array(hp($after['finding'],4),$partial,hp($before['finding'],1)),'estimated_data_index_bytes');
he(in_array(null,$trend,true),'Partial observation breaks trend');
he(H::trend(array($version,hp($rows[8],1)),'php_version_id')===array(null,null),'No numeric version trend');
echo "PASS: WPDI-08 all 15 comparison contracts, method/coverage/reference/context separation, chronology, zero/false, limits, recovery and trend gaps.\n";
