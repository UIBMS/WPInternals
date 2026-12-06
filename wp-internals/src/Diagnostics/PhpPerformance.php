<?php
namespace UIBMS\WPInternals\Diagnostics;
if (!defined('ABSPATH')) exit;
require_once __DIR__.'/Engine.php';
require_once __DIR__.'/Runtime.php';
require_once __DIR__.'/Infrastructure.php';

/** Read-only local observations for the authorized PHP admin sampling request.
 * No frontend registration, storage, network, process listing or configuration writes. */
final class PhpPerformance
{
    private static function countValue($value): ?int
    { return is_int($value)&&$value>=0&&$value<=9007199254740991?$value:null; }

    /** fpm_get_status may return per-process private fields. Never serialize,
     * retain or traverse them. Whitelist only aggregate integer counters. */
    public static function fpm(array $raw,string $secret,string $host): array
    {
        $out=array();
        foreach(array('active-processes'=>'active','idle-processes'=>'idle','total-processes'=>'total',
            'listen-queue'=>'queue','accepted-conn'=>'accepted') as $from=>$to) {
            $n=self::countValue($raw[$from]??null);if($n!==null)$out[$to]=$n;
        }
        if (isset($out['active'],$out['idle'],$out['total']) &&
            ($out['active']>$out['total']||$out['idle']>$out['total']||$out['active']+$out['idle']!==$out['total'])) {
            unset($out['active'],$out['idle'],$out['total']);
        }
        $start=self::countValue($raw['start-time']??null);$pool=$raw['pool']??null;
        if ($start!==null&&$start>0&&is_string($pool)&&$pool!==''&&strlen($pool)<=128&&$secret!==''&&$host!==''&&strlen($host)<=256)
            $out['pool_token']=hash_hmac('sha256',$host."\0".$pool."\0".$start,$secret);
        return $out;
    }

    public static function collect(bool $includeRequest=true): array
    {
        if (!Infrastructure::permitted()) throw new \RuntimeException('Restricted');
        $out=array();
        $out['fpm_supported']=PHP_SAPI==='fpm-fcgi'&&function_exists('fpm_get_status');
        if ($out['fpm_supported']) {
            try {
                $raw=@fpm_get_status();
                if (is_array($raw)) {
                    $host=function_exists('gethostname')?@gethostname():false;
                    // Read configured constants only. wp_salt() can initialize
                    // missing database options, which a read-only sample must not do.
                    $key=defined('NONCE_KEY')?NONCE_KEY:null;$salt=defined('NONCE_SALT')?NONCE_SALT:null;
                    $secret=is_string($key)&&is_string($salt)&&strlen($key)>=32&&strlen($salt)>=32&&
                        $key!=='put your unique phrase here'&&$salt!=='put your unique phrase here'&&$key!==$salt
                        ?$key."\0".$salt:'';
                    $out+=self::fpm($raw,$secret,is_string($host)?$host:'');
                }
                unset($raw);
            } catch (\Throwable $e) {}
        }
        // Reuse the exact Infrastructure aggregate-only OPcache observation.
        $cache=Infrastructure::opcacheStatus();
        if (($cache['opcache']??null)===true&&($cache['op_status_reported']??false)) {
            $d=$cache['op_details']??array();
            foreach(array('used','free','wasted','total') as $k) {
                $v=$d[$k]??null;
                if (is_numeric($v)&&is_finite((float)$v)&&$v>=0&&$v<=9007199254740991) $out['op_'.$k]=(float)$v;
            }
            $hit=$cache['op_hits']??null;
            if (is_numeric($hit)&&is_finite((float)$hit)&&$hit>=0&&$hit<=100) $out['op_hits']=(float)$hit;
        }
        unset($cache,$d);
        $limit=function_exists('ini_get')?RuntimeDiagnostics::bytes(ini_get('memory_limit'),true):null;
        if ($limit!==null) $out['limit']=$limit;
        $out['opcache_supported']=function_exists('opcache_get_status');
        $out['time']=microtime(true);
        if (!$includeRequest) return $out;
        if (function_exists('memory_get_usage')) $out['memory']=memory_get_usage(true);
        if (function_exists('memory_get_peak_usage')) $out['peak']=memory_get_peak_usage(true);
        $now=microtime(true);$start=$_SERVER['REQUEST_TIME_FLOAT']??null;
        if (is_float($start)||is_int($start)) {
            $elapsed=($now-$start)*1000;
            if (is_finite($elapsed)&&$elapsed>=0) $out['elapsed']=$elapsed;
        }
        $out['time']=$now;
        return $out;
    }
}
