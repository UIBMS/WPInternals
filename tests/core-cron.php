<?php
define('ABSPATH',dirname(__DIR__).'/');
function cexpect($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL: ".$msg.PHP_EOL);exit(1);}}
require ABSPATH.'wp-internals/src/Diagnostics/CoreCronObservation.php';
require ABSPATH.'wp-internals/src/Diagnostics/CoreCronProbe.php';
use UIBMS\WPInternals\Diagnostics\CoreCronObservation;
use UIBMS\WPInternals\Diagnostics\CoreCronProbe;
cexpect(CoreCronObservation::lockAge('1000.125',1001.0,60)['lock_state']==='recent','Recent timestamp');
cexpect(CoreCronObservation::lockAge('1000.125',1062.0,60)['lock_state']==='possibly_stale','Stale observation');
cexpect(CoreCronObservation::lockAge('1100.0',1000.0,60)['lock_state']==='future_timestamp','Future observation');
cexpect(CoreCronObservation::lockAge('private-lock-value',1000.0,60)['lock_state']==='unavailable','Invalid token not retained');
cexpect(CoreCronObservation::lockAge('1000.125',1062.0,null)['lock_state']==='observed','Unknown timeout');
$r=array('format'=>1,'id'=>str_repeat('a',32),'state'=>'pending','requested_at'=>1000,'scheduled_at'=>1015,'deadline'=>1615);
cexpect(CoreCronProbe::status(null,1000)==='not_verified','Missing is not success');
cexpect(CoreCronProbe::status($r,1015)==='pending'&&CoreCronProbe::status($r,1616)==='not_observed','Window boundary');
$r['state']='observed';$r['executed_at']=1014;
cexpect(CoreCronProbe::status($r,1015)==='not_verified','Early callback invalid');
$r['executed_at']=1020;cexpect(CoreCronProbe::status($r,1020)==='observed','Observed');
$r['executed_at']=1700;cexpect(CoreCronProbe::status($r,1700)==='observed_late','Late evidence distinct');
$r['id']='invalid';cexpect(!CoreCronProbe::valid($r),'Reject malformed correlation');
echo "PASS: Cron lock classifications, unavailable evidence, bounded test state, early/late execution and identity validation.".PHP_EOL;
