<?php
namespace UIBMS\WPInternals\Automation;
if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/Store.php';
require_once __DIR__.'/Collector.php';
require_once __DIR__.'/Notifications.php';

/** One site-local native dispatcher and one optional digest. No public run endpoint. */
final class Scheduler
{
    const HOOK='uibms_wpi_automation_dispatch';
    const DIGEST='uibms_wpi_automation_digest';
    const MAX_CALLBACK_QUERIES=200;
    const MAX_CALLBACK_MS=2000;
    const MAX_CALLBACK_MEMORY=8388608;
    private static function store(): Store { global $wpdb;return new Store($wpdb); }
    private static function hook(string $kind): string {return $kind==='event'?self::HOOK:self::DIGEST;}
    private static function retired(string $kind): string {return $kind==='event'?'retired':'retired_digest';}
    private static function permitted(): bool {return current_user_can('manage_options');}

    /** Invalidate before touching the native event. Retain failed cleanup correlation. */
    private static function retire(Store $store,array &$s,string $kind): bool
    {
        $key=self::retired($kind);
        if($s[$kind]!==null){
            if($s[$key]!==null)return false;
            $s[$key]=$s[$kind];$s[$kind]=null;$store->save($s);
        }
        if($s[$key]===null)return true;
        $event=$s[$key];$hook=self::hook($kind);$args=array($event['token']);
        $at=wp_next_scheduled($hook,$args);
        if($at!==false&&(!is_int($at)||wp_unschedule_event($at,$hook,$args,true)!==true))return false;
        if(wp_next_scheduled($hook,$args)!==false)return false;
        $s[$key]=null;$store->save($s);
        return true;
    }
    private static function arm(Store $store,array &$s,string $kind,?int $at): bool
    {
        if(!self::retire($store,$s,$kind))return false;
        if($at===null)return true;
        if(!$store->owns())return false;
        $event=array('token'=>State::token(),'at'=>$at);
        $s[$kind]=$event;$store->save($s);
        $hook=self::hook($kind);$args=array($event['token']);
        if(wp_schedule_single_event($at,$hook,$args,true)===true&&wp_next_scheduled($hook,$args)===$at)return true;
        self::retire($store,$s,$kind);
        return false;
    }
    private static function nextDigest(array $s,int $now): ?int
    {
        if(!$s['mail']['enabled'])return null;
        return max($now+State::MAIL_GAP,$s['mail']['last_attempt']+State::MAIL_GAP);
    }
    private static function matches(array $s,string $kind,string $token,int $now): bool
    {
        $e=$s[$kind];
        return $e!==null&&hash_equals($e['token'],$token)&&$e['at']<=$now;
    }
    private static function revoke(array &$p,string $outcome): void
    {
        $p['enabled']=false;$p['actor']=0;$p['life']='';$p['network']='';$p['generation']='';
        $p['due']=0;$p['outcome']=$outcome;
    }
    private static function revokeMail(array &$m,string $outcome): void
    {
        $m['enabled']=false;$m['actor']=0;$m['life']='';$m['network']='';$m['generation']='';$m['fingerprint']='';$m['outcome']=$outcome;
    }
    /** Explicit configuration; disabled profiles never create a native event. */
    public static function configure(string $profile,bool $enabled,int $hours,?int $first=null): string
    {
        if(!self::permitted()||!isset(State::PROFILES[$profile])||$hours<State::MIN_HOURS||$hours>State::MAX_HOURS)return 'restricted';
        $now=time();
        if($first!==null&&($first<=$now||$first>$now+31536000))return 'restricted';
        try{
            if(!$enabled&&!Store::initialized())return 'saved';
            return self::store()->exclusive(static function(Store $store)use($profile,$enabled,$hours,$first,$now){
                $s=$store->load();$p=&$s['profiles'][$profile];$p['hours']=$hours;
                if($enabled){
                    $grant=Grant::issue(get_current_user_id());if($grant===null)return 'restricted';
                    foreach($grant as $k=>$v)$p[$k]=$v;
                    $p['enabled']=true;$p['due']=$first??State::next($now,$hours);
                    $p['outcome']='pending';
                }else self::revoke($p,'disabled');
                unset($p);
                $store->save($s);
                return self::arm($store,$s,'event',State::nextDue($s,$now))?'saved':'restricted';
            },$enabled);
        }catch(\Throwable $e){return 'restricted';}
    }
    public static function severity(string $severity): string
    {
        if(!self::permitted()||!in_array($severity,array('warning','critical'),true))return 'restricted';
        try{return self::store()->exclusive(static function(Store $store)use($severity){
            $s=$store->load();$s['severity']=$severity;$store->save($s);return 'saved';
        },true);}catch(\Throwable $e){return 'restricted';}
    }
    public static function configureMail(bool $enabled,string $confirmation=''): string
    {
        if(!self::permitted())return 'restricted';
        try{
            if(!$enabled&&!Store::initialized())return 'saved';
            return self::store()->exclusive(static function(Store $store)use($enabled,$confirmation){
                $s=$store->load();$m=&$s['mail'];
                if($enabled){
                    $u=wp_get_current_user();
                    $fp=Grant::fingerprint((string)$u->user_email);
                    if($fp===null||!hash_equals($fp,$confirmation))return 'restricted';
                    $grant=Grant::issue((int)$u->ID);if($grant===null)return 'restricted';
                    foreach($grant as $k=>$v)$m[$k]=$v;
                    $m['fingerprint']=$fp;$m['enabled']=true;$m['outcome']='suppressed';
                }else self::revokeMail($m,'disabled');
                unset($m);
                $store->atomic(static function()use($store,&$s){Notifications::suppress($store);$store->save($s);});
                return self::arm($store,$s,'digest',self::nextDigest($s,time()))?'saved':'restricted';
            },$enabled);
        }catch(\Throwable $e){return 'restricted';}
    }
    public static function mark(string $id,string $state): string
    {
        if(!self::permitted()||!State::validToken($id)||!in_array($state,array('read','dismissed'),true))return 'restricted';
        try{return self::store()->exclusive(static function(Store $store)use($id,$state){$store->mark($id,$state);$store->prune(time());return 'saved';});}
        catch(\Throwable $e){return 'restricted';}
    }
    /** Recovery is explicit. Never reauthorize a revoked account or replay a claimed occurrence. */
    public static function reconcile(): string
    {
        if(!self::permitted())return 'restricted';
        try{
            if(!Store::initialized())return 'saved';
            return self::store()->exclusive(static function(Store $store){
                $s=$store->load();$now=time();
                foreach($s['profiles'] as &$p){
                    if($p['enabled']&&!Grant::valid($p))self::revoke($p,'restricted');
                    elseif($p['outcome']==='running'){$p['outcome']='indeterminate';$p['due']=max($p['due'],State::next($now,$p['hours']));}
                }
                unset($p);
                if($s['mail']['enabled']&&Grant::address($s['mail'])===null)self::revokeMail($s['mail'],'suppressed');
                $store->atomic(static function()use($store,&$s){
                    if(!$s['mail']['enabled'])Notifications::suppress($store);
                    elseif($s['mail']['outcome']==='pending'&&$s['digest']===null){
                        $claimed=array();
                        foreach($store->inbox() as $row)if($row['delivery']==='claimed')$claimed[]=$row['id'];
                        $store->delivery($claimed,'claimed','unknown');$s['mail']['outcome']='unknown';
                    }
                    $store->prune(time());$store->save($s);
                });
                $a=self::arm($store,$s,'event',State::nextDue($s,$now));
                // Do not defer a valid existing digest simply because a diagnostic schedule is reconciled.
                $b=$s['mail']['enabled']&&$s['digest']!==null&&wp_next_scheduled(self::DIGEST,array($s['digest']['token']))===$s['digest']['at']
                    ?true:self::arm($store,$s,'digest',self::nextDigest($s,$now));
                return $a&&$b?'saved':'restricted';
            });
        }catch(\Throwable $e){return 'restricted';}
    }
    /** Native callback only, exact persisted event, no current-user impersonation. */
    public static function dispatch($token): string
    {
        $context=Collector::context();
        global $wpdb;
        $started=hrtime(true);$queries=$wpdb->num_queries;$memory=memory_get_usage();
        $withinBudget=static function(int $reserveQueries=0,int $reserveMs=0,int $reserveMemory=0)use($wpdb,$started,$queries,$memory){
            return (hrtime(true)-$started)/1000000+$reserveMs<self::MAX_CALLBACK_MS
                &&$wpdb->num_queries-$queries+$reserveQueries<self::MAX_CALLBACK_QUERIES
                &&memory_get_usage()-$memory+$reserveMemory<self::MAX_CALLBACK_MEMORY;
        };
        if($context===null||!State::validToken($token))return 'restricted';
        try{
            if(!Store::initialized())return 'restricted';
            return self::store()->exclusive(static function(Store $store)use($token,$context,$withinBudget){
                $s=$store->load();$now=time();
                if(!self::matches($s,'event',$token,$now)||!self::retire($store,$s,'event'))return 'restricted';
                $id=State::due($s,$now);
                if($id===null)return self::arm($store,$s,'event',State::nextDue($s,$now))?'saved':'restricted';
                $p=&$s['profiles'][$id];$s['last_dispatch']=$now;
                if(!Grant::valid($p)){
                    self::revoke($p,'restricted');unset($p);$store->save($s);
                    self::arm($store,$s,'event',State::nextDue($s,$now));return 'restricted';
                }
                $wasDeferred=$p['outcome']==='deferred';
                $p['started']=$now;$p['due']=State::next($now,$p['hours']);$p['outcome']='running';
                $store->save($s);
                $grant=$p;
                global $wpdb;
                $result=Collector::exclusive($wpdb,static function(callable $owned)use($wpdb,$store,&$s,$id,$grant,$context,$now,$withinBudget){
                    if(!$withinBudget())return 'failed';
                    if(!$owned()||!$store->owns()||!Grant::valid($grant))return 'restricted';
                    try{$rows=Collector::collect($wpdb,$id,$grant);}catch(\Throwable $e){return 'failed';}
                    if(!$withinBudget())return 'failed';
                    if(!$owned()||!$store->owns()||!Grant::valid($grant))return 'restricted';
                    $snapshot=array('run'=>State::token(),'context'=>$context,'at'=>time(),'findings'=>$rows);
                    if(!State::snapshot($snapshot,$id))return 'failed';
                    $complete=true;
                    foreach($rows as $row)if(in_array($row['status'],array('restricted','not_verified'),true))$complete=false;
                    $retained=$s['profiles'][$id]['snapshot'];
                    if(!State::fitsSnapshots($complete||$retained===null?$snapshot:$retained,$complete||$retained===null?null:$snapshot))return 'failed';
                    // Snapshot + deduplication + notifications are committed together.
                    $store->atomic(static function()use($store,&$s,$id,$snapshot,$complete,$grant,$owned){
                        if(!$owned()||!Grant::valid($grant))throw new \RuntimeException('Grant or lock lost');
                        $p=&$s['profiles'][$id];
                        if($complete||$p['snapshot']===null){$p['snapshot']=$snapshot;$p['attempt']=null;}
                        else $p['attempt']=$snapshot;
                        $p['finished']=time();$p['outcome']=$complete?'saved':'partial';
                        unset($p);
                        Notifications::record($store,$s,$id,$snapshot,$complete);
                        if(!$owned()||!Grant::valid($grant))throw new \RuntimeException('Grant or lock lost');
                        $store->save($s);
                    });
                    // Preserve the already committed snapshot/alerts on any
                    // optional history failure. Reserve budget for capture
                    // including first-use DDL and subsequent dispatcher work.
                    if($withinBudget(48,1200,1572864)){
                        try{
                            require_once dirname(__DIR__).'/History/Service.php';
                            \UIBMS\WPInternals\History\Service::scheduled($wpdb,$store,$id,$snapshot,$complete,$grant);
                        }catch(\Throwable $historyError){ /* Authoritative snapshot remains. */ }
                    }
                    return 'saved';
                });
                if(!$store->owns())return 'restricted';
                if($result!=='saved'){
                    $p['finished']=time();
                    if($result==='busy'){
                        $p['outcome']='deferred';if(!$wasDeferred)$p['due']=$now+State::GAP;
                    }elseif(!Grant::valid($p))self::revoke($p,'restricted');
                    else $p['outcome']=$result==='failed'?'failed':'restricted';
                    $store->save($s);
                }
                unset($p);
                $armed=self::arm($store,$s,'event',State::nextDue($s,time()));
                return $armed?$result:'restricted';
            });
        }catch(\Throwable $e){return 'restricted';}
    }
    /** Claim once, release SQL locks before transport, then record observed outcome. */
    public static function digest($token): string
    {
        if(Collector::context()===null||!State::validToken($token))return 'restricted';
        try{
            if(!Store::initialized())return 'restricted';
            $claim=self::store()->exclusive(static function(Store $store)use($token){
                $s=$store->load();$now=time();
                if(!self::matches($s,'digest',$token,$now)||!self::retire($store,$s,'digest'))return 'restricted';
                if(Grant::address($s['mail'])===null){
                    self::revokeMail($s['mail'],'suppressed');
                    $store->atomic(static function()use($store,&$s){Notifications::suppress($store);$store->save($s);});
                    return 'restricted';
                }
                if($now-$s['mail']['last_attempt']<State::MAIL_GAP){
                    return self::arm($store,$s,'digest',self::nextDigest($s,$now))?'saved':'restricted';
                }
                $store->prune($now);
                $rows=Notifications::pending($store);
                if(!$rows){
                    $s['mail']['outcome']='suppressed';$store->save($s);
                    return self::arm($store,$s,'digest',self::nextDigest($s,$now))?'saved':'restricted';
                }
                $ids=array_column($rows,'id');
                $s['mail']['last_attempt']=$now;$s['mail']['outcome']='pending';
                $store->atomic(static function()use($store,&$s,$ids){
                    $store->delivery($ids,'pending','claimed');$store->save($s);
                });
                return array('ids'=>$ids,'generation'=>$s['mail']['generation'],'at'=>$now);
            });
            if(!is_array($claim))return $claim;
            $outcome='unknown';
            // No SQL advisory or diagnostic lock across native transport.
            // A revocation observed before submission suppresses the claim.
            $s=self::store()->load();
            if($s['mail']['generation']!==$claim['generation']||$s['mail']['last_attempt']!==$claim['at']||$s['mail']['outcome']!=='pending'){
                $outcome='suppressed';
            }else{
                $address=Grant::address($s['mail']);
                if($address===null)$outcome='suppressed';
                else{
                    $subject='WP Internals: diagnostic notifications';
                    $body=sprintf('WP Internals has recorded %d new diagnostic notifications. Review the saved findings in your WordPress administration.',count($claim['ids']))
                        ."\n\n".admin_url('admin.php?page=wp-internals&wpi_view=settings&wpi_settings_category=automation&wpi_tab=notifications');
                    try{$outcome=wp_mail($address,$subject,$body,array('Content-Type: text/plain; charset=UTF-8'))===true?'accepted':'failed';}
                    catch(\Throwable $e){$outcome='unknown';}
                }
            }
            return self::store()->exclusive(static function(Store $store)use($claim,$outcome){
                $s=$store->load();
                $current=$s['mail']['generation']===$claim['generation']&&$s['mail']['last_attempt']===$claim['at']&&$s['mail']['outcome']==='pending';
                $store->atomic(static function()use($store,&$s,$claim,$outcome,$current){
                    $store->delivery($claim['ids'],'claimed',$outcome);
                    if($current){$s['mail']['outcome']=$outcome;if(Grant::address($s['mail'])===null)self::revokeMail($s['mail'],$outcome);}
                    $store->save($s);
                });
                if(!$current)return 'restricted';
                return self::arm($store,$s,'digest',self::nextDigest($s,time()))?'saved':'restricted';
            });
        }catch(\Throwable $e){return 'restricted';}
    }
    /** Read-only admin snapshot. Invalid or missing events are displayed, never repaired on GET. */
    public static function read(): array
    {
        if(!self::permitted())return array('storage'=>'restricted');
        try{
            $store=self::store();$s=$store->load();$now=time();
            $eventOk=$s['event']!==null&&wp_next_scheduled(self::HOOK,array($s['event']['token']))===$s['event']['at'];
            $digestOk=$s['digest']!==null&&wp_next_scheduled(self::DIGEST,array($s['digest']['token']))===$s['digest']['at'];
            $states=array();
            foreach($s['profiles'] as $id=>$p){
                $state=$p['outcome'];
                if($p['enabled']){
                    if(!Grant::valid($p))$state='restricted';
                    elseif(!$eventOk)$state=$state==='running'?'indeterminate':'missing';
                    elseif($p['due']<$now)$state='overdue';
                }
                $states[$id]=$state;
            }
            $mailStatus=$s['mail']['outcome'];
            if($s['mail']['enabled']){
                if(Grant::address($s['mail'])===null)$mailStatus='restricted';
                elseif(!$digestOk)$mailStatus=$mailStatus==='pending'?'unknown':'missing';
                elseif($s['digest']['at']<$now)$mailStatus='overdue';
            }
            return array('storage'=>Store::initialized()?'ready':'uninitialized','state'=>$s,'profiles'=>$states,
                'mail_status'=>$mailStatus,'alerts'=>$store->inbox());
        }catch(\Throwable $e){return array('storage'=>'restricted');}
    }
    /** Native activation/deactivation: invalidate without creating tables or enumerating sites. */
    public static function lifecycle(bool $networkWide,bool $activation): void
    {
        try{
            if(!Grant::rotate($networkWide))return;
            if($networkWide||!Store::initialized())return;
            self::store()->exclusive(static function(Store $store){
                $s=$store->load();
                foreach($s['profiles'] as &$p)self::revoke($p,'disabled');
                unset($p);self::revokeMail($s['mail'],'disabled');
                $store->atomic(static function()use($store,&$s){Notifications::suppress($store);$store->save($s);});
                self::retire($store,$s,'event');self::retire($store,$s,'digest');
                return 'saved';
            });
        }catch(\Throwable $e){/* A revoked generation cannot authorize another callback. */}
    }
}
