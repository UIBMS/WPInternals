<?php
namespace UIBMS\WPInternals\Diagnostics;
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/ComponentInventory.php';
require_once __DIR__.'/ComponentAccess.php';
require_once __DIR__.'/CoreReportStore.php';
require_once __DIR__.'/Storage.php';

/** Four fixed slots in the shared report-store implementation; strict typed payloads. */
final class ComponentReport
{
    const INVENTORY_BYTES=131072;
    const FILE_BYTES=16384;
    const MAX_ROWS=187;
    private static function fileCheck(string $id): bool {return in_array($id,array('components.files','components.ownership'),true);}
    public static function slot(string $id,bool $usable=false): string {return (self::fileCheck($id)?'files':'inventory').($usable?'_usable':'_latest');}
    public static function row(array $r): bool
    {
        $keys=array('kind','id','name','version','wp_min','php_min','tested','state','parent','format','deps','deps_known','issue','update','preference','new_version');
        if(array_keys($r)!==$keys||!in_array($r['kind'],array('plugin','theme','mu','dropin'),true)||!is_string($r['id'])||
            !LocalFilesystem::relative($r['id'])||!is_string($r['name'])||strlen($r['name'])>96||
            ($r['name']!==substr($r['id'],0,96)&&(!preg_match('/\A[\p{L}\p{N} .,_()+&!:-]{1,96}\z/uD',$r['name'])||strlen($r['name'])>96))||
            !is_string($r['parent'])||($r['parent']!==''&&!LocalFilesystem::relative($r['parent']))||
            !in_array($r['state'],array('unknown','active','network','inactive','parent','mu','dropin','missing_reference'),true)||
            !in_array($r['format'],array('unknown','classic','block'),true)||!is_array($r['deps'])||count($r['deps'])>32||
            array_values($r['deps'])!==$r['deps']||!is_bool($r['deps_known'])||
            !in_array($r['issue'],array('none','unknown_parent','missing_parent','cache_active','requires_wp','requires_php','requires_both','requirements_unknown','tested_older','dependency_missing','dependency_inactive','dependency_ambiguous','dependency_cycle','dependency_unknown','ownership_unknown'),true)||
            !in_array($r['update'],array('unknown','reported','none_reported','stale','version_unverified'),true)||
            !in_array($r['preference'],array('unknown','enabled','disabled'),true))return false;
        foreach(array('version','wp_min','php_min','tested','new_version') as $k){
            if(!is_string($r[$k])||($r[$k]!==''&&ComponentInventory::version($r[$k])!==$r[$k]))return false;
        }
        foreach($r['deps'] as $slug)if(!is_string($slug)||!preg_match('/\A[a-z0-9][a-z0-9-]{0,63}\z/D',$slug))return false;
        if($r['kind']==='dropin'&&!in_array($r['id'],ComponentInventory::DROPINS,true))return false;
        if(in_array($r['kind'],array('plugin','mu'),true)&&substr($r['id'],-4)!=='.php')return false;
        if($r['kind']==='mu'&&strpos($r['id'],'/')!==false)return false;
        return true;
    }
    private static function valid(array $r,string $id,int $site): bool
    {
        if(array_keys($r)!==array('schema','site','run','check','at','context','complete','detail_complete','rows')||
            $r['schema']!==1||$r['site']!==$site||$r['check']!==$id||!in_array($id,ComponentAccess::IDS,true)||
            !is_string($r['run'])||!preg_match('/\A[a-f0-9]{32}\z/D',$r['run'])||
            !is_string($r['at'])||!in_array($r['context'],array('manual_web','manual_cli'),true)||
            !is_bool($r['complete'])||!is_bool($r['detail_complete'])||!is_array($r['rows'])||
            count($r['rows'])>(self::fileCheck($id)?1:self::MAX_ROWS)||array_values($r['rows'])!==$r['rows'])return false;
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$r['at'],new \DateTimeZone('UTC'));
        if(!$date||$date->format('Y-m-d H:i:s')!==$r['at'])return false;
        $counts=array('plugin'=>0,'theme'=>0,'mu'=>0,'dropin'=>0);$ids=array();
        foreach($r['rows'] as $row){
            if(!is_array($row)||!self::row($row))return false;
            $key=ComponentInventory::identity($row['kind'],$row['id']);
            if(isset($ids[$key]))return false;$ids[$key]=true;++$counts[$row['kind']];
        }
        return $counts['plugin']<=100&&$counts['theme']<=50&&$counts['mu']<=25&&$counts['dropin']<=count(ComponentInventory::DROPINS);
    }
    private static function validatedMap(?array $map,string $slot,int $site): array
    {
        if($map===null)return array();
        if(count($map)>count(ComponentAccess::IDS))throw new \RuntimeException('Component report capacity');
        foreach($map as $id=>$row){
            if(!is_string($id)||!is_array($row)||self::slot($id,substr($slot,-7)==='_usable')!==$slot||
                !self::valid($row,$id,$site))throw new \RuntimeException('Invalid component report');
        }
        return $map;
    }
    public static function read(string $id,bool $usable=false): ?array
    {
        if(!ComponentAccess::allowed($id))return null;
        try{
            global $wpdb;$site=(int)get_current_blog_id();
            $slot=self::slot($id,$usable);
            $store=new CoreReportStore($wpdb,false,false,true);
            $map=self::validatedMap($store->get($slot),$slot,$site);
            return ComponentAccess::allowed($id)&&(int)get_current_blog_id()===$site?($map[$id]??null):null;
        }catch(\Throwable $error){return null;}
    }
    /** Save only under the confirmed primary writer's lock, after its commit. */
    public static function save($db,string $id,string $run,string $at,array $rows,bool $complete): string
    {
        if(!ComponentAccess::allowed($id))return 'restricted';
        $site=(int)get_current_blog_id();$prefix=$db->prefix;
        $context=defined('WP_CLI')&&WP_CLI||PHP_SAPI==='cli'?'manual_cli':'manual_web';
        $report=array('schema'=>1,'site'=>$site,'run'=>$run,'check'=>$id,'at'=>$at,'context'=>$context,
            'complete'=>$complete,'detail_complete'=>true,'rows'=>array_values($rows));
        if(!self::valid($report,$id,$site))return 'restricted';
        $store=new CoreReportStore($db,false,false,true);
        $started=hrtime(true);$queries=$db->num_queries;$memory=memory_get_usage();
        return $store->exclusive(static function(CoreReportStore $s)use($db,$prefix,$site,$id,$report,$started,$queries,$memory){
            $within=static function()use($db,$started,$queries,$memory): bool {return $db->num_queries-$queries<=14&&(hrtime(true)-$started)/1000000<250&&memory_get_usage()-$memory<1048576;};
            $allowed=static function()use($db,$prefix,$site,$id): bool {return $db->prefix===$prefix&&(int)get_current_blog_id()===$site&&ComponentAccess::allowed($id);};
            if(!$allowed())return 'restricted';
            $slot=self::slot($id);$usable=self::slot($id,true);
            $latest=self::validatedMap($s->get($slot),$slot,$site);
            $good=self::validatedMap($s->get($usable),$usable,$site);
            $cap=self::fileCheck($id)?self::FILE_BYTES:self::INVENTORY_BYTES;
            $r=$report;$latest[$id]=$r;
            // Do not discard other categories to make room. Preserve the full
            // original summary and explicitly limit this new detail report.
            while(strlen((string)json_encode($latest,JSON_UNESCAPED_SLASHES))>$cap&&$r['rows']){
                $r['rows']=array_slice($r['rows'],0,intdiv(count($r['rows']),2));$r['detail_complete']=false;$latest[$id]=$r;
            }
            if(strlen((string)json_encode($latest,JSON_UNESCAPED_SLASHES))>$cap||!$allowed()||!$within())return 'restricted';
            $s->put($slot,$latest);
            if($r['complete']&&$r['detail_complete']){
                $good[$id]=$r;
                if(strlen((string)json_encode($good,JSON_UNESCAPED_SLASHES))<=$cap&&$allowed()&&$within())$s->put($usable,$good);
            }
            return 'saved';
        });
    }
    public static function selectionToken(array $report,array $row): string
    {return hash('sha256',$report['site'].':'.$report['run'].':'.$row['kind'].':'.$row['id']);}
    /** Select only a current, fully authorized retained inventory row by opaque identity. */
    public static function selection(string $token): ?array
    {
        if(!preg_match('/\A[a-f0-9]{64}\z/D',$token)||!ComponentAccess::allowed('components.files'))return null;
        $found=null;
        foreach(array('components.plugins','components.themes','components.special') as $id){
            $r=self::read($id);
            if(!$r||!$r['complete']||!$r['detail_complete'])continue;
            foreach($r['rows'] as $row){
                if($row['state']==='missing_reference'||self::selectionToken($r,$row)!==$token)continue;
                global $wpdb;$current=(new Storage($wpdb))->componentLatest($id);
                if(!$current||$current['run']!==$r['run']||$found!==null)return null;$found=$row;
            }
        }
        return $found;
    }
    public static function selections(): array
    {
        $out=array();
        if(!ComponentAccess::allowed('components.files'))return $out;
        foreach(array('components.plugins','components.themes','components.special') as $id){
            $r=self::read($id);
            if(!$r||!$r['complete']||!$r['detail_complete'])continue;
            foreach($r['rows'] as $row){
                if($row['state']!=='missing_reference')$out[self::selectionToken($r,$row)]=$row;
            }
        }
        return $out;
    }
}
