<?php
/** Only Cron and WP-CLI contexts register the lazy one-shot callback. */
define('ABSPATH',dirname(__DIR__).'/');
$mode=$argv[1]??'';$hooks=array();
if($mode==='cron')define('DOING_CRON',true);
elseif($mode==='cli')define('WP_CLI',true);
else exit(1);
function add_action($name,$callback,$priority=10,$args=1){
    $GLOBALS['hooks'][]=array($name,$priority,$args,is_callable($callback));
}
function is_admin(){
    if($GLOBALS['mode']==='cron')throw new RuntimeException('Cron bootstrap must exit before admin checks');
    return false;
}
require ABSPATH.'wp-internals/wp-internals.php';
if($hooks!==array(array('uibms_wpi_cron_probe',10,1,true),array('uibms_wpi_automation_dispatch',10,1,true),array('uibms_wpi_automation_digest',10,1,true))||class_exists('UIBMS\\WPInternals\\Diagnostics\\CoreCronProbe',false)||class_exists('UIBMS\\WPInternals\\Automation\\Scheduler',false)||class_exists('UIBMS\\WPInternals\\Admin\\Menu',false))exit(1);
echo 'PASS: lazy isolated Cron callback registration in '.$mode.' context; no diagnostic classes or I/O.'.PHP_EOL;
