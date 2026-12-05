<?php
namespace UIBMS\WPInternals\Diagnostics;
if(!defined('ABSPATH'))exit;

/** Shared metadata primitives. No portable atomic openat walk is available in PHP. */
final class LocalFilesystem
{
    public static function stat(string $path): ?array
    {clearstatcache(true,$path);$s=@lstat($path);return is_array($s)?$s:null;}
    public static function same(array $a,?array $b): bool
    {
        if($b===null)return false;
        foreach(array('dev','ino','mode','size','mtime','ctime','uid','gid') as $k)if($a[$k]!==$b[$k])return false;
        return true;
    }
    public static function relative(string $path): bool
    {
        return strlen($path)<=192&&preg_match('~\A[A-Za-z0-9_][A-Za-z0-9_.-]*(?:/[A-Za-z0-9_][A-Za-z0-9_.-]*)*\z~D',$path)===1;
    }
    public static function root(string $path): ?string
    {
        $path=rtrim(str_replace('\\','/',$path),'/');
        if($path===''||strpos($path,'://')!==false||strpos($path,"\0")!==false)return null;
        clearstatcache(true,$path);$real=realpath($path);
        if(!is_string($real)||str_replace('\\','/',$real)!==$path)return null;
        $s=self::stat($path);
        return $s!==null&&($s['mode']&0170000)===0040000?$path:null;
    }
    /** Check every ancestor without following symlinks. Final entry is lstat-only. */
    public static function location(string $root,string $relative): ?string
    {
        if(!self::relative($relative)||self::root($root)!==$root)return null;
        $parts=explode('/',$relative);$path=$root;$last=count($parts)-1;
        foreach($parts as $i=>$part){
            $path.='/'.$part;
            if($i===$last)break;
            if(self::root($path)!==$path)return null;
        }
        return $path;
    }
    public static function kind(array $s): string
    {switch($s['mode']&0170000){case 0100000:return 'file';case 0040000:return 'directory';case 0120000:return 'symlink';default:return 'special';}}
}
