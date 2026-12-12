<?php
namespace UIBMS\WPInternals\Diagnostics;
if(!defined('ABSPATH'))exit;

/** Explicit admin-only, bounded read-only observations. No query tracing,
 * process list, table enumeration, setting changes or persistent measurements. */
final class DatabasePerformance
{
    const STATUS=array('Questions','Slow_queries','Threads_connected','Threads_running',
        'Innodb_buffer_pool_pages_total','Innodb_buffer_pool_pages_free',
        'Innodb_buffer_pool_read_requests','Innodb_buffer_pool_reads',
        'Innodb_row_lock_current_waits','Innodb_row_lock_waits','Created_tmp_tables',
        'Created_tmp_disk_tables','Aborted_connects','Innodb_data_read','Innodb_data_written',
        'Uptime','Uptime_since_flush_status');
    const VARIABLES=array('max_connections','long_query_time','innodb_buffer_pool_size',
        'hostname','port','server_id','version','server_uuid');

    public static function permitted(): bool
    {
        return current_user_can('manage_options')&&current_user_can('view_site_health_checks')
            &&(!is_multisite()||(function_exists('is_super_admin')&&is_super_admin()));
    }
    private static function read($db,array $names,bool $variables): array
    {
        // Only internal constant names are supplied. No request-derived SQL.
        $sql='SHOW GLOBAL '.($variables?'VARIABLES':'STATUS').' WHERE Variable_name IN ('
            .implode(',',array_map(static function($name){return "'".$name."'";},$names)).')';
        $rows=$db->get_results($sql,ARRAY_A);
        if(!is_array($rows)||$db->last_error!==''||count($rows)>count($names))return array();
        $allow=array_fill_keys(array_map('strtolower',$names),true);$out=array();$duplicate=array();
        foreach($rows as $row){
            if(!is_array($row)||!is_string($row['Variable_name']??null))continue;
            $k=strtolower($row['Variable_name']);$v=$row['Value']??null;
            if(!isset($allow[$k])||isset($duplicate[$k]))continue;
            if(array_key_exists($k,$out)){unset($out[$k]);$duplicate[$k]=true;continue;}
            if((is_int($v)||is_string($v))&&strlen((string)$v)<=256)$out[$k]=(string)$v;
        }
        return $out;
    }
    public static function integer($v): ?float
    {
        if(!(is_string($v)||is_int($v))||!preg_match('/\A[0-9]{1,16}\z/D',(string)$v))return null;
        $n=(float)$v;return $n<=9007199254740991?$n:null;
    }
    public static function normalize(array $status,array $variables,string $secret): array
    {
        $out=array('status'=>array(),'limits'=>array());
        foreach(self::STATUS as $name){
            $k=strtolower($name);$n=self::integer($status[$k]??null);
            if($n!==null)$out['status'][$k]=$n;
        }
        foreach(array('max_connections','innodb_buffer_pool_size') as $k){
            $n=self::integer($variables[$k]??null);
            if($n!==null&&$n>0)$out['limits'][$k]=$n;
        }
        $v=$variables['long_query_time']??null;
        if(is_string($v)&&preg_match('/\A[0-9]{1,10}(?:\.[0-9]{1,9})?\z/D',$v))
            $out['limits']['long_query_time']=(float)$v;
        // Never expose hostname, server identifiers or raw version strings.
        // Rates require a verifiable pseudonymous backend identity plus two
        // consistent uptime counters. Proxies may obscure backend identity.
        $identity=array();
        foreach(array('hostname','port','server_id','version') as $k){
            $v=$variables[$k]??null;
            if(!is_string($v)||$v===''||strlen($v)>256||preg_match('/[\x00-\x1f\x7f]/',$v)){$identity=array();break;}
            $identity[]=$v;
        }
        if($identity&&$secret!==''){
            $uuid=$variables['server_uuid']??'';
            if(is_string($uuid)&&preg_match('/\A[0-9a-f-]{36}\z/iD',$uuid))$identity[]=$uuid;
            $out['server_token']=hash_hmac('sha256',implode("\0",$identity),$secret);
        }
        return $out;
    }
    public static function collect($db): array
    {
        if(!self::permitted())throw new \RuntimeException('Restricted');
        // A custom routing DB drop-in may expose different servers on successive
        // statements. Do not query such an adapter or pretend its counters agree.
        if(!is_object($db)||get_class($db)!=='wpdb'||(defined('WP_CONTENT_DIR')&&is_file(WP_CONTENT_DIR.'/db.php')))
            return array('state'=>'unsupported','time'=>microtime(true),'status'=>array(),'limits'=>array());
        $out=array('state'=>'unavailable','time'=>microtime(true),'status'=>array(),'limits'=>array());
        $previous=$db->suppress_errors(true);
        try{
            $start=hrtime(true);
            $reply=$db->get_var('SELECT 1');
            $elapsed=(hrtime(true)-$start)/1000000;
            if($db->last_error!==''||(string)$reply!=='1'||!is_finite($elapsed)||$elapsed<0)return $out;
            $out['latency_ms']=round($elapsed,3);
            // At most two additional fixed metadata queries. No retry loop.
            $status=self::read($db,self::STATUS,false);
            $at=microtime(true);
            $vars=self::read($db,self::VARIABLES,true);
            $key=defined('NONCE_KEY')?NONCE_KEY:null;$salt=defined('NONCE_SALT')?NONCE_SALT:null;
            $secret=is_string($key)&&is_string($salt)&&strlen($key)>=32&&strlen($salt)>=32&&
                $key!==$salt&&$key!=='put your unique phrase here'&&$salt!=='put your unique phrase here'?$key."\0".$salt:'';
            $out=array_merge($out,self::normalize($status,$vars,$secret));
            $out['state']=$out['status']?'observed':'partial';
            $out['time']=$at;
            return $out;
        }catch(\Throwable $e){
            // Never disclose database errors, queries, credentials or partial raw output.
            $out['state']=isset($out['latency_ms'])?'partial':'unavailable';
            return $out;
        }finally{$db->suppress_errors($previous);}
    }
}
