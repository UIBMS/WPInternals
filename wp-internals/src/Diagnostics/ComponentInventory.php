<?php
namespace UIBMS\WPInternals\Diagnostics;
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/LocalFilesystem.php';

use UIBMS\WPInternals\Diagnostics\LocalFilesystem as FS;

/** Native bounded discovery. Never call unbounded get_plugins/wp_get_themes or include component code. */
final class ComponentInventory
{
    const ENTRY_CAP=1024;
    const HEADER_CAP=200;
    const PLUGIN_CAP=100;
    const THEME_CAP=50;
    const MU_CAP=25;
    const DROPINS=array('advanced-cache.php','db.php','db-error.php','install.php','maintenance.php','object-cache.php','php-error.php','fatal-error-handler.php','sunrise.php','blog-deleted.php','blog-inactive.php','blog-suspended.php');
    const FILE_CAP=2000;
    const DIR_CAP=256;
    const DEPTH_CAP=12;
    private $start;
    private $memory;
    private $queries;
    private $entries=0;
    private $headers=0;
    private $complete=true;
    public function __construct()
    {
        global $wpdb;
        $this->start=hrtime(true);$this->memory=memory_get_usage();$this->queries=(int)($wpdb->num_queries??0);
    }
    public function budget(): bool
    {
        global $wpdb;
        return (hrtime(true)-$this->start)/1000000<470&&memory_get_usage()-$this->memory<900000&&
            (int)($wpdb->num_queries??0)-$this->queries<18;
    }
    private function limit(): bool
    {if($this->entries>=self::ENTRY_CAP||!$this->budget()){$this->complete=false;return false;}return true;}
    public function complete(): bool {return $this->complete;}
    public function entries(): int {return $this->entries;}
    public function headers(): int {return $this->headers;}
    public function incomplete(): void {$this->complete=false;}
    public static function version($s): string
    {
        if(!is_string($s)||strlen($s)>64||!preg_match('/\A[0-9]+(?:\.[0-9]+){0,4}(?:[-+._][A-Za-z0-9][A-Za-z0-9.+_-]{0,40})?\z/D',$s))return '';
        return $s;
    }
    public static function stable($s): bool
    {return is_string($s)&&strlen($s)<=40&&preg_match('/\A[0-9]{1,6}(?:\.[0-9]{1,6}){0,3}\z/D',$s)===1;}
    private static function display($s,string $fallback): string
    {
        if(!is_string($s)||strlen($s)>96||!preg_match('/\A[\p{L}\p{N} .,_()+&!:-]{1,96}\z/uD',$s))return substr($fallback,0,96);
        return $s;
    }
    public static function identity(string $kind,string $id): string {return hash('sha256',$kind.':'.$id);}
    public static function roots(string $kind): array
    {
        if($kind==='plugin')$roots=array(WP_PLUGIN_DIR);
        elseif($kind==='mu')$roots=array(WPMU_PLUGIN_DIR);
        elseif($kind==='dropin')$roots=array(WP_CONTENT_DIR);
        elseif($kind==='theme'){
            global $wp_theme_directories;
            $roots=is_array($wp_theme_directories)&&$wp_theme_directories?$wp_theme_directories:array(WP_CONTENT_DIR.'/themes');
        }else return array();
        if(count($roots)>8)return array();
        $out=array();
        foreach($roots as $root){
            if(!is_string($root))return array();
            $real=FS::root($root);
            if($real===null)return array();
            foreach($out as $prior)if($prior===$real||strpos($real,$prior.'/')===0||strpos($prior,$real.'/')===0)return array();
            $out[]=$real;
        }
        return $out;
    }
    private function walk(string $root,string $rel='',bool $headerOnly=false): \Generator
    {
        $path=$rel===''?$root:FS::location($root,$rel);
        if($path===null||FS::root($path)!==$path){$this->complete=false;return;}
        $before=FS::stat($path);
        try{
            $it=new \FilesystemIterator($path,\FilesystemIterator::SKIP_DOTS);
            foreach($it as $entry){
                if(!$this->limit())break;
                ++$this->entries;
                $name=$entry->getFilename();
                if($name===''||$name[0]==='.')continue;
                $child=$rel===''?$name:$rel.'/'.$name;
                if(!FS::relative($child)){$this->complete=false;continue;}
                $loc=FS::location($root,$child);
                $s=$loc===null?null:FS::stat($loc);
                if($s===null){$this->complete=false;continue;}
                if(FS::kind($s)==='symlink'){if(!$headerOnly||substr($child,-4)==='.php')$this->complete=false;continue;}
                yield array($child,FS::kind($s));
            }
        }catch(\Throwable $error){$this->complete=false;}
        if($before===null||!FS::same($before,FS::stat($path))||FS::root($path)!==$path)$this->complete=false;
    }
    private function header(string $root,string $id,string $kind): ?array
    {
        if($this->headers>=self::HEADER_CAP||!$this->budget()){$this->complete=false;return null;}
        $file=$kind==='theme'?$id.'/style.css':$id;
        $path=FS::location($root,$file);$before=$path===null?null:FS::stat($path);
        if($before===null||FS::kind($before)!=='file'||realpath($path)!==$path||!is_readable($path)){
            $this->complete=false;return null;
        }
        ++$this->headers;
        $fields=array('name'=>$kind==='theme'?'Theme Name':'Plugin Name','version'=>'Version','wp_min'=>'Requires at least','php_min'=>'Requires PHP','tested'=>'Tested up to');
        if($kind==='theme')$fields['parent']='Template';
        if($kind==='plugin')$fields['deps']='Requires Plugins';
        // get_file_data reads at most 8 KiB; empty context avoids custom extra-header filters.
        $raw=get_file_data($path,$fields,'');
        if(!FS::same($before,FS::stat($path))||FS::location($root,$file)!==$path||realpath($path)!==$path){$this->complete=false;return null;}
        if(!is_array($raw)||!is_string($raw['name']??null)||trim($raw['name'])==='')return null;
        $row=array('kind'=>$kind,'id'=>$id,'name'=>self::display($raw['name'],$id),'version'=>self::version($raw['version']??''),
            'wp_min'=>self::version($raw['wp_min']??''),'php_min'=>self::version($raw['php_min']??''),'tested'=>self::version($raw['tested']??''),
            'state'=>'unknown','parent'=>'','format'=>'unknown','deps'=>array(),'deps_known'=>true,'issue'=>'none','update'=>'unknown',
            'preference'=>'unknown','new_version'=>'');
        if($kind==='theme'){
            $p=trim((string)($raw['parent']??''));
            if($p!==''&&!FS::relative($p)){$this->complete=false;$row['issue']='unknown_parent';}
            elseif($p!=='')$row['parent']=$p;
            // WordPress block themes use templates/index.html, or legacy block-templates/index.html.
            // These are metadata-only checks, not instantiation of WP_Theme/discovery.
            $row['format']='classic';
            foreach(array('templates/index.html','block-templates/index.html') as $suffix){
                $candidate=$root.'/'.$id.'/'.$suffix;
                if(@lstat($candidate)===false)continue;
                $loc=FS::location($root,$id.'/'.$suffix);$s=$loc===null?null:FS::stat($loc);
                if($s===null||FS::kind($s)!=='file'||realpath($loc)!==$loc){$row['format']='unknown';$this->complete=false;break;}
                $row['format']='block';break;
            }
        }
        if($kind==='plugin'){
            $deps=$raw['deps']??'';
            if(!is_string($deps)||strlen($deps)>1024){$row['deps_known']=false;}
            elseif(trim($deps)!==''){
                foreach(explode(',',$deps) as $slug){
                    $slug=trim($slug);
                    if(count($row['deps'])>=32||!preg_match('/\A[a-z0-9][a-z0-9-]{0,63}\z/D',$slug)){$row['deps_known']=false;break;}
                    $row['deps'][]=$slug;
                }
                $row['deps']=array_values(array_unique($row['deps']));
            }
        }
        return $row;
    }
    private static function validRefs($refs,int $cap): ?array
    {
        if(!is_array($refs)||count($refs)>$cap)return null;
        foreach($refs as $ref)if(!is_string($ref)||!FS::relative($ref)||substr($ref,-4)!=='.php')return null;
        return array_values(array_unique($refs));
    }
    private function add(array &$rows,array $row,int $cap): void
    {
        if(isset($rows[$row['id']])||count($rows)>=$cap){$this->complete=false;return;}
        $rows[$row['id']]=$row;
    }
    public function plugins(): array
    {
        $roots=self::roots('plugin');if(count($roots)!==1){$this->complete=false;return array();}
        $root=$roots[0];$rows=array();
        foreach($this->walk($root) as [$id,$kind]){
            if(!$this->budget()){$this->complete=false;break;}
            if($kind==='file'&&substr($id,-4)==='.php'){
                $r=$this->header($root,$id,'plugin');if($r!==null)$this->add($rows,$r,self::PLUGIN_CAP);
            }elseif($kind==='directory'){
                foreach($this->walk($root,$id) as [$file,$type]){
                    if($type!=='file'||substr($file,-4)!=='.php')continue;
                    $r=$this->header($root,$file,'plugin');if($r!==null)$this->add($rows,$r,self::PLUGIN_CAP);
                    if(!$this->limit())break;
                }
            }
            if(!$this->limit())break;
        }
        $active=self::validRefs(get_option('active_plugins',array()),self::PLUGIN_CAP);
        $network=is_multisite()?get_site_option('active_sitewide_plugins',array()):array();
        $network=is_array($network)&&count($network)<=self::PLUGIN_CAP?self::validRefs(array_keys($network),self::PLUGIN_CAP):null;
        if($active===null||$network===null){$this->complete=false;return array_values($rows);}
        foreach($rows as $id=>&$row)$row['state']=in_array($id,$network,true)?'network':(in_array($id,$active,true)?'active':'inactive');
        unset($row);
        foreach(array_unique(array_merge($active,$network)) as $id){
            if(isset($rows[$id]))continue;
            $this->complete=false;
            $r=$this->blank('plugin',$id,'missing_reference');$this->add($rows,$r,self::PLUGIN_CAP);
        }
        return array_values($rows);
    }
    private function blank(string $kind,string $id,string $state): array
    {
        return array('kind'=>$kind,'id'=>$id,'name'=>substr($id,0,96),'version'=>'','wp_min'=>'','php_min'=>'','tested'=>'','state'=>$state,
            'parent'=>'','format'=>'unknown','deps'=>array(),'deps_known'=>false,'issue'=>'none','update'=>'unknown','preference'=>'unknown','new_version'=>'');
    }
    public function special(): array
    {
        $rows=array();$roots=self::roots('mu');
        // An absent optional MU directory is normal; inaccessible/symlinked roots are not.
        if(!$roots&&(@lstat(WPMU_PLUGIN_DIR)!==false||is_dir(WPMU_PLUGIN_DIR)))$this->complete=false;
        if($roots){
            foreach($this->walk($roots[0]) as [$id,$kind]){
                if($kind!=='file'||substr($id,-4)!=='.php')continue;
                $r=$this->header($roots[0],$id,'mu');
                if($r===null)$r=$this->blank('mu',$id,'mu');
                $r['state']='mu';$this->add($rows,$r,self::MU_CAP);
            }
        }
        $root=self::roots('dropin');if(count($root)!==1){$this->complete=false;return array_values($rows);}
        $out=array_values($rows);
        foreach(self::DROPINS as $id){
            if(!$this->limit())break;++$this->entries;
            $path=FS::location($root[0],$id);$s=$path===null?null:FS::stat($path);
            if($s===null)continue;
            if(FS::kind($s)!=='file'||realpath($path)!==$path){$this->complete=false;continue;}
            $r=$this->blank('dropin',$id,'dropin');
            if($id==='object-cache.php')$r['issue']=function_exists('wp_using_ext_object_cache')&&wp_using_ext_object_cache()?'cache_active':'none';
            $out[]=$r;
        }
        return $out;
    }
    private function themeCandidate(string $root,string $id,array &$rows): bool
    {
        if(@lstat($root.'/'.$id.'/style.css')===false)return false;
        $row=$this->header($root,$id,'theme');
        if($row===null){$this->complete=false;return true;}
        $this->add($rows,$row,self::THEME_CAP);return true;
    }
    public function themes(): array
    {
        $roots=self::roots('theme');if(!$roots){$this->complete=false;return array();}
        $rows=array();
        foreach($roots as $root)foreach($this->walk($root) as [$id,$kind]){
            if($kind!=='directory')continue;
            if(!$this->themeCandidate($root,$id,$rows)){
                foreach($this->walk($root,$id) as [$child,$type])if($type==='directory')$this->themeCandidate($root,$child,$rows);
            }
            if(!$this->limit())break;
        }
        $active=get_option('stylesheet');$parent=get_option('template');
        if(!is_string($active)||!FS::relative($active)||!is_string($parent)||!FS::relative($parent)){$this->complete=false;return array_values($rows);}
        foreach($rows as $id=>&$row){
            $row['state']=$id===$active?'active':($id===$parent?'parent':'inactive');
            if($row['parent']!==''&&(!isset($rows[$row['parent']])||$row['parent']===$id)){$row['issue']='missing_parent';$this->complete=false;}
            if($row['parent']!==''&&isset($rows[$row['parent']])&&$row['format']==='classic'&&$rows[$row['parent']]['format']==='block')$row['format']='block';
            if($id===$active&&$active!==$parent&&$row['parent']!==$parent){$row['issue']='unknown_parent';$this->complete=false;}
        }unset($row);
        foreach(array_unique(array($active,$parent)) as $id)if(!isset($rows[$id])){
            $this->complete=false;$this->add($rows,$this->blank('theme',$id,'missing_reference'),self::THEME_CAP);
        }
        return array_values($rows);
    }
    /** Revalidate one retained metadata identity without traversing its directory.
     * Only the recorded header is read; no vendor code is loaded. */
    public function verifyHeader(array $row): bool
    {
        $kind=$row['kind']??'';$id=$row['id']??'';
        if(!in_array($kind,array('plugin','theme'),true)||!is_string($id)||!FS::relative($id)||!self::stable($row['version']??null)||($row['state']??'')==='missing_reference')return false;
        $matches=0;$file=$kind==='theme'?$id.'/style.css':$id;
        foreach(self::roots($kind) as $root){
            // Missing roots are not matches; a present but unsafe candidate is not verified.
            if(@lstat($root.'/'.$file)===false)continue;
            $fresh=$this->header($root,$id,$kind);
            if($fresh===null||$fresh['name']!==$row['name']||$fresh['version']!==$row['version'])return false;
            ++$matches;
        }
        return $matches===1&&$this->complete();
    }
    /** Match a retained identity to a fresh native header; never use a request path. */
    public function resolve(array $row): ?array
    {
        $kind=$row['kind'];$id=$row['id'];
        if(!FS::relative($id)||$row['state']==='missing_reference')return null;
        $roots=self::roots($kind);$matches=array();
        foreach($roots as $root){
            $path=FS::location($root,$id);$s=$path===null?null:FS::stat($path);
            if($s===null)continue;
            if($kind==='theme'){
                if(FS::kind($s)!=='directory'||FS::root($path)!==$path)continue;
                $fresh=$this->header($root,$id,'theme');
            }elseif($kind==='dropin'){
                if(!in_array($id,self::DROPINS,true)||FS::kind($s)!=='file'||realpath($path)!==$path)continue;
                $fresh=$this->blank($kind,$id,'dropin');
            }else{
                if(substr($id,-4)!=='.php'||FS::kind($s)!=='file'||realpath($path)!==$path)continue;
                $fresh=$this->header($root,$id,$kind);
                if($fresh===null&&$kind==='mu')$fresh=$this->blank($kind,$id,'mu');
            }
            if($fresh===null||$fresh['version']!==$row['version']||$fresh['name']!==$row['name'])continue;
            if($kind==='plugin'&&strpos($id,'/')!==false){
                $dir=dirname($id);
                // Shared plugin directories cannot be assigned to one header.
                $count=0;
                foreach($this->walk($root,$dir,true) as [$file,$type]){
                    if($type==='file'&&substr($file,-4)==='.php'&&$this->header($root,$file,'plugin')!==null)++$count;
                }
                if($count!==1||!$this->complete())return null;
                $path=FS::location($root,$dir);
                if($path===null||FS::root($path)!==$path)return null;
            }
            $matches[]=$path;
        }
        if(count($matches)!==1||!$this->complete())return null;
        $selected=$matches[0];
        if(is_dir($selected))foreach(array('plugin','theme','mu') as $other){
            if($other===$kind)continue;
            foreach(self::roots($other) as $root)if($selected===$root||strpos($selected,$root.'/')===0||strpos($root,$selected.'/')===0)return null;
        }
        return array('path'=>$selected,'directory'=>is_dir($selected));
    }

    /** Metadata-only DFS; no contents, hashes, queue persistence or symlink traversal. */
    public function survey(array $resolved): array
    {
        $m=array('visited_entries'=>0,'regular_files'=>0,'directories'=>0,'symbolic_links'=>0,'special_files'=>0,
            'logical_bytes'=>0,'unreadable_entries'=>0,'changed_entries'=>0,'duplicate_links'=>0,'inventory_complete'=>true);
        $path=$resolved['path'];$before=FS::stat($path);
        if($before===null||realpath($path)!==$path){$m['inventory_complete']=false;return $m;}
        $seen=array();
        $visit=function(string $file,string $root,string $relative,int $depth)use(&$visit,&$m,&$seen): void {
            if(!$this->budget()||$m['visited_entries']>=self::FILE_CAP){$m['inventory_complete']=false;return;}
            ++$m['visited_entries'];if($depth>self::DEPTH_CAP){$m['inventory_complete']=false;return;}$s=FS::stat($file);
            if($s===null){++$m['unreadable_entries'];$m['inventory_complete']=false;return;}
            $type=FS::kind($s);
            if($type==='symlink'){++$m['symbolic_links'];$m['inventory_complete']=false;return;}
            if($relative!==''&&FS::location($root,$relative)!==$file||realpath($file)!==$file){++$m['changed_entries'];$m['inventory_complete']=false;return;}
            if(!is_readable($file)){++$m['unreadable_entries'];$m['inventory_complete']=false;}
            if($type==='file'){
                ++$m['regular_files'];$identity=$s['dev'].':'.$s['ino'];
                if(isset($seen[$identity]))++$m['duplicate_links'];else $seen[$identity]=true;
                if(!is_int($s['size'])||$s['size']<0||$s['size']>PHP_INT_MAX-$m['logical_bytes'])$m['inventory_complete']=false;
                else $m['logical_bytes']+=$s['size'];
            }elseif($type==='directory'){
                if($m['directories']>=self::DIR_CAP){$m['inventory_complete']=false;return;}
                ++$m['directories'];
                try{
                    foreach(new \FilesystemIterator($file,\FilesystemIterator::SKIP_DOTS) as $entry){
                        if(!$this->budget()||$m['visited_entries']>=self::FILE_CAP){$m['inventory_complete']=false;break;}
                        $name=$entry->getFilename();$rel=$relative===''?$name:$relative.'/'.$name;
                        if(!FS::relative($rel)){++$m['visited_entries'];$m['inventory_complete']=false;continue;}
                        $child=FS::location($root,$rel);
                        if($child===null){++$m['visited_entries'];++$m['changed_entries'];$m['inventory_complete']=false;continue;}
                        $visit($child,$root,$rel,$depth+1);
                    }
                }catch(\Throwable $error){++$m['unreadable_entries'];$m['inventory_complete']=false;}
            }else{++$m['special_files'];$m['inventory_complete']=false;}
            if(!FS::same($s,FS::stat($file))){++$m['changed_entries'];$m['inventory_complete']=false;}
        };
        $visit($path,$resolved['directory']?$path:dirname($path),$resolved['directory']?'':basename($path),0);
        if(!FS::same($before,FS::stat($path)))$m['inventory_complete']=false;
        return $m;
    }
}
