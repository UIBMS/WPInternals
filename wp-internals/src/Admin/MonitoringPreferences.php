<?php
namespace UIBMS\WPInternals\Admin;
if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/Settings.php';

/** POL-02: one personal, site-scoped preference record, independent profiles.
 * Keep the original Infrastructure option and flat keys readable by older builds.
 * Never save readings, enable Automation or initialize preferences on GET. */
final class MonitoringPreferences
{
    const KEY='wpi_infrastructure_preferences';
    const MAX_HOURS=99;
    const MAX_INTERVAL=359999;

    private static function t(string $s): string {return __($s,'wp-internals');}
    private static function e($s): void {echo esc_html((string)$s);}

    public static function defaults(): array
    {
        return array('live'=>true,'interval'=>30,'missing_open'=>false,
            'php'=>array('live'=>false,'interval'=>30));
    }

    public static function validInterval($n): bool
    { return is_int($n)&&$n>=1&&$n<=self::MAX_INTERVAL; }

    private static function profile($value,array $defaults): array
    {
        if (!is_array($value)) return $defaults;
        foreach ($defaults as $key=>$v) {
            if (is_bool($v)&&is_bool($value[$key]??null)) $defaults[$key]=$value[$key];
            if ($key==='interval'&&self::validInterval($value[$key]??null)) $defaults[$key]=$value[$key];
        }
        return $defaults;
    }

    public static function normalize($saved): array
    {
        $d=self::defaults();
        $php=self::profile(is_array($saved)?($saved['php']??null):null,$d['php']);
        unset($d['php']);
        return self::profile($saved,$d)+array('php'=>$php);
    }

    public static function infrastructure($saved): array
    {
        $d=self::normalize($saved);unset($d['php']);return $d;
    }

    public static function read(): array
    {
        if (!Settings::infrastructureAllowed()||!function_exists('get_user_option'))return self::defaults();
        return self::normalize(get_user_option(self::KEY));
    }

    private static function parseProfile(array $post,string $durationPrefix,string $liveKey): ?array
    {
        $n=array();
        foreach(array('hours'=>self::MAX_HOURS,'minutes'=>59,'seconds'=>59) as $key=>$max) {
            $v=$post[$durationPrefix.$key]??null;
            if(!is_string($v)||!preg_match('/\A[0-9]{1,2}\z/D',$v)||(int)$v>$max)return null;
            $n[$key]=(int)$v;
        }
        $interval=$n['hours']*3600+$n['minutes']*60+$n['seconds'];
        $live=$post[$liveKey]??'0';
        if(!self::validInterval($interval)||!in_array($live,array('0','1'),true))return null;
        return array('live'=>$live==='1','interval'=>$interval);
    }

    public static function parseInfrastructure(array $post): ?array
    {
        $p=self::parseProfile($post,'wpi_duration_','wpi_default_live');
        $display=$post['wpi_missing_open']??null;
        if($p===null||!in_array($display,array('0','1'),true))return null;
        return $p+array('missing_open'=>$display==='1');
    }

    /** Old open settings forms without PHP fields preserve the saved PHP profile.
     * A partial/malformed new profile rejects the entire save. */
    public static function parse(array $post,array $current): ?array
    {
        $infra=self::parseInfrastructure($post);
        if($infra===null)return null;
        $php=self::normalize($current)['php'];
        $hasPhp=false;
        foreach(array('wpi_php_duration_hours','wpi_php_duration_minutes','wpi_php_duration_seconds','wpi_php_default_live') as $key)
            if(array_key_exists($key,$post))$hasPhp=true;
        if($hasPhp){
            $php=self::parseProfile($post,'wpi_php_duration_','wpi_php_default_live');
            if($php===null)return null;
        }
        return $infra+array('php'=>$php);
    }

    public static function durationText(int $seconds): string
    {
        $h=intdiv($seconds,3600);$m=intdiv($seconds%3600,60);$s=$seconds%60;
        $parts=array();
        if ($h) $parts[]=sprintf(self::t('%s h'),$h);
        if ($m) $parts[]=sprintf(self::t('%s min'),$m);
        if ($s||!$parts) $parts[]=sprintf(self::t('%s s'),$s);
        return implode(' ',$parts);
    }

    public static function duration(int $seconds,string $prefix,bool $named=false,string $fieldPrefix='wpi_duration_'): void
    {
        $units=array('hours'=>array(intdiv($seconds,3600),self::MAX_HOURS,'Hours','hr'),
            'minutes'=>array(intdiv($seconds%3600,60),59,'Minutes','min'),
            'seconds'=>array($seconds%60,59,'Seconds','sec'));
        ?><div class="wpi-infra-duration" role="group" aria-label="<?php self::e(self::t('Refresh interval duration')); ?>">
        <?php $first=true;foreach($units as $key=>$unit):if(!$first): ?><span class="wpi-infra-duration-colon" aria-hidden="true">:</span><?php endif;$first=false; ?>
            <label class="wpi-infra-duration-unit"><input id="<?php self::e($prefix.'-'.$key); ?>" type="number" inputmode="numeric" min="0" max="<?php self::e($unit[1]); ?>" step="1" value="<?php self::e(str_pad((string)$unit[0],2,'0',STR_PAD_LEFT)); ?>" aria-label="<?php self::e(self::t($unit[2])); ?>"<?php if($named): ?> name="<?php self::e($fieldPrefix.$key); ?>" required<?php endif; ?>><small><?php self::e(self::t($unit[3])); ?></small></label>
        <?php endforeach; ?></div><?php
    }

}
