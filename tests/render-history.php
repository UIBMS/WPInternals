<?php
/** Synthetic render fixtures, no WordPress or live data. */
define('ABSPATH',dirname(__DIR__).'/');
function __($s,$domain){return $s;}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function esc_attr($s){return esc_html($s);}
function esc_url($s){return esc_html($s);}
function admin_url($p=''){return 'https://example.invalid/wp-admin/'.$p;}
function wp_date($format,$time){return (new DateTimeImmutable('@'.$time))->setTimezone(new DateTimeZone('Europe/Nicosia'))->format($format);}
function size_format($value,$decimals){return number_format($value,$decimals).' B';}
function number_format_i18n($v,$n){return number_format($v,$n);}
require ABSPATH.'wp-internals/src/Admin/History.php';
use UIBMS\WPInternals\Admin\History;
use UIBMS\WPInternals\History\Contract;
use UIBMS\WPInternals\Diagnostics\Finding;
$mode=$argv[1]??'empty';
function hp_render(int $seq,float $value,string $status='information',bool $complete=true,string $sapi='cli'): array
{
    $f=(new Finding('database.connection',$status,$complete?'database_connection_observed':'database_measurement_unknown',
        'wordpress_database','database','high',array('round_trip_ms'=>$value,'successful'=>$complete),
        sprintf('2026-12-%02d 12:00:00',$seq)))->data();
    return Contract::point($f,str_pad(dechex($seq),32,'0',STR_PAD_LEFT),(string)$seq,'manual_cli',$sapi,'database',1,$complete);
}
$a=hp_render(1,0);$b=hp_render(2,1.25);$c=hp_render(3,0,'not_verified',false);$d=hp_render(4,2.5);
$v=array('state'=>'ready','points'=>array(),'older'=>null,'usable'=>null,'comparison'=>array('state'=>'none','changes'=>array()),
    'before'=>null,'after'=>null,'uncaptured'=>false,'selection'=>'','range'=>'7d');
if($mode==='one'){$v['points']=array($a);$v['after']=$a;}
if($mode==='changed'){$v['points']=array($b,$a);$v['before']=$a;$v['after']=$b;$v['comparison']=Contract::compare($a,$b);}
if($mode==='gap'){$v['points']=array($d,$c,$b,$a);$v['before']=$b;$v['after']=$d;$v['comparison']=Contract::compare($b,$d);}
if($mode==='partial'){$v['points']=array($c,$b,$a);$v['before']=$b;$v['after']=$c;$v['usable']=$b;$v['comparison']=Contract::compare($b,$c);}
if($mode==='context'){$b=hp_render(2,1.25,'information',true,'fpm-fcgi');$v['points']=array($b,$a);$v['before']=$a;$v['after']=$b;$v['comparison']=Contract::compare($a,$b);}
if($mode==='restricted'){$v['state']='restricted';$v['uncaptured']=true;}
if($mode==='legacy'){
    $a=Contract::point($a['finding'],$a['run'],$a['sequence'],'legacy','unknown','unknown',0,false);
    $v['points']=array($a);$v['after']=$a;$v['uncaptured']=true;$v['older']=$a;$v['comparison']['state']='unverified';
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>History fixture</title><link rel="stylesheet" href="wp-internals/assets/css/uibms.scoped.min.css"><link rel="stylesheet" href="wp-internals/assets/css/uibms-custom.css"><link rel="stylesheet" href="wp-internals/assets/css/admin.css"><style>body{margin:0;background:#f0f0f1;font:13px system-ui}.wrap{margin:10px 20px}@media(max-width:480px){.wrap{margin:10px}}</style></head><body><main class="wrap wpi-wrap"><div id="wpi-dashboard" class="stack" data-uibms data-theme="light" data-palette="custom" data-density="compact" data-shape="sharp" data-border="subtle" data-shadow="default" data-typography="default" data-effects="minimal" data-material="default"><?php History::workspace($v,'database','database.connection',$mode==='legacy'?'legacy':'manual_cli','7d',array('database'=>'Database'),array('database.connection'=>'Database connection'),array('manual_cli'=>'Manual WP-CLI','legacy'=>'Legacy / unclassified'),'round_trip_ms'); ?></div></main></body></html>
