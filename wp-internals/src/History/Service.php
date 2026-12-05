<?php
namespace UIBMS\WPInternals\History;
if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/Store.php';

use UIBMS\WPInternals\Automation\Grant;
use UIBMS\WPInternals\Automation\Store as AutomationStore;
use UIBMS\WPInternals\Automation\State;

/** Only the existing trusted writers call capture, after their source commit. */
final class Service
{
    public static function manual($db,string $prefix,int $site,string $run,string $producer,array $findings): string
    {
        try{
            if($db->prefix!==$prefix||(int)get_current_blog_id()!==$site||!current_user_can('manage_options'))return 'restricted';
            return (new Store($db))->capture('manual',$run,$producer,Contract::manualLane(),$findings,true,
                static function()use($db,$prefix,$site,$producer,$findings): bool {
                    if($db->prefix!==$prefix||(int)get_current_blog_id()!==$site||!current_user_can('manage_options'))return false;
                    if($producer==='components')foreach($findings as $finding)if(!Store::allowed($finding->data()['check_id']))return false;
                    return true;
                });
        }catch(\Throwable $error){return 'restricted';}
    }
    public static function scheduled($db,AutomationStore $source,string $profile,array $snapshot,bool $complete,array $grant): string
    {
        try{
            $prefix=$db->prefix;$site=(int)get_current_blog_id();
            if(!$source->owns()||!Grant::valid($grant)||!State::snapshot($snapshot,$profile))return 'restricted';
            $s=$source->load();$p=$s['profiles'][$profile];
            if($p['generation']!==$grant['generation']||
                ($p['snapshot']!==$snapshot&&$p['attempt']!==$snapshot))return 'restricted';
            return (new Store($db))->capture('scheduled',$snapshot['run'],$profile,'scheduled_'.$snapshot['context'],$snapshot['findings'],$complete,
                static function()use($db,$prefix,$site,$grant): bool {
                    return $db->prefix===$prefix&&(int)get_current_blog_id()===$site&&Grant::valid($grant);
                });
        }catch(\Throwable $error){return 'restricted';}
    }

    /** Source slots from v0.0.36 retain actual Cron/CLI labels but lack method/SAPI provenance.
     * Never create a history record, or invent an insertion identity, from a GET. */
    private static function retainedScheduled($db,string $id,string $lane,array $known): array
    {
        require_once dirname(__DIR__).'/Automation/Store.php';
        $s=(new AutomationStore($db))->load();
        $p=$s['profiles'][Contract::profile($id)]??null;
        $out=array();
        if($p===null)return $out;
        foreach(array('attempt','snapshot') as $slot){
            $snap=$p[$slot];
            if($snap===null||'scheduled_'.$snap['context']!==$lane||isset($known[$snap['run']]))continue;
            foreach($snap['findings'] as $row){
                if($row['check_id']!==$id||!Store::visible($row))continue;
                // This sentinel is deliberately incomparable (revision zero).
                $out[]=Contract::point($row,$snap['run'],'1',$lane,'unknown','unknown',0,false);
                $known[$snap['run']]=true;
            }
        }
        return $out;
    }

    /** No new measurements, events, writes, pruning, backfill, or outbound work. */
    public static function read(string $id,string $lane,string $range,string $before='',string $after=''): array
    {
        $v=array('state'=>'restricted','points'=>array(),'older'=>null,'comparison'=>array('state'=>'none','changes'=>array()),
            'before'=>null,'after'=>null,'usable'=>null,'uncaptured'=>false,'selection'=>'','range'=>$range);
        if(!Store::allowed($id)||!in_array($lane,Contract::LANES,true)||!isset(Contract::RANGES[$range]))return $v;
        try{
            global $wpdb;
            $started=hrtime(true);$queries=$wpdb->num_queries;$memory=memory_get_usage();
            $store=new Store($wpdb);$scheduled=strpos($lane,'scheduled_')===0;
            $read=$scheduled?$store->scheduled($id,$lane):$store->manual($id,$lane);
            $points=$read['points'];$v['state']=$read['state'];
            if($scheduled&&Contract::eligible($id)){
                $known=array_fill_keys(array_column($points,'run'),true);
                try{
                    $retained=self::retainedScheduled($wpdb,$id,$lane,$known);
                    $v['uncaptured']=!empty($retained);
                    $points=array_merge($points,$retained);
                }catch(\Throwable $error){$v['state']='restricted';}
            }elseif($lane==='legacy'&&$points)$v['uncaptured']=true;
            if($wpdb->num_queries-$queries>10||(hrtime(true)-$started)/1000000>500||memory_get_usage()-$memory>2097152){
                $v['state']='restricted';return $v;
            }
            // Ledger/source identity is authoritative for order; unmatched legacy
            // slots have no comparable insertion order and are only dated observations.
            usort($points,static function($a,$b){
                if($a['revision']!==0&&$b['revision']!==0)return Contract::order($b['sequence'],$a['sequence']);
                $time=strcmp($b['finding']['measured_at'],$a['finding']['measured_at']);
                return $time!==0?$time:Contract::order($b['sequence'],$a['sequence']);
            });
            $seen=array();$filtered=array();$period=Contract::RANGES[$range];
            $cutoff=$period?gmdate('Y-m-d H:i:s',time()-$period):'';
            foreach($points as $p){
                if(isset($seen[$p['run']]))continue;$seen[$p['run']]=true;
                $row=$p['finding'];
                if($cutoff!==''&&$row['measured_at']<$cutoff){
                    if($v['older']===null&&!in_array($row['status'],array('restricted','not_verified'),true))$v['older']=$p;
                    continue;
                }
                $filtered[]=$p;
            }
            $v['points']=$filtered;
            foreach($filtered as $p)if(!in_array($p['finding']['status'],array('restricted','not_verified'),true)){$v['usable']=$p;break;}
            if(!$filtered)return $v;
            $byRun=array();foreach($filtered as $p)$byRun[$p['run']]=$p;
            if($after!==''||$before!==''){
                if(!Contract::token($after)||!Contract::token($before)||!isset($byRun[$after],$byRun[$before])||$after===$before){
                    $v['selection']='unavailable';return $v;
                }
                $v['after']=$byRun[$after];$v['before']=$byRun[$before];
                $v['comparison']=Contract::compare($v['before'],$v['after']);return $v;
            }
            $v['after']=$filtered[0];
            // Find the latest preceding comparable observation, never skip an
            // unavailable latest attempt to manufacture a healthy comparison.
            $firstPrior=null;
            foreach(array_slice($filtered,1) as $p){
                if($firstPrior===null)$firstPrior=$p;
                $comparison=Contract::compare($p,$v['after']);
                if(!in_array($comparison['state'],array('chronology','incompatible','coverage','unverified'),true)){
                    $v['before']=$p;$v['comparison']=$comparison;return $v;
                }
            }
            if($firstPrior!==null){
                $v['before']=$firstPrior;$v['comparison']=Contract::compare($firstPrior,$v['after']);
            }elseif(!$v['after']['complete'])$v['comparison']=array('state'=>'unverified','changes'=>array());
            return $v;
        }catch(\Throwable $error){$v['state']='restricted';return $v;}
    }

    /** Chart data uses only consecutive comparable finite observations, no interpolation. */
    public static function trend(array $points,string $metric): array
    {
        $out=array();$previous=null;$anchor=null;
        foreach($points as $p){if($p['complete']&&$p['revision']===Contract::REVISION&&$p['sapi']!=='unknown'&&Contract::metric($p['finding'],$metric)!==null){$anchor=$p;break;}}
        if($anchor===null)return array();
        foreach(array_reverse($points) as $p){
            $row=$p['finding'];$value=Contract::metric($row,$metric);
            $at=strtotime($row['measured_at'].' UTC');
            $numeric=(is_int($value)||is_float($value))&&is_finite((float)$value)&&$value>=0&&$value<=9007199254740991.0;
            $compatible=$p['run']===$anchor['run']||!in_array(Contract::compare($p,$anchor)['state'],array('chronology','incompatible','coverage','unverified'),true);
            // Plot only continuous eligible segments for an approved numeric metric.
            if(!in_array($metric,Contract::trendMetrics($row['check_id']),true)||!$p['complete']||!$compatible||!$numeric||$at===false){
                $out[]=null;$previous=null;continue;
            }
            if($previous!==null){
                $state=Contract::compare($previous,$p)['state'];
                if(in_array($state,array('chronology','incompatible','coverage','unverified'),true))$out[]=null;
            }
            $out[]=array('at'=>$at,'value'=>(float)$value);$previous=$p;
        }
        return $out;
    }
}
