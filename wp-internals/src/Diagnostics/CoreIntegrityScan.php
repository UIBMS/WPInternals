<?php
namespace UIBMS\WPInternals\Diagnostics;

if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/Engine.php';

/** Complete scoped manifest comparison, explicitly sliced. No plugin/theme or content scan. */
final class CoreIntegrityScan
{
    const MAX_MANIFEST=1048576;
    const MAX_EXPECTED=10000;
    const MAX_FILE_BYTES=8388608;
    const MAX_SLICE_BYTES=8388608;
    const MAX_SLICE_FILES=100;
    const MAX_SLICE_MS=900;
    const MAX_INVENTORY=16000;
    const MAX_DIR_ENTRIES=4000;
    const MAX_DIRS=2000;
    const MAX_UNEXPECTED=1000;
    const ROOT_EXCLUDED=array('wp-config.php','.htaccess','.maintenance','wp-content');
    public static function version(): ?string
    {
        $v=function_exists('wp_get_wp_version')?wp_get_wp_version():get_bloginfo('version');
        return is_string($v)&&preg_match('/\A\d{1,3}\.\d{1,3}(?:\.\d{1,3})?\z/D',$v)?$v:null;
    }
    public static function locale(): ?string
    {
        $v=get_locale(); return is_string($v)&&preg_match('/\A[A-Za-z0-9_]{2,20}\z/D',$v)?$v:null;
    }
    public static function safePath(string $path): bool
    {
        if ($path===''||strlen($path)>240||!preg_match('~\A[A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+)*\z~D',$path)) return false;
        foreach (explode('/',$path) as $part) if ($part==='.'||$part==='..') return false;
        return true;
    }
    private static function inScope(string $path): bool
    {
        if (!self::safePath($path)) return false;
        if (strpos($path,'/')===false) return !in_array($path,self::ROOT_EXCLUDED,true);
        return strpos($path,'wp-admin/')===0||strpos($path,'wp-includes/')===0;
    }
    public static function manifest(string $version,string $locale): ?array
    {
        if (!preg_match('/\A\d{1,3}\.\d{1,3}(?:\.\d{1,3})?\z/D',$version)||!preg_match('/\A[A-Za-z0-9_]{2,20}\z/D',$locale)) return null;
        $url='https://api.wordpress.org/core/checksums/1.0/?'.http_build_query(array('version'=>$version,'locale'=>$locale),'','&',PHP_QUERY_RFC3986);
        $response=wp_safe_remote_get($url,array('timeout'=>3,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>self::MAX_MANIFEST,'user-agent'=>'WP Internals/0.0.24','cookies'=>array()));
        if (is_wp_error($response)||(int)wp_remote_retrieve_response_code($response)!==200) return null;
        $body=wp_remote_retrieve_body($response);
        if (!is_string($body)||strlen($body)>=self::MAX_MANIFEST) return null;
        $decoded=json_decode($body,true,4);
        if (!is_array($decoded)||!isset($decoded['checksums'])||!is_array($decoded['checksums'])||count($decoded['checksums'])>self::MAX_EXPECTED||!$decoded['checksums']) return null;
        $expected=array();$dirs=array('wp-admin'=>true,'wp-includes'=>true);$excluded=0;
        foreach ($decoded['checksums'] as $path=>$digest) {
            if (!is_string($path)||!self::safePath($path)||!is_string($digest)||!preg_match('/\A[a-f0-9]{32}\z/iD',$digest)) return null;
            if (!self::inScope($path)) { ++$excluded;continue; }
            $expected[$path]=strtolower($digest);
            $dir=dirname($path);
            while ($dir!=='.') { $dirs[$dir]=true;$dir=dirname($dir); }
        }
        // Reject unrelated or truncated-looking manifests without core entry points.
        foreach (array('wp-settings.php','wp-admin/admin.php','wp-includes/version.php') as $required) if (!isset($expected[$required])) return null;
        ksort($expected,SORT_STRING);
        return array('expected'=>$expected,'expected_dirs'=>$dirs,'excluded'=>$excluded);
    }
    private static function root(): ?string
    {
        $root=realpath(ABSPATH);
        return $root!==false&&is_dir($root)&&is_readable($root)?rtrim($root,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR:null;
    }
    /** Never follow symlinked descendants; missing and inaccessible are distinct. */
    private static function pathState(string $root,string $relative): array
    {
        if ($relative==='') return array('ok',$root);
        if (!self::safePath($relative)) return array('unverified','');
        $parts=explode('/',$relative);$path=rtrim($root,DIRECTORY_SEPARATOR);$last=count($parts)-1;
        foreach ($parts as $i=>$part) {
            $path.=DIRECTORY_SEPARATOR.$part;
            clearstatcache(true,$path);
            if (is_link($path)) return array('unverified','');
            if (!file_exists($path)) {
                $parent=dirname($path);
                return array(is_dir($parent)&&is_readable($parent)?'missing':'unverified','');
            }
            if ($i!==$last&&(!is_dir($path)||!is_readable($path))) return array('unverified','');
        }
        if (realpath($path)!==$path) return array('unverified','');
        return array('ok',$path);
    }
    public static function inspect(string $root,string $relative,string $expected,int $remaining): array
    {
        if (!self::inScope($relative)) return array('unverified',0,false);
        list($state,$path)=self::pathState($root,$relative);
        if ($state!=='ok') return array($state,0,false);
        if (!is_file($path)||!is_readable($path)) return array('unverified',0,false);
        $before=@lstat($path);
        if (!$before||($before['mode']&0170000)!==0100000||$before['size']>self::MAX_FILE_BYTES) return array('unverified',0,false);
        $writable=(bool)($before['mode']&0002);
        if ($before['size']>$remaining) return array('defer',0,$writable);
        $h=@fopen($path,'rb');
        if (!$h) return array('unverified',0,$writable);
        try {
            $opened=fstat($h);
            if (!$opened||$opened['dev']!==$before['dev']||$opened['ino']!==$before['ino']||$opened['size']!==$before['size']||($opened['mode']&0170000)!==0100000) return array('unverified',0,$writable);
            $ctx=hash_init('md5');
            $bytes=hash_update_stream($ctx,$h,min(self::MAX_FILE_BYTES,$remaining)+1);
            $actual=hash_final($ctx);$after=fstat($h);clearstatcache(true,$path);$named=@lstat($path);
            if (!$after||!$named||$bytes!==$before['size']||$after['size']!==$before['size']||$after['mtime']!==$before['mtime']||$named['dev']!==$before['dev']||$named['ino']!==$before['ino']||is_link($path)) return array('unverified',max(0,(int)$bytes),$writable);
            return array(hash_equals($expected,$actual)?'matching':'modified',(int)$bytes,$writable);
        } finally { fclose($h); }
    }
    public static function start(string $scanId,string $version,string $locale,array $manifest): array
    {
        return array('scan_id'=>$scanId,'version'=>$version,'locale'=>$locale,'started_at'=>gmdate('Y-m-d H:i:s'),
            'expected'=>$manifest['expected'],'expected_dirs'=>$manifest['expected_dirs'],'excluded'=>$manifest['excluded'],'cursor'=>0,'results'=>array(),'world_writable'=>array(),
            'counts'=>array('matching'=>0,'modified'=>0,'missing'=>0,'unverified'=>0),'bytes'=>0,
            'queue'=>array(''),'dir_index'=>0,'dir_offset'=>0,'inventory_count'=>0,'inventory_unverified'=>0,'inventory_complete'=>true,'unexpected'=>array(),'unexpected_total'=>0,'phase'=>'hash');
    }
    public static function slice(array $work): array
    {
        $root=self::root();
        if ($root===null) { $work['phase']='unavailable';return $work; }
        $start=hrtime(true);
        if ($work['phase']==='hash') {
            $paths=array_keys($work['expected']);$count=count($paths);$files=0;$bytes=0;
            while ($work['cursor']<$count&&$files<self::MAX_SLICE_FILES&&$bytes<self::MAX_SLICE_BYTES&&(hrtime(true)-$start)/1000000<self::MAX_SLICE_MS) {
                $path=$paths[$work['cursor']];
                list($state,$read,$world)=self::inspect($root,$path,$work['expected'][$path],self::MAX_SLICE_BYTES-$bytes);
                if ($state==='defer') break;
                ++$files;++$work['cursor'];$bytes+=$read;$work['bytes']+=$read;
                $work['results'][$path]=$state;++$work['counts'][$state];
                if ($world) $work['world_writable'][]=$path;
            }
            if ($work['cursor']===$count) $work['phase']='inventory';
            return $work;
        }
        if ($work['phase']!=='inventory') return $work;
        $processed=0;
        while ($work['dir_index']<count($work['queue'])&&$processed<250&&(hrtime(true)-$start)/1000000<self::MAX_SLICE_MS) {
            if ($work['inventory_count']>=self::MAX_INVENTORY) { $work['inventory_complete']=false;$work['phase']='complete';return $work; }
            $dir=$work['queue'][$work['dir_index']];
            list($state,$path)=self::pathState($root,$dir);
            if ($state!=='ok'||!is_dir($path)||!is_readable($path)) {
                ++$work['inventory_unverified'];$work['inventory_complete']=false;++$work['dir_index'];$work['dir_offset']=0;continue;
            }
            try { $iterator=new \FilesystemIterator($path,\FilesystemIterator::SKIP_DOTS); }
            catch (\Throwable $e) { ++$work['inventory_unverified'];$work['inventory_complete']=false;++$work['dir_index'];$work['dir_offset']=0;continue; }
            for ($skip=0;$skip<$work['dir_offset']&&$iterator->valid();++$skip) $iterator->next();
            while ($iterator->valid()&&$processed<250&&$work['inventory_count']<self::MAX_INVENTORY&&(hrtime(true)-$start)/1000000<self::MAX_SLICE_MS) {
                if ($work['dir_offset']>=self::MAX_DIR_ENTRIES) break;
                $name=$iterator->getFilename();$rel=$dir===''?$name:$dir.'/'.$name;
                ++$processed;++$work['inventory_count'];++$work['dir_offset'];
                if (!self::safePath($rel)) { ++$work['inventory_unverified'];$work['inventory_complete']=false;$iterator->next();continue; }
                if ($dir===''&&in_array($rel,self::ROOT_EXCLUDED,true)) { $iterator->next();continue; }
                $isLink=$iterator->isLink();$isDir=!$isLink&&$iterator->isDir();
                $known=isset($work['expected'][$rel])||isset($work['expected_dirs'][$rel]);
                if (!$known||($isLink&&isset($work['expected_dirs'][$rel]))) {
                    ++$work['unexpected_total'];
                    if (count($work['unexpected'])<self::MAX_UNEXPECTED) $work['unexpected'][$rel]=$isLink?'symlink':($isDir?'directory':'file');
                    else $work['inventory_complete']=false;
                }
                if ($isDir&&($rel==='wp-admin'||$rel==='wp-includes'||strpos($rel,'wp-admin/')===0||strpos($rel,'wp-includes/')===0)) {
                    if (count($work['queue'])<self::MAX_DIRS) $work['queue'][]=$rel;
                    else { ++$work['inventory_unverified'];$work['inventory_complete']=false; }
                } elseif ($isLink&&(isset($work['expected_dirs'][$rel]))) { ++$work['inventory_unverified'];$work['inventory_complete']=false; }
                $iterator->next();
            }
            // The slice can end on exactly the directory limit. If another
            // entry exists, record truncation before advancing the directory.
            if ($iterator->valid()&&$work['dir_offset']>=self::MAX_DIR_ENTRIES) {
                $work['inventory_complete']=false;
                ++$work['inventory_unverified'];
            }
            if (!$iterator->valid()||$work['dir_offset']>=self::MAX_DIR_ENTRIES) { ++$work['dir_index'];$work['dir_offset']=0; }
            unset($iterator);
        }
        if ($work['dir_index']>=count($work['queue'])) $work['phase']='complete';
        return $work;
    }
    public static function report(array $work): array
    {
        return array('scan_id'=>$work['scan_id'],'version'=>$work['version'],'locale'=>$work['locale'],'started_at'=>$work['started_at'],'completed_at'=>gmdate('Y-m-d H:i:s'),
            'expected_count'=>count($work['expected']),'excluded'=>$work['excluded'],'counts'=>$work['counts'],'results'=>$work['results'],'world_writable'=>$work['world_writable'],'bytes'=>$work['bytes'],
            'unexpected'=>$work['unexpected'],'unexpected_total'=>$work['unexpected_total'],'inventory_count'=>$work['inventory_count'],'inventory_unverified'=>$work['inventory_unverified'],'inventory_complete'=>$work['inventory_complete']&&$work['phase']==='complete');
    }
    public static function complete(array $report): bool
    {
        return !empty($report['inventory_complete'])&&isset($report['expected_count'],$report['counts'])&&is_array($report['counts'])
            &&array_sum($report['counts'])===$report['expected_count']&&($report['counts']['unverified']??1)===0;
    }
    public static function finding(array $report): Finding
    {
        $c=$report['counts'];$done=array_sum($c);
        $e=array('expected_files'=>$report['expected_count'],'verified_files'=>$done,'matched'=>$c['matching'],'mismatched'=>$c['modified'],'missing_files'=>$c['missing'],'unverified'=>$c['unverified'],'unexpected_files'=>$report['unexpected_total'],'excluded_files'=>$report['excluded'],'world_writable_paths'=>count($report['world_writable']),'inventory_entries'=>$report['inventory_count'],'inventory_unverified'=>$report['inventory_unverified'],'inventory_complete'=>$report['inventory_complete'],'scanned_bytes'=>$report['bytes']);
        $warning=$c['modified']>0||$c['missing']>0||$e['world_writable_paths']>0;
        $complete=self::complete($report);
        return new Finding('core.audit_integrity',$warning?'warning':($complete?'information':'not_verified'),$warning?'core_audit_integrity_attention':($complete?'core_audit_integrity_complete':'core_audit_integrity_partial'),'wordpress_checksums','site','limited',$e);
    }
}
