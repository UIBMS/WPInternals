<?php
namespace UIBMS\WPInternals\History;
if (!defined('ABSPATH')) { exit; }
require_once dirname(__DIR__).'/Diagnostics/Engine.php';

use UIBMS\WPInternals\Diagnostics\Finding;

/** One local, fixed, versioned registry. Unknown measurements stay observations. */
final class Contract
{
    const REVISION=1;
    const LANES=array('manual_web','manual_cli','scheduled_cron','scheduled_cli','legacy');
    const SAPIS=array('cli','cli-server','fpm-fcgi','cgi-fcgi','apache2handler','litespeed','unknown');
    const METHODS=array('core_local','core_official','database','runtime','components','unknown');
    const GROUPS=array(
        'core'=>array('core.audit_version','core.audit_configuration','core.audit_integrity','core.audit_installation',
            'core.audit_permissions','core.audit_security','core.audit_vulnerabilities','core.audit_cron','core.audit_maintenance',
            'core.audit_urls','core.audit_functionality','core.audit_roles','core.audit_multisite',
            'core.version','core.https','core.debug','core.memory','core.cron','core.filesystem','core.dropins','core.connectivity','core.integrity'),
        'database'=>array('database.version','database.connection','database.tables','database.options','database.transients','database.revisions'),
        'runtime'=>array('runtime.php_version','runtime.lifecycle','runtime.extensions','runtime.memory','runtime.request_limits','runtime.wordpress','runtime.database_advisor'),
        'components'=>array('components.plugins','components.special','components.themes','components.requirements','components.dependencies','components.updates','components.files','components.ownership'),
        'health'=>array('health.scheduled_events','health.ssl_support','health.rest_availability','health.loopback_requests','health.dotorg_communication')
    );
    const PROFILES=array(
        'wordpress'=>array('core.audit_version','core.audit_configuration'),
        'database'=>self::GROUPS['database'],
        'php'=>self::GROUPS['runtime']
    );
    const RANGES=array('24h'=>86400,'7d'=>604800,'30d'=>2592000,'retained'=>0);

    public static function registered(string $id): bool
    {
        foreach(self::GROUPS as $ids)if(in_array($id,$ids,true))return true;
        return false;
    }
    public static function eligible(string $id): bool
    {
        foreach(self::PROFILES as $ids)if(in_array($id,$ids,true))return true;
        return false;
    }
    public static function manualEligible(string $id): bool {return self::eligible($id)||in_array($id,self::GROUPS['components'],true);}
    public static function token($v): bool {return is_string($v)&&preg_match('/\A[a-f0-9]{32}\z/D',$v)===1;}
    public static function sequence($v): bool {return is_string($v)&&preg_match('/\A[1-9][0-9]{0,19}\z/D',$v)===1;}
    public static function utc($v): bool
    {
        if(!is_string($v))return false;
        $d=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$v,new \DateTimeZone('UTC'));
        return $d!==false&&$d->format('Y-m-d H:i:s')===$v;
    }
    public static function order(string $a,string $b): int
    {return strlen($a)===strlen($b)?strcmp($a,$b):strlen($a)<=>strlen($b);}
    public static function sapi(): string {return in_array(PHP_SAPI,self::SAPIS,true)?PHP_SAPI:'unknown';}
    public static function manualLane(): string
    {
        if(defined('WP_CLI')&&WP_CLI)return 'manual_cli';
        if(defined('DOING_CRON')&&DOING_CRON)return 'legacy';
        return PHP_SAPI==='cli'?'manual_cli':(self::sapi()==='unknown'?'legacy':'manual_web');
    }
    public static function method(string $producer,string $id): ?string
    {
        if($producer==='components'&&in_array($id,self::GROUPS['components'],true))return 'components';
        if($producer==='core_local'&&in_array($id,self::PROFILES['wordpress'],true))return 'core_local';
        if($producer==='core_official'&&$id==='core.audit_version')return 'core_official';
        if($producer==='database'&&in_array($id,self::PROFILES['database'],true))return 'database';
        if(in_array($producer,array('php','runtime'),true)&&in_array($id,self::PROFILES['php'],true))return 'runtime';
        return null;
    }
    public static function scheduledMethod(string $profile,string $id): ?string
    {return isset(self::PROFILES[$profile])&&in_array($id,self::PROFILES[$profile],true)?self::method($profile==='wordpress'?'core_local':$profile,$id):null;}
    public static function profile(string $id): string
    {foreach(self::PROFILES as $p=>$ids)if(in_array($id,$ids,true))return $p;return '';}

    /** Types: b bool, n finite nonnegative number, i nonnegative integer,
     * l byte limit (-1 unlimited), v numeric PHP version, t version tuple,
     * w WordPress version tuple, c enumerated condition. */
    private static function fields(string $id): array
    {
        switch($id){
            case 'components.plugins':return array('observed_components'=>'i','active_components'=>'i','inactive_components'=>'i','network_active_components'=>'i');
            case 'components.themes':return array('observed_components'=>'i','active_components'=>'i','inactive_components'=>'i','parent_themes'=>'i','block_themes'=>'i','classic_themes'=>'i');
            case 'components.special':return array('mu_files'=>'i','dropin_files'=>'i','external_object_cache_active'=>'b');
            case 'core.audit_version':return array('version'=>'t','update_state'=>'c');
            case 'core.audit_configuration':return array('environment_code'=>'i','wp_debug'=>'b','debug_display'=>'b','debug_log'=>'b',
                'script_debug'=>'b','development_mode'=>'b','wp_cache_enabled'=>'b','http_block_external'=>'b','revisions_enabled'=>'b',
                'autosave_seconds'=>'i','trash_days'=>'i','wp_limit_bytes'=>'l','wp_admin_limit_bytes'=>'l');
            case 'database.version':return array('version'=>'t','mariadb_reported'=>'b');
            case 'database.connection':return array('round_trip_ms'=>'n');
            case 'database.tables':return array('estimated_data_index_bytes'=>'n','non_innodb_tables'=>'i','collation_variants'=>'i','non_utf8mb4_tables'=>'i');
            case 'database.options':return array('payload_bytes'=>'n','largest_option_bytes'=>'n','autoload_rows'=>'i','autoload_bytes'=>'n','largest_autoload_bytes'=>'n');
            case 'database.transients':return array('timeout_markers'=>'i','expired_markers'=>'i');
            case 'database.revisions':return array('revisions'=>'i');
            case 'runtime.php_version':return array('php_version_id'=>'v');
            case 'runtime.extensions':return array_fill_keys(array('curl','dom','exif','fileinfo','gd','imagick','intl','json','mbstring','mysqli','openssl','sodium','xml','zip'),'b');
            case 'runtime.memory':return array('php_memory_bytes'=>'l','wp_memory_bytes'=>'l','wp_max_memory_bytes'=>'l');
            case 'runtime.request_limits':return array('upload_bytes'=>'l','post_bytes'=>'l','execution_seconds'=>'l','input_variables'=>'i');
            case 'runtime.lifecycle':return array('php_version_id'=>'v','support_state'=>'c');
            case 'runtime.wordpress':return array('wp_version'=>'w','php_version_id'=>'v','support_state'=>'c');
            case 'runtime.database_advisor':return array('version'=>'t','mariadb_reported'=>'b','support_state'=>'c');
        }
        return array();
    }
    public static function trendMetrics(string $id): array
    {
        $out=array();
        foreach(self::fields($id) as $key=>$type)if(in_array($type,array('n','i'),true)&&$key!=='environment_code')$out[]=$key;
        return $out;
    }
    private static function codes(string $id): array
    {
        $map=array(
            'core.audit_version'=>array('core_update_reported','core_no_update_reported'),
            'core.audit_configuration'=>array('core_audit_debug_attention','core_audit_configuration_observed'),
            'database.version'=>array('database_version_observed'),'database.connection'=>array('database_connection_observed'),
            'database.tables'=>array('database_tables_observed'),'database.options'=>array('database_options_observed'),
            'database.transients'=>array('database_transients_observed'),'database.revisions'=>array('database_revisions_observed'),
            'runtime.php_version'=>array('runtime_version_observed'),'runtime.extensions'=>array('runtime_extensions_observed'),
            'runtime.memory'=>array('runtime_memory_observed'),'runtime.request_limits'=>array('runtime_request_limits_observed'),
            'runtime.lifecycle'=>array('runtime_php_eol','runtime_php_near_eol','runtime_php_active','runtime_php_security_only'),
            'runtime.wordpress'=>array('runtime_wordpress_php_baseline','runtime_wordpress_versions'),
            'runtime.database_advisor'=>array('runtime_mariadb_eol','runtime_mariadb_maintained','runtime_database_below_baseline','runtime_database_vendor_unknown')
        );
        return $map[$id]??array();
    }
    private static function unsigned($v): bool {return is_int($v)&&$v>=0;}
    private static function numeric($v): bool {return (is_int($v)||is_float($v))&&is_finite((float)$v)&&$v>=0&&$v<=9007199254740991.0;}
    private static function tuple(array $e,array $keys): ?array
    {
        $v=array();
        foreach($keys as $k){if(!self::unsigned($e[$k]??null)||$e[$k]>999)return null;$v[]=$e[$k];}
        return $v;
    }
    public static function metric(array $row,string $key)
    {
        $type=self::fields($row['check_id'])[$key]??null;
        $e=json_decode($row['evidence'],true);
        if(!is_array($e)||$type===null)return null;
        if($type==='t')return self::tuple($e,array('major','minor','patch'));
        if($type==='w')return self::tuple($e,array('wp_major','wp_minor','wp_patch'));
        if($type==='c')return in_array($row['code'],self::codes($row['check_id']),true)?$row['code']:null;
        $v=$e[$key]??null;
        if($type==='b')return is_bool($v)?$v:null;
        if($type==='i')return self::unsigned($v)?$v:null;
        if($type==='n')return self::numeric($v)?$v:null;
        if($type==='l')return is_int($v)&&$v>=-1&&(!in_array($key,array('upload_bytes','post_bytes','execution_seconds'),true)||$v>=0)?$v:null;
        if($type==='v')return is_int($v)&&$v>=10000&&$v<=99999999?array(intdiv($v,10000),intdiv($v%10000,100),$v%100):null;
        return null;
    }
    /** Required coverage fields are observed with the measurement, not guessed on read. */
    private static function coverage(array $row): ?array
    {
        $id=$row['check_id'];$e=json_decode($row['evidence'],true);
        if(!is_array($e))return null;
        if(strpos($id,'components.')===0){
            if(($e['inventory_complete']??null)!==true||!is_bool($e['multisite_scope']??null))return null;
            return array('multisite_scope'=>$e['multisite_scope']);
        }
        if($id==='core.audit_version'){
            if(($e['stable_release']??null)!==true||($e['fresh_update_metadata']??null)!==true||
                !self::unsigned($e['metadata_age_seconds']??null)||$e['metadata_age_seconds']>86400)return null;
        }
        if($id==='core.audit_configuration'){
            if(!is_int($e['environment_code']??null)||!in_array($e['environment_code'],array(1,2,3,4),true)||
                !is_bool($e['wp_debug']??null)||!is_bool($e['debug_display']??null))return null;
            return array('environment_code'=>$e['environment_code']);
        }
        if($id==='database.connection'&&($e['successful']??null)!==true)return null;
        if($id==='database.tables'){
            foreach(array('expected_tables','visible_tables','tables_with_size') as $k)if(($e[$k]??null)!==10)return null;
            foreach(array('not_visible_tables','unknown_engines','unknown_collations') as $k)if(($e[$k]??null)!==0)return null;
            return array('tables'=>10);
        }
        if(in_array($id,array('database.options','database.transients','database.revisions'),true)){
            $n=$e['sampled_rows']??null;
            if(($e['sample_limit']??null)!==256||!self::unsigned($n)||$n>256||($e['limit_reached']??null)!==($n===256))return null;
            $out=array('sampled_rows'=>$n,'sample_limit'=>256);
            if($id==='database.options'){
                $mask=$e['autoload_selection_mask']??null;
                if(!is_int($mask)||$mask<0||$mask>15||!self::unsigned($e['autoload_rows']??null)||$e['autoload_rows']>$n)return null;
                $out['autoload_selection_mask']=$mask;
            }
            if($id==='database.transients'){
                if(!is_bool($e['external_object_cache']??null)||!self::unsigned($e['timeout_markers']??null)||
                    !self::unsigned($e['expired_markers']??null)||$e['expired_markers']>$e['timeout_markers']||$e['timeout_markers']>$n)return null;
                $out['external_object_cache']=$e['external_object_cache'];
            }
            if($id==='database.revisions'&&(!self::unsigned($e['revisions']??null)||$e['revisions']>$n))return null;
            return $out;
        }
        if(in_array($id,array('runtime.lifecycle','runtime.wordpress','runtime.database_advisor'),true)){
            $reference=$e['reference_date']??null;
            if(!is_int($reference)||!preg_match('/\A[0-9]{8}\z/D',(string)$reference))return null;
            $d=\DateTimeImmutable::createFromFormat('!Ymd',(string)$reference,new \DateTimeZone('UTC'));
            if(!$d||$d->format('Ymd')!==(string)$reference)return null;
            $observed=substr($row['measured_at'],0,10);
            if($observed<$d->format('Y-m-d')||$observed>$d->modify('+180 days')->format('Y-m-d'))return null;
            return array('reference_date'=>$reference);
        }
        return array();
    }
    public static function complete(array $row,string $method): bool
    {
        $id=$row['check_id'];
        if($method==='components'){
            if(!in_array($id,array('components.plugins','components.themes','components.special'),true)||$row['source']!=='wordpress_components'||$row['scope']!=='component'||$row['code']!=='components_observed'||$row['status']!=='information'||$row['confidence']!=='limited'||self::coverage($row)===null)return false;
            $e=json_decode($row['evidence'],true);
            foreach(self::fields($id) as $key=>$type)if(self::metric($row,$key)===null)return false;
            if($id==='components.special')return $e['mu_files']<=25&&$e['dropin_files']<=12;
            if(($e['missing_references']??null)!==0||($e['unknown_components']??null)!==0)return false;
            $sum=$e['active_components']+$e['inactive_components']+($id==='components.plugins'?$e['network_active_components']:$e['parent_themes']);
            return $sum===$e['observed_components']&&$sum<=($id==='components.plugins'?100:50)&&($id!=='components.themes'||$e['block_themes']+$e['classic_themes']===$sum);
        }
        if(!self::eligible($id)||$method==='core_official'||$method==='unknown'||
            self::method($method==='runtime'?'php':$method,$id)!==$method||
            !in_array($row['code'],self::codes($id),true)||
            in_array($row['status'],array('restricted','not_verified'),true)||$row['confidence']==='unknown')return false;
        $expected=($method==='database'?array('wordpress_database','database'):($method==='runtime'?array('php_runtime','runtime'):array('wordpress','site')));
        if(array($row['source'],$row['scope'])!==$expected||self::coverage($row)===null)return false;
        $warning=in_array($row['code'],array('core_update_reported','core_audit_debug_attention','runtime_php_eol','runtime_php_near_eol','runtime_mariadb_eol'),true);
        $expectedStatus=$warning?'warning':'information';
        $e=json_decode($row['evidence'],true);
        if($id==='database.transients'&&($e['expired_markers']??0)>0)$expectedStatus='optimization';
        if($id==='runtime.wordpress'&&$row['code']==='runtime_wordpress_php_baseline')$expectedStatus='optimization';
        if($row['status']!==$expectedStatus)return false;
        if($id==='core.audit_configuration'){
            $debug=$e['environment_code']===4&&$e['wp_debug']&&$e['debug_display'];
            if($debug!==($row['code']==='core_audit_debug_attention'))return false;
        }
        if($id==='database.connection'&&self::metric($row,'round_trip_ms')===null)return false;
        if($id==='database.tables'){
            foreach(array('non_innodb_tables','collation_variants','non_utf8mb4_tables') as $k){
                if(!self::unsigned($e[$k]??null)||$e[$k]>10)return false;
            }
            if(self::metric($row,'estimated_data_index_bytes')===null)return false;
        }
        if($id==='database.options'){
            foreach(array('payload_bytes','largest_option_bytes','autoload_bytes','largest_autoload_bytes') as $k)if(self::metric($row,$k)===null)return false;
            if($e['largest_option_bytes']>$e['payload_bytes']||$e['autoload_bytes']>$e['payload_bytes']||
                $e['largest_autoload_bytes']>$e['autoload_bytes']||$e['largest_autoload_bytes']>$e['largest_option_bytes']||
                ($e['autoload_rows']===0&&($e['autoload_bytes']!=0||$e['largest_autoload_bytes']!=0)))return false;
        }
        if($id==='runtime.lifecycle'){
            $end=$e['security_end']??null;
            $date=is_int($end)?\DateTimeImmutable::createFromFormat('!Ymd',(string)$end,new \DateTimeZone('UTC')):false;
            if(!$date||$date->format('Ymd')!==(string)$end)return false;
            $day=new \DateTimeImmutable(substr($row['measured_at'],0,10),new \DateTimeZone('UTC'));
            if(($day>$date)!==($row['code']==='runtime_php_eol')||
                ($day<=$date&&$day->modify('+90 days')>=$date)!==($row['code']==='runtime_php_near_eol'))return false;
        }
        if($id==='runtime.database_advisor'){
            $maria=in_array($row['code'],array('runtime_mariadb_eol','runtime_mariadb_maintained'),true);
            if(($e['mariadb_reported']??null)!==$maria)return false;
            if($maria){
                $end=$e['community_end']??null;
                $date=is_int($end)?\DateTimeImmutable::createFromFormat('!Ymd',(string)$end,new \DateTimeZone('UTC')):false;
                if(!$date||$date->format('Ymd')!==(string)$end)return false;
                if((substr($row['measured_at'],0,10)>$date->format('Y-m-d'))!==($row['code']==='runtime_mariadb_eol'))return false;
            }
        }
        if(in_array($id,array('core.audit_version','database.version','runtime.database_advisor'),true)&&self::metric($row,'version')===null)return false;
        if(in_array($id,array('database.version','runtime.database_advisor'),true)&&self::metric($row,'mariadb_reported')===null)return false;
        if(in_array($id,array('runtime.php_version','runtime.lifecycle','runtime.wordpress'),true)&&self::metric($row,'php_version_id')===null)return false;
        if($id==='runtime.wordpress'&&(self::metric($row,'wp_version')===null||($e['php_version_id']<80300)!==($row['code']==='runtime_wordpress_php_baseline')))return false;
        if($id==='runtime.memory'&&self::metric($row,'php_memory_bytes')===null)return false;
        if($id==='runtime.extensions'||$id==='runtime.request_limits'){
            foreach(self::fields($id) as $key=>$type)if(self::metric($row,$key)===null)return false;
        }
        return true;
    }

    /** Point metadata only, or an exact normalized Finding for scheduled capture. */
    public static function point(array $row,string $run,string $sequence,string $lane,string $sapi,string $method,int $revision,bool $complete): array
    {
        $row=Finding::fromRow($row)->data();
        if(!self::registered($row['check_id'])||!self::token($run)||!self::sequence($sequence)||
            !in_array($lane,self::LANES,true)||!in_array($sapi,self::SAPIS,true)||!in_array($method,self::METHODS,true)||
            $revision<0||$revision>self::REVISION||($complete&&($revision!==self::REVISION||!self::complete($row,$method))))
            throw new \InvalidArgumentException('Invalid history point');
        if($revision===self::REVISION&&(!(strpos($lane,'manual_')===0?self::manualEligible($row['check_id']):self::eligible($row['check_id']))||$method==='unknown'||$lane==='legacy'||
            self::method($method==='runtime'?'php':$method,$row['check_id'])!==$method))
            throw new \InvalidArgumentException('Invalid history provenance');
        return array('run'=>$run,'sequence'=>$sequence,'lane'=>$lane,'sapi'=>$sapi,'method'=>$method,'revision'=>$revision,'complete'=>$complete,'finding'=>$row);
    }
    private static function issue(array $row): bool {return in_array($row['status'],array('warning','critical'),true);}
    /** A pair has a direction only if source order and UTC chronology agree. */
    public static function compare(array $before,array $after): array
    {
        $a=$before['finding'];$b=$after['finding'];
        $result=static function(string $state,array $changes=array()): array{return array('state'=>$state,'changes'=>$changes);};
        if($before['run']===$after['run']||self::order($before['sequence'],$after['sequence'])>=0||$a['measured_at']>$b['measured_at'])return $result('chronology');
        if($a['check_id']!==$b['check_id']||$before['lane']!==$after['lane']||$before['sapi']!==$after['sapi']||
            $before['sapi']==='unknown'||$before['lane']==='legacy'||$before['method']!==$after['method']||
            $before['revision']!==self::REVISION||$after['revision']!==self::REVISION||
            $a['source']!==$b['source']||$a['scope']!==$b['scope'])return $result('incompatible');
        if(!$before['complete']||!$after['complete']||!self::complete($a,$before['method'])||!self::complete($b,$after['method']))return $result('unverified');
        $ac=self::coverage($a);$bc=self::coverage($b);
        if($ac===null||$bc===null||$ac!==$bc)return $result('coverage');
        $changes=array();$changed=false;
        foreach(self::fields($b['check_id']) as $key=>$type){
            $old=self::metric($a,$key);$new=self::metric($b,$key);
            if($old===null||$new===null)continue;
            // Do not turn unknown or unbounded sentinel into a numeric delta.
            $same=$old===$new||($type==='n'&&(float)$old===(float)$new);
            $delta=null;
            if(in_array($type,array('n','i'),true)&&self::numeric($old)&&self::numeric($new))$delta=(float)$new-(float)$old;
            if($type==='l'&&$old>0&&$new>0&&self::numeric($old)&&self::numeric($new))$delta=(float)$new-(float)$old;
            // Version tuple and booleans are shown as observed transitions, not percentages.
            $changes[]=array('key'=>$key,'type'=>$type,'before'=>$old,'after'=>$new,'changed'=>!$same,'delta'=>$delta);
            $changed=$changed||!$same;
        }
        if(!$changes)return $result('unverified');
        $state=$changed?'changed':'unchanged';
        if(!self::issue($a)&&self::issue($b))$state='issue';
        elseif(self::issue($a)&&self::issue($b)&&$a['code']!==$b['code']){
            if($a['code']==='runtime_php_near_eol'&&$b['code']==='runtime_php_eol')$state='escalated';
            else $state='changed';
        }elseif(self::issue($a)&&!self::issue($b)){
            $recovery=array('core_update_reported'=>array('core_no_update_reported'),
                'core_audit_debug_attention'=>array('core_audit_configuration_observed'),
                'runtime_php_eol'=>array('runtime_php_active','runtime_php_security_only'),
                'runtime_php_near_eol'=>array('runtime_php_active','runtime_php_security_only'),
                'runtime_mariadb_eol'=>array('runtime_mariadb_maintained'));
            if(in_array($b['code'],$recovery[$a['code']]??array(),true))$state='recovery';
        }
        return $result($state,$changes);
    }
}
