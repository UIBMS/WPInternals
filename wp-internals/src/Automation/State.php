<?php
namespace UIBMS\WPInternals\Automation;
if (!defined('ABSPATH')) { exit; }
require_once dirname(__DIR__).'/Diagnostics/Engine.php';

use UIBMS\WPInternals\Diagnostics\Finding;

/** Bounded, versioned data contract. Never trust a persisted callback or grant. */
final class State
{
    const FORMAT=1;
    const MIN_HOURS=1;
    const MAX_HOURS=168;
    const GAP=300;
    const MAIL_GAP=86400;
    const MAX_SNAPSHOT=16384;
    const MAX_BYTES=65536;
    const PROFILES=array(
        'wordpress'=>array('core.audit_version','core.audit_configuration'),
        'database'=>array('database.version','database.connection','database.tables','database.options','database.transients','database.revisions'),
        'php'=>array('runtime.php_version','runtime.lifecycle','runtime.extensions','runtime.memory','runtime.request_limits','runtime.wordpress','runtime.database_advisor')
    );
    const OUTCOMES=array('never','disabled','pending','running','saved','partial','failed','restricted','deferred','indeterminate');
    const MAIL_OUTCOMES=array('disabled','pending','accepted','failed','suppressed','unknown');
    public static function token(): string { return bin2hex(random_bytes(16)); }
    public static function validToken($v): bool { return is_string($v)&&preg_match('/\A[a-f0-9]{32}\z/D',$v)===1; }
    public static function validTime($v): bool { return is_int($v)&&$v>=0; }
    public static function hours($v): ?int
    { return is_string($v)&&preg_match('/\A[1-9][0-9]{0,2}\z/D',$v)&& (int)$v<=self::MAX_HOURS?(int)$v:null; }
    public static function profile(): array
    {
        return array('enabled'=>false,'hours'=>24,'actor'=>0,'life'=>'','network'=>'','generation'=>'','due'=>0,
            'started'=>0,'finished'=>0,'outcome'=>'never','snapshot'=>null,'attempt'=>null,'conditions'=>array());
    }
    public static function defaults(int $site): array
    {
        return array('format'=>self::FORMAT,'site'=>$site,'profiles'=>array_fill_keys(array_keys(self::PROFILES),self::profile()),
            'event'=>null,'retired'=>null,'digest'=>null,'retired_digest'=>null,'severity'=>'warning','mail'=>array('enabled'=>false,'actor'=>0,
            'life'=>'','network'=>'','generation'=>'','fingerprint'=>'','last_attempt'=>0,'outcome'=>'disabled'),
            'alert_status'=>'ready','last_dispatch'=>0);
    }
    public static function event($v): bool
    {
        return $v===null||(is_array($v)&&array_keys($v)===array('token','at')&&self::validToken($v['token'])&&self::validTime($v['at'])&&$v['at']>0);
    }
    public static function snapshot($v,string $profile): bool
    {
        if ($v===null) return true;
        if(!is_array($v)||array_keys($v)!==array('run','context','at','findings')||!self::validToken($v['run'])
            ||!in_array($v['context'],array('cron','cli'),true)||!self::validTime($v['at'])||$v['at']===0
            ||!is_array($v['findings'])||count($v['findings'])!==count(self::PROFILES[$profile]))return false;
        $ids=array();
        foreach($v['findings'] as $row){
            if(!is_array($row))return false;
            try { $normalized=Finding::fromRow($row)->data(); if($normalized!==$row)return false; $ids[]=$normalized['check_id']; }catch(\Throwable $e){return false;}
        }
        $json=json_encode($v);
        return $ids===self::PROFILES[$profile]&&is_string($json)&&strlen($json)<=self::MAX_SNAPSHOT;
    }
    public static function fitsSnapshots($retained,$attempt): bool
    {
        $json=json_encode(array($retained,$attempt));
        return is_string($json)&&strlen($json)<=self::MAX_SNAPSHOT;
    }
    public static function conditionKey(string $profile,string $check,string $context): string
    {
        if(!isset(self::PROFILES[$profile])||!in_array($check,self::PROFILES[$profile],true)||!in_array($context,array('cron','cli'),true))
            throw new \InvalidArgumentException('Invalid notification condition context');
        return $profile==='php'?$check.':'.$context:$check;
    }
    private static function conditionKeys(string $profile): array
    {
        if($profile!=='php')return self::PROFILES[$profile];
        $keys=array();
        foreach(self::PROFILES[$profile] as $id){$keys[]=$id.':cron';$keys[]=$id.':cli';}
        return $keys;
    }
    public static function validate(array $s,int $site): bool
    {
        $d=self::defaults($site);
        if(array_keys($s)!==array_keys($d)||$s['format']!==self::FORMAT||$s['site']!==$site
            ||!is_array($s['profiles'])||array_keys($s['profiles'])!==array_keys(self::PROFILES)
            ||!self::event($s['event'])||!self::event($s['retired'])||!self::event($s['digest'])||!self::event($s['retired_digest'])||($s['event']!==null&&$s['retired']!==null)||($s['digest']!==null&&$s['retired_digest']!==null)||!in_array($s['severity'],array('warning','critical'),true)
            ||!in_array($s['alert_status'],array('ready','restricted','capacity'),true)||!self::validTime($s['last_dispatch']))return false;
        foreach($s['profiles'] as $id=>$p){
            if(!is_array($p)||array_keys($p)!==array_keys(self::profile())||!is_bool($p['enabled'])
                ||!is_int($p['hours'])||$p['hours']<self::MIN_HOURS||$p['hours']>self::MAX_HOURS
                ||!self::validTime($p['actor'])||!self::validTime($p['due'])||!self::validTime($p['started'])||!self::validTime($p['finished'])
                ||!in_array($p['outcome'],self::OUTCOMES,true)||!self::snapshot($p['snapshot'],$id)||!self::snapshot($p['attempt'],$id)
                ||!self::fitsSnapshots($p['snapshot'],$p['attempt'])
                ||!is_array($p['conditions'])||count($p['conditions'])>count(self::PROFILES[$id])*($id==='php'?2:1))return false;
            if(!self::grantShape($p))return false;
            if($p['enabled']&&$p['due']===0)return false;
            foreach($p['conditions'] as $check=>$condition){
                if(!in_array($check,self::conditionKeys($id),true)||!is_array($condition)
                    ||array_keys($condition)!==array('code','severity')||!is_string($condition['code'])
                    ||!Finding::validIdentifier($condition['code'])||!in_array($condition['severity'],array('warning','critical'),true))return false;
            }
        }
        $m=$s['mail'];
        if(!is_array($m)||array_keys($m)!==array_keys($d['mail'])||!is_bool($m['enabled'])||!self::validTime($m['actor'])
            ||!self::validTime($m['last_attempt'])||!in_array($m['outcome'],self::MAIL_OUTCOMES,true)
            ||!is_string($m['fingerprint'])||($m['fingerprint']!==''&&!preg_match('/\A[a-f0-9]{64}\z/D',$m['fingerprint']))||($m['enabled']&&$m['fingerprint']==='')
            ||!self::grantShape($m))return false;
        $encoded=json_encode($s);
        return is_string($encoded)&&strlen($encoded)<=self::MAX_BYTES;
    }
    private static function grantShape(array $p): bool
    {
        return is_string($p['life'])&&is_string($p['network'])&&is_string($p['generation'])&&($p['generation']===''||self::validToken($p['generation']))
            &&($p['life']===''||self::validToken($p['life']))&&($p['network']===''||self::validToken($p['network']))
            &&(!$p['enabled']||($p['actor']>0&&self::validToken($p['life'])&&self::validToken($p['generation'])));
    }
    /** Coalesce all missed intervals; advance from actual start, never catch up. */
    public static function next(int $now,int $hours): int { return $now+$hours*3600; }
    public static function due(array $s,int $now): ?string
    {
        $key=null;$at=PHP_INT_MAX;
        foreach($s['profiles'] as $id=>$p){if($p['enabled']&&$p['due']<=$now&&$p['due']<$at){$key=$id;$at=$p['due'];}}
        return $key;
    }
    public static function nextDue(array $s,int $now): ?int
    {
        $times=array();
        foreach($s['profiles'] as $p)if($p['enabled'])$times[]=$p['due'];
        if(!$times)return null;
        return max($now+1,$s['last_dispatch']+self::GAP,min($times));
    }
    /** Strict future local date; reject nonexistent or ambiguous DST wall times. */
    public static function firstTime($text,int $now,\DateTimeZone $zone): ?int
    {
        if(!is_string($text)||!preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}\z/D',$text))return null;
        $dt=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$text,$zone);
        if(!$dt||$dt->format('Y-m-d\TH:i')!==$text)return null;
        $at=$dt->getTimestamp();
        if($at<=$now||$at>$now+31536000)return null;
        $utc=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$text,new \DateTimeZone('UTC'));
        $wall=$utc->getTimestamp();
        $transitions=$zone->getTransitions($at-86400,$at+86400);
        if(is_array($transitions)){
            $offsets=array_unique(array_column($transitions,'offset'));
            $matches=0;
            foreach($offsets as $offset){if((new \DateTimeImmutable('@'.($wall-$offset)))->setTimezone($zone)->format('Y-m-d\TH:i')===$text)++$matches;}
            if($matches!==1)return null;
        }
        return $at;
    }
}
