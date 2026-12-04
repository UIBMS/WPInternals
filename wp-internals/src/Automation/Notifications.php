<?php
namespace UIBMS\WPInternals\Automation;
if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/Store.php';
require_once __DIR__.'/Grant.php';

final class Notifications
{
    /** Recovery must be comparable and check-specific, not merely a non-warning status. */
    private const RECOVERY=array(
        'core.audit_version'=>array('core_update_reported'=>array('core_no_update_reported')),
        'core.audit_configuration'=>array('core_audit_debug_attention'=>array('core_audit_configuration_observed')),
        'runtime.lifecycle'=>array('runtime_php_eol'=>array('runtime_php_active','runtime_php_security_only'),
            'runtime_php_near_eol'=>array('runtime_php_active','runtime_php_security_only')),
        'runtime.database_advisor'=>array('runtime_mariadb_eol'=>array('runtime_mariadb_maintained'))
    );
    public static function change(?array $previous,array $row,bool $complete): array
    {
        $status=$row['status'];$code=$row['code'];
        if(in_array($status,array('warning','critical'),true)){
            $next=array('code'=>$code,'severity'=>$status);
            $fresh=$previous===null||$previous['code']!==$code||($previous['severity']==='warning'&&$status==='critical');
            return array($next,$fresh);
        }
        if($previous!==null&&$complete&&in_array($status,array('healthy','information'),true)
            &&in_array($code,self::RECOVERY[$row['check_id']][$previous['code']]??array(),true))return array(null,false);
        return array($previous,false);
    }
    /** Called only in the same committed transaction as fresh scheduled evidence. */
    public static function record(Store $store,array &$s,string $profile,array $snapshot,bool $complete): void
    {
        $p=&$s['profiles'][$profile];$now=$snapshot['at'];
        $s['alert_status']='ready';
        $store->prune($now);
        $mail=Grant::address($s['mail'])!==null;
        foreach($snapshot['findings'] as $row){
            $id=State::conditionKey($profile,$row['check_id'],$snapshot['context']);
            list($next,$fresh)=self::change($p['conditions'][$id]??null,$row,$complete);
            if($fresh&&($s['severity']==='warning'||$row['status']==='critical')){
                if(!$store->insert($profile,$row,$snapshot['run'],$now,$mail,$snapshot['context'])){
                    $s['alert_status']='capacity';
                    // Retain previous suppression state so a later verified run
                    // can report the condition if storage becomes available.
                    continue;
                }
            }
            if($next===null)unset($p['conditions'][$id]);else $p['conditions'][$id]=$next;
        }
    }
    public static function pending(Store $store): array
    {
        return array_values(array_filter($store->inbox(),static function(array $r){return $r['delivery']==='pending'&&$r['state']!=='dismissed';}));
    }
    public static function suppress(Store $store): void
    {
        $pending=array();$claimed=array();
        foreach($store->inbox() as $r){
            if($r['delivery']==='pending')$pending[]=$r['id'];
            if($r['delivery']==='claimed')$claimed[]=$r['id'];
        }
        $store->delivery($pending,'pending','suppressed');
        // A claimed message might already have reached the transport.
        $store->delivery($claimed,'claimed','unknown');
    }
}
