<?php
namespace UIBMS\WPInternals\Diagnostics;

if (!defined('ABSPATH')) { exit; }

/** Read-only, on-demand context; no spawning, lock mutation or external host discovery. */
final class CoreCronObservation
{
    public static function context(): array
    {
        $disabled=defined('DISABLE_WP_CRON')&&(bool)DISABLE_WP_CRON;
        $alternate=defined('ALTERNATE_WP_CRON')&&(bool)ALTERNATE_WP_CRON;
        $timeout=defined('WP_CRON_LOCK_TIMEOUT')?WP_CRON_LOCK_TIMEOUT:60;
        $timeout=is_int($timeout)&&$timeout>0&&$timeout<=86400?$timeout:null;
        $out=array('scheduler'=>$disabled?'external_required':($alternate?'alternate':'page_triggered'),
            'lock_source'=>'unavailable','lock_state'=>'unavailable','lock_age_seconds'=>null,'lock_timeout_seconds'=>$timeout);
        try {
            // get_transient may delete expired rows; read only the native
            // lock's storage value. Do not retain the raw lock token.
            if(function_exists('wp_using_ext_object_cache')&&wp_using_ext_object_cache()){
                if(!function_exists('wp_cache_get'))return $out;
                $out['lock_source']='object_cache';$value=wp_cache_get('doing_cron','transient',false);
            } else {
                if(!function_exists('get_option'))return $out;
                $out['lock_source']='option';$value=get_option('_transient_doing_cron',false);
            }
            if($value===false||$value===null||$value===''){$out['lock_state']='not_observed';return $out;}
            return array_merge($out,self::lockAge($value,microtime(true),$timeout));
        } catch(\Throwable $e){return $out;}
    }
    public static function lockAge($value,float $now,?int $timeout): array
    {
        $out=array('lock_state'=>'unavailable','lock_age_seconds'=>null);
        if(!is_scalar($value)||is_bool($value)||strlen((string)$value)>40||!is_numeric($value))return $out;
        $stamp=(float)$value;
        if(!is_finite($stamp)||$stamp<=0)return $out;
        if($stamp>$now+5){$out['lock_state']='future_timestamp';return $out;}
        $age=(int)min(315360000,max(0,$now-$stamp));
        $out['lock_age_seconds']=$age;
        $out['lock_state']=$timeout===null?'observed':($age>=$timeout?'possibly_stale':'recent');
        return $out;
    }
    /** Current admin-context schedule definitions; names never retained. */
    public static function schedules(): ?array
    {
        if(!function_exists('wp_get_schedules'))return null;
        try{$s=wp_get_schedules();return is_array($s)&&count($s)<=128?$s:null;}
        catch(\Throwable $e){return null;}
    }
}
