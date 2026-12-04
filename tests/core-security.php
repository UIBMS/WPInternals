<?php
define('ABSPATH',__DIR__.'/');
require dirname(__DIR__).'/wp-internals/src/Diagnostics/CoreSecurityAudit.php';
use UIBMS\WPInternals\Diagnostics\CoreSecurityAudit as Audit;
function sexpect($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL: ".$msg.PHP_EOL);exit(1);}}
$roles=array('administrator'=>array('capabilities'=>array('manage_options'=>true,'install_plugins'=>true,'edit_users'=>true)),'subscriber'=>array('capabilities'=>array('read'=>true)),'custom_private_role'=>array('capabilities'=>array('edit_users'=>true,'install_plugins'=>false)));
function member($id,$caps,$session='0',$app='0',$duplicate='0'){return array('member_id'=>(string)$id,'caps'=>serialize($caps),'duplicate_row'=>$duplicate,'session_meta'=>$session,'app_meta'=>$app);}
$rows=array(member(991,array('administrator'=>true,'install_plugins'=>false),'1','0'),member(992,array('subscriber'=>true,'manage_options'=>true),'0','1'),member(993,array('custom_private_role'=>true,'administrator'=>false,'edit_users'=>false)),member(994,array('subscriber'=>true)));
$r=Audit::evaluate($roles,$rows,'subscriber');
sexpect($r['complete']&&$r['members']['security_members_evaluated']===4&&$r['members']['security_admin_members']===2&&$r['members']['security_nonadmin_elevated']===1,'Role key membership and direct grants');
sexpect($r['members']['security_direct_grants']===1&&$r['members']['security_direct_denials']===2&&$r['members']['security_multiple_roles']===1,'Direct false overrides and multiple roles');
sexpect($r['capabilities']['install_plugins']===1&&$r['capabilities']['manage_options']===3&&$r['capabilities']['edit_users']===1,'Correct role merge and individual denials');
sexpect($r['members']['security_session_meta']===1&&$r['members']['security_app_meta']===1,'Metadata presence only');
sexpect(strpos(json_encode($r),'custom_private_role')===false&&strpos(json_encode($r),'991')===false,'No account IDs or custom role names retained');
$bad=$rows;$bad[]=member(995,array('subscriber'=>true),'0','0','1');$bad[]=array('member_id'=>'996','caps'=>'O:8:"stdClass":0:{}','duplicate_row'=>'0','session_meta'=>'0','app_meta'=>'0');
$r=Audit::evaluate($roles,$bad,'subscriber');sexpect(!$r['complete']&&$r['members']['security_members_unverified']===2,'Duplicate and object payload remain unverified');
sexpect(Audit::decode(str_repeat('x',Audit::MAX_CAP_BYTES+1))===null&&Audit::decode(serialize(array('manage_options'=>array(true))))===null,'Reject oversized and nonprimitive values');
sexpect(Audit::decode('a:2:{s:14:"manage_options";b:0;s:14:"manage_options";b:1;}')===null&&Audit::decode(serialize(array('subscriber'=>true)).'trailing')===null,'Duplicate and trailing serialized fields rejected');
$r=Audit::evaluate($roles,null,'subscriber');sexpect(!$r['complete']&&!isset($r['members']['security_members_evaluated'])&&!$r['capabilities'],'Unavailable query not zero');
$big=array();for($i=1;$i<=129;$i++)$big[]=member($i,array('subscriber'=>true));
$r=Audit::evaluate($roles,$big,'subscriber');sexpect(!$r['complete']&&$r['members']['security_members_evaluated']===128,'Membership cap is partial');
$badRoles=$roles;$badRoles['bad']=array('capabilities'=>array('manage_options'=>array(true)));
$r=Audit::evaluate($badRoles,$rows,'subscriber');sexpect(!$r['complete']&&!isset($r['members']['security_members_evaluated']),'Invalid role definitions do not produce negative privilege conclusions');
$grant=Audit::grants(array('one'=>array('manage_options'=>true),'two'=>array('manage_options'=>false)),array('one'=>true,'two'=>true));sexpect(!in_array('manage_options',$grant['grants'],true),'Later role overlays earlier role');
echo "PASS: WPDI-03 role merge, explicit denials, aggregate privacy, duplicate/invalid/oversized evidence and bounded coverage.\n";
