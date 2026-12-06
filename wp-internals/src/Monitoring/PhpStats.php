<?php
namespace UIBMS\WPInternals\Monitoring;
if (!defined('ABSPATH')) exit;

/** POL-03 candidate. Numeric-only, bounded PHP observations; no per-request log. */
final class PhpStats
{
    const OPTION='uibms_wpi_php_passive_rate';
    const SCHEMA='uibms_wpi_php_passive_schema';
    const RATES=array(1,5,10,100);
    const LANES=array('frontend','admin','ajax','rest','cron','cli','internals');
    const METRICS=array('duration','memory','peak');
    const SLOTS=12;
    const SECONDS=300;
    const MAX_COUNT=100000;
    const MAX_DURATION=86400000000; // microseconds, 24 hours
    const MAX_MEMORY=68719476736; // 64 GiB
    private static $excluded=false;

    public static function rate($value): int
    {
        foreach(self::RATES as $r)if($value===$r||$value===(string)$r)return $r;
        return 0;
    }
    public static function configured(): int
    {
        if(PHP_INT_SIZE<8||!function_exists('wp_load_alloptions')||
            !function_exists('is_multisite')||is_multisite())return 0;
        $all=wp_load_alloptions();
        return is_array($all)?self::rate($all[self::OPTION]??null):0;
    }
    public static function excludeCurrent(): void {self::$excluded=true;}
    public static function category(bool $cli,bool $cron,bool $internals,bool $ajax,bool $rest,bool $admin): int
    {
        if($cli)return 5;
        if($cron)return 4;
        if($internals)return 6;
        if($ajax)return 2;
        if($rest)return 3;
        return $admin?1:0;
    }
    private static function lane(): int
    {
        $admin=is_admin();
        // Inspect only the fixed admin route/action identifiers, never retain them.
        $own=$admin&&(($_GET['page']??null)==='wp-internals'||
            in_array($_POST['action']??($_GET['action']??null),
                array('wpi_run_diagnostics','wpi_infra_sample','wpi_automation','wpi_component_work'),true));
        return self::category(defined('WP_CLI')&&WP_CLI,defined('DOING_CRON')&&DOING_CRON,
            $own,wp_doing_ajax(),defined('REST_REQUEST')&&REST_REQUEST,$admin);
    }
    /** Limit must belong to the same observed request, not the dashboard SAPI. */
    public static function memoryLimit($value): int
    {
        if(!is_string($value))return -2;
        $value=trim($value);
        if($value==='-1')return -1;
        if(!preg_match('/\A([0-9]{1,12})([KMG]?)\z/iD',$value,$m))return -2;
        $scale=array(''=>1,'K'=>1024,'M'=>1048576,'G'=>1073741824)[strtoupper($m[2])];
        $n=(int)$m[1];
        return $n>intdiv(self::MAX_MEMORY,$scale)?-2:$n*$scale;
    }
    public static function observation($start,$now,$memory,$peak,$limit=-2): ?array
    {
        if(PHP_INT_SIZE<8||(!is_int($start)&&!is_float($start))||(!is_int($now)&&!is_float($now))||
            !is_finite((float)$start)||!is_finite((float)$now)||$start<=0||$now<$start||
            !is_int($memory)||!is_int($peak)||$memory<0||$peak<$memory||$peak>self::MAX_MEMORY)return null;
        $elapsed=($now-$start)*1000000;
        if(!is_finite($elapsed)||$elapsed>self::MAX_DURATION||$now>9007199254740)return null;
        return array('at'=>(int)$now,'duration'=>(int)round($elapsed),'memory'=>$memory,'peak'=>$peak,'limit'=>is_int($limit)&&$limit>=-2&&$limit<=self::MAX_MEMORY?$limit:-2);
    }
    /** Register only a selected, explicitly opted-in request. Late binding of
     * AJAX/REST classification; no request payload, raw error or user identity. */
    public static function register(int $rate): void
    {
        if(self::configured()!==$rate||$rate===0)return;
        global $wpdb;
        if(!is_object($wpdb)||self::table($wpdb)===null)return;
        $prefix=$wpdb->prefix;$site=(int)get_current_blog_id();
        add_action('shutdown',static function()use($rate,$prefix,$site){
            if(self::$excluded||is_multisite()||(int)get_current_blog_id()!==$site)return;
            global $wpdb;
            if(!is_object($wpdb)||$wpdb->prefix!==$prefix||self::configured()!==$rate)return;
            $o=self::observation($_SERVER['REQUEST_TIME_FLOAT']??null,microtime(true),memory_get_usage(true),memory_get_peak_usage(true),self::memoryLimit(ini_get('memory_limit')));
            if($o===null)return;
            try{self::recordIsolated($wpdb,self::lane(),$o);}catch(\Throwable $e){}
        },PHP_INT_MAX);
    }
    private static function table($db): ?string
    {
        if(!is_object($db)||!is_string($db->prefix??null))return null;
        $name=$db->prefix.'uibms_wpi_php_stats';
        return strlen($name)<=64&&preg_match('/\A[A-Za-z0-9_]+\z/D',$name)
            ?"\x60".$name."\x60":null;
    }
    private static function allowed(): bool
    {
        return PHP_INT_SIZE>=8&&function_exists('current_user_can')&&current_user_can('manage_options')
            &&current_user_can('view_site_health_checks')&&function_exists('is_multisite')&&!is_multisite();
    }
    private static function fields(): array
    {
        $f=array('lane','slot','bucket','n','last_at','limit_last');
        foreach(self::METRICS as $m)foreach(array('sum','min','max','last') as $s)$f[]=$m.'_'.$s;
        return $f;
    }
    /** Called only by the explicit nonce-checked site settings action.
     * Disabled or ordinary report reads never initialize tables. */
    public static function configure($value): bool
    {
        if(!self::allowed()||!in_array($value,array('0','1','5','10','100'),true))return false;
        if($value==='0'){
            delete_option(self::OPTION);
            return self::configured()===0;
        }
        global $wpdb;
        $table=self::table($wpdb);
        if($table===null||!self::writerSupported($wpdb))return false;
        $old=$wpdb->suppress_errors(true);
        try{
            if((string)get_option(self::SCHEMA,'')!=='1'){
                $fields=array('lane TINYINT UNSIGNED NOT NULL','slot TINYINT UNSIGNED NOT NULL',
                    'bucket BIGINT UNSIGNED NOT NULL','n INT UNSIGNED NOT NULL','last_at BIGINT UNSIGNED NOT NULL','limit_last BIGINT NOT NULL');
                foreach(array_slice(self::fields(),6) as $f)$fields[]=$f.' BIGINT UNSIGNED NOT NULL';
                $fields[]='PRIMARY KEY (lane,slot)';
                if($wpdb->query('CREATE TABLE IF NOT EXISTS '.$table.' ('.implode(',',$fields).') ENGINE=InnoDB')===false)return false;
                $columns=$wpdb->get_results('SHOW COLUMNS FROM '.$table,ARRAY_A);
                if($wpdb->last_error!==''||!is_array($columns)||array_column($columns,'Field')!==self::fields())return false;
                $physical=trim($table,"\x60");
                $meta=$wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS LIKE %s',$wpdb->esc_like($physical)),ARRAY_A);
                if(!is_array($meta)||($meta['Name']??null)!==$physical||strtolower((string)($meta['Engine']??''))!=='innodb')return false;
                $indexes=$wpdb->get_results('SHOW INDEX FROM '.$table,ARRAY_A);
                $primary=array_values(array_filter($indexes?:array(),static function($r){return ($r['Key_name']??null)==='PRIMARY';}));
                if(array_column($primary,'Column_name')!==array('lane','slot'))return false;
                update_option(self::SCHEMA,'1',false);
                if((string)get_option(self::SCHEMA,'')!=='1')return false;
            }
            update_option(self::OPTION,$value,true);
            return self::configured()===(int)$value;
        }catch(\Throwable $e){return false;}
        finally{$wpdb->suppress_errors($old);}
    }
    /** Single-site candidate. Fresh activation must not silently re-enable. */
    public static function lifecycle(): void
    {
        if(function_exists('is_multisite')&&!is_multisite()&&function_exists('delete_option'))delete_option(self::OPTION);
    }
    private static function number($v,int $max): ?int
    {
        if(!is_int($v)&&(!is_string($v)||!preg_match('/\A(?:0|[1-9][0-9]{0,18})\z/D',$v)))return null;
        $n=filter_var($v,FILTER_VALIDATE_INT,array('options'=>array('min_range'=>0,'max_range'=>$max)));
        return $n===false?null:$n;
    }
    private static function valid(array $o): bool
    {
        return self::number($o['at']??null,9007199254740)!==null&&$o['at']>0
            &&self::number($o['duration']??null,self::MAX_DURATION)!==null
            &&self::number($o['memory']??null,self::MAX_MEMORY)!==null
            &&self::number($o['peak']??null,self::MAX_MEMORY)!==null&&$o['memory']<=$o['peak']
            &&is_int($o['limit']??null)&&$o['limit']>=-2&&$o['limit']<=self::MAX_MEMORY;
    }
    /** One statement updates one fixed recent slot and one fixed extrema row.
     * No SELECT of previous statistics, no growing ID, no per-request rows. */
    public static function statement($db,int $lane,array $o): ?string
    {
        $table=self::table($db);
        if($table===null||!isset(self::LANES[$lane])||!self::valid($o))return null;
        $bucket=intdiv((int)$o['at'],self::SECONDS);
        $fields=self::fields();
        $row=array($lane,$bucket%self::SLOTS,$bucket,1,(int)$o['at'],$o['limit']);
        $life=array($lane,self::SLOTS,0,1,0,-2);
        foreach(self::METRICS as $m){
            $v=(int)$o[$m];
            array_push($row,$v,$v,$v,$v);
            array_push($life,0,$v,$v,0);
        }
        $tuple='('.implode(',',array_fill(0,count($fields),'%d')).')';
        // Never allow a late writer to replace a newer reused slot; capacity
        // exhaustion keeps the consistent completed summary, not partial sums.
        $new='VALUES(bucket)>bucket';
        $same='VALUES(bucket)=bucket AND n<'.self::MAX_COUNT;
        $recent=static function(string $f,string $update)use($new,$same): string{
            return 'IF('.$new.',VALUES('.$f.'),IF('.$same.','.$update.','.$f.'))';
        };
        $assign=array();
        foreach(self::METRICS as $m){
            foreach(array('sum','min','max','last') as $s){
                $f=$m.'_'.$s;
                $update=$s==='sum'?$f.'+VALUES('.$f.')':($s==='min'?'LEAST('.$f.',VALUES('.$f.'))':
                    ($s==='max'?'GREATEST('.$f.',VALUES('.$f.'))':'IF(VALUES(last_at)>=last_at,VALUES('.$f.'),'.$f.')'));
                $historic=in_array($s,array('min','max'),true)?$update:$f;
                $assign[]=$f.'=IF(slot='.self::SLOTS.','.$historic.','.$recent($f,$update).')';
            }
        }
        $assign[]='limit_last=IF(slot='.self::SLOTS.',limit_last,'.$recent('limit_last','IF(VALUES(last_at)>=last_at,VALUES(limit_last),limit_last)').')';
        $assign[]='last_at=IF(slot='.self::SLOTS.',last_at,'.$recent('last_at','GREATEST(last_at,VALUES(last_at))').')';
        $assign[]='n=IF(slot='.self::SLOTS.',n,'.$recent('n','n+1').')';
        $assign[]='bucket=IF(slot='.self::SLOTS.',bucket,GREATEST(bucket,VALUES(bucket)))';
        return $db->prepare('INSERT INTO '.$table.' ('.implode(',',$fields).') VALUES '.$tuple.','.$tuple.
            ' ON DUPLICATE KEY UPDATE '.implode(',',$assign),array_merge($row,$life));
    }
    /** Native WordPress DB only: never bypass a custom routing/DB drop-in. */
    public static function writerSupported($db): bool
    {
        return is_object($db)&&get_class($db)==='wpdb'&&self::table($db)!==null
            &&defined('DB_NAME')&&defined('DB_USER')&&defined('DB_PASSWORD')&&defined('DB_HOST')
            &&is_string(DB_HOST)&&strpos(DB_HOST,'p:')!==0&&defined('WP_CONTENT_DIR')
            &&!is_file(WP_CONTENT_DIR.'/db.php')&&defined('MYSQLI_OPT_CONNECT_TIMEOUT')&&defined('MYSQLI_OPT_READ_TIMEOUT');
    }
    /** A selected observation must not join an application transaction. The
     * isolated writer uses the same native WordPress DB and site prefix only. */
    public static function recordIsolated($db,int $lane,array $o): string
    {
        if(!self::writerSupported($db)||!self::valid($o)||!isset(self::LANES[$lane]))return 'unavailable';
        require_once __DIR__.'/PhpStatsWriter.php';
        $writer=null;
        try{
            $writer=new PhpStatsWriter(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
            if(!$writer->ready||is_wp_error($writer->set_prefix($db->prefix)))return 'unavailable';
            return self::record($writer,$lane,$o);
        }catch(\Throwable $e){return 'unavailable';}
        finally{if($writer!==null){try{$writer->close();}catch(\Throwable $e){}}}
    }
    /** Nonwaiting advisory lock prevents our writers queuing behind each other.
     * Native SQL/connection/other transaction stalls cannot be hard-interrupted. */
    public static function record($db,int $lane,array $o): string
    {
        $sql=self::statement($db,$lane,$o);
        if(!is_string($sql)||$sql===''||!defined('DB_NAME'))return 'invalid';
        $lock='wpi-p:'.substr(hash('sha256',DB_NAME.':'.$db->prefix),0,58);
        $old=$db->suppress_errors(true);$held=false;
        try{
            $got=$db->get_var($db->prepare('SELECT GET_LOCK(%s,0)',$lock));
            $held=(string)$got==='1';
            if($db->last_error!==''||!$held)return (string)$got==='0'?'busy':'unavailable';
            return $db->query($sql)!==false&&$db->last_error===''?'recorded':'unavailable';
        }catch(\Throwable $e){return 'unavailable';}
        finally{
            try{if($held)$db->get_var($db->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
            catch(\Throwable $e){}
            finally{$db->suppress_errors($old);}
        }
    }
    public static function report(): array
    {
        $now=time();$rate=self::configured();
        $result=array('state'=>'disabled','rate'=>$rate,'now'=>$now,'last_at'=>null,'recent'=>array(),'records'=>array());
        if(!self::allowed()){$result['state']='unsupported';return $result;}
        if(!function_exists('get_option'))return $result;
        if((string)get_option(self::SCHEMA,'')!=='1'){
            $result['state']=$rate?'unavailable':'disabled';return $result;
        }
        global $wpdb;$table=self::table($wpdb);
        if($table===null){$result['state']='unavailable';return $result;}
        $old=$wpdb->suppress_errors(true);
        try{
            $rows=$wpdb->get_results('SELECT '.implode(',',self::fields()).' FROM '.$table.' ORDER BY lane,slot LIMIT 92',ARRAY_A);
            if($wpdb->last_error!==''||!is_array($rows)||count($rows)>91)throw new \RuntimeException('Unavailable');
            // Establish the report boundary after reading the snapshot.
            $now=time();$result['now']=$now;
            $window=intdiv($now,self::SECONDS);
            foreach($rows as $raw){
                $lane=self::number($raw['lane']??null,6);$slot=self::number($raw['slot']??null,self::SLOTS);
                $bucket=self::number($raw['bucket']??null,9007199254740);$n=self::number($raw['n']??null,self::MAX_COUNT);
                $at=self::number($raw['last_at']??null,9007199254740);
                if($lane===null||$slot===null||$bucket===null||$n===null||$n===0||$at===null)throw new \RuntimeException('Invalid row');
                $life=$slot===self::SLOTS;
                if($life?($bucket!==0||$at!==0||$n!==1):($bucket%self::SLOTS!==$slot||intdiv($at,self::SECONDS)!==$bucket||$bucket>$window))
                    throw new \RuntimeException('Invalid slot');
                $limit=filter_var($raw['limit_last']??null,FILTER_VALIDATE_INT,array('options'=>array('min_range'=>-2,'max_range'=>self::MAX_MEMORY)));
                if($limit===false||($life&&$limit!==-2))throw new \RuntimeException('Invalid limit');
                $row=array('lane'=>self::LANES[$lane],'bucket'=>$bucket,'n'=>$n,'last_at'=>$at,'limit'=>$limit);
                foreach(self::METRICS as $m){
                    $max=$m==='duration'?self::MAX_DURATION:self::MAX_MEMORY;
                    $lo=self::number($raw[$m.'_min']??null,$max);$hi=self::number($raw[$m.'_max']??null,$max);
                    $sum=self::number($raw[$m.'_sum']??null,$max*$n);$last=self::number($raw[$m.'_last']??null,$max);
                    if($lo===null||$hi===null||$sum===null||$last===null||$lo>$hi||
                        ($life?($sum!==0||$last!==0):($sum<$lo*$n||$sum>$hi*$n||$last<$lo||$last>$hi)))
                        throw new \RuntimeException('Invalid summary');
                    $row[$m]=$life?array('min'=>$lo,'max'=>$hi):array('sum'=>$sum,'min'=>$lo,'max'=>$hi,'last'=>$last);
                }
                if($life)$result['records'][]=$row;
                else{
                    $result['last_at']=max($result['last_at']??0,$at);
                    if($bucket>=$window-self::SLOTS+1)$result['recent'][]=$row;
                }
            }
            $result['state']=$rate?'ready':'disabled';
            return $result;
        }catch(\Throwable $e){
            return array('state'=>'unavailable','rate'=>$rate,'now'=>$now,'last_at'=>null,'recent'=>array(),'records'=>array());
        }finally{$wpdb->suppress_errors($old);}
    }
}
