<?php
/** Synthetic retained data; no filesystem/WordPress collection. */
define('ABSPATH',dirname(__DIR__).'/');
function is_multisite(){return false;}
function __($s,$domain){return $s;}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function esc_attr($s){return esc_html($s);}
function esc_url($s){return esc_html($s);}
function admin_url($p=''){return 'https://example.invalid/wp-admin/'.$p;}
function wp_nonce_field($action,$name,$referer){echo '<input type="hidden" name="'.esc_attr($name).'" value="fixture-nonce">';}
function size_format($value,$decimals){return number_format($value,$decimals).' B';}
function number_format_i18n($v,$n){return number_format($v,$n);}
require ABSPATH.'wp-internals/src/Admin/Components.php';
use UIBMS\WPInternals\Admin\Components;
use UIBMS\WPInternals\Diagnostics\Finding;
$mode=$argv[1]??'empty';
$ids=array('empty'=>'components.plugins','plugins'=>'components.plugins','themes'=>'components.themes','special'=>'components.special',
    'requirements'=>'components.requirements','dependencies'=>'components.dependencies','updates'=>'components.updates','partial'=>'components.files',
    'ownership'=>'components.ownership','restricted'=>'components.plugins','mismatch'=>'components.plugins','maintenance'=>'components.plugins','maintenance-history'=>'components.updates','advisory'=>'components.vulnerabilities');
$id=$ids[$mode];$run=str_repeat('a',32);
function cr(string $kind,string $id,string $name,string $state): array{
    return array('kind'=>$kind,'id'=>$id,'name'=>$name,'version'=>'1.0','wp_min'=>'6.4','php_min'=>'7.4','tested'=>'7.1','state'=>$state,
        'parent'=>'','format'=>'unknown','deps'=>array(),'deps_known'=>true,'issue'=>'none','update'=>'unknown','preference'=>'unknown','new_version'=>'');
}
$row=cr('plugin','example/main.php','Example component','active');
if($mode==='plugins')$row['version']='1.58.6';
$rows=array($row);$choices=array();$allowed=$mode!=='restricted';
if($mode==='plugins'){
    for($i=0;$i<25;$i++)$rows[]=cr('plugin','inactive-'.$i.'.php','Inactive component '.$i,'inactive');
    $rows[]=cr('plugin','network/main.php','Network component','network');
    $long=cr('plugin','Gutenberg-Animation-Studio-main/gutenberg-animation-studio.php','Gutenberg Animation Studio','active');$long['version']='0.1.16';$rows[]=$long;
}
if($mode==='themes'){
    $row=cr('theme','child','Child theme','active');$row['parent']='parent';$row['format']='block';
    $parent=cr('theme','parent','Parent theme','parent');$parent['format']='block';$rows=array($row,$parent);
}
if($mode==='special')$rows=array(cr('mu','loader.php','MU loader','mu'),cr('dropin','object-cache.php','Object cache drop-in','dropin'));
if($mode==='requirements'){$rows[0]['issue']='requires_php';$rows[0]['php_min']='99.0';}
if($mode==='dependencies'){$rows[0]['issue']='dependency_missing';$rows[0]['deps']=array('missing-fixture');}
if($mode==='updates'){$rows[0]['update']='stale';$rows[0]['preference']='enabled';}
if($mode==='ownership')$rows[0]['issue']='ownership_unknown';
if(in_array($mode,array('partial','ownership'),true))$choices[str_repeat('b',64)]=$row;
$complete=!in_array($mode,array('partial','ownership','requirements','updates'),true);
$e=array('observed_components'=>count($rows),'inventory_complete'=>$complete);
if($mode==='partial')$e=array('regular_files'=>2,'logical_bytes'=>1024,'symbolic_links'=>1,'inventory_complete'=>false);
$f=(new Finding($mode==='advisory'?'components.plugins':$id,$complete?'information':'not_verified',$complete?'components_observed':'components_partial',
    'wordpress_components','component',$complete?'limited':'unknown',$e,'2026-12-05 08:00:00'))->data();
$summary=array('run'=>$run,'finding'=>$f);
$r=array('schema'=>1,'site'=>1,'run'=>$run,'check'=>$id,'at'=>$f['measured_at'],'context'=>'manual_web','complete'=>$complete,'detail_complete'=>true,'rows'=>$rows);
$usable=null;
if($mode==='partial'){$usable=$r;$usable['run']=str_repeat('c',32);$usable['complete']=true;$usable['at']='2026-12-04 08:00:00';}
if($mode==='mismatch'){$usable=$r;$r['run']=str_repeat('d',32);}
if(in_array($mode,array('empty','restricted'),true)){$summary=$r=null;}
$work=null;
if($mode==='maintenance'){
    require_once ABSPATH.'wp-internals/src/Admin/ComponentActions.php';
    $token=str_repeat('a',64);
    $work=array(\UIBMS\WPInternals\Diagnostics\ComponentWork::identity($row)=>array('row'=>$row,'enabled'=>true,'auto_token'=>str_repeat('b',64),'update_token'=>$token,'target'=>'1.1'));
    $_GET['wpi_preview']='1';$_GET['wpi_one']=$token;
}
if($mode==='advisory'){
    require_once ABSPATH.'wp-internals/src/Admin/ComponentActions.php';
    require_once ABSPATH.'wp-internals/src/Diagnostics/ComponentAdvisory.php';
    $items=array(str_repeat('a',64)=>array('row'=>$row,'slug'=>'example'),
        str_repeat('b',64)=>array('row'=>cr('theme','example-theme','Example theme','active'),'slug'=>'example-theme'),
        str_repeat('c',64)=>array('row'=>cr('plugin','Gutenberg-Animation-Studio-main/gutenberg-animation-studio.php','Gutenberg Animation Studio','active'),'slug'=>null));
    $items[str_repeat('b',64)]['row']['version']='3.9.2';
    $items[str_repeat('b',64)]['row']['name']='Kadence Blocks – Gutenberg Blocks for Page Builder Features';
    $items[str_repeat('c',64)]['row']['version']='0.1.16';
    $result=array('at'=>time(),'state'=>'recorded','slug'=>'example','version'=>'1.0','source_at'=>time(),'total'=>1,'omitted'=>0,'advisories'=>array(array('name'=>'Fixture advisory','cves'=>array('CVE-2025-12345'),'score'=>8.1,'min'=>'','max'=>'lt 1.1','unfixed'=>false,'link'=>null)));
    $work=array('items'=>$items,'reports'=>array('latest'=>array(\UIBMS\WPInternals\Diagnostics\ComponentAdvisory::key($row)=>$result),'usable'=>array()));
    $summary=$r=null;
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Component fixture</title><link rel="stylesheet" href="wp-internals/assets/css/uibms.scoped.min.css"><link rel="stylesheet" href="wp-internals/assets/css/uibms-custom.css"><link rel="stylesheet" href="wp-internals/assets/css/admin.css"><style>body{margin:0;background:#f0f0f1;font:13px system-ui}.wrap{margin:10px 20px}@media(max-width:480px){.wrap{margin:10px}}</style></head><body><main class="wrap wpi-wrap"><div id="wpi-dashboard" class="stack" data-uibms data-theme="light" data-palette="custom" data-density="compact" data-shape="sharp" data-border="subtle" data-shadow="default" data-typography="default" data-effects="minimal" data-material="default"><?php Components::workspace($id,$allowed,$summary,$r,$usable,$choices,'all','',1,$work); if($mode==='maintenance-history'){ require_once ABSPATH.'wp-internals/src/Admin/ComponentActions.php'; \UIBMS\WPInternals\Admin\ComponentActions::maintenance($id,array(),array(array('at'=>time(),'op'=>'update','name'=>'Gutenberg Animation Studio','before'=>'0.1.15','after'=>'0.1.16','state'=>'saved'))); } ?></div></main></body></html>
