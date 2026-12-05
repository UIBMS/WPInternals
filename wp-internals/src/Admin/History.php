<?php
namespace UIBMS\WPInternals\Admin;
if (!defined('ABSPATH')) { exit; }
require_once dirname(__DIR__).'/History/Service.php';
require_once __DIR__.'/CoreText.php';
require_once __DIR__.'/DatabaseText.php';
require_once __DIR__.'/RuntimeText.php';
require_once __DIR__.'/HealthText.php';
require_once __DIR__.'/EvidenceText.php';

use UIBMS\WPInternals\History\Contract;
use UIBMS\WPInternals\History\Store;
use UIBMS\WPInternals\History\Service;

/** A selected recorded-only view. No writer route or frontend/chart runtime. */
final class History
{
    private static function t(string $s): string {return __($s,'wp-internals');}
    private static function e($s): void {echo esc_html((string)$s);}
    private static function esc($s): string {return esc_attr((string)$s);}
    private const AREAS=array('core'=>'WordPress','database'=>'Database','runtime'=>'PHP','components'=>'Themes & Plugins','health'=>'Site Health');
    private const LANES=array('manual_web'=>'Manual web','manual_cli'=>'Manual WP-CLI','scheduled_cron'=>'Scheduled WP-Cron',
        'scheduled_cli'=>'Scheduled WP-CLI','legacy'=>'Legacy / unclassified');
    private const RANGES=array('24h'=>'Last 24 hours','7d'=>'Last 7 days','30d'=>'Last 30 days','retained'=>'All retained observations');
    public static function title(string $id): string
    {
        if(strpos($id,'components.')===0){require_once __DIR__.'/ComponentText.php';return ComponentText::title($id);}
        if(strpos($id,'runtime.')===0)return RuntimeText::title($id);
        if(strpos($id,'database.')===0)return DatabaseText::title($id);
        if(strpos($id,'health.')===0)return HealthText::title($id);
        return CoreText::title($id);
    }
    private static function status(string $s): string
    {return self::t(array('healthy'=>'Healthy','information'=>'Information','optimization'=>'Opportunity','warning'=>'Warning','critical'=>'Critical',
        'restricted'=>'Restricted','not_verified'=>'Not verified')[$s]??'Not verified');}
    private static function state(string $s): string
    {
        return self::t(array('none'=>'No preceding comparable observation','changed'=>'Recorded change','unchanged'=>'No change among compared fields',
            'issue'=>'New observed issue','escalated'=>'Observed escalation','recovery'=>'Observed recovery of the compared condition',
            'chronology'=>'Source order or measurement chronology is incompatible','incompatible'=>'Context, method or provenance is incompatible',
            'coverage'=>'Measurement coverage or reference differs','unverified'=>'Comparable evidence unavailable or incomplete')[$s]??'Not verified');
    }
    private static function date(string $at): string
    {
        $ts=strtotime($at.' UTC');
        if($ts===false)return self::t('Unknown time');
        return wp_date('Y-m-d H:i:s T',$ts).' / '.$at.' UTC';
    }
    public static function url(string $area='core',string $id='',string $lane='legacy'): string
    {
        $args=array('page'=>'wp-internals','wpi_view'=>'findings','wpi_tab'=>'history','wpi_area'=>$area,'wpi_lane'=>$lane);
        if($id!=='')$args['wpi_check']=$id;
        return admin_url('admin.php?'.http_build_query($args,'','&',PHP_QUERY_RFC3986));
    }
    private static function selected($value,array $allowed,string $fallback): string
    {return is_string($value)&&in_array($value,$allowed,true)?$value:$fallback;}
    private static function label(string $key,array $row): string
    {
        if($key==='update_state')return self::t('Cached update observation');
        if($key==='support_state')return self::t('Lifecycle / compatibility observation');
        foreach(EvidenceText::rows($row,true) as $fact)if($fact[4]===$key)return $fact[0];
        return self::t(str_replace('_',' ',$key));
    }
    private static function value(string $key,$value,array $row): string
    {
        if($key==='update_state')return self::t($value==='core_update_reported'?'Update reported':'No update reported by the fresh cache');
        if($key==='support_state'){
            $labels=array('runtime_php_eol'=>'Past upstream PHP security support','runtime_php_near_eol'=>'Approaching upstream PHP security support end',
                'runtime_php_active'=>'Upstream active support','runtime_php_security_only'=>'Upstream security-only support',
                'runtime_wordpress_php_baseline'=>'Below PHP advisory baseline','runtime_wordpress_versions'=>'Versions observed',
                'runtime_mariadb_eol'=>'Past MariaDB community maintenance','runtime_mariadb_maintained'=>'MariaDB community maintenance',
                'runtime_database_below_baseline'=>'Below database advisory baseline','runtime_database_vendor_unknown'=>'Database vendor support unverified');
            return self::t($labels[$value]??'Not verified');
        }
        if($key==='post_bytes'&&$value===0)return self::t('No PHP post-size limit');
        foreach(EvidenceText::rows($row,true) as $fact)if($fact[4]===$key)return $fact[1];
        if(is_array($value))return implode('.',$value);
        if(is_bool($value))return self::t($value?'Yes':'No');
        return (string)$value;
    }
    private static function delta(array $change): string
    {
        if(!$change['changed'])return self::t('Unchanged');
        if($change['delta']===null)return self::t('Changed');
        $value=$change['delta'];$key=$change['key'];
        $decimals=substr($key,-3)==='_ms'?3:0;
        $unit=substr($key,-6)==='_bytes'?' B':(substr($key,-3)==='_ms'?' ms':(substr($key,-8)==='_seconds'?' s':''));
        return ($value>0?'+':($value<0?'-':'')).number_format_i18n(abs($value),$decimals).$unit;
    }
    private static function fields(array $fields): void
    {
        foreach($fields as $name=>$value)echo '<input type="hidden" name="'.self::esc($name).'" value="'.self::esc($value).'">';
    }
    private static function select(string $name,string $label,array $values,string $value): void
    {
        echo '<label class="wpi-history-select">'.esc_html(self::t($label)).'<select name="'.self::esc($name).'">';
        foreach($values as $key=>$text)echo '<option value="'.self::esc($key).'"'.($key===$value?' selected':'').'>'.esc_html($text).'</option>';
        echo '</select></label>';
    }
    private static function labels(array $map): array {return array_map(array(self::class,'t'),$map);}
    public static function render(): void
    {
        $areas=array();$checksByArea=array();
        foreach(Contract::GROUPS as $area=>$ids){
            foreach($ids as $id)if(Store::allowed($id))$checksByArea[$area][$id]=self::title($id);
            if(!empty($checksByArea[$area]))$areas[$area]=self::t(self::AREAS[$area]);
        }
        if(!$areas)return;
        $area=self::selected($_GET['wpi_area']??null,array_keys($areas),array_keys($areas)[0]);
        $checks=$checksByArea[$area];
        $id=self::selected($_GET['wpi_check']??null,array_keys($checks),array_keys($checks)[0]);
        $lanes=self::LANES;
        if(!Contract::eligible($id)){unset($lanes['scheduled_cron'],$lanes['scheduled_cli']);}
        $lane=self::selected($_GET['wpi_lane']??null,array_keys($lanes),'legacy');
        $range=self::selected($_GET['wpi_range']??null,array_keys(self::RANGES),'7d');
        $before=$_GET['wpi_before']??'';$after=$_GET['wpi_after']??'';
        $before=is_string($before)?$before:'invalid';$after=is_string($after)?$after:'invalid';
        $metric=self::selected($_GET['wpi_metric']??null,Contract::trendMetrics($id),'');
        $v=Service::read($id,$lane,$range,$before,$after);
        self::workspace($v,$area,$id,$lane,$range,$areas,$checks,$lanes,$metric);
    }
    private static function evidence(array $p,string $label): void
    {
        $row=$p['finding'];
        ?>
        <article class="panel stack">
            <h4><?php self::e(self::t($label)); ?></h4>
            <p><?php self::e(self::date($row['measured_at'])); ?></p>
            <p><?php self::e(self::status($row['status'])); ?> · <?php self::e(self::t(self::LANES[$p['lane']])); ?></p>
            <p class="wpi-muted"><?php self::e(self::t($p['revision']===0?'Method provenance not recorded':($p['complete']?'Eligible recorded observation':'Incomplete or unsupported comparison evidence'))); ?></p>
            <details><summary><?php self::e(self::t('Source and recorded evidence')); ?></summary>
            <dl class="wpi-history-facts">
                <?php foreach(array('Source'=>$row['source'],'Scope'=>$row['scope'],'Confidence'=>$row['confidence'],'Execution SAPI'=>$p['sapi'],'Method'=>$p['method'],
                    'Contract revision'=>$p['revision']?:self::t('Unknown'),'Captured UTC'=>$p['captured_at']??self::t('Not recorded'),'Result code'=>$row['code']) as $key=>$val): ?>
                <dt><?php self::e(self::t($key)); ?></dt><dd><?php self::e($val); ?></dd>
                <?php endforeach; ?>
                <?php $facts=EvidenceText::rows($row,true);usort($facts,static function($a,$b){return (int)$b[3]<=>(int)$a[3];});
                foreach($facts as $fact): ?>
                <dt><?php self::e($fact[0]); ?></dt><dd><?php self::e($fact[1]); ?></dd>
                <?php endforeach; ?>
            </dl></details>
        </article>
        <?php
    }

    /** The table is authoritative; a compact local SVG is optional. */
    private static function trend(array $points,string $metric): void
    {
        if($metric===''||!$points)return;
        $data=Service::trend($points,$metric);$valid=array_values(array_filter($data,static function($p){return $p!==null;}));
        $adjacent=false;$previous=null;
        foreach($data as $p){if($p!==null&&$previous!==null)$adjacent=true;$previous=$p;}
        if(count($valid)<2||!$adjacent)return;
        $times=array_column($valid,'at');$values=array_column($valid,'value');
        $min=min($values);$max=max($values);$start=min($times);$end=max($times);
        $width=500;$left=24;$right=476;$top=12;$bottom=130;
        $x=static function($at)use($start,$end,$left,$right){return $end===$start?($left+$right)/2:$left+($at-$start)/($end-$start)*($right-$left);};
        $y=static function($v)use($min,$max,$top,$bottom){return $max===$min?($top+$bottom)/2:$bottom-($v-$min)/($max-$min)*($bottom-$top);};
        $segments=array();$segment=array();
        foreach($data as $point){
            if($point===null){if($segment)$segments[]=$segment;$segment=array();continue;}
            $segment[]=array($x($point['at']),$y($point['value']));
        }
        if($segment)$segments[]=$segment;
        ?>
        <figure class="panel stack wpi-history-trend">
            <figcaption><?php self::e(self::label($metric,$points[0]['finding'])); ?> — <?php self::e(self::t('Comparable recorded observations')); ?></figcaption>
            <svg viewBox="0 0 500 145" role="img" aria-label="<?php self::e(self::t('Trend of compatible recorded measurements. Exact values are in the table below.')); ?>" focusable="false">
                <path d="M24 12V130H476" stroke="currentColor" opacity=".3" fill="none"/>
                <?php foreach($segments as $segment): if(count($segment)>1):
                    $coords=implode(' ',array_map(static function($p){return sprintf('%.2F,%.2F',$p[0],$p[1]);},$segment)); ?>
                    <polyline points="<?php self::e($coords); ?>" fill="none" stroke="currentColor" stroke-width="2"/>
                <?php endif;foreach($segment as $p): ?>
                    <circle cx="<?php self::e(sprintf('%.2F',$p[0])); ?>" cy="<?php self::e(sprintf('%.2F',$p[1])); ?>" r="3" fill="currentColor"/>
                <?php endforeach;endforeach; ?>
            </svg>
            <p class="wpi-muted"><?php self::e(self::t('Actual UTC spacing; disconnected points are not interpolated. No continuous monitoring or performance claim.')); ?></p>
            <div class="wpi-history-table"><table><thead><tr><th scope="col"><?php self::e(self::t('Measurement UTC')); ?></th><th scope="col"><?php self::e(self::t('Recorded value')); ?></th></tr></thead><tbody>
            <?php foreach($valid as $p): ?><tr><td><?php self::e(gmdate('Y-m-d H:i:s',$p['at'])); ?></td><td><?php self::e(number_format_i18n($p['value'],substr($metric,-3)==='_ms'?3:0).(substr($metric,-6)==='_bytes'?' B':(substr($metric,-3)==='_ms'?' ms':''))); ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
        </figure>
        <?php
    }
    public static function workspace(array $v,string $area,string $id,string $lane,string $range,array $areas,array $checks,array $lanes,string $metric=''): void
    {
        $points=$v['points'];$fields=array('page'=>'wp-internals','wpi_view'=>'findings','wpi_tab'=>'history');
        ?>
        <section id="wpi-history" class="stack" aria-labelledby="wpi-history-heading">
            <header class="panel wpi-section-head"><div><h2 id="wpi-history-heading"><?php self::e(self::t('History & changes')); ?></h2>
                <p class="wpi-muted"><?php self::e(self::t('Compare already recorded observations. This page never starts a diagnostic or changes a schedule.')); ?></p></div></header>
            <div class="cluster" role="group" aria-label="<?php self::e(self::t('Findings sections')); ?>">
                <a href="<?php echo esc_url(admin_url('admin.php?page=wp-internals&wpi_view=findings')); ?>"><?php self::e(self::t('Latest findings')); ?></a>
                <span aria-current="page"><?php self::e(self::t('History & changes')); ?></span>
            </div>
            <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" class="panel stack wpi-history-form">
                <?php self::fields($fields);
                self::select('wpi_area','Diagnostic area',$areas,$area);
                self::select('wpi_check','Recorded check',$checks,$id);
                self::select('wpi_lane','Execution context',self::labels($lanes),$lane);
                self::select('wpi_range','Period',self::labels(self::RANGES),$range);
                $metrics=array(''=>self::t('No chart'));
                foreach(Contract::trendMetrics($id) as $key)$metrics[$key]=$points?self::label($key,$points[0]['finding']):self::t(str_replace('_',' ',$key));
                if(count($metrics)>1)self::select('wpi_metric','Trend metric',$metrics,$metric); ?>
                <button type="submit"><?php self::e(self::t('View recorded history')); ?></button>
            </form>
            <?php if($v['state']==='restricted'): ?><p class="panel" role="status"><?php self::e(self::t('Some historical storage or evidence is unavailable. No complete history can be confirmed. Existing diagnostic records are unchanged.')); ?></p><?php endif; ?>
            <?php if($v['uncaptured']): ?><p class="panel" role="status"><?php self::e(self::t('Some retained observations lack comparison provenance or have no matching retained history point. Earlier coverage is unknown.')); ?></p><?php endif; ?>
            <?php if(!$points): ?>
                <div class="panel"><h3><?php self::e(self::t('No retained observations in this selection')); ?></h3>
                    <p><?php self::e(self::t('Try a different context, check or period. Older manual results without context are shown in Legacy / unclassified. Missing history is not a healthy result.')); ?></p></div>
            <?php else: ?>
                <section class="panel stack" aria-labelledby="wpi-history-compare">
                    <h3 id="wpi-history-compare"><?php self::e(self::title($id)); ?> — <?php self::e(self::t('Recorded comparison')); ?></h3>
                    <p role="status"><?php self::e($v['selection']==='unavailable'?self::t('Selected pair is not available in this authorized view.'):self::state($v['comparison']['state'])); ?></p>
                    <p class="wpi-muted"><?php self::e(self::t('Changes describe selected observations, not causes, full-site health, continuous sampling, or guaranteed improvements.')); ?></p>
                    <?php if($area==='database'): ?><p class="wpi-muted"><?php self::e(self::t('Sizes are metadata estimates and bounded rolling samples, not disk usage or full database counts. Query times are single observations, not benchmarks.')); ?></p><?php endif; ?>
                    <?php if($area==='runtime'): ?><p class="wpi-muted"><?php self::e(self::t('PHP settings apply to the recorded execution context. Lifecycle assessments can change with elapsed time or the dated reference; they do not prove a software change.')); ?></p><?php endif; ?>
                    <?php if($v['before']&&$v['after']): ?>
                    <div class="wpi-history-pair"><?php self::evidence($v['before'],'Earlier observation');self::evidence($v['after'],'Later observation'); ?></div>
                    <?php if($v['comparison']['changes']): ?>
                    <div class="wpi-history-table"><table><thead><tr><?php foreach(array('Measurement','Before','After','Change') as $label): ?><th scope="col"><?php self::e(self::t($label)); ?></th><?php endforeach; ?></tr></thead><tbody>
                    <?php foreach($v['comparison']['changes'] as $c): ?>
                        <tr><th scope="row"><?php self::e(self::label($c['key'],$v['after']['finding'])); ?></th>
                        <td><?php self::e(self::value($c['key'],$c['before'],$v['before']['finding'])); ?></td><td><?php self::e(self::value($c['key'],$c['after'],$v['after']['finding'])); ?></td>
                        <td><?php self::e(self::delta($c)); ?></td></tr>
                    <?php endforeach; ?></tbody></table></div>
                    <?php endif; elseif($v['after']): self::evidence($v['after'],'Latest selected observation'); endif; ?>
                    <?php if(count($points)>1): ?>
                    <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" class="wpi-history-form stack">
                        <?php self::fields($fields+array('wpi_area'=>$area,'wpi_check'=>$id,'wpi_lane'=>$lane,'wpi_range'=>$range,'wpi_metric'=>$metric));
                        $options=array();foreach($points as $p)$options[$p['run']]=self::date($p['finding']['measured_at']).' · '.self::status($p['finding']['status']).' · '.substr($p['run'],0,8);
                        self::select('wpi_before','Earlier recorded observation',$options,$v['before']['run']??$points[1]['run']);
                        self::select('wpi_after','Later recorded observation',$options,$v['after']['run']??$points[0]['run']); ?>
                        <button type="submit"><?php self::e(self::t('Compare selected records')); ?></button>
                    </form>
                    <?php endif; ?>
                </section>
                <?php self::trend($points,$metric); ?>
                <section class="panel stack"><h3><?php self::e(self::t('Timeline')); ?></h3>
                    <?php $dates=array_column(array_column($points,'finding'),'measured_at'); ?>
                    <p><?php self::e(sprintf(self::t('%d retained observations in this selection.'),count($points))); ?> <?php self::e(self::date(min($dates))); ?> — <?php self::e(self::date(max($dates))); ?></p>
                    <p class="wpi-muted"><?php self::e(self::t('Retention and collection limits can shorten this period. Coverage before the first retained point and uncaptured attempts is unknown. No missing observations have been fabricated.')); ?></p>
                    <?php foreach($points as $p)self::evidence($p,'Recorded observation'); ?>
                </section>
            <?php endif; ?>
            <?php if(($v['usable']??null)!==null&&(!$v['after']||$v['usable']['run']!==$v['after']['run']))self::evidence($v['usable'],'Last retained usable observation (not a new result)'); ?>
            <?php if($v['older']!==null)self::evidence($v['older'],'Retained source observation outside the selected period'); ?>
        </section>
        <?php
    }
}
