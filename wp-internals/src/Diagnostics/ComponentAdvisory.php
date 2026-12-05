<?php
namespace UIBMS\WPInternals\Diagnostics;
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/ComponentWork.php';
require_once __DIR__.'/CoreIntelligence.php';

/** Bounded retained manual component intelligence; no scheduling or GET collection. */
final class ComponentAdvisory
{
    const CATEGORY='components.vulnerabilities';
    const MAX_ROWS=150;
    const MAX_DETAIL=12;
    const MAX_AGE=604800;
    const STATES=array('recorded','partial','stale','no_advisory_list','unverified','unreachable','rate_limited','identity_unverified');
    public static function allowed(): bool
    {return ComponentAccess::allowed('components.plugins')&&ComponentAccess::allowed('components.themes')&&(!is_multisite()||(int)get_current_blog_id()===(int)get_main_site_id());}
    /** A directory name alone is not proof of a commercial/custom product identity. */
    public static function slug(array $row,?array $cache): ?string
    {
        if(!ComponentWork::validRow($row)||!$cache||($cache['checked'][$row['id']]??null)!==$row['version'])return null;
        $kind=$row['kind'];$id=$row['id'];
        $slug=$kind==='theme'?$id:(strpos($id,'/')===false?substr($id,0,-4):explode('/',$id)[0]);
        if(!preg_match('/\A[a-z0-9][a-z0-9-]{0,63}\z/D',$slug))return null;
        $item=$cache['response'][$id]??($cache['no_update'][$id]??null);
        $item=is_object($item)?get_object_vars($item):$item;
        if(!is_array($item)||($item[$kind]??null)!==$id||isset($item['slug'])&&$item['slug']!==$slug)return null;
        $official='https://wordpress.org/'.$kind.'s/'.$slug;
        $uri=$item['id']??null;$url=$item['url']??null;
        if($uri!==null)return is_string($uri)&&in_array(rtrim($uri,'/'),array('w.org/'.$kind.'s/'.$slug,$official),true)?$slug:null;
        if(is_string($url)&&rtrim($url,'/')===$official)return $slug;
        return null;
    }
    public static function key(array $row): string
    {return hash('sha256',$row['kind'].':'.$row['id'].':'.$row['version']);}
    public static function candidates(): array
    {
        if(!self::allowed())return array();
        $out=array();
        $caches=array('plugin'=>ComponentWork::cache('plugin'),'theme'=>ComponentWork::cache('theme'));
        foreach(array('components.plugins','components.themes') as $id){
            $r=ComponentWork::current($id);
            if(!$r)continue;
            foreach($r['rows'] as $row){
                if(!ComponentWork::validRow($row))continue;
                $token=ComponentWork::token($r,$row);
                $out[$token]=array('row'=>$row,'slug'=>self::slug($row,$caches[$row['kind']]));
            }
        }
        return $out;
    }
    /** Accept only closed schema; render nothing from raw provider data. */
    private static function map(?array $data): array
    {
        if($data===null)return array();
        if(($data['schema']??null)!==1||!is_array($data['rows']??null)||count($data['rows'])>self::MAX_ROWS)throw new \RuntimeException('Invalid advisory slots');
        $out=array();
        foreach($data['rows'] as $key=>$r){
            if(!ComponentWork::validToken($key)||!is_array($r)||array_keys($r)!==array('at','state','slug','version','source_at','total','omitted','advisories')||
                !is_int($r['at'])||$r['at']<=0||$r['at']>time()+300||!in_array($r['state'],self::STATES,true)||
                !is_string($r['slug'])||($r['slug']!==''&&!preg_match('/\A[a-z0-9][a-z0-9-]{0,63}\z/D',$r['slug']))||
                !ComponentInventory::stable($r['version'])||!is_int($r['source_at'])||$r['source_at']<0||$r['source_at']>time()+300||
                !is_int($r['total'])||$r['total']<0||$r['total']>CoreIntelligence::MAX_ADVISORIES||!is_int($r['omitted'])||$r['omitted']<0||
                !is_array($r['advisories'])||count($r['advisories'])>self::MAX_DETAIL||$r['total']!==count($r['advisories'])+$r['omitted'])throw new \RuntimeException('Invalid advisory report');
            foreach($r['advisories'] as $a){
                if(!is_array($a)||array_keys($a)!==array('name','cves','score','min','max','unfixed','link')||
                    !is_string($a['name'])||strlen($a['name'])>200||!is_array($a['cves'])||count($a['cves'])>5||
                    ($a['score']!==null&&(!(is_float($a['score'])||is_int($a['score']))||$a['score']<0||$a['score']>10))||
                    !is_string($a['min'])||strlen($a['min'])>48||!is_string($a['max'])||strlen($a['max'])>48||
                    ($a['unfixed']!==null&&!is_bool($a['unfixed']))||
                    ($a['link']!==null&&(!is_string($a['link'])||strlen($a['link'])>512||strpos($a['link'],'https://')!==0)))throw new \RuntimeException('Invalid retained advisory');
                foreach($a['cves'] as $cve)if(!is_string($cve)||!preg_match('/\ACVE-\d{4}-\d{4,10}\z/D',$cve))throw new \RuntimeException('Invalid advisory CVE');
            }
            if($r['at']>=time()-2592000)$out[$key]=$r;
        }
        return $out;
    }
    public static function read(): array
    {
        if(!self::allowed())return array('latest'=>array(),'usable'=>array());
        try{
            $s=ComponentWork::store();return array('latest'=>self::map($s->get('advisory_latest')),'usable'=>self::map($s->get('advisory_usable')));
        }catch(\Throwable $e){return array('latest'=>array(),'usable'=>array());}
    }
    private static function compact(string $state,string $slug,string $version,?array $report): array
    {
        $rows=array();
        foreach(array_slice($report['advisories']??array(),0,self::MAX_DETAIL) as $r){
            $rows[]=array('name'=>$r['name'],'cves'=>array_slice($r['cves'],0,5),'score'=>$r['score'],
                'min'=>trim(($r['min_operator']??'').' '.($r['min_version']??'')),'max'=>trim(($r['max_operator']??'').' '.($r['max_version']??'')),
                'unfixed'=>$r['unfixed'],'link'=>$r['link']??($r['references'][0]??null));
        }
        $total=count($report['advisories']??array());
        return array('at'=>time(),'state'=>$state,'slug'=>$slug,'version'=>$version,'source_at'=>(int)($report['source_updated']??0),
            'total'=>$total,'omitted'=>$total-count($rows),'advisories'=>$rows);
    }
    private static function saveMap(CoreReportStore $s,string $slot,array $map,string $key,array $report): void
    {
        unset($map[$key]);$map[$key]=$report;
        while(count($map)>self::MAX_ROWS||strlen((string)json_encode(array('schema'=>1,'rows'=>$map),JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION))>CoreReportStore::COMPONENT_WORK_BYTES){
            // Preserve the new report; oldest retained records expire first.
            if(count($map)<=1)throw new \RuntimeException('Advisory report capacity');
            array_shift($map);
        }
        $s->put($slot,array('schema'=>1,'rows'=>$map));
    }
    /** At most one explicit HTTPS provider request; retained on failure, no background work. */
    public static function scan(string $token): string
    {
        if(!self::allowed()||!ComponentWork::validToken($token)||!isset(self::candidates()[$token]))return 'restricted';
        return ComponentWork::store()->exclusive(static function(CoreReportStore $s)use($token){
            if(!self::allowed())return 'restricted';
            $items=self::candidates();$item=$items[$token]??null;
            if(!$item)return 'restricted';
            $row=$item['row'];$slug=$item['slug'];$key=self::key($row);
            $latest=self::map($s->get('advisory_latest'));$usable=self::map($s->get('advisory_usable'));
            // Revalidate the local identity, and do not send custom/private slugs.
            if(!(new ComponentInventory())->verifyHeader($row)||$slug===null){$state='identity_unverified';$report=null;}
            else{
                // Repeated clicks cannot hammer the provider for the same identity.
                if(isset($latest[$key])&&time()-$latest[$key]['at']<60)return 'cached';
                list($state,$report)=CoreIntelligence::queryComponent($row['kind'],$slug,$row['version']);
            }
            $data=self::compact($state,$slug??'',$row['version'],$report);
            if(!self::allowed()||!(new ComponentInventory())->verifyHeader($row)&&$state!=='identity_unverified')return 'restricted';
            self::saveMap($s,'advisory_latest',$latest,$key,$data);
            if($state==='recorded')self::saveMap($s,'advisory_usable',$usable,$key,$data);
            return in_array($state,array('unreachable','rate_limited'),true)?$state:'saved';
        });
    }
}
