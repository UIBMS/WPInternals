<?php
/** Synthetic browser fixtures, not a live site. */
define('ABSPATH',dirname(__DIR__).'/');
function __($s,$domain){return $s;}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function esc_attr($s){return esc_html($s);}
function esc_url($s){return esc_html($s);}
function admin_url($p=''){return 'https://example.invalid/wp-admin/'.$p;}
function wp_create_nonce($action){return 'fixture-'.$action;}
function wp_date($format,$time){return (new DateTimeImmutable('@'.$time))->setTimezone(new DateTimeZone('Europe/Nicosia'))->format($format);}
function size_format($value,$decimals){return number_format($value,$decimals).' B';}
function number_format_i18n($v,$n){return number_format($v,$n);}
require ABSPATH.'wp-internals/src/Automation/State.php';
require ABSPATH.'wp-internals/src/Admin/Automation.php';
require ABSPATH.'wp-internals/src/Admin/CoreText.php';
require ABSPATH.'wp-internals/src/Admin/DatabaseText.php';
require ABSPATH.'wp-internals/src/Admin/RuntimeText.php';
require ABSPATH.'wp-internals/src/Admin/EvidenceText.php';
use UIBMS\WPInternals\Automation\State;
use UIBMS\WPInternals\Diagnostics\Finding;
use UIBMS\WPInternals\Admin\Automation;
$mode=$argv[1]??'empty';$tab=$argv[2]??'schedules';
$s=State::defaults(1);
$v=array('storage'=>'uninitialized','state'=>$s,'profiles'=>array_fill_keys(array_keys(State::PROFILES),'never'),'mail_status'=>'disabled','alerts'=>array());
if($mode==='sample'){
    $at=1796400000;$p=&$s['profiles']['wordpress'];
    $p['enabled']=true;$p['actor']=1;$p['life']=str_repeat('a',32);$p['generation']=str_repeat('b',32);
    $p['due']=$at+86400;$p['started']=$at;$p['finished']=$at+1;$p['outcome']='saved';
    $rows=array((new Finding('core.audit_version','warning','core_update_reported','wordpress','site','high',array('major'=>7,'minor'=>1,'patch'=>5,'fresh_update_metadata'=>true)))->data(),
        (new Finding('core.audit_configuration','information','core_audit_configuration_observed','wordpress','site','limited',array('wp_debug'=>false)))->data());
    $p['snapshot']=array('run'=>str_repeat('c',32),'context'=>'cron','at'=>$at,'findings'=>$rows);unset($p);
    $s['alert_status']='capacity';
    $v=array('storage'=>'ready','state'=>$s,'profiles'=>array('wordpress'=>'overdue','database'=>'never','php'=>'never'),'mail_status'=>'disabled',
        'alerts'=>array(array('id'=>str_repeat('d',32),'profile'=>'wordpress','check_id'=>'core.audit_version','code'=>'core_update_reported','severity'=>'warning','run_id'=>str_repeat('c',32),'context'=>'cron','created_at'=>$at,'state'=>'unread','delivery'=>'suppressed')));
}elseif($mode==='restricted')$v=array('storage'=>'restricted');
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Automation fixture</title><link rel="stylesheet" href="wp-internals/assets/css/uibms.scoped.min.css"><link rel="stylesheet" href="wp-internals/assets/css/uibms-custom.css"><link rel="stylesheet" href="wp-internals/assets/css/admin.css"><style>body{margin:0;background:#f0f0f1;font:13px system-ui}.wrap{margin:10px 20px}@media(max-width:480px){.wrap{margin:10px}}</style></head><body><main class="wrap wpi-wrap"><div id="wpi-dashboard" class="stack" data-uibms data-theme="light" data-palette="custom" data-density="compact" data-shape="sharp" data-border="subtle" data-shadow="default" data-typography="default" data-effects="minimal" data-material="default"><?php \UIBMS\WPInternals\Admin\Settings::automationWorkspace(static function()use($v,$tab){Automation::workspace($v,$tab,'fixture@example.invalid',str_repeat('e',64));},$mode!=='restricted'); ?></div></main></body></html>
