<?php
namespace UIBMS\WPInternals\Admin;

if (!defined('ABSPATH')) exit;

/** Overview reads retained, permission-filtered evidence only. No diagnostic
 * execution, host sampling, external requests, or new storage. */
final class Overview
{
    private static function t(string $s): string {return __($s,'wp-internals');}
    private static function e($v): void {echo esc_html((string)$v);}
    private static function number($v): ?float
    {return (is_int($v)||is_float($v))&&is_finite((float)$v)&&$v>=0?(float)$v:null;}
    private static function format(?float $v,int $places=0): string
    {return $v===null?self::t('Not measured'):number_format_i18n($v,$places);}
    private static function bytes(?float $v): string
    {
        if($v===null)return self::t('Not measured');
        $units=array('B','KiB','MiB','GiB','TiB','PiB');$i=0;
        while($v>=1024&&$i<count($units)-1){$v/=1024;++$i;}
        return self::format($v,$i?1:0).' '.$units[$i];
    }
    private static function evidence(array $latest,string $id): array
    {
        $r=$latest[$id]??null;
        if(!is_array($r)||empty($r['measured_at'])||($r['status']??'')==='restricted')return array();
        $e=json_decode($r['evidence']??'',true);
        return is_array($e)?$e:array();
    }
    private static function value(array $e,string $key): ?float
    {return self::number($e[$key]??null);}
    private static function stamp(array $records): string
    {
        $last='';
        foreach($records as $r)if(is_string($r['measured_at']??null)&&$r['measured_at']>$last)$last=$r['measured_at'];
        return $last!==''?self::t('Latest group record:').' '.$last.' UTC':self::t('No recorded observations');
    }
    private static function meta(string $text): void
    { ?><p class="wpi-overview-note"><?php self::e($text); ?></p><?php }
    private static function fact(string $label,string $value,string $note=''): void
    { ?><div><dt><?php self::e(self::t($label)); ?></dt><dd><?php self::e($value); ?></dd><?php if($note!==''): ?><small><?php self::e($note); ?></small><?php endif; ?></div><?php }
    private static function bar(string $label,?float $value,?float $total,string $tone='neutral',?string $display=null): void
    {
        $pct=$value!==null&&$total!==null&&$total>0?min(100,max(0,100*$value/$total)):null;
        ?><div class="wpi-overview-bar" data-tone="<?php self::e($tone); ?>"><div class="wpi-overview-bar-label"><span><?php self::e(self::t($label)); ?></span><strong><?php self::e($display??self::format($value)); ?></strong></div><div class="wpi-overview-track" aria-hidden="true"><?php if($pct!==null): ?><i style="inline-size:<?php self::e(number_format($pct,3,'.','')); ?>%"></i><?php endif; ?></div></div><?php
    }
    /** Information is distinct from healthy; unavailable is never counted as a pass. */
    public static function counts(array $records): array
    {
        $counts=array('healthy'=>0,'information'=>0,'attention'=>0,'critical'=>0,'unavailable'=>0);
        foreach($records as $r){
            if(empty($r['measured_at']))continue;
            $s=$r['status']??'';
            $key=in_array($s,array('healthy','information','critical'),true)?$s:(in_array($s,array('optimization','warning'),true)?'attention':'unavailable');
            ++$counts[$key];
        }
        return $counts;
    }
    private static function donut(array $records): void
    {
        $c=self::counts($records);$n=array_sum($c);
        $labels=array('healthy'=>'Healthy','information'=>'Information','attention'=>'Needs review','critical'=>'Critical','unavailable'=>'Not verified / restricted');
        ?><div class="wpi-overview-donut">
            <svg viewBox="0 0 120 120" class="wpi-overview-ring" aria-hidden="true" focusable="false">
                <circle class="wpi-overview-ring-track" cx="60" cy="60" r="44" />
                <?php $offset=0;foreach($c as $key=>$v): if(!$v||!$n)continue; $length=100*$v/$n; ?>
                    <circle class="wpi-overview-ring-segment" data-tone="<?php self::e($key); ?>" cx="60" cy="60" r="44" pathLength="100" stroke-dasharray="<?php self::e(number_format($length,5,'.','').' '.number_format(100-$length,5,'.','')); ?>" stroke-dashoffset="<?php self::e(number_format(-$offset,5,'.','')); ?>" transform="rotate(-90 60 60)" />
                <?php $offset+=$length;endforeach; ?>
                <text x="60" y="58" text-anchor="middle" class="wpi-overview-ring-number"><?php self::e($n?:'—'); ?></text><text x="60" y="74" text-anchor="middle" class="wpi-overview-ring-caption"><?php self::e(self::t('Recorded')); ?></text>
            </svg>
            <dl class="wpi-overview-legend"><?php foreach($labels as $key=>$label): ?><div data-tone="<?php self::e($key); ?>"><dt><i aria-hidden="true"></i><?php self::e(self::t($label)); ?></dt><dd><?php self::e($n?$c[$key]:'—'); ?></dd></div><?php endforeach; ?></dl>
        </div><?php
        if(!$n)self::meta(self::t('Run checks in this section to collect evidence.'));
    }
    /** Exactly the existing fixed-size report read, not the native runtime collector. */
    public static function phpReport(): array
    {
        if(!current_user_can('manage_options')||!current_user_can('view_site_health_checks'))return array('state'=>'unsupported');
        require_once dirname(__DIR__).'/Monitoring/PhpStats.php';
        try{return \UIBMS\WPInternals\Monitoring\PhpStats::report();}
        catch(\Throwable $e){return array('state'=>'unavailable');}
    }
    /** Weighted observed request averages in the existing five-minute slots.
     * Empty slots are null, never fabricated zero. */
    public static function series(array $report): array
    {
        $now=$report['now']??0;
        $first=is_int($now)&&$now>0?intdiv($now,300)-11:0;
        $slots=array_fill(0,12,null);$n=0;$duration=0.0;$memory=0.0;
        if($first>0&&is_array($report['recent']??null)&&count($report['recent'])<=84){
            foreach($report['recent'] as $r){
                $b=$r['bucket']??null;$count=$r['n']??null;
                $d=self::number($r['duration']['sum']??null);$m=self::number($r['memory']['sum']??null);
                if(!is_int($b)||$b<$first||$b>$first+11||!is_int($count)||$count<1||$count>100000||$d===null||$m===null)continue;
                $i=$b-$first;$s=$slots[$i]??array('n'=>0,'duration'=>0.0);
                $slots[$i]=array('n'=>$s['n']+$count,'duration'=>$s['duration']+$d);
                $n+=$count;$duration+=$d;$memory+=$m;
            }
        }
        foreach($slots as &$s)if($s!==null)$s=$s['duration']/$s['n']/1000;
        unset($s);
        return array('first'=>$first,'points'=>$slots,'count'=>$n,'duration'=>$n?$duration/$n/1000:null,'memory'=>$n?$memory/$n:null);
    }
    private static function trend(array $s): void
    {
        $v=array_values(array_filter($s['points'],static function($x){return $x!==null;}));
        if(!$v)return;
        $max=max(1,max($v));
        ?><svg class="wpi-overview-trend" viewBox="0 0 300 64" aria-hidden="true" focusable="false">
            <path d="M3 59H297" class="wpi-overview-axis"/>
            <?php foreach($s['points'] as $i=>$value):if($value===null)continue;$h=52*$value/$max;$x=4+$i*24.5; ?>
                <?php if($h>0): ?><rect x="<?php self::e($x); ?>" y="<?php self::e(number_format(59-$h,3,'.','')); ?>" width="18" height="<?php self::e(number_format($h,3,'.','')); ?>" /><?php else: ?><circle cx="<?php self::e($x+9); ?>" cy="59" r="2" /><?php endif; ?>
            <?php endforeach; ?>
        </svg><div class="wpi-overview-trend-times"><span><?php self::e(gmdate('H:i',$s['first']*300)); ?></span><span><?php self::e(gmdate('H:i',($s['first']+11)*300).' UTC'); ?></span></div>
        <span class="wpi-overview-sr"><?php foreach($s['points'] as $i=>$value){self::e(gmdate('H:i',($s['first']+$i)*300).' UTC: '.($value===null?self::t('Not measured'):self::format($value,1).' ms').'; ');} ?></span><?php
    }
    /** Reuse the same retained-identity and freshness contract as advisory view. */
    private static function advisories(array $latest): ?array
    {
        if(!isset($latest['components.plugins'],$latest['components.themes']))return null;
        require_once dirname(__DIR__).'/Diagnostics/ComponentAdvisory.php';
        try {
            if(!\UIBMS\WPInternals\Diagnostics\ComponentAdvisory::allowed())return null;
            $items=\UIBMS\WPInternals\Diagnostics\ComponentAdvisory::candidates();
            if(!$items)return null;
            $reports=\UIBMS\WPInternals\Diagnostics\ComponentAdvisory::read();
            $now=time();$checked=0;$matches=0;$last=0;
            foreach($items as $item){
                $r=$reports['latest'][\UIBMS\WPInternals\Diagnostics\ComponentAdvisory::key($item['row'])]??null;
                if($item['slug']!==null&&$r&&$r['state']==='recorded'&&$now-$r['at']<=\UIBMS\WPInternals\Diagnostics\ComponentAdvisory::MAX_AGE&&$r['source_at']>0&&$now-$r['source_at']<=\UIBMS\WPInternals\Diagnostics\CoreIntelligence::FRESH_SECONDS){
                    ++$checked;if($r['total'])++$matches;$last=max($last,$r['at']);
                }
            }
            return array('checked'=>$checked,'total'=>count($items),'matches'=>$matches,'at'=>$last);
        }catch(\Throwable $e){return null;}
    }
    private static function cardStart(string $id,string $label,callable $icon,callable $link,string $attributes=''): void
    {
        // Attributes are fixed by the renderer, never derived from a request.
        ?><a class="panel wpi-overview-card" data-overview-card="<?php self::e($id); ?>" href="<?php echo $link($id); ?>"<?php echo $attributes; ?> aria-labelledby="wpi-overview-title-<?php self::e($id); ?>"><header><span class="wpi-module-icon"><?php $icon($id); ?></span><h3 id="wpi-overview-title-<?php self::e($id); ?>"><?php self::e(self::t($label)); ?></h3><?php $icon('arrow'); ?></header><?php
    }
    public static function render(array $latest,array $groups,string $last,array $php,callable $icon,callable $link): void
    {
        $hostAllowed=current_user_can('manage_options')&&current_user_can('view_site_health_checks')&&(!is_multisite()||(function_exists('is_super_admin')&&is_super_admin()));
        $core=array_values(array_filter($groups['core'],static function($r){return strpos($r['check_id'],'core.audit_')===0;}));
        $legacy=!$core&&$groups['core'];if($legacy)$core=$groups['core'];
        ?>
        <section class="wpi-overview-grid" aria-label="<?php self::e(self::t('Website metrics')); ?>">
        <?php self::cardStart('core','WordPress',$icon,$link);self::donut($core);
        $updates=self::evidence($latest,'core.audit_version');
        ?><dl class="wpi-overview-facts"><?php self::fact('Reported core updates',($updates['fresh_version_response']??false)===true?self::format(self::value($updates,'available_core_updates')):self::t('Not verified')); ?></dl>
        <?php self::meta(($legacy?self::t('Legacy checks · '):'').self::stamp($core)); ?></a>
        <?php self::cardStart('components','Plugins & Themes',$icon,$link);
        $p=self::evidence($latest,'components.plugins');$t=self::evidence($latest,'components.themes');$u=self::evidence($latest,'components.updates');
        $pt=self::value($p,'observed_components');$active=self::value($p,'active_components');$network=self::value($p,'network_active_components');
        if($active!==null&&$network!==null)$active+=$network;
        elseif(($p['multisite_scope']??false)===true)$active=null;
        self::bar('Active plugins',$active,$pt,'information');
        self::bar('Inactive plugins',self::value($p,'inactive_components'),$pt,'neutral');
        self::bar('Reported updates',self::value($u,'updates_reported'),self::value($u,'observed_components'),'attention');
        ?><dl class="wpi-overview-facts"><?php self::fact('Observed themes',self::format(self::value($t,'observed_components')));
        $advisories=self::advisories($latest);
        self::fact('Components with matching advisories',$advisories&&$advisories['checked']?self::format((float)$advisories['matches']):self::t('Not verified'),$advisories?sprintf(self::t('%1$d of %2$d retained identities verified by current recorded source results'),$advisories['checked'],$advisories['total']):self::t('No current recorded advisory coverage'));
        ?></dl><?php
        self::meta(self::t('Recorded inventories and cached update results; coverage may be partial.'));
        self::meta(self::stamp($groups['components'])); ?></a>
        <?php self::cardStart('database','Database',$icon,$link);
        $tables=self::evidence($latest,'database.tables');$options=self::evidence($latest,'database.options');
        ?><div class="wpi-overview-primary"><span><?php self::e(self::t('Estimated observed core-table size')); ?></span><strong><?php self::e(self::bytes(self::value($tables,'estimated_data_index_bytes'))); ?></strong></div><?php
        $expected=self::value($tables,'expected_tables');$sized=self::value($tables,'tables_with_size');
        self::bar('Core tables with reported size',$sized,$expected,'information',$sized!==null&&$expected!==null?self::format($sized).' / '.self::format($expected):self::t('Not measured'));
        ?><dl class="wpi-overview-facts"><?php self::fact('Sampled autoload payload',self::bytes(self::value($options,'autoload_bytes')));self::fact('Sampled option rows',self::format(self::value($options,'sampled_rows'))); ?></dl>
        <?php self::meta(self::t('Core-table data + indexes only; not total database size or hosting quota.'));self::meta(self::stamp($groups['database'])); ?></a>
        <?php self::cardStart('runtime','PHP',$icon,$link,$hostAllowed?' data-overview-native="1" data-overview-unavailable="'.esc_html(self::t('Not available')).'" data-overview-cache-scope="'.esc_html(self::t('Shared cache instance')).'"':'');
        $s=self::series($php);
        ?><div class="wpi-overview-primary"><span><?php self::e(self::t('Average observed request execution')); ?></span><strong><?php self::e($s['duration']===null?self::t('Not measured'):self::format($s['duration'],1).' ms'); ?></strong></div>
        <?php self::trend($s); ?>
        <dl class="wpi-overview-facts"><?php self::fact('Average observed request memory',self::bytes($s['memory']));
        $limit=self::evidence($latest,'runtime.memory')['php_memory_bytes']??null;
        self::fact('Recorded PHP memory limit',$limit===-1?self::t('Unlimited'):self::bytes(self::number($limit)));
        ?><div><dt><?php self::e(self::t('OPcache hit ratio')); ?></dt><dd data-overview-opcache><?php self::e(self::t('Not measured')); ?></dd><small data-overview-opcache-scope><?php self::e(self::t('Shared cache · requires an observed PHP snapshot')); ?></small></div></dl>
        <?php self::meta($s['count']?sprintf(self::t('%d observed requests · last 60 minutes · gaps are unmeasured'),$s['count']):self::t(($php['state']??'')==='disabled'?'Passive collection disabled; no recent recorded samples.':'No recent recorded request samples.')); ?></a>
        <?php self::cardStart('infrastructure','Infrastructure',$icon,$link,$hostAllowed?' data-overview-native="1"':'');
        foreach(array('cpu'=>'CPU','memory'=>'Memory','swap'=>'Swap','filesystem-capacity'=>'Filesystem capacity') as $key=>$label): ?>
            <div class="wpi-overview-bar" data-overview-resource="<?php self::e($key); ?>"><div class="wpi-overview-bar-label"><span><?php self::e(self::t($label)); ?></span><strong data-overview-value><?php self::e($hostAllowed?self::t('Not measured'):self::t('Restricted')); ?></strong></div><div class="wpi-overview-track" aria-hidden="true"><i style="inline-size:0%"></i></div><small data-overview-scope></small></div>
        <?php endforeach;self::meta(self::t('Last observation in this admin session only. Open Infrastructure to measure; no sampling starts here.'));self::meta(self::t('Host / container / filesystem scope, not a hosting-account quota.')); ?></a>
        <?php self::cardStart('health','Site Health',$icon,$link);self::donut($groups['health']);self::meta(self::t('Selected native tests only; not a complete site assessment.'));self::meta(self::stamp($groups['health'])); ?></a>
        </section>
        <section class="panel wpi-overview-versions" aria-label="<?php self::e(self::t('Reported software versions')); ?>"><dl><?php self::fact('WordPress',get_bloginfo('version'));self::fact('PHP',PHP_VERSION);self::fact('Latest finding',$last); ?></dl><a href="<?php echo $link('site_info'); ?>"><?php self::e(self::t('Site information')); ?> <?php $icon('arrow'); ?></a></section>
        <?php
    }
}
