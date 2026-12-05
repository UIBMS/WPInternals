<?php
namespace UIBMS\WPInternals\Diagnostics;
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/ComponentReport.php';

/** Explicit native maintenance; never invoked by a diagnostic, Cron or frontend. */
final class ComponentWork
{
    const CATEGORIES=array('components.plugins','components.themes','components.updates');
    const MAX_BATCH=3;
    const MAX_AUDIT=20;
    const SELF='wp-internals/wp-internals.php';
    public static function allowed(string $id): bool
    {
        // Network-wide mutations from the main site only; preserve native authority.
        if(!in_array($id,self::CATEGORIES,true)||!ComponentAccess::allowed($id))return false;
        if(is_multisite()&&(!is_super_admin()||!current_user_can('manage_network')||(int)get_current_blog_id()!==(int)get_main_site_id()))return false;
        return ($id==='components.plugins'&&current_user_can('update_plugins'))||
            ($id==='components.themes'&&current_user_can('update_themes'))||
            ($id==='components.updates'&&current_user_can('update_plugins')&&current_user_can('update_themes'));
    }
    public static function store(): CoreReportStore
    {global $wpdb;return new CoreReportStore($wpdb,false,false,false,true);}
    /** Match only the latest canonical report; never turn a previous usable slot into an action. */
    public static function current(string $id): ?array
    {
        if(!in_array($id,self::CATEGORIES,true)||!ComponentAccess::allowed($id))return null;
        try{
            global $wpdb;$r=ComponentReport::read($id);$f=(new Storage($wpdb))->componentLatest($id);
            return $r&&$f&&$r['run']===$f['run']?$r:null;
        }catch(\Throwable $error){return null;}
    }
    public static function identity(array $row): string
    {return ComponentInventory::identity($row['kind'],$row['id']);}
    public static function token(array $report,array $row): string
    {return hash('sha256',$report['site'].':'.$report['check'].':'.$report['run'].':'.$row['kind'].':'.$row['id'].':'.$row['version']);}
    public static function validToken($token): bool
    {return is_string($token)&&preg_match('/\A[a-f0-9]{64}\z/D',$token)===1;}
    public static function validRow(array $row): bool
    {return ComponentReport::row($row)&&in_array($row['kind'],array('plugin','theme'),true)&&$row['state']!=='missing_reference'&&ComponentInventory::stable($row['version']);}
    public static function cap(string $kind): bool
    {return in_array($kind,array('plugin','theme'),true)&&current_user_can('update_'.$kind.'s');}
    public static function prefs(string $kind): ?array
    {
        if(!in_array($kind,array('plugin','theme'),true))return null;
        $p=get_site_option('auto_update_'.$kind.'s',array());
        return is_array($p)&&count($p)<=2000&&count(array_filter($p,'is_string'))===count($p)?array_values($p):null;
    }
    public static function cache(string $kind): ?array
    {
        if(!in_array($kind,array('plugin','theme'),true))return null;
        $v=get_site_transient('update_'.$kind.'s');
        if(!is_object($v))return null;$c=get_object_vars($v);
        if(!is_int($c['last_checked']??null)&&!is_numeric($c['last_checked']??null))return null;
        $at=(int)$c['last_checked'];
        if($at<=0||$at>time()+300||time()-$at>86400||!is_array($c['checked']??null)||!is_array($c['response']??null)||count($c['checked'])>2000||count($c['response'])>2000)return null;
        return $c;
    }
    public static function offer(array $row,?array $cache): ?array
    {
        if(!self::validRow($row)||$cache===null||($cache['checked'][$row['id']]??null)!==$row['version'])return null;
        $offer=$cache['response'][$row['id']]??null;$offer=is_object($offer)?get_object_vars($offer):$offer;
        if(!is_array($offer))return null;
        $kind=$row['kind'];$target=$offer['new_version']??null;$package=$offer['package']??null;
        if(!ComponentInventory::stable($target)||!version_compare($target,$row['version'],'>')||
            (isset($offer[$kind])&&$offer[$kind]!==$row['id'])||!is_string($package)||strlen($package)>4096||preg_match('/[\x00-\x20\x7f]/',$package))return null;
        $url=wp_parse_url($package);
        if(!is_array($url)||($url['scheme']??'')!=='https'||empty($url['host'])||isset($url['user'])||isset($url['pass']))return null;
        foreach(array('requires'=>get_bloginfo('version'),'requires_php'=>PHP_VERSION) as $key=>$installed){
            if(isset($offer[$key])&&$offer[$key]!==''&&(!ComponentInventory::stable($offer[$key])||!version_compare($installed,$offer[$key],'>=')))return null;
        }
        // Package URLs/credentials are never retained, returned to the browser or constructed from requests.
        return array('version'=>$target,'fingerprint'=>hash('sha256',$package));
    }
    public static function controls(string $id,?array $report): array
    {
        if(!self::allowed($id)||!$report||$report['check']!==$id)return array();
        $prefs=array('plugin'=>self::prefs('plugin'),'theme'=>self::prefs('theme'));
        $caches=array('plugin'=>self::cache('plugin'),'theme'=>self::cache('theme'));$out=array();
        foreach($report['rows'] as $row){
            if(!self::validRow($row)||!self::cap($row['kind']))continue;
            $base=self::token($report,$row);$kind=$row['kind'];$p=$prefs[$kind];
            $enabled=$p===null?null:in_array($row['id'],$p,true);
            $offer=$row['id']===self::SELF&&$kind==='plugin'?null:self::offer($row,$caches[$kind]);
            $out[self::identity($row)]=array('row'=>$row,'enabled'=>$enabled,
                'auto_token'=>$enabled===null||($kind==='plugin'&&$row['id']===self::SELF&&!$enabled)?null:hash('sha256',$base.':auto:'.(int)$enabled),
                'update_token'=>$offer===null?null:hash('sha256',$base.':update:'.$offer['version'].':'.$offer['fingerprint']),
                'target'=>$offer['version']??null,'offer_fingerprint'=>$offer['fingerprint']??null);
        }
        return $out;
    }
    public static function selected(array $controls,array $tokens,string $field,int $limit=self::MAX_BATCH): ?array
    {
        if(!$tokens||count($tokens)>$limit||count(array_filter($tokens,array(self::class,'validToken')))!==count($tokens)||count(array_unique($tokens))!==count($tokens))return null;
        $found=array();
        foreach($tokens as $token){
            $match=null;
            foreach($controls as $item)if(($item[$field]??null)===$token){if($match!==null)return null;$match=$item;}
            if($match===null)return null;$found[]=$match;
        }
        return $found;
    }
    private static function auditData(?array $data): array
    {
        if($data===null)return array();
        if(($data['schema']??null)!==1||!is_array($data['rows']??null)||count($data['rows'])>self::MAX_AUDIT)throw new \RuntimeException('Invalid maintenance ledger');
        $rows=array();
        foreach($data['rows'] as $r){
            if(!is_array($r)||array_keys($r)!==array('at','op','kind','id','name','before','after','state')||
                !is_int($r['at'])||$r['at']<=0||$r['at']>time()+300||!in_array($r['op'],array('auto','update','refresh'),true)||
                !in_array($r['kind'],array('plugin','theme','both'),true)||!in_array($r['state'],array('started','saved','requested','failed','restricted'),true))throw new \RuntimeException('Invalid maintenance entry');
            foreach(array('id','name','before','after') as $k)if(!is_string($r[$k])||strlen($r[$k])>200||preg_match('/[\x00-\x1f\x7f]/',$r[$k]))throw new \RuntimeException('Invalid maintenance text');
            if($r['at']>=time()-2592000)$rows[]=$r;
        }
        return $rows;
    }
    public static function audit(): array
    {
        if(!self::allowed('components.updates'))return array();
        try{return self::auditData(self::store()->get('maintenance'));}catch(\Throwable $e){return array();}
    }
    private static function entry(string $op,array $row,string $before,string $after,string $state): array
    {
        return array('at'=>time(),'op'=>$op,'kind'=>$row['kind'],'id'=>substr($row['id'],0,200),'name'=>substr($row['name'],0,200),'before'=>$before,'after'=>$after,'state'=>$state);
    }
    private static function append(CoreReportStore $store,array $entry): void
    {
        $rows=self::auditData($store->get('maintenance'));$rows[]=$entry;
        $store->put('maintenance',array('schema'=>1,'rows'=>array_slice($rows,-self::MAX_AUDIT)));
    }
    private static function finish(CoreReportStore $store,array $entry,string $state): void
    {
        $rows=self::auditData($store->get('maintenance'));
        if(!$rows||end($rows)!==$entry)throw new \RuntimeException('Maintenance claim lost');
        $rows[count($rows)-1]['state']=$state;
        $store->put('maintenance',array('schema'=>1,'rows'=>$rows));
    }
    public static function fresh(array $row): bool
    {
        if(!self::validRow($row)||!self::cap($row['kind']))return false;
        return (new ComponentInventory())->verifyHeader($row);
    }
    /** Native option, exact current stored preference, no unrelated preference pruning. */
    private static function auto(array $item): string
    {
        $r=$item['row'];$kind=$r['kind'];$id=$r['id'];$p=self::prefs($kind);
        if(!self::fresh($r)||self::nativeVersion($r)!==$r['version']||$p===null||!is_bool($item['enabled'])||in_array($id,$p,true)!==$item['enabled'])return 'restricted';
        if(!$item['enabled']&&(($kind==='plugin'&&$id===self::SELF)||!wp_is_auto_update_enabled_for_type($kind)))return 'restricted';
        $next=$item['enabled']?array_values(array_diff($p,array($id))):array_values(array_unique(array_merge($p,array($id))));
        if(count($next)>2000)return 'restricted';
        update_site_option('auto_update_'.$kind.'s',$next);
        return self::prefs($kind)===$next?'saved':'failed';
    }
    private static function nativeVersion(array $r): ?string
    {
        if($r['kind']==='plugin'){
            require_once ABSPATH.'wp-admin/includes/plugin.php';
            if(validate_file($r['id'])!==0)return null;
            $plugins=get_plugins();$v=$plugins[$r['id']]['Version']??null;
        }else{
            $theme=wp_get_theme($r['id']);
            if(!$theme->exists()||$theme->get_stylesheet()!==$r['id'])return null;
            $v=$theme->get('Version');
        }
        return ComponentInventory::stable($v)?$v:null;
    }
    private static function activation(array $r): array
    {
        if($r['kind']==='plugin')return array(is_plugin_active($r['id']),is_plugin_active_for_network($r['id']));
        return array(get_option('stylesheet'),get_option('template'));
    }
    private static function update(array $item): string
    {
        $r=$item['row'];$kind=$r['kind'];$id=$r['id'];
        if(($kind==='plugin'&&$id===self::SELF)||!self::fresh($r)||self::nativeVersion($r)!==$r['version'])return 'restricted';
        $offer=self::offer($r,self::cache($kind));
        if(!$offer||$offer['version']!==$item['target']||$offer['fingerprint']!==$item['offer_fingerprint'])return 'restricted';
        require_once ABSPATH.'wp-admin/includes/class-wp-upgrader.php';
        $active=self::activation($r);
        $skin=new \WP_Ajax_Upgrader_Skin();
        $upgrader=$kind==='plugin'?new \Plugin_Upgrader($skin):new \Theme_Upgrader($skin);
        // Same native single-item bulk path used by WordPress AJAX updates.
        // No supplied package URL, no explicit deactivation/reactivation, no shell.
        $result=$upgrader->bulk_upgrade(array($id),array('clear_update_cache'=>false));
        if($kind==='plugin')wp_clean_plugins_cache(false);else wp_clean_themes_cache(false);
        if(is_wp_error($result)||is_wp_error($skin->result)||$skin->get_errors()->has_errors()||
            !is_array($result)||!is_array($result[$id]??null)||self::nativeVersion($r)!==$item['target']||self::activation($r)!==$active)return 'failed';
        return 'saved';
    }
    /** Returns closed state vocabulary. Every actual change has a prior persisted claim. */
    public static function perform(string $category,string $op,array $tokens): string
    {
        if(!self::allowed($category)||!in_array($op,array('auto','update','refresh'),true))return 'restricted';
        if($op==='refresh'&&$tokens)return 'restricted';
        if($op!=='refresh'&&!self::selected(self::controls($category,self::current($category)),$tokens,$op==='auto'?'auto_token':'update_token',$op==='auto'?1:self::MAX_BATCH))return 'restricted';
        $store=self::store();
        return $store->exclusive(static function(CoreReportStore $s)use($category,$op,$tokens){
            if(!self::allowed($category))return 'restricted';
            if($op==='refresh'){
                $kind=$category==='components.plugins'?'plugin':($category==='components.themes'?'theme':'both');
                $entry=self::entry('refresh',array('kind'=>$kind,'id'=>'','name'=>'Native update check'),'','','started');
                self::append($s,$entry);
                try{
                    if($kind!=='theme'){delete_site_transient('update_plugins');wp_update_plugins();}
                    if($kind!=='plugin'){delete_site_transient('update_themes');wp_update_themes();}
                    $state='requested';
                }catch(\Throwable $e){$state='failed';}
                self::finish($s,$entry,$state);return $state;
            }
            $field=$op==='auto'?'auto_token':'update_token';
            $items=self::selected(self::controls($category,self::current($category)),$tokens,$field,$op==='auto'?1:self::MAX_BATCH);
            if(!$items)return 'restricted';
            foreach($items as $item){
                if(!self::allowed($category))return 'restricted';
                $r=$item['row'];
                $before=$op==='auto'?($item['enabled']?'enabled':'disabled'):$r['version'];
                $after=$op==='auto'?($item['enabled']?'disabled':'enabled'):$item['target'];
                $entry=self::entry($op,$r,$before,$after,'started');self::append($s,$entry);
                try{$state=$op==='auto'?self::auto($item):self::update($item);}
                catch(\Throwable $e){$state='failed';}
                self::finish($s,$entry,$state);
                if($state!=='saved')return $state; // never advance a failed or unconfirmed batch
            }
            return 'saved';
        });
    }
}
