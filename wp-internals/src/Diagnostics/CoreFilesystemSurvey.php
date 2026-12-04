<?php
namespace UIBMS\WPInternals\Diagnostics;

if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/CoreIntegrityScan.php';

/** Explicit, local, resumable core filesystem survey; no execution or repair. */
final class CoreFilesystemSurvey
{
    const FORMAT=1;
    const MAX_ENTRIES=8000;
    const MAX_DIRS=2000;
    const MAX_DIR_ENTRIES=4000;
    const MAX_SNAPSHOT_BYTES=1200000;
    const MAX_HASH_BYTES=268435456;
    const MAX_LARGE_FILE=67108864;
    const CHUNK_BYTES=4194304;
    const MAX_DETAILS=1000;
    const ROOT_FILES=array('index.php','license.txt','readme.html','xmlrpc.php','wp-activate.php','wp-blog-header.php','wp-comments-post.php','wp-config-sample.php','wp-cron.php','wp-links-opml.php','wp-load.php','wp-login.php','wp-mail.php','wp-settings.php','wp-signup.php','wp-trackback.php');
    const CORE_DIRS=array('wp-admin','wp-includes');
    const FLAG_READABLE=1;
    const FLAG_WRITABLE=2;
    const FLAG_OWNER_DIFF=4;
    const FLAG_GROUP_DIFF=8;
    const FLAG_OWNER_UNKNOWN=16;
    const FLAG_HASH_UNKNOWN=32;

    private static function root(): ?string
    {
        $path=realpath(ABSPATH);
        return is_string($path)&&is_dir($path)?rtrim($path,DIRECTORY_SEPARATOR):null;
    }
    private static function stat(string $path): ?array
    {
        clearstatcache(true,$path);$s=@lstat($path);return is_array($s)?$s:null;
    }
    private static function same(array $a,?array $b): bool
    {
        if($b===null)return false;
        foreach(array('dev','ino','mode','size','mtime','ctime','uid','gid') as $k)if($a[$k]!==$b[$k])return false;
        return true;
    }
    private static function token(array $s): string
    {
        return hash('sha256',implode(':',array($s['dev'],$s['ino'],$s['mode'],$s['mtime'],$s['ctime'])));
    }
    private static function identity(array $s): string
    {
        return hash('sha256',$s['dev'].':'.$s['ino']);
    }
    private static function corePath(string $relative): bool
    {
        return in_array($relative,self::CORE_DIRS,true)||strpos($relative,'wp-admin/')===0||strpos($relative,'wp-includes/')===0;
    }
    private static function inScope(string $relative): bool
    {
        return $relative==='.'||CoreIntegrityScan::safePath($relative)&&(self::corePath($relative)||strpos($relative,'/')===false&&in_array($relative,self::ROOT_FILES,true));
    }
    /** Check every ancestor without following descendant symlinks. Final entry
     * is inspected with lstat; PHP does not offer a portable atomic openat walk. */
    private static function location(string $root,string $relative): ?string
    {
        if(!self::inScope($relative))return null;
        if($relative==='.')return $root;
        $parts=explode('/',$relative);$path=$root;$last=count($parts)-1;
        foreach($parts as $i=>$part){
            $path.=DIRECTORY_SEPARATOR.$part;
            if($i===$last)break;
            $s=self::stat($path);
            if($s===null||($s['mode']&0170000)!==0040000||realpath($path)!==$path)return null;
        }
        return $path;
    }
    private static function kind(array $s): string
    {
        switch($s['mode']&0170000){case 0100000:return 'file';case 0040000:return 'directory';case 0120000:return 'symlink';default:return 'special';}
    }
    public static function start(string $id,?string $version,?string $locale): array
    {
        $root=self::root();$st=$root===null?null:self::stat($root);
        return array('format'=>self::FORMAT,'scan_id'=>$id,'version'=>$version,'locale'=>$locale,'started_at'=>gmdate('Y-m-d H:i:s'),
            'root_identity'=>$st===null?null:self::identity($st),'queue'=>array('.'),'dir_index'=>0,'pending'=>null,'offset'=>0,'dir_token'=>null,
            'large'=>null,'records'=>array(),'record_bytes'=>0,'visited'=>0,'bytes'=>0,'excluded'=>0,'unverified'=>0,'inventory_complete'=>true,'reason'=>null,'phase'=>'survey');
    }
    private static function incomplete(array &$w,string $reason): void
    {
        $w['inventory_complete']=false;if($w['reason']===null)$w['reason']=$reason;
    }
    private static function put(array &$w,string $path,array $row): bool
    {
        if(isset($w['records'][$path])){self::incomplete($w,'directory_changed');++$w['unverified'];return true;}
        $size=strlen((string)json_encode(array($path=>$row),JSON_UNESCAPED_SLASHES))+2;
        if(count($w['records'])>=self::MAX_ENTRIES||$w['record_bytes']+$size>self::MAX_SNAPSHOT_BYTES){
            self::incomplete($w,'snapshot_limit');$w['phase']='complete';return false;
        }
        $w['records'][$path]=$row;$w['record_bytes']+=$size;return true;
    }
    /** SHA-256 comparison fingerprint, not a malware signature or official hash.
     * Read at most remaining+1; require same file identity, size and metadata. */
    private static function digest(string $root,string $relative,string $path,array $before,int $remaining): array
    {
        if($before['size']<0||$before['size']>CoreIntegrityScan::MAX_FILE_BYTES)return array(null,0);
        if($before['size']>$remaining)return array('defer',0);
        if(realpath($path)!==$path||!is_readable($path)||self::location($root,$relative)!==$path||!self::same($before,self::stat($path)))return array(null,0);
        $h=@fopen($path,'rb');if(!$h)return array(null,0);
        try{
            $opened=fstat($h);
            if(!is_array($opened)||!self::same($before,$opened)||($opened['mode']&0170000)!==0100000)return array(null,0);
            $ctx=hash_init('sha256');$bytes=hash_update_stream($ctx,$h,min($remaining,CoreIntegrityScan::MAX_FILE_BYTES)+1);
            $hash=hash_final($ctx);$after=fstat($h);$named=self::stat($path);
            if(!is_int($bytes)||$bytes!==$before['size']||!is_array($after)||!self::same($before,$after)||!self::same($before,$named)||self::location($root,$relative)!==$path||realpath($path)!==$path)return array(null,max(0,(int)$bytes));
            return array($hash,$bytes);
        }finally{fclose($h);}
    }
    /** Larger files use a domain-separated SHA-256 fingerprint of fixed-size
     * chunk hashes, not the ordinary SHA-256 of the entire file. Persist only
     * the bounded cursor, metadata token and chunk hashes. Never serialize a
     * PHP hash context or hold a file handle across requests. */
    private static function largeDigest(array &$w,string $root,string $relative,string $path,array $before,int &$sliceBytes): ?string
    {
        $size=$before['size'];$token=hash('sha256',implode(':',array($before['dev'],$before['ino'],$before['mode'],$size,$before['mtime'],$before['ctime'],$before['uid'],$before['gid'])));
        $pending=$w['large']??null;
        if($pending!==null&&($pending['path']!==$relative||$pending['token']!==$token||$pending['size']!==$size)){$w['large']=null;return null;}
        if($size>self::MAX_LARGE_FILE||$size<1||$size-($pending['offset']??0)>self::MAX_HASH_BYTES-$w['bytes']){$w['large']=null;return null;}
        if($pending===null)$pending=array('path'=>$relative,'size'=>$size,'token'=>$token,'offset'=>0,'hashes'=>array());
        $length=min(self::CHUNK_BYTES,$size-$pending['offset']);
        if($length<1){$w['large']=null;return null;}
        if($length>CoreIntegrityScan::MAX_SLICE_BYTES-$sliceBytes){$w['large']=$pending;return 'defer';}
        if(realpath($path)!==$path||!is_readable($path)||self::location($root,$relative)!==$path||!self::same($before,self::stat($path))){$w['large']=null;return null;}
        $h=@fopen($path,'rb');if(!$h){$w['large']=null;return null;}
        try{
            $opened=fstat($h);
            if(!is_array($opened)||!self::same($before,$opened)||($opened['mode']&0170000)!==0100000||fseek($h,$pending['offset'],SEEK_SET)!==0){$w['large']=null;return null;}
            $ctx=hash_init('sha256');$bytes=hash_update_stream($ctx,$h,$length);$hash=hash_final($ctx);
            $w['bytes']+=max(0,(int)$bytes);$sliceBytes+=max(0,(int)$bytes);
            $after=fstat($h);
            if($bytes!==$length||!is_array($after)||!self::same($before,$after)||!self::same($before,self::stat($path))||self::location($root,$relative)!==$path||realpath($path)!==$path){$w['large']=null;return null;}
            $pending['offset']+=$bytes;$pending['hashes'][]=$hash;
            if($pending['offset']<$size){$w['large']=$pending;return 'defer';}
            $w['large']=null;
            return 'seg1:'.hash('sha256','WPDI02:SEG1:'.$size.':'.implode('',$pending['hashes']));
        }finally{fclose($h);}
    }
    /** Observe a single safe relative entry. No owner/group IDs or absolute paths retained. */
    private static function observe(array &$w,string $root,array $rootStat,string $relative,int &$sliceBytes): string
    {
        $path=self::location($root,$relative);$s=$path===null?null:self::stat($path);
        if($s===null){$w['large']=null;++$w['unverified'];self::incomplete($w,'entry_unavailable');return self::put($w,$relative,array('unknown',null,0,null))?'done':'stop';}
        $kind=self::kind($s);$mode=$s['mode']&07777;$flags=0;$hash=null;
        if($kind!=='symlink'&&$kind!=='special'){
            if(is_readable($path))$flags|=self::FLAG_READABLE;
            if(is_writable($path))$flags|=self::FLAG_WRITABLE;
            if(!isset($s['uid'],$rootStat['uid'],$s['gid'],$rootStat['gid']))$flags|=self::FLAG_OWNER_UNKNOWN;
            else{
                if($s['uid']!==$rootStat['uid'])$flags|=self::FLAG_OWNER_DIFF;
                if($s['gid']!==$rootStat['gid'])$flags|=self::FLAG_GROUP_DIFF;
            }
        }
        if($kind==='file'){
            if($s['size']>CoreIntegrityScan::MAX_FILE_BYTES||($w['large']??null)!==null){
                $hash=self::largeDigest($w,$root,$relative,$path,$s,$sliceBytes);
                if($hash==='defer')return 'defer';
                if($hash===null)$flags|=self::FLAG_HASH_UNKNOWN;
            }else{
                $totalRemaining=self::MAX_HASH_BYTES-$w['bytes'];
                if($s['size']>$totalRemaining||$totalRemaining<=0){$flags|=self::FLAG_HASH_UNKNOWN;}
                else{
                    list($hash,$bytes)=self::digest($root,$relative,$path,$s,min(CoreIntegrityScan::MAX_SLICE_BYTES-$sliceBytes,$totalRemaining));
                    if($hash==='defer')return 'defer';
                    $w['bytes']+=$bytes;$sliceBytes+=$bytes;
                    if($hash===null)$flags|=self::FLAG_HASH_UNKNOWN;
                }
            }
        }elseif($kind==='symlink'||$kind==='special'){
            $w['large']=null;self::incomplete($w,'unfollowed_entry');++$w['unverified'];
        }
        if(!self::same($s,self::stat($path))||self::location($root,$relative)!==$path){
            ++$w['unverified'];self::incomplete($w,'entry_changed');
            return self::put($w,$relative,array('unknown',null,0,null))?'done':'stop';
        }
        if(!self::put($w,$relative,array($kind,$mode,$flags,$hash)))return 'stop';
        if($kind==='directory'&&$relative!=='.'&&self::corePath($relative)){
            if(count($w['queue'])>=self::MAX_DIRS)self::incomplete($w,'directory_limit');
            else $w['queue'][]=$relative;
        }
        return 'done';
    }
    public static function slice(array $w): array
    {
        if(($w['phase']??null)!=='survey')return $w;
        $root=self::root();$rs=$root===null?null:self::stat($root);
        if($rs===null||self::identity($rs)!==$w['root_identity']){
            self::incomplete($w,'root_changed');$w['phase']='complete';return $w;
        }
        $start=hrtime(true);$sliceBytes=0;$processed=0;
        if(!isset($w['records']['.']))self::observe($w,$root,$rs,'.',$sliceBytes);
        while($w['dir_index']<count($w['queue'])&&$processed<CoreIntegrityScan::MAX_SLICE_FILES&&$sliceBytes<CoreIntegrityScan::MAX_SLICE_BYTES&&(hrtime(true)-$start)/1000000<CoreIntegrityScan::MAX_SLICE_MS){
            if($w['visited']>=self::MAX_ENTRIES){self::incomplete($w,'entry_limit');$w['phase']='complete';break;}
            $dir=$w['queue'][$w['dir_index']];$path=self::location($root,$dir);$st=$path===null?null:self::stat($path);
            if($st===null||self::kind($st)!=='directory'||!is_readable($path)||realpath($path)!==$path){
                ++$w['unverified'];self::incomplete($w,'directory_unavailable');$w['pending']=null;++$w['dir_index'];$w['offset']=0;continue;
            }
            if($w['pending']===null){
                if($processed>0&&(hrtime(true)-$start)/1000000>CoreIntegrityScan::MAX_SLICE_MS/2)break;
                $names=array();$seen=0;
                try{
                    $it=new \FilesystemIterator($path,\FilesystemIterator::SKIP_DOTS);
                    foreach($it as $entry){
                        if(++$seen>self::MAX_DIR_ENTRIES||(hrtime(true)-$start)/1000000>=CoreIntegrityScan::MAX_SLICE_MS){self::incomplete($w,'directory_listing_limit');break;}
                        $name=$entry->getFilename();$rel=$dir==='.'?$name:$dir.'/'.$name;
                        if(!self::inScope($rel)){++$w['excluded'];if($dir!=='.'){++$w['unverified'];self::incomplete($w,'unsupported_path');}continue;}
                        $names[]=$name;
                    }
                    unset($it);
                }catch(\Throwable $e){++$w['unverified'];self::incomplete($w,'directory_unavailable');}
                sort($names,SORT_STRING);$w['pending']=$names;$w['offset']=0;$w['dir_token']=self::token($st);
                if(!self::same($st,self::stat($path)))self::incomplete($w,'directory_changed');
            }
            if($w['dir_token']!==self::token($st))self::incomplete($w,'directory_changed');
            while($w['offset']<count($w['pending'])&&$processed<CoreIntegrityScan::MAX_SLICE_FILES&&$sliceBytes<CoreIntegrityScan::MAX_SLICE_BYTES&&(hrtime(true)-$start)/1000000<CoreIntegrityScan::MAX_SLICE_MS){
                if($w['visited']>=self::MAX_ENTRIES){self::incomplete($w,'entry_limit');$w['phase']='complete';break 2;}
                $rel=$dir==='.'?$w['pending'][$w['offset']]:$dir.'/'.$w['pending'][$w['offset']];
                $result=self::observe($w,$root,$rs,$rel,$sliceBytes);
                if($result==='defer')break 2;
                if($result==='stop')break 2;
                ++$w['offset'];++$w['visited'];++$processed;
            }
            $end=self::stat($path);if($end===null||$w['dir_token']!==self::token($end))self::incomplete($w,'directory_changed');
            if($w['offset']>=count($w['pending'])){$w['pending']=null;$w['offset']=0;$w['dir_token']=null;++$w['dir_index'];}
        }
        if($w['dir_index']>=count($w['queue']))$w['phase']='complete';
        // JSON state itself is bounded, including the pending listing and queue.
        if(strlen((string)json_encode($w,JSON_UNESCAPED_SLASHES))>1900000){
            self::incomplete($w,'snapshot_limit');$w['phase']='complete';$w['pending']=null;$w['queue']=array();
        }
        if($w['phase']==='complete'){$w['pending']=null;$w['queue']=array();$w['large']=null;}
        return $w;
    }
    public static function summarize(array $w,?array $baseline): array
    {
        $counts=array('survey_paths'=>0,'survey_files'=>0,'survey_dirs'=>0,'survey_links'=>0,'survey_special'=>0,'survey_unverified'=>(int)$w['unverified'],'world_writable_paths'=>0,'group_writable_paths'=>0,'owner_differences'=>0,'paths_unreadable'=>0,'paths_writable'=>0,'survey_hashed'=>0,'survey_hash_unverified'=>0,'survey_bytes'=>(int)$w['bytes']);
        $issues=array();$issueTotal=0;
        foreach($w['records'] as $path=>$row){
            list($kind,$mode,$flags,$digest)=$row;++$counts['survey_paths'];
            $labels=array('file'=>'survey_files','directory'=>'survey_dirs','symlink'=>'survey_links','special'=>'survey_special');
            if(isset($labels[$kind]))++$counts[$labels[$kind]];
            $reasons=array();
            if($kind==='file'||$kind==='directory'){
                if($mode&0002){++$counts['world_writable_paths'];$reasons[]='world_write';}
                if($mode&0020){++$counts['group_writable_paths'];$reasons[]='group_write';}
                if($flags&self::FLAG_OWNER_DIFF){++$counts['owner_differences'];$reasons[]='owner_difference';}
                if($flags&self::FLAG_GROUP_DIFF)$reasons[]='group_difference';
                if(!($flags&self::FLAG_READABLE)){++$counts['paths_unreadable'];$reasons[]='unreadable';}
                if($flags&self::FLAG_WRITABLE)++$counts['paths_writable'];
                if($flags&self::FLAG_OWNER_UNKNOWN)$reasons[]='owner_unknown';
                if($kind==='file'){if(is_string($digest))++$counts['survey_hashed'];else{++$counts['survey_hash_unverified'];$reasons[]='hash_unverified';}}
            }else $reasons[]=$kind;
            if($reasons){++$issueTotal;$issues[$path]=array($kind,$mode,$reasons);}
        }
        uasort($issues,static function($a,$b){
            $rank=static function($row){$r=$row[2];if(in_array('world_write',$r,true))return 0;if(array_intersect($r,array('unknown','unreadable','hash_unverified','symlink','special')))return 1;return 2;};
            return $rank($a)<=>$rank($b);
        });
        $issues=array_slice($issues,0,self::MAX_DETAILS,true);
        $inventoryComplete=!empty($w['inventory_complete'])&&$w['phase']==='complete';
        $complete=$inventoryComplete&&$counts['survey_unverified']===0&&$counts['survey_hash_unverified']===0&&$counts['paths_unreadable']===0;
        $changes=array();$changeCounts=array('added'=>0,'removed'=>0,'content'=>0,'mode'=>0,'type'=>0,'access'=>0);$changeTotal=0;
        $comparison='no_baseline';
        $compatible=is_string($w['version'])&&is_string($w['locale'])&&is_array($baseline)&&($baseline['format']??null)===self::FORMAT&&($baseline['version']??null)===$w['version']&&($baseline['locale']??null)===$w['locale']&&($baseline['root_identity']??null)===$w['root_identity']&&($baseline['scan_id']??null)!==$w['scan_id']&&!empty($baseline['complete'])&&is_array($baseline['records']??null);
        if($compatible){
            $comparison=$complete?'complete':'partial';
            foreach($w['records'] as $path=>$row){
                $old=$baseline['records'][$path]??null;$types=array();
                if($old===null){if($inventoryComplete)$types[]='added';}
                elseif($row[0]!=='unknown'&&$old[0]!=='unknown'){
                    if($row[0]!==$old[0])$types[]='type';
                    else{
                        if(is_string($row[3])&&is_string($old[3])&&!hash_equals($old[3],$row[3]))$types[]='content';
                        if($row[1]!==null&&$old[1]!==null&&$row[1]!==$old[1])$types[]='mode';
                        if($row[2]!==$old[2]&&($row[2]&31)!==($old[2]&31))$types[]='access';
                    }
                }
                if($types){++$changeTotal;foreach($types as $t)++$changeCounts[$t];if(count($changes)<self::MAX_DETAILS)$changes[$path]=$types;}
            }
            if($inventoryComplete)foreach($baseline['records'] as $path=>$old)if(!isset($w['records'][$path])){++$changeTotal;++$changeCounts['removed'];if(count($changes)<self::MAX_DETAILS)$changes[$path]=array('removed');}
        }elseif($baseline!==null)$comparison='incompatible';
        // First complete snapshot becomes the reference. Never expose digests in UI.
        return array('format'=>self::FORMAT,'scan_id'=>$w['scan_id'],'version'=>$w['version'],'locale'=>$w['locale'],'started_at'=>$w['started_at'],'completed_at'=>gmdate('Y-m-d H:i:s'),
            'complete'=>$complete,'inventory_complete'=>$inventoryComplete,'reason'=>$w['reason'],'excluded'=>$w['excluded'],'counts'=>$counts,'issue_total'=>$issueTotal,'issues'=>$issues,
            'comparison'=>$comparison,'baseline_at'=>$compatible?$baseline['completed_at']:null,'change_counts'=>$changeCounts,'change_total'=>$changeTotal,'changes'=>$changes,
            'details_limited'=>$issueTotal>count($issues)||$changeTotal>count($changes));
    }
    public static function baseline(array $w,array $report): array
    {
        return array('format'=>self::FORMAT,'scan_id'=>$w['scan_id'],'version'=>$w['version'],'locale'=>$w['locale'],'root_identity'=>$w['root_identity'],'completed_at'=>$report['completed_at'],'complete'=>$report['complete'],'records'=>$w['records']);
    }
    public static function finding(array $r): Finding
    {
        $e=$r['counts'];$e['survey_complete']=$r['complete'];
        if(in_array($r['comparison'],array('complete','partial'),true))$e['survey_changes']=$r['change_total'];
        $warning=$e['world_writable_paths']>0||$e['paths_unreadable']>0||($e['survey_changes']??0)>0;
        return new Finding('core.audit_permissions',$warning?'warning':($r['complete']?'information':'not_verified'),$warning?'core_audit_survey_attention':($r['complete']?'core_audit_survey_observed':'core_audit_survey_partial'),'core_filesystem_survey','site','limited',$e);
    }
}
