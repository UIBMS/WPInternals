<?php
namespace UIBMS\WPInternals\Diagnostics;

if (!defined('ABSPATH')) { exit; }

/** INF-001: explicitly requested, read-only infrastructure observations.
 * No shell, external network, provider credentials, scans by default or persistence.
 * The visible OS and cgroup are NOT asserted to be the hosting account.
 */
final class Infrastructure
{
    const MAX_READ = 32768;
    const MAX_ENTRIES = 2500;
    const SURVEY_SECONDS = 0.30;

    public static function permitted(): bool
    {
        return current_user_can('manage_options') && current_user_can('view_site_health_checks')
            && (!is_multisite() || (function_exists('is_super_admin') && is_super_admin()));
    }

    private static function read(string $path): ?string
    {
        try {
            // Callers supply fixed OS paths or a validated current-cgroup path only.
            $s = @file_get_contents($path, false, null, 0, self::MAX_READ + 1);
            return is_string($s) && strlen($s) <= self::MAX_READ ? $s : null;
        } catch (\Throwable $e) { return null; }
    }

    public static function number($value): ?float
    {
        if (!is_int($value) && !is_float($value) && (!is_string($value) || !preg_match('/\A[0-9]+(?:\.[0-9]+)?\z/D', trim($value)))) { return null; }
        $n = (float)$value;
        return is_finite($n) && $n >= 0 ? $n : null;
    }

    public static function pairs(?string $text): array
    {
        $out = array();
        if ($text === null) { return $out; }
        foreach (explode("\n", $text) as $line) {
            if (preg_match('/\A([A-Za-z_]+):?[ \t]+([0-9]+)(?:[ \t]+(kB))?[ \t]*\z/D', $line, $m)) {
                $n = self::number($m[2]);
                if ($n !== null) { $out[$m[1]] = $n * (isset($m[3]) ? 1024 : 1); }
            }
        }
        return $out;
    }

    public static function cpuCounters(?string $text): ?array
    {
        if ($text === null || !preg_match('/\Acpu[ \t]+([0-9 \t]+)\r?\n/', $text, $m)) { return null; }
        $fields = preg_split('/[ \t]+/', trim($m[1]));
        if (count($fields) < 4) { return null; }
        $values = array_map(array(self::class, 'number'), array_slice($fields, 0, 8));
        if (in_array(null, $values, true)) { return null; }
        // Guest counters are already included in user/nice; avoid double counting.
        return array(array_sum($values), $values[3] + ($values[4] ?? 0));
    }

    public static function cpuPercent(?array $first, ?array $last): ?float
    {
        if (!$first || !$last || $last[0] <= $first[0] || $last[1] < $first[1]) { return null; }
        $total = $last[0] - $first[0]; $idle = $last[1] - $first[1];
        return $idle <= $total ? 100 * ($total - $idle) / $total : null;
    }

    public static function percent($used, $limit): ?float
    {
        $a = self::number($used); $b = self::number($limit);
        if ($a===null || $b===null || $b<=0) { return null; }
        $p=100*$a/$b;
        return is_finite($p)?$p:null;
    }

    public static function metric(string $scope, string $source, $used = null, $limit = null, ?float $percent = null, string $state = 'reported'): array
    {
        return array('scope'=>$scope, 'source'=>$source, 'used'=>$used, 'limit'=>$limit,
            'percent'=>$percent, 'state'=>$state);
    }

    private static function cgroup(): ?string
    {
        if (!function_exists('realpath')) { return null; }
        $text = self::read('/proc/self/cgroup');
        if ($text === null || !preg_match('~(?:\A|\n)0::(/[A-Za-z0-9_./:@+-]*)\r?(?:\n|\z)~D', $text, $m) || strlen($m[1]) > 2048) { return null; }
        foreach (explode('/', $m[1]) as $part) { if ($part === '..' || $part === '.') { return null; } }
        $root = @realpath('/sys/fs/cgroup');
        if ($root === false) { return null; }
        $dir = @realpath($root . $m[1]);
        if ($dir === false || ($dir !== $root && strpos($dir, $root . '/') !== 0)) { return null; }
        return self::read($dir . '/cgroup.controllers') !== null ? $dir : null;
    }

    public static function quota(?string $text): ?float
    {
        if ($text === null || !preg_match('/\A([0-9]+)[ \t]+([0-9]+)\s*\z/D', $text, $m)) { return null; }
        $q = self::number($m[1]); $p = self::number($m[2]);
        return $q !== null && $p !== null && $q > 0 && $p > 0 ? $q / $p : null;
    }

    private static function text($v): ?string
    {
        return is_string($v) && strlen($v) <= 120 && preg_match('/\A[A-Za-z0-9 ._+()\/:-]+\z/D', $v) ? $v : null;
    }

    private static function enabled($v): ?bool
    {
        if ($v === false || $v === null) { return null; }
        return !in_array(strtolower(trim((string)$v)), array('', '0', 'off', 'no', 'false'), true);
    }

    /** Read only known scalar aggregate fields from opcache_get_status(false).
     * Do not infer the runtime state or counts from INI settings or absent data.
     */
    public static function opcacheMeasurements(array $status): array
    {
        $out=array('op_status_reported'=>true);
        $d=array();
        foreach(array('used_memory'=>'used','free_memory'=>'free','wasted_memory'=>'wasted') as $key=>$name){
            $n=self::number($status['memory_usage'][$key]??null);if($n!==null)$d[$name]=$n;
        }
        if(isset($d['used'],$d['free'],$d['wasted'])){
            $total=$d['used']+$d['free']+$d['wasted'];
            $d['total']=$total;
            $out['op_memory']=self::metric('PHP OPcache instance','OPcache status',$d['used']+$d['wasted'],$total,self::percent($d['used']+$d['wasted'],$total));
        }
        foreach(array('num_cached_scripts'=>'scripts','num_cached_keys'=>'keys','max_cached_keys'=>'key_limit',
            'hits'=>'hits','misses'=>'misses','oom_restarts'=>'oom_restarts','hash_restarts'=>'hash_restarts','manual_restarts'=>'manual_restarts') as $key=>$name){
            $n=self::number($status['opcache_statistics'][$key]??null);if($n!==null)$d[$name]=$n;
        }
        if(isset($d['scripts']))$out['op_scripts']=$d['scripts'];
        if(isset($d['hits'],$d['misses']))$out['op_hits']=self::percent($d['hits'],$d['hits']+$d['misses']);
        foreach(array('cache_full','restart_pending','restart_in_progress') as $key){
            if(is_bool($status[$key]??null))$d[$key]=$status[$key];
        }
        foreach(array('enabled','on') as $key){
            if(is_bool($status['jit'][$key]??null))$d['jit_'.$key]=$status['jit'][$key];
        }
        $out['op_details']=$d;
        return $out;
    }

    /** Shared aggregate-only status; never request cached-script paths. */
    public static function opcacheStatus(): array
    {
        $out=array('opcache'=>null,'op_memory'=>null,'op_scripts'=>null,'op_hits'=>null,'op_status_reported'=>false,'op_details'=>array());
        $out['opcache'] = self::enabled(function_exists('ini_get') ? ini_get('opcache.enable') : false);
        if (function_exists('opcache_get_status')) {
            try {
                $status = @opcache_get_status(false); // Never request cached-script paths.
                if (is_array($status) && isset($status['opcache_enabled'])) {
                    $out['opcache'] = (bool)$status['opcache_enabled'];
                    $out=array_replace($out,self::opcacheMeasurements($status));
                }
            } catch (\Throwable $e) {}
        }
        return $out;
    }

    private static function cache(): array
    {
        $out = array('external'=>function_exists('wp_using_ext_object_cache') ? wp_using_ext_object_cache() : null,
            'dropin'=>defined('WP_CONTENT_DIR') && @is_file(WP_CONTENT_DIR . '/object-cache.php'),
            'redis'=>extension_loaded('redis'), 'memcached'=>extension_loaded('memcached'),
            'memcache'=>extension_loaded('memcache'), 'apcu'=>extension_loaded('apcu'),
            'predis'=>class_exists('Predis\Client', false), 'integration'=>array(), 'opcache'=>null, 'op_memory'=>null,
            'op_scripts'=>null, 'op_hits'=>null, 'op_status_reported'=>false, 'op_details'=>array(), 'apcu_memory'=>null, 'apcu_entries'=>null);
        $out=array_replace($out,self::opcacheStatus());
        // Limited metadata only: no cache keys or values.
        if (function_exists('apcu_sma_info') && function_exists('apcu_cache_info')) {
            try {
                $m=@apcu_sma_info(true); $c=@apcu_cache_info(true);
                if (is_array($m)) {
                    $n=self::number($m['num_seg']??null); $size=self::number($m['seg_size']??null);
                    $free=self::number($m['avail_mem']??null);
                    if ($n!==null && $size!==null && $free!==null && $n*$size >= $free) {
                        $total=$n*$size;
                        $out['apcu_memory']=self::metric('APCu instance','APCu shared memory', $total-$free,$total,self::percent($total-$free,$total));
                    }
                }
                if (is_array($c)) { $out['apcu_entries']=self::number($c['num_entries']??null); }
            } catch (\Throwable $e) {}
        }
        if (function_exists('is_plugin_active')) {
            foreach (array('redis-cache/redis-cache.php'=>'Redis Object Cache',
                'object-cache-pro/object-cache-pro.php'=>'Object Cache Pro',
                'litespeed-cache/litespeed-cache.php'=>'LiteSpeed Cache',
                'wp-redis/wp-redis.php'=>'WP Redis') as $file=>$name) {
                if (is_plugin_active($file)) { $out['integration'][]=$name; }
            }
        }
        // Full samples only; no network activity until an administrator enables a supported service.
        require_once __DIR__.'/CacheServices.php';
        $out['services']=CacheServices::collect();
        return $out;
    }

    /** Aggregate only, no interface names, addresses or device identifiers retained. */
    public static function networkCounters(?string $text): ?array
    {
        if ($text===null) { return null; }
        $rx=0.0; $tx=0.0; $count=0;
        foreach (explode("\n",$text) as $line) {
            if (!preg_match('/\A\s*([A-Za-z0-9_.@-]+):\s*([0-9 \t]+)\s*\z/D',$line,$m) || $m[1]==='lo') { continue; }
            $fields=preg_split('/[ \t]+/',trim($m[2]));
            if (count($fields)!==16) { return null; }
            $a=self::number($fields[0]);$b=self::number($fields[8]);
            if ($a===null||$b===null) { return null; }
            $rx+=$a;$tx+=$b;++$count;
        }
        return $count?array($rx,$tx,$count):null;
    }

    public static function ioCounters(?string $text): ?array
    {
        if ($text===null) { return null; }
        $bytes=0.0;$ops=0.0;$count=0;
        foreach (explode("\n",trim($text)) as $line) {
            if (!preg_match('/\A[0-9]+:[0-9]+[ \t]+(.+)\z/D',$line,$m)) { continue; }
            $v=array();
            foreach (preg_split('/[ \t]+/',trim($m[1])) as $field) {
                if (preg_match('/\A(rbytes|wbytes|rios|wios)=([0-9]+)\z/D',$field,$p)) { $v[$p[1]]=self::number($p[2]); }
            }
            if (!isset($v['rbytes'],$v['wbytes'],$v['rios'],$v['wios'])) { return null; }
            $bytes+=$v['rbytes']+$v['wbytes'];$ops+=$v['rios']+$v['wios'];++$count;
        }
        return $count?array($bytes,$ops,$count):null;
    }

    public static function rates(?array $first,?array $last,float $elapsed): ?array
    {
        if (!$first||!$last||$elapsed<=0||$first[2]!==$last[2]||$last[0]<$first[0]||$last[1]<$first[1]) { return null; }
        return array(($last[0]-$first[0])/$elapsed,($last[1]-$first[1])/$elapsed);
    }

    public static function collect(bool $storage = false,bool $fast = false): array
    {
        if (!self::permitted()) { return array(); }
        $out=array('time'=>gmdate('Y-m-d H:i:s') . ' UTC', 'cpu'=>null, 'memory'=>null,'swap'=>null,'disk'=>null,
            'cg_cpu'=>null,'cg_memory'=>null,'cg_processes'=>null,'throttles'=>null,'uptime'=>null,'load'=>null,
            'cores'=>null,'os'=>PHP_OS_FAMILY,'php'=>PHP_VERSION,'sapi'=>PHP_SAPI,
            'web'=>self::text($_SERVER['SERVER_SOFTWARE']??null),'php_limit'=>function_exists('ini_get')?self::text(ini_get('memory_limit')):null,
            'php_peak'=>memory_get_peak_usage(true),'cache'=>$fast?array():self::cache(),'survey'=>null,'cg_visible'=>false,'network'=>null,'io'=>null);
        if (PHP_OS_FAMILY === 'Linux') {
            $dir=self::cgroup(); $out['cg_visible']=$dir!==null;
            $mem=self::pairs(self::read('/proc/meminfo'));
            $total=$mem['MemTotal']??null; $available=$mem['MemAvailable']??null;
            if ($total!==null && $available!==null && $total>0 && $available<=$total) {
                $out['memory']=self::metric('Visible OS','/proc/meminfo', $total-$available,$total,self::percent($total-$available,$total));
            }
            $total=$mem['SwapTotal']??null; $free=$mem['SwapFree']??null;
            if ($total!==null && $free!==null && $free<=$total) {
                $out['swap']=self::metric('Visible OS','/proc/meminfo',$total-$free,$total,self::percent($total-$free,$total),$total===0.0?'not_configured':'reported');
            }
            $stat=self::read('/proc/stat'); $first=self::cpuCounters($stat);
            if ($stat!==null && !in_array(null,array($first),true)) {
                $n=preg_match_all('/^cpu[0-9]+[ \t]/m',$stat,$ignore);
                if ($n>0) { $out['cores']=$n; }
            }
            $quota=null; $cgFirst=array(); $cgStart=microtime(true); $ioFirst=null;
            $netFirst=$fast?null:self::networkCounters(self::read('/proc/net/dev')); $netStart=microtime(true);
            if ($dir!==null) {
                $quota=self::quota(self::read($dir.'/cpu.max'));
                $cgFirst=self::pairs(self::read($dir.'/cpu.stat')); $ioFirst=$fast?null:self::ioCounters(self::read($dir.'/io.stat'));
                $used=self::number(self::read($dir.'/memory.current')); $limit=self::number(self::read($dir.'/memory.max'));
                if ($used!==null) { $out['cg_memory']=self::metric('Current cgroup','cgroup v2 memory.current / memory.max',$used,$limit,self::percent($used,$limit)); }
                if (!$fast) {
                    $used=self::number(self::read($dir.'/pids.current')); $limit=self::number(self::read($dir.'/pids.max'));
                    if ($used!==null) { $out['cg_processes']=self::metric('Current cgroup','cgroup v2 pids.current / pids.max',$used,$limit,self::percent($used,$limit)); }
                }
                $out['throttles']=$cgFirst['nr_throttled']??null;
            }
            // One short, explicit sampling interval, no persistent baseline or worker.
            if (($first!==null || isset($cgFirst['usage_usec']) || $netFirst!==null || $ioFirst!==null) && function_exists('usleep')) {
                usleep(100000);
                $last=self::cpuCounters(self::read('/proc/stat'));
                $p=self::cpuPercent($first,$last);
                if ($p!==null) { $out['cpu']=self::metric('Visible OS','/proc/stat (two samples)',null,null,$p); }
                if ($dir!==null && isset($cgFirst['usage_usec'])) {
                    $last=self::pairs(self::read($dir.'/cpu.stat')); $elapsed=(microtime(true)-$cgStart)*1000000;
                    if (isset($last['usage_usec']) && $last['usage_usec'] >= $cgFirst['usage_usec'] && $elapsed>0) {
                        $used=($last['usage_usec']-$cgFirst['usage_usec'])/$elapsed;
                        $out['cg_cpu']=self::metric('Current cgroup','cgroup v2 cpu.stat / cpu.max',$used,$quota,self::percent($used,$quota));
                    }
                    $out['throttles']=$last['nr_throttled']??$out['throttles'];
                }
                if (!$fast) {
                    $out['network']=self::rates($netFirst,self::networkCounters(self::read('/proc/net/dev')),microtime(true)-$netStart);
                    if ($dir!==null) { $out['io']=self::rates($ioFirst,self::ioCounters(self::read($dir.'/io.stat')),microtime(true)-$cgStart); }
                }
            }
            if ($fast) { $out['time']=gmdate('Y-m-d H:i:s').' UTC'; return $out; }
            $up=self::read('/proc/uptime');
            if ($up!==null && preg_match('/\A([0-9]+(?:\.[0-9]+)?)[ \t]/',$up,$m)) { $out['uptime']=self::number($m[1]); }
        }
        if ($fast) { $out['time']=gmdate('Y-m-d H:i:s').' UTC'; return $out; }
        if (function_exists('sys_getloadavg')) {
            try { $load=@sys_getloadavg(); if (is_array($load) && count($load)===3 && !in_array(null,array_map(array(self::class,'number'),$load),true)) { $out['load']=$load; } } catch (\Throwable $e) {}
        }
        if (function_exists('disk_total_space') && function_exists('disk_free_space')) {
            try {
                $total=self::number(@disk_total_space(ABSPATH)); $free=self::number(@disk_free_space(ABSPATH));
                if ($total!==null && $free!==null && $total>0 && $free<=$total) {
                    // This is capacity minus bytes reported available, NOT account usage or allocated blocks.
                    $out['disk']=self::metric('WordPress filesystem','PHP disk_total_space / disk_free_space',$total-$free,$total,self::percent($total-$free,$total));
                }
            } catch (\Throwable $e) {}
        }
        if ($storage) { try { $out['survey']=self::survey(); } catch (\Throwable $e) { $out['survey']=array('entries'=>0,'files'=>0,'categories'=>array(),'partial'=>true,'restricted'=>true); } }
        $out['time']=gmdate('Y-m-d H:i:s').' UTC';
        return $out;
    }

    /** Explicit, cooperative survey of allowlisted installation directories.
     * Logical bytes only; no file contents, symlink traversal, directory paths in results or account inode claims.
     */
    public static function surveyRoots(array $roots, string $base, int $maxEntries=self::MAX_ENTRIES, float $seconds=self::SURVEY_SECONDS): array
    {
        $result=array('entries'=>0,'files'=>0,'categories'=>array(),'partial'=>false);
        $base=@realpath($base);
        $deadline=microtime(true)+$seconds;
        $device=$base!==false?@stat($base):false;
        $seen=array();
        foreach ($roots as $key=>$path) {
            $row=array('bytes'=>0,'files'=>0,'state'=>'not_measured');
            if ($base===false || !is_string($path) || $path==='' || @is_link($path)) { $result['categories'][$key]=$row; continue; }
            $root=@realpath($path);
            if ($root===false || $root!==rtrim($path,DIRECTORY_SEPARATOR) || strpos($root,$base.DIRECTORY_SEPARATOR)!==0 || !$device) { $result['categories'][$key]=$row; continue; }
            $overlap=false;
            foreach ($seen as $prior) { if ($root===$prior || strpos($root,$prior.DIRECTORY_SEPARATOR)===0 || strpos($prior,$root.DIRECTORY_SEPARATOR)===0) { $overlap=true; break; } }
            if ($overlap) { $result['categories'][$key]=$row; continue; }
            $seen[]=$root;
            if ($result['entries'] >= $maxEntries || microtime(true) >= $deadline) { $result['partial']=true; $result['categories'][$key]=$row; continue; }
            $row['state']='reported';
            // Share the global entry budget across selected categories.
            $rootEnd=min($maxEntries,$result['entries']+max(1,(int)ceil($maxEntries/max(1,count($roots)))));
            $stack=array($root);
            while ($stack) {
                if ($result['entries'] >= $rootEnd || microtime(true) >= $deadline) { $row['state']='partial'; break; }
                $current=array_pop($stack); ++$result['entries'];
                $st=@lstat($current);
                if (!$st) { $row['state']='partial'; continue; }
                if ($st['dev']!==$device['dev'] || ($st['mode'] & 0170000)===0120000) { $row['state']='partial'; continue; }
                if (($st['mode'] & 0170000)===0100000) {
                    $row['bytes']+=max(0,$st['size']); ++$row['files']; ++$result['files']; continue;
                }
                if (($st['mode'] & 0170000)!==0040000) { $row['state']='partial'; continue; }
                // Lazy, bounded directory enumeration: don't materialize arbitrary directory listings.
                if (@realpath($current)!==$current) { $row['state']='partial'; continue; }
                $h=@opendir($current);
                if (!$h) { $row['state']='partial'; continue; }
                try {
                    while (($name=readdir($h))!==false) {
                        if ($name==='.'||$name==='..') { continue; }
                        if (microtime(true)>=$deadline || count($stack)+$result['entries'] >= $rootEnd) { $row['state']='partial'; break; }
                        $stack[]=$current.DIRECTORY_SEPARATOR.$name;
                    }
                } finally { closedir($h); }
            }
            if ($row['state']==='partial') { $result['partial']=true; }
            $result['categories'][$key]=$row;
        }
        return $result;
    }

    private static function survey(): array
    {
        // Multisite shared roots cannot be attributed to an individual website.
        if (is_multisite()) { return array('entries'=>0,'files'=>0,'categories'=>array(),'partial'=>true,'restricted'=>true); }
        $uploads=function_exists('wp_get_upload_dir')?wp_get_upload_dir():array();
        $content=defined('WP_CONTENT_DIR')?WP_CONTENT_DIR:ABSPATH.'wp-content';
        $roots=array('uploads'=>empty($uploads['error'])?($uploads['basedir']??null):null,
            'plugins'=>defined('WP_PLUGIN_DIR')?WP_PLUGIN_DIR:null,
            'themes'=>function_exists('get_theme_root')?get_theme_root():null,
            'cache'=>$content.'/cache','backups'=>$content.'/updraft','logs'=>$content.'/debug.log',
            'core_admin'=>ABSPATH.'wp-admin','core_includes'=>ABSPATH.'wp-includes');
        return self::surveyRoots($roots,ABSPATH);
    }
}
