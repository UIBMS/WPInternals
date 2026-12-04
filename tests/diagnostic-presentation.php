<?php
// UI-020 presentation must preserve evidence, semantics and privacy.
define('ABSPATH',__DIR__.'/');
function __($s,$domain){return $s;}
function size_format($v,$n){return number_format($v,$n).' B';}
function number_format_i18n($v,$n){return number_format($v,$n);}
require dirname(__DIR__).'/wp-internals/src/Admin/EvidenceText.php';
require dirname(__DIR__).'/wp-internals/src/Admin/DiagnosticPresentation.php';
use UIBMS\WPInternals\Admin\EvidenceText;
use UIBMS\WPInternals\Admin\DiagnosticPresentation;
function verify($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL: ".$msg.PHP_EOL);exit(1);}}
function fixture($id,$values,$status='information'){return array('check_id'=>$id,'status'=>$status,'evidence'=>json_encode($values));}
$cases=array(
 fixture('core.audit_installation',array('directory_admin'=>true,'directory_root'=>false,'maintenance_present'=>false,'htaccess_present'=>false,'config_file_present'=>true,'core_version_file_present'=>true),'warning'),
 fixture('core.audit_integrity',array('matched'=>0,'mismatched'=>2,'missing_files'=>1,'unverified'=>3,'inventory_complete'=>false,'unexpected_files'=>0),'warning'),
 fixture('core.audit_vulnerabilities',array('vulnerability_count'=>0,'advisory_data_fresh'=>false,'advisory_malformed'=>0),'not_verified'),
 fixture('core.audit_configuration',array('wp_debug'=>false,'wp_limit_bytes'=>0,'revision_limit'=>-1,'environment_code'=>4,'admin_request_ssl'=>true)),
 fixture('database.options',array('sampled_rows'=>0,'autoload_bytes'=>0,'limit_reached'=>false,'payload_bytes'=>0,'largest_option_bytes'=>0)),
 fixture('runtime.extensions',array('curl'=>true,'imagick'=>false)),
 fixture('health.rest_availability',array('native_status'=>0,'active_network_test'=>true,'http_requests'=>0),'not_verified'),
 fixture('core.connectivity',array('rest_url_available'=>false,'site_health_available'=>true),'not_verified')
);
foreach($cases as $finding){
 $original=EvidenceText::rows($finding,true);$rows=DiagnosticPresentation::rows($finding);
 verify(array_column($rows,4)===array_column($original,4),'Presentation preserves all original keys');
 verify(array_column($rows,3)===array_column($original,3),'Presentation preserves availability');
 $grouped=DiagnosticPresentation::groups($finding['check_id'],$rows);
 $flat=array();foreach($grouped as $group){foreach($group['rows'] as $row)$flat[]=$row;}
 $expected=array_column($rows,4);$actual=array_column($flat,4);sort($expected);sort($actual);
 verify($actual===$expected,'No dropped or duplicated measurements');
 foreach($rows as $row)verify($row[2]===''||strpos($row[2],'Recorded evidence; see')===false,'No filler');
}
$rows=array_column(DiagnosticPresentation::rows($cases[0]),null,4);
verify($rows['directory_admin'][0]==='wp-admin'&&$rows['directory_admin'][1]==='Present'&&$rows['directory_admin'][5]==='positive','Verified presence');
verify($rows['directory_root'][1]==='Not present'&&$rows['directory_root'][5]==='attention','Required path absence');
verify($rows['maintenance_present'][1]==='Not present'&&$rows['maintenance_present'][5]==='neutral','Optional absence neutral');
$rows=array_column(DiagnosticPresentation::rows($cases[1]),null,4);
verify($rows['matched'][1]==='0'&&$rows['matched'][5]==='neutral','Zero is evidence not a health guarantee');
verify($rows['mismatched'][5]==='attention','Measured differences flagged');
$rows=array_column(DiagnosticPresentation::rows($cases[2]),null,4);
verify($rows['vulnerability_count'][5]==='neutral'&&$rows['advisory_data_fresh'][1]==='Incomplete or stale','No green for unverified advisory result');
$rows=array_column(DiagnosticPresentation::rows($cases[6]),null,4);
verify(!$rows['native_status'][3]&&$rows['native_status'][5]==='unavailable','Unknown native result remains unavailable');
$rows=array_column(DiagnosticPresentation::rows($cases[7]),null,4);
verify(!$rows['actual_connectivity'][3]&&$rows['actual_connectivity'][1]==='Not tested by this check','Connectivity remains unverified');
echo "PASS: UI-020 grouped presentation preserves all evidence, zero/false, available-first semantics, contextual values and honest indicators.\n";
