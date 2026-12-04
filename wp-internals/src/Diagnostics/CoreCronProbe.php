<?php
namespace UIBMS\WPInternals\Diagnostics;

if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/CoreReportStore.php';

/**
 * Explicit isolated one-shot event. One site-local record, independent lock.
 * No global Cron execution, HTTP, recurring observer or arbitrary hook/args.
 */
final class CoreCronProbe
{
    const HOOK='uibms_wpi_cron_probe';
    const DELAY=15;
    const WINDOW=600;
    public static function allowed(): bool
    { return current_user_can('manage_options')&&(!is_multisite()||is_super_admin()); }
    private static function context(): bool
    { return (defined('DOING_CRON')&&DOING_CRON)||(defined('WP_CLI')&&WP_CLI); }
    private static function validToken($id): bool
    { return is_string($id)&&preg_match('/\A[a-f0-9]{32}\z/D',$id)===1; }
    public static function valid(?array $r): bool
    {
        if($r===null||($r['format']??null)!==1||!self::validToken($r['id']??null)||!in_array($r['state']??'',array('pending','observed','cancelled','schedule_failed'),true))return false;
        foreach(array('requested_at','scheduled_at','deadline') as $k)if(!isset($r[$k])||!is_int($r[$k])||$r[$k]<=0)return false;
        if($r['scheduled_at']!==$r['requested_at']+self::DELAY||$r['deadline']!==$r['scheduled_at']+self::WINDOW)return false;
        if($r['state']==='observed')return isset($r['executed_at'])&&is_int($r['executed_at'])&&$r['executed_at']>=$r['scheduled_at'];
        return !isset($r['executed_at']);
    }
    public static function status(?array $r,int $now): string
    {
        if(!self::valid($r))return 'not_verified';
        if($r['state']==='pending'&&$now>$r['deadline'])return 'not_observed';
        if($r['state']==='observed'&&$r['executed_at']>$r['deadline'])return 'observed_late';
        return $r['state'];
    }
    /** Admin GET reads the existing slot only; no schema initialization or event lookup. */
    public static function read(): ?array
    {
        if(!self::allowed())return null;
        try{
            global $wpdb;$r=(new CoreReportStore($wpdb,true))->get('cron_test');
            if(!self::valid($r))return null;
            return array('id'=>$r['id'],'status'=>self::status($r,time()),'requested_at'=>$r['requested_at'],
                'scheduled_at'=>$r['scheduled_at'],'deadline'=>$r['deadline'],'executed_at'=>$r['executed_at']??null);
        }catch(\Throwable $e){return null;}
    }
    /** Remove only the previous exact plugin-owned event, never another hook or args. */
    private static function remove(array $r): bool
    {
        if(!self::valid($r))return false;
        $args=array($r['id']);$at=wp_next_scheduled(self::HOOK,$args);
        if($at===false)return true;
        if(!is_int($at)||$at<=0)return false;
        return wp_unschedule_event($at,self::HOOK,$args,true)===true&&wp_next_scheduled(self::HOOK,$args)===false;
    }
    public static function start(): string
    {
        if(!self::allowed())return 'restricted';
        try{
            global $wpdb;
            return (new CoreReportStore($wpdb,true))->exclusive(static function(CoreReportStore $store){
                $old=$store->get('cron_test');$now=time();
                if($old===null&&$store->cronSlotExists())return 'restricted';
                if($old!==null){
                    if(!self::valid($old))return 'restricted';
                    if(self::status($old,$now)==='pending')return 'busy';
                    if(!self::remove($old))return 'restricted';
                }
                $r=array('format'=>1,'id'=>bin2hex(random_bytes(16)),'state'=>'pending',
                    'requested_at'=>$now,'scheduled_at'=>$now+self::DELAY,'deadline'=>$now+self::DELAY+self::WINDOW);
                // Persist correlation before scheduling; the event cannot
                // complete without matching this exact current record.
                $store->put('cron_test',$r);
                $args=array($r['id']);
                $ok=wp_schedule_single_event($r['scheduled_at'],self::HOOK,$args,true);
                if($ok!==true||wp_next_scheduled(self::HOOK,$args)!==$r['scheduled_at']){
                    $r['state']='schedule_failed';$store->put('cron_test',$r);
                    self::remove($r);return 'restricted';
                }
                return 'saved';
            });
        }catch(\Throwable $e){return 'restricted';}
    }
    public static function cancel(string $id): string
    {
        if(!self::allowed()||!self::validToken($id))return 'restricted';
        try{
            global $wpdb;
            return (new CoreReportStore($wpdb,true))->exclusive(static function(CoreReportStore $store)use($id){
                $r=$store->get('cron_test');
                if(!self::valid($r)||$r['id']!==$id||$r['state']!=='pending')return 'restricted';
                if(!self::remove($r))return 'restricted';
                $r['state']='cancelled';$store->put('cron_test',$r);return 'saved';
            });
        }catch(\Throwable $e){return 'restricted';}
    }
    /** Native callback only; no actor/account identities, payloads, or output. */
    public static function observe($id): void
    {
        if(!self::context()||!self::validToken($id))return;
        try{
            global $wpdb;
            $store=new CoreReportStore($wpdb,true);
            // Reject stale/unmatched callbacks before schema initialization.
            $r=$store->get('cron_test');
            if(!self::valid($r)||$r['id']!==$id||$r['state']!=='pending'||time()<$r['scheduled_at'])return;
            $store->exclusive(static function(CoreReportStore $locked)use($id){
                $r=$locked->get('cron_test');$now=time();
                if(!self::valid($r)||$r['id']!==$id||$r['state']!=='pending'||$now<$r['scheduled_at'])return 'restricted';
                $r['state']='observed';$r['executed_at']=$now;$locked->put('cron_test',$r);return 'saved';
            });
        }catch(\Throwable $e){/* A missing observation is not a successful execution. */}
    }
}
