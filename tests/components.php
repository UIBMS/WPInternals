<?php
/** Isolated native filesystem and comparison contracts; no live WordPress. */
define('ABSPATH',dirname(__DIR__).'/');
$root=sys_get_temp_dir().'/wpi-components-'.bin2hex(random_bytes(6));
mkdir($root);mkdir($root.'/plugins');mkdir($root.'/mu');mkdir($root.'/themes');
define('WP_CONTENT_DIR',$root);define('WP_PLUGIN_DIR',$root.'/plugins');define('WPMU_PLUGIN_DIR',$root.'/mu');
$wp_theme_directories=array($root.'/themes');$multi=false;$super=false;$caps=array('manage_options','activate_plugins','switch_themes','update_plugins','update_themes','manage_network');
$options=array('active_plugins'=>array('alpha/main.php'),'stylesheet'=>'child','template'=>'parent');
function is_multisite(){return $GLOBALS['multi'];}
function is_super_admin(){return $GLOBALS['super'];}
function current_user_can($cap){return in_array($cap,$GLOBALS['caps'],true);}
function get_option($key,$default=false){return $GLOBALS['options'][$key]??$default;}
function get_site_option($key,$default=false){return get_option($key,$default);}
function get_file_data($path,$fields,$context=''){
    if($context!=='')throw new RuntimeException('Unexpected header context');
    $data=file_get_contents($path,false,null,0,8192);$out=array();
    foreach($fields as $key=>$name){$out[$key]=preg_match('/^'.preg_quote($name,'/').':\s*(.*?)\s*$/m',$data,$m)?$m[1]:'';}
    return $out;
}
function get_bloginfo($key){return '7.1.5';}
function wp_using_ext_object_cache(){return false;}
function get_site_transient($key){return $GLOBALS['cache'][$key]??false;}
require ABSPATH.'wp-internals/src/Diagnostics/Components.php';
require ABSPATH.'wp-internals/src/History/Contract.php';
use UIBMS\WPInternals\Diagnostics\ComponentInventory as Inventory;
use UIBMS\WPInternals\Diagnostics\ComponentAccess as Access;
use UIBMS\WPInternals\Diagnostics\ComponentReport as Report;
use UIBMS\WPInternals\Diagnostics\Components;
use UIBMS\WPInternals\Diagnostics\LocalFilesystem as FS;
use UIBMS\WPInternals\History\Contract as H;
function ce($ok,string $label): void{if(!$ok)throw new RuntimeException($label);}
function fixture(string $path,string $s): void{file_put_contents($path,$s);}
function remove_fixture(string $path): void{
    if(is_link($path)||!is_dir($path)){unlink($path);return;}
    foreach(new FilesystemIterator($path,FilesystemIterator::SKIP_DOTS) as $p)remove_fixture($p->getPathname());
    rmdir($path);
}
try{
    mkdir(WP_PLUGIN_DIR.'/alpha');mkdir(WP_PLUGIN_DIR.'/beta');
    fixture(WP_PLUGIN_DIR.'/alpha/main.php',"Plugin Name: Alpha\nVersion: 1.0\nRequires PHP: 7.4\nRequires at least: 6.4\nRequires Plugins: beta\n");
    fixture(WP_PLUGIN_DIR.'/alpha/readme.txt',"PRIVATE_CONTENT_FIXTURE");
    fixture(WP_PLUGIN_DIR.'/beta/beta.php',"Plugin Name: Beta\nVersion: 2.0\nRequires PHP: 99.0\nRequires at least: 6.4\nRequires Plugins: alpha, absent\n");
    fixture(WP_PLUGIN_DIR.'/single.php',"Plugin Name: Single\nVersion: 1.0\nRequires PHP: 7.4\nRequires at least: 6.4\n");
    mkdir($root.'/themes/parent');mkdir($root.'/themes/parent/templates');mkdir($root.'/themes/child');
    fixture($root.'/themes/parent/style.css',"Theme Name: Parent\nVersion: 1.0\n");
    fixture($root.'/themes/parent/templates/index.html','<!-- fixture -->');
    fixture($root.'/themes/child/style.css',"Theme Name: Child\nVersion: 1.0\nTemplate: parent\n");
    fixture(WPMU_PLUGIN_DIR.'/loader.php',"<?php\n");
    fixture(WP_CONTENT_DIR.'/maintenance.php',"<?php\n");
    ce(!FS::relative('../secret')&&!FS::relative('a/../b')&&!FS::relative('https://invalid')&&!FS::relative('/etc/passwd'),'Reject arbitrary identities');
    ce(!Inventory::stable('1.0-beta')&&Inventory::version('1.0-beta')==='1.0-beta'&&Inventory::version('https://invalid')==='','Custom version is not a stable minimum');
    $i=new Inventory();$rows=$i->plugins();ce($i->complete()&&count($rows)===3,'Bounded plugin headers');
    $by=array_column($rows,null,'id');ce($by['alpha/main.php']['state']==='active'&&$by['beta/beta.php']['state']==='inactive','Actual stored activation references');
    foreach($rows as $r)ce(Report::row($r),'Strict typed report row');
    $bad=$rows[0];$bad['name']='https://example.invalid/?secret=1';ce(!Report::row($bad),'Reject URL as retained display text');
    $i=new Inventory();$themes=$i->themes();$byTheme=array_column($themes,null,'id');
    ce($i->complete()&&$byTheme['child']['state']==='active'&&$byTheme['parent']['state']==='parent'&&$byTheme['child']['format']==='block','Parent/child block inheritance');
    $i=new Inventory();$special=$i->special();ce($i->complete()&&count($special)===2,'MU loader and fixed native drop-in metadata');
    $f=(new Components('components.dependencies'))->run()->data();$e=json_decode($f['evidence'],true);
    ce($e['missing_dependencies']===1&&$e['inactive_dependencies']===1&&$e['dependency_cycles']===2,'Declared dependency graph');
    $f=(new Components('components.requirements'))->run()->data();ce(json_decode($f['evidence'],true)['php_below_minimum']===1,'Observed declared incompatible minimum');
    $GLOBALS['cache']=array('update_plugins'=>(object)array('last_checked'=>time(),'checked'=>array('alpha/main.php'=>'1.0','beta/beta.php'=>'2.0','single.php'=>'0.9'),'response'=>array('alpha/main.php'=>(object)array('plugin'=>'alpha/main.php','new_version'=>'1.1'))),
        'update_themes'=>(object)array('last_checked'=>time()-86401,'checked'=>array(),'response'=>array()));
    $f=(new Components('components.updates'))->run()->data();$e=json_decode($f['evidence'],true);
    ce($e['updates_reported']===1&&$e['updates_unknown']===1&&$e['stale_update_records']===2,'Exact cached version, stale and unknown distinguished');
    $i=new Inventory();$resolved=$i->resolve($by['alpha/main.php']);ce($resolved!==null&&$resolved['directory'],'Unique plugin root');
    $m=$i->survey($resolved);ce($m['inventory_complete']&&$m['regular_files']===2&&$m['logical_bytes']>0,'Metadata-only counts');
    if(function_exists('symlink')&&@symlink($root.'/themes',WP_PLUGIN_DIR.'/alpha/outside')){
        $m=(new Inventory())->survey($resolved);ce(!$m['inventory_complete']&&$m['symbolic_links']===1&&$m['regular_files']===2,'Descendant link excluded');
        unlink(WP_PLUGIN_DIR.'/alpha/outside');
    }
    fixture(WP_PLUGIN_DIR.'/alpha/second.php',"Plugin Name: Other\nVersion: 1.0\n");
    ce((new Inventory())->resolve($by['alpha/main.php'])===null,'Shared directory ownership ambiguous');
    unlink(WP_PLUGIN_DIR.'/alpha/second.php');
    for($n=0;$n<Inventory::FILE_CAP+1;$n++)fixture(WP_PLUGIN_DIR.'/alpha/file-'.$n.'.txt','x');
    $m=(new Inventory())->survey($resolved);ce(!$m['inventory_complete']&&$m['visited_entries']<=Inventory::FILE_CAP,'Survey cap cannot falsely complete');
    // Build complete bounded component observations without involving schedule profiles.
    $f=(new Components('components.plugins'))->run()->data();$e=json_decode($f['evidence'],true);
    ce(H::manualEligible('components.plugins')&&!H::eligible('components.plugins')&&H::scheduledMethod('wordpress','components.plugins')===null,'Manual only history');
    // The oversized directory now exceeds discovery cap; use fixed known complete evidence.
    $e=array('observed_components'=>3,'active_components'=>1,'inactive_components'=>2,'network_active_components'=>0,
        'missing_references'=>0,'unknown_components'=>0,'multisite_scope'=>false,'inventory_complete'=>true);
    $a=(new UIBMS\WPInternals\Diagnostics\Finding('components.plugins','information','components_observed','wordpress_components','component','limited',$e))->data();
    $b=$a;$e['observed_components']=4;$e['inactive_components']=3;
    $b['evidence']=json_encode($e);
    $pa=H::point($a,str_repeat('a',32),'1','manual_cli','cli','components',1,true);
    $pb=H::point($b,str_repeat('b',32),'2','manual_cli','cli','components',1,true);
    ce(H::compare($pa,$pb)['state']==='changed','Comparable complete manual aggregate');
    $e['inventory_complete']=false;$b['evidence']=json_encode($e);
    ce(!H::complete($b,'components'),'Incomplete inventory not comparable');
    $multi=true;ce(!Access::allowed('components.plugins'),'Ordinary multisite admin cannot enumerate installation');
    $super=true;ce(Access::allowed('components.plugins'),'Native network authority');
    $caps=array('manage_options');ce(!Access::allowed('components.plugins')&&!Access::allowed('components.updates'),'Revoked native capabilities');
    echo "PASS: DIA-06 bounded inventory, native header contract, dependencies, cached updates, metadata scope, caps, report validation and manual-only history.\n";
}finally{remove_fixture($root);}
