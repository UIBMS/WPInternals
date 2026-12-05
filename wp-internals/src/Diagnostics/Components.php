<?php
namespace UIBMS\WPInternals\Diagnostics;
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/Engine.php';
require_once __DIR__.'/ComponentReport.php';

/** Fixed check identifiers, shared Runner and canonical numeric evidence. */
final class Components implements Check
{
    private $id;
    private $selected;
    private $rows=array();
    private $finding=null;
    private $inventory;
    public function __construct(string $id,?array $selected=null)
    {
        if(!in_array($id,ComponentAccess::IDS,true))throw new \InvalidArgumentException('Unknown component check');
        $this->id=$id;$this->selected=$selected;
    }
    public function id(): string{return $this->id;}
    public function available(): bool{return ComponentAccess::allowed($this->id);}
    private function result(array $e,bool $complete,bool $warning=false): Finding
    {
        $e['inventory_complete']=$complete;
        $this->finding=new Finding($this->id,$warning?'warning':($complete?'information':'not_verified'),
            $warning?'components_attention':($complete?'components_observed':'components_partial'),
            'wordpress_components','component',$complete?'limited':'unknown',$e);
        return $this->finding;
    }
    public function detail(Finding $f): ?array
    {
        // Runner can replace a result with budget_exhausted. Never associate
        // details from an uncommitted or rejected measurement with that row.
        return $this->finding!==null&&$this->finding->data()===$f->data()?$this->rows:null;
    }
    private function metadata(bool $themes=true,bool $plugins=true): array
    {
        $rows=array();
        if($plugins)$rows=$this->inventory->plugins();
        if($themes)$rows=array_merge($rows,$this->inventory->themes());
        return $rows;
    }
    private function baseCounts(array $rows): array
    {
        $e=array('observed_components'=>0,'active_components'=>0,'inactive_components'=>0,'network_active_components'=>0,
            'parent_themes'=>0,'block_themes'=>0,'classic_themes'=>0,'missing_references'=>0,'unknown_components'=>0);
        foreach($rows as $r){
            if($r['state']==='missing_reference'){++$e['missing_references'];continue;}
            ++$e['observed_components'];
            switch($r['state']){
                case 'active':++$e['active_components'];break;
                case 'inactive':++$e['inactive_components'];break;
                case 'network':++$e['network_active_components'];break;
                case 'parent':++$e['parent_themes'];break;
                case 'unknown':++$e['unknown_components'];break;
            }
            if($r['format']==='block')++$e['block_themes'];
            if($r['format']==='classic')++$e['classic_themes'];
        }
        return $e;
    }
    private function requirements(): Finding
    {
        $rows=$this->metadata();
        $e=array('observed_components'=>count($rows),'requirements_verified'=>0,'requirements_unknown'=>0,
            'wp_below_minimum'=>0,'php_below_minimum'=>0,'tested_version_older'=>0);
        $wp=get_bloginfo('version');$php=PHP_VERSION;
        foreach($rows as &$r){
            if(!$this->inventory->budget()){$this->inventory->incomplete();break;}
            $a=ComponentInventory::stable($r['wp_min'])&&ComponentInventory::stable($wp);
            $b=ComponentInventory::stable($r['php_min'])&&ComponentInventory::stable($php);
            $badwp=$a&&version_compare($wp,$r['wp_min'],'<');$badphp=$b&&version_compare($php,$r['php_min'],'<');
            if($badwp)++$e['wp_below_minimum'];if($badphp)++$e['php_below_minimum'];
            $tested=ComponentInventory::stable($r['tested'])&&ComponentInventory::stable($wp)&&version_compare($wp,$r['tested'],'>');
            if($tested)++$e['tested_version_older'];
            if($a&&$b)++$e['requirements_verified'];else ++$e['requirements_unknown'];
            $r['issue']=$badwp&&$badphp?'requires_both':($badwp?'requires_wp':($badphp?'requires_php':(!$a||!$b?'requirements_unknown':($tested?'tested_older':'none'))));
        }unset($r);
        $this->rows=$rows;
        return $this->result($e,$this->inventory->complete()&&$e['requirements_unknown']===0,$e['wp_below_minimum']+$e['php_below_minimum']>0);
    }
    private static function slug(string $id): string
    {return strpos($id,'/')===false?substr($id,0,-4):explode('/',$id)[0];}
    private function dependencies(): Finding
    {
        $rows=$this->metadata(false,true);$slugs=array();$edges=array();$e=array('observed_components'=>count($rows),'dependency_edges'=>0,
            'missing_dependencies'=>0,'inactive_dependencies'=>0,'ambiguous_dependencies'=>0,'dependency_cycles'=>0,'unknown_dependencies'=>0);
        foreach($rows as $i=>$r){
            if($r['state']!=='missing_reference')$slugs[self::slug($r['id'])][]=$i;
            $edges[$i]=array();
        }
        foreach($rows as $i=>&$r){
            if(!$r['deps_known']||$r['state']==='missing_reference'){$r['issue']='dependency_unknown';++$e['unknown_dependencies'];continue;}
            foreach($r['deps'] as $slug){
                if($e['dependency_edges']>=256||!$this->inventory->budget()){$this->inventory->incomplete();$r['issue']='dependency_unknown';++$e['unknown_dependencies'];break;}
                ++$e['dependency_edges'];$matches=$slugs[$slug]??array();
                if(!$matches){
                    if(!$this->inventory->complete()){++$e['unknown_dependencies'];$r['issue']='dependency_unknown';}
                    else{++$e['missing_dependencies'];$r['issue']='dependency_missing';}
                    continue;
                }
                if(count($matches)!==1){++$e['ambiguous_dependencies'];$r['issue']='dependency_ambiguous';continue;}
                $target=$matches[0];$edges[$i][]=$target;
                if(in_array($r['state'],array('active','network'),true)&&
                    ($rows[$target]['state']==='inactive'||($r['state']==='network'&&$rows[$target]['state']!=='network'))){
                    ++$e['inactive_dependencies'];$r['issue']='dependency_inactive';
                }
            }
        }unset($r);
        $color=array();$cyclic=array();$stack=array();
        $visit=function(int $i)use(&$visit,&$color,&$cyclic,&$stack,$edges): void{
            $color[$i]=1;$stack[]=$i;
            foreach($edges[$i] as $target){
                if(($color[$target]??0)===1){$at=array_search($target,$stack,true);foreach(array_slice($stack,$at) as $node)$cyclic[$node]=true;}
                elseif(($color[$target]??0)===0)$visit($target);
            }
            array_pop($stack);$color[$i]=2;
        };
        foreach(array_keys($edges) as $i)if(!isset($color[$i]))$visit($i);
        foreach(array_keys($cyclic) as $i)$rows[$i]['issue']='dependency_cycle';
        $e['dependency_cycles']=count($cyclic);
        // Keep the summary across the full bounded graph, at most 20 issue rows.
        $this->rows=array_slice(array_values(array_filter($rows,static function($r){return $r['issue']!=='none';})),0,20);
        $e['dependency_issue_rows']=count($this->rows);
        $complete=$this->inventory->complete()&&$e['unknown_dependencies']===0&&$e['ambiguous_dependencies']===0;
        return $this->result($e,$complete,$e['missing_dependencies']+$e['inactive_dependencies']+$e['dependency_cycles']>0);
    }
    private static function cache($data): ?array
    {
        if(!is_object($data)||!is_int($data->last_checked??null)||$data->last_checked<1||$data->last_checked>time()||
            !is_array($data->checked??null)||count($data->checked)>150||
            !is_array($data->response??null)||count($data->response)>150)return null;
        return array('age'=>time()-$data->last_checked,'checked'=>$data->checked,'response'=>$data->response);
    }
    private function updates(): Finding
    {
        $rows=$this->metadata();
        $caches=array('plugin'=>self::cache(get_site_transient('update_plugins')),'theme'=>self::cache(get_site_transient('update_themes')));
        $prefs=array('plugin'=>get_site_option('auto_update_plugins',array()),'theme'=>get_site_option('auto_update_themes',array()));
        $e=array('observed_components'=>count($rows),'updates_reported'=>0,'no_update_reported'=>0,'updates_unknown'=>0,'stale_update_records'=>0,
            'auto_update_selected'=>0,'auto_update_preference_unknown'=>0);
        foreach($caches as $kind=>$cache)if($cache!==null)$e[$kind.'_cache_age_seconds']=$cache['age'];
        foreach($rows as &$r){
            if(!$this->inventory->budget()){$this->inventory->incomplete();break;}
            $kind=$r['kind'];$id=$r['id'];$cache=$caches[$kind];
            if($cache!==null&&$cache['age']>86400){$r['update']='stale';++$e['stale_update_records'];}
            elseif($cache===null||$r['state']==='missing_reference'||$r['version']===''||($cache['checked'][$id]??null)!==$r['version']){
                $r['update']='version_unverified';++$e['updates_unknown'];
            }elseif(array_key_exists($id,$cache['response'])){
                $response=$cache['response'][$id];$response=is_object($response)?get_object_vars($response):$response;
                $version=is_array($response)?ComponentInventory::version($response['new_version']??''):'';
                // Cached responses are keyed by exact installed native identity.
                if($version===''||!ComponentInventory::stable($version)||!ComponentInventory::stable($r['version'])||
                    (isset($response[$kind])&&$response[$kind]!==$id)||!version_compare($version,$r['version'],'>')){
                    ++$e['updates_unknown'];$r['update']='version_unverified';
                }else{++$e['updates_reported'];$r['update']='reported';$r['new_version']=$version;}
            }elseif(!ComponentInventory::stable($r['version'])){++$e['updates_unknown'];$r['update']='version_unverified';}
            else{++$e['no_update_reported'];$r['update']='none_reported';}
            $p=$prefs[$kind];
            if(is_array($p)&&count($p)<=150&&count(array_filter($p,'is_string'))===count($p)){
                $r['preference']=in_array($id,$p,true)?'enabled':'disabled';
                if($r['preference']==='enabled')++$e['auto_update_selected'];
            }else ++$e['auto_update_preference_unknown'];
        }unset($r);
        $this->rows=$rows;
        // An update is information, not a vulnerability or a failed site.
        return $this->result($e,$this->inventory->complete()&&$e['updates_unknown']===0&&$e['stale_update_records']===0);
    }
    public function run(): Finding
    {
        $this->inventory=new ComponentInventory();
        switch($this->id){
            case 'components.plugins':
            case 'components.themes':
                $this->rows=$this->id==='components.plugins'?$this->inventory->plugins():$this->inventory->themes();
                $e=$this->baseCounts($this->rows);$e['examined_entries']=$this->inventory->entries();$e['header_reads']=$this->inventory->headers();
                $e['multisite_scope']=is_multisite();
                return $this->result($e,$this->inventory->complete(),$e['missing_references']>0);
            case 'components.special':
                $this->rows=$this->inventory->special();
                $e=array('mu_files'=>0,'dropin_files'=>0,'external_object_cache_active'=>false,'multisite_scope'=>is_multisite());
                foreach($this->rows as $r){++$e[$r['kind']==='mu'?'mu_files':'dropin_files'];if($r['issue']==='cache_active')$e['external_object_cache_active']=true;}
                return $this->result($e,$this->inventory->complete());
            case 'components.requirements':return $this->requirements();
            case 'components.dependencies':return $this->dependencies();
            case 'components.updates':return $this->updates();
            case 'components.files':
            case 'components.ownership':
                $resolved=$this->selected===null?null:$this->inventory->resolve($this->selected);
                if($this->selected!==null)$this->rows=array($this->selected);
                if($resolved===null){if($this->rows)$this->rows[0]['issue']='ownership_unknown';return $this->result(array('ownership_verified'=>false),false);}
                if($this->id==='components.ownership')return $this->result(array('ownership_verified'=>true,'directory_scope'=>$resolved['directory']),true);
                $m=$this->inventory->survey($resolved);$complete=$m['inventory_complete'];unset($m['inventory_complete']);
                return $this->result($m+array('ownership_verified'=>true),$complete);
        }
        throw new \LogicException('Unreachable component check');
    }
    public static function collect(string $id,string $choice=''): string
    {
        if(!ComponentAccess::allowed($id))return 'restricted';
        try{
            global $wpdb;$prefix=$wpdb->prefix;$site=(int)get_current_blog_id();
            $selected=null;
            if(in_array($id,array('components.files','components.ownership'),true)){
                $selected=ComponentReport::selection($choice);
                if($selected===null)return 'restricted';
            }elseif($choice!=='')return 'restricted';
            $authorized=static function()use($wpdb,$prefix,$site,$id): bool {return $wpdb->prefix===$prefix&&(int)get_current_blog_id()===$site&&ComponentAccess::allowed($id);};
            $check=new self($id,$selected);
            $after=static function(string $run,array $results)use($check,$id,$wpdb,$authorized): void{
                if(!$authorized()||count($results)!==1)return;
                $rows=$check->detail($results[0]);if($rows===null)return;
                $f=$results[0]->data();$e=json_decode($f['evidence'],true);
                ComponentReport::save($wpdb,$id,$run,$f['measured_at'],$rows,($e['inventory_complete']??null)===true);
            };
            return (new Storage($wpdb))->record(static function()use($check,$id,$wpdb,$authorized,$selected,$choice){
                if(!$authorized()||($selected!==null&&ComponentReport::selection($choice)!==$selected))throw new \RuntimeException('Component permission changed');
                $r=new Registry();$r->add($check);
                return Runner::execute($r,array($id),static function()use($wpdb){return $wpdb->num_queries;});
            },'components',$after,$authorized);
        }catch(\Throwable $error){return 'restricted';}
    }
}
