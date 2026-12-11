<?php
namespace UIBMS\WPInternals\Admin;

if (!defined('ABSPATH')) { exit; }

require_once dirname(__DIR__).'/Diagnostics/Infrastructure.php';
use UIBMS\WPInternals\Diagnostics\Infrastructure as Collector;
use UIBMS\WPInternals\Diagnostics\CacheServices;
require_once __DIR__.'/InfrastructureSettings.php';

/** Approved Infrastructure mockup: one workspace, seven categories, scoped data. */
final class Infrastructure
{
    private static $missingOpen=false;
    const SECTIONS = array(
        'overview'=>array('Overview','Resource snapshot','activity','Native resource measurements and available infrastructure.'),
        'system'=>array('System resources','CPU, memory, swap','cpu','Processor, physical memory and workload information.'),
        'storage'=>array('Storage & inodes','Capacity and file usage','disk','Separate filesystem capacity, account quotas and WordPress file inventory.'),
        'limits'=>array('Hosting limits','Allocations and faults','gauge','Local OS and cgroup measurements; provider account limits are not collected.'),
        'cache'=>array('Caching services','Integration and connectivity','database','Identify existing cache technology, integration and observable metrics.'),
        'network'=>array('Network & services','Observable environment','network','Read-only information about the visible environment and services.'),
        'history'=>array('Performance history','Optional monitoring','history','Session-only measurements while this dashboard is open.'),
    );

    private static function t(string $s): string { return __($s,'wp-internals'); }
    private static function e($s): void { echo esc_html((string)$s); }
    private static function missing(array $s): string { return self::t($s?'Not available':'Not measured'); }
    private static function text(array $s,$v): string { return $v===null||$v===''?self::missing($s):(string)$v; }
    private static function bool(array $s,$v,string $yes='Enabled',string $no='Disabled'): string
    { return is_bool($v)?self::t($v?$yes:$no):self::missing($s); }
    private static function num($v,int $decimals=0): string { return number_format_i18n((float)$v,$decimals); }
    private static function bytes($n): string
    {
        if ($n===null) { return self::t('Not available'); }
        $i=0; $u=array('B','KiB','MiB','GiB','TiB','PiB');
        while ($n>=1024 && $i<count($u)-1) { $n/=1024; ++$i; }
        return self::num($n,$i>0?1:0).' '.$u[$i];
    }

    private static function icon(string $name): void
    {
        $paths=array(
            'server'=>'<rect x="3" y="4" width="18" height="7"/><rect x="3" y="13" width="18" height="7"/><path d="M7 7.5h.01M7 16.5h.01M11 7.5h6M11 16.5h6"/>',
            'activity'=>'<path d="M2 12h5l3-8 4 16 3-8h5"/>',
            'cpu'=>'<rect x="6" y="6" width="12" height="12"/><rect x="9" y="9" width="6" height="6"/><path d="M9 2v4m6-4v4M9 18v4m6-4v4M2 9h4m-4 6h4m12-6h4m-4 6h4"/>',
            'disk'=>'<path d="M6 4h12l4 11v5H2v-5zM2 15h20M6 17.5h2m4 0h6"/>',
            'gauge'=>'<path d="M4 17a8 8 0 1 1 16 0M12 14l4-4"/><circle cx="12" cy="14" r="1"/>',
            'database'=>'<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v7c0 1.7 3.6 3 8 3s8-1.3 8-3V5M4 12v7c0 1.7 3.6 3 8 3s8-1.3 8-3v-7"/>',
            'network'=>'<rect x="9" y="2" width="6" height="6"/><rect x="2" y="16" width="6" height="6"/><rect x="16" y="16" width="6" height="6"/><path d="M12 8v4H5v4m7-4h7v4"/>',
            'history'=>'<path d="M3 3v18h18M6 16l5-6 4 3 6-8"/>',
            'info'=>'<circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/>',
            'alert'=>'<path d="m12 3 10 18H2zM12 9v4m0 4h.01"/>',
            'shield'=>'<path d="M12 3 4 6v6c0 4 3 7 8 9 5-2 8-5 8-9V6zM9 12l2 2 4-4"/>',
            'refresh'=>'<path d="M20 11a8 8 0 0 0-14-5L3 9m0-6v6h6M4 13a8 8 0 0 0 14 5l3-3m0 6v-6h-6"/>',
            'settings'=>'<circle cx="12" cy="12" r="3"/><path d="M12 2v3m0 14v3M2 12h3m14 0h3M5 5l2 2m10 10 2 2M5 19l2-2M17 7l2-2"/><circle cx="12" cy="12" r="8"/>',
        );
        echo '<svg class="wpi-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.($paths[$name]??$paths['info']).'</svg>';
    }

    private static function metric(array $s,?array $m,string $kind='bytes'): string
    {
        if (!$m) { return self::missing($s); }
        if ($m['state']==='not_configured') { return self::t('Not configured'); }
        $a=$m['used']; $b=$m['limit'];
        if ($a===null) { return $m['percent']===null?self::missing($s):self::num($m['percent']).'%'; }
        $f=static function($v) use ($kind) {
            return $kind==='bytes'?self::bytes($v):self::num($v,$kind==='cpu'?2:0).($kind==='cpu'?' '.self::t('cores'):'');
        };
        return $f($a).($b!==null?' / '.$f($b):' · '.self::t('Limit not reported'));
    }
    private static function scope(?array $m,string $fallback): string { return self::t($m['scope']??$fallback); }
    private static function cpu(array $s): ?array { return isset($s['cg_cpu']['percent'])?$s['cg_cpu']:($s['cpu']??null); }
    private static function mem(array $s): ?array { return isset($s['cg_memory']['percent'])?$s['cg_memory']:($s['memory']??null); }

    private static function fact(string $label,string $v): void
    { ?><span class="wpi-infra-fact"><small><?php self::e(self::t($label)); ?></small><strong><?php self::e($v); ?></strong></span><?php }

    private static function head(string $id,string $label,string $value): void
    {
        $d=self::SECTIONS[$id];
        ?><header class="panel wpi-infra-pane-head"><div class="wpi-infra-head-copy"><?php self::icon($d[2]); ?><div><h3 id="wpi-infra-title-<?php self::e($id); ?>"><?php self::e(self::t($d[0])); ?></h3><p class="wpi-muted"><?php self::e(self::t($d[3])); ?></p></div></div><div class="wpi-infra-heading-fact"><?php self::fact($label,$value); ?></div></header><?php
    }

    private static function listPanel(string $title,string $sub,array $rows,string $note=''): void
    {
        ?><section class="panel wpi-infra-list"><div class="wpi-infra-section-head"><h3><?php self::e(self::t($title)); ?></h3><p><?php self::e(self::t($sub)); ?></p></div>
        <dl><?php foreach($rows as $r): ?><div class="wpi-infra-mini-row"><dt><?php self::e(self::t($r[0])); ?><?php if(isset($r[2])): ?><small><?php self::e(self::t($r[2])); ?></small><?php endif; ?></dt><dd><?php self::e($r[1]); ?></dd></div><?php endforeach; ?></dl>
        <?php if($note!==''): ?><p class="wpi-infra-note"><?php self::e(self::t($note)); ?></p><?php endif; ?></section><?php
    }

    /** Values in this renderer are normalized display values. Only explicit absence
     * sentinels are grouped away; zero, disabled, not configured and partial
     * measured values remain visible. Optional fifth field overrides state.
     */
    private static function reported(string $value): bool
    {
        return !in_array($value,array(self::t('Not available'),self::t('Not measured'),self::t('Not verified'),self::t('Restricted')),true);
    }

    private static function technicalTable(array $rows,string $caption): void
    {
        ?><table class="wpi-infra-tech-table"><caption class="wpi-infra-sr"><?php self::e(self::t($caption)); ?></caption><thead><tr>
        <?php foreach(array('Measurement','Value','Scope','Explanation') as $label): ?><th scope="col"><?php self::e(self::t($label)); ?></th><?php endforeach; ?>
        </tr></thead><tbody><?php foreach($rows as $r): ?><tr><th scope="row"><?php self::e(self::t($r[0])); ?></th><td data-label="<?php self::e(self::t('Value')); ?>"><?php self::e($r[1]); ?></td><td data-label="<?php self::e(self::t('Scope')); ?>"><?php self::e(self::t($r[3])); ?></td><td data-label="<?php self::e(self::t('Explanation')); ?>"><?php self::e(self::t($r[2])); ?></td></tr><?php endforeach; ?></tbody></table><?php
    }

    private static function detail(string $id,string $title,string $icon,array $facts,array $rows,bool $open=false): void
    {
        $reported=array();$missing=array();
        foreach($rows as $r) {
            if ($r[4]??self::reported($r[1])) $reported[]=$r; else $missing[]=$r;
        }
        // Keep useful headline facts, but never let repeated unavailable labels
        // dominate collapsed cards. Every omitted fact remains in the tables.
        $facts=array_values(array_filter($facts,static function($f){return self::reported($f[1]);}));
        if (!$reported) {
            $scopes=array_values(array_unique(array_column($rows,3)));
            $facts=array(array('Available readings',sprintf(self::t('%s of %s'),0,count($rows))),array('Scope',count($scopes)===1?self::t($scopes[0]):self::t('Host-dependent')));
        } else {
            if (!$facts) $facts=array(array('Available readings',sprintf(self::t('%s of %s'),count($reported),count($rows))));
            if (count($facts)<2) $facts[]=array('Scope',count(array_unique(array_column($reported,3)))===1?self::t($reported[0][3]):self::t('See measurements'));
        }
        ?><details class="panel wpi-infra-detail" data-infra-detail="<?php self::e($id); ?>"<?php if($open) echo ' open'; ?>><summary><span class="wpi-infra-detail-title"><?php self::icon($icon); ?><span><?php self::e(self::t($title)); ?></span></span><span class="wpi-infra-summary-facts"><?php foreach(array_slice($facts,0,2) as $f) self::fact($f[0],$f[1]); ?></span><span class="wpi-infra-chevron" aria-hidden="true"></span></summary>
        <div class="wpi-infra-detail-body">
            <?php if($reported): self::technicalTable($reported,'Available measurements'); else: ?><p class="wpi-infra-no-readings"><?php self::e(self::t('No verified measurements in this section.')); ?></p><?php endif; ?>
            <?php if($missing): ?><details class="wpi-infra-missing" data-infra-detail="<?php self::e($id.'-unavailable'); ?>"<?php if(self::$missingOpen)echo ' open'; ?>><summary><span><?php self::e(sprintf(self::t('Unavailable readings (%s)'),count($missing))); ?></span><span class="wpi-infra-chevron" aria-hidden="true"></span></summary><?php self::technicalTable($missing,'Unavailable readings'); ?></details><?php endif; ?>
        </div></details><?php
    }

    private static function gauge(array $s,string $title,?array $m,string $kind,string $fallback,string $context=''): void
    {
        $p=$m['percent']??null;
        $valid=is_numeric($p)&&is_finite((float)$p)&&$p>=0;
        $label=$valid?self::num($p).'%':($m&&$m['state']==='not_configured'?self::t('Not configured'):self::missing($s));
        $circ=2*M_PI*44; $arc=$valid?min(100,max(0,$p))*$circ/100:0;
        $warn=$valid&&$p>=80;
        ?><div data-infra-gauge="<?php self::e(strtolower(str_replace(' ','-',$title))); ?>" data-wpi-overview-time="<?php self::e($s['time']??''); ?>" data-wpi-overview-percent="<?php self::e($valid?$p:''); ?>" data-wpi-overview-label="<?php self::e($label); ?>" data-wpi-overview-scope="<?php self::e(self::scope($m,$fallback)); ?>" class="wpi-infra-metric<?php if($warn) echo ' is-warning'; ?>"><svg class="wpi-infra-ring" viewBox="0 0 120 120" aria-hidden="true" focusable="false"><?php for($i=0;$i<24;++$i): ?><line x1="60" y1="4" x2="60" y2="9" class="wpi-infra-ring-tick" transform="rotate(<?php echo $i*15; ?> 60 60)"/><?php endfor; ?><circle cx="60" cy="60" r="44" class="wpi-infra-ring-track"/><?php if($valid&&$arc>0): ?><circle cx="60" cy="60" r="44" class="wpi-infra-ring-value" stroke-dasharray="<?php self::e(number_format($arc,4,'.','').' '.number_format($circ,4,'.','')); ?>" transform="rotate(-90 60 60)"/><?php endif; ?><text x="60" y="66" text-anchor="middle" class="wpi-infra-ring-text"><?php if($valid){self::e(self::num($p)); ?><tspan class="wpi-infra-ring-percent">%</tspan><?php }else{echo '&#8212;';} ?></text></svg><strong><?php self::e(self::t($title)); ?></strong><span class="wpi-infra-sr"><?php self::e($label); ?></span><span class="wpi-infra-metric-value"><?php self::e(self::metric($s,$m,$kind)); ?></span><small><?php self::e(self::scope($m,$fallback)); ?></small><?php if($context!==''): ?><small class="wpi-infra-gauge-context"><?php self::e(self::t($context)); ?></small><?php endif; ?></div><?php
    }

    private static function gauges(array $s,string $title,string $subtitle,array $items,bool $attention=false): void
    {
        ?><section class="panel wpi-infra-gauges-panel"><div class="wpi-infra-section-head"><h3><?php self::e(self::t($title)); ?></h3><p><?php self::e(self::t($subtitle)); ?></p></div><div class="wpi-infra-gauges<?php if(count($items)===2) echo ' is-two'; ?>"><?php foreach($items as $item) self::gauge($s,$item[0],$item[1],$item[2],$item[3],$item[4]??''); ?></div>
        <?php if($attention):
            $high=array();
            foreach(array(array('Filesystem capacity unavailable',$s['disk']??null,'WordPress filesystem'),
                array('Memory',self::mem($s),'Visible OS / cgroup'),array('CPU sample',self::cpu($s),'Visible OS / cgroup')) as $r){
                $percent=$r[1]['percent']??null;
                if(is_numeric($percent)&&is_finite((float)$percent)&&$percent>=80)$high[]=self::t($r[0]).' ('.self::scope($r[1],$r[2]).')';
            } ?>
            <div class="wpi-infra-attention<?php if($high)echo ' is-warning'; ?>" id="wpi-infra-resource-scope"><?php self::icon($high?'alert':'info'); ?><div><strong><?php self::e(self::t($high?'Detailed snapshot · scoped resource attention':($s?'Native measurement scope':'No snapshot loaded'))); ?></strong><p><?php self::e($high?implode(', ',$high).' — '.self::t('At or above 80% in the detailed snapshot. These are not verified hosting-account quotas; a short sample does not establish sustained pressure.'):self::t($s?'Each reading shows its own scope. Visible OS, local cgroup and filesystem readings are not verified hosting-account quotas.':'Refresh information to collect a bounded, read-only snapshot.')); ?></p><p><?php self::e(self::t('Account disk quota, inodes and resource allowances are not collected in this version. They require a separate authoritative source.')); ?></p></div></div>
        <?php endif; ?></section><?php
    }

    private static function foot(string $text,string $icon='info'): void
    { ?><p class="wpi-infra-foot"><?php self::icon($icon); ?><span><?php self::e(self::t($text)); ?></span></p><?php }

    private static function cacheStatus(array $result): string
    { return self::t(CacheServices::label($result)); }

    /** Shared renderer for a live snapshot and an explicit connection test. */
    private static function serviceRows(array $s,string $id,array $result): array
    {
        $d=$result['stats']??array();$na=self::missing($s);$scope='Cache instance';
        $count=static function(string $k)use($d,$na):string{return isset($d[$k])?self::num($d[$k]):$na;};
        $bytes=static function(string $k)use($d,$na):string{return isset($d[$k])?self::bytes($d[$k]):$na;};
        $status=self::cacheStatus($result);
        $version=isset($d['version'])?self::t($d['engine']).' '.$d['version']:$na;
        $limit=isset($d['limit'])?($d['limit']>0?self::bytes($d['limit']):self::t('No configured limit')):$na;
        $headroom=isset($d['memory'],$d['limit'])&&$d['limit']>0?self::bytes(max(0,$d['limit']-$d['memory'])):$na;
        $ratio=isset($d['hits'],$d['misses'])?Collector::percent($d['hits'],$d['hits']+$d['misses']):null;
        $rows=array(
            array('Connection',$status,'Independent diagnostic connection, not proof of the active WordPress backend.','Configured service',isset($result['status'])&&$result['status']!=='restricted'),
            array('Server version',$version,'Server-reported version. Redis-compatible identity is not assumed to be Redis or Valkey without evidence.',$scope),
            array('Round-trip time',isset($result['latency'])?self::num($result['latency'],2).' ms':$na,$id==='redis'?'PING command response time, excluding connect/authentication.':'Statistics request response time, excluding connection.',$scope),
            array('Memory used',$bytes('memory'),'Reported instance memory; not website-specific.',$scope),
            array('Memory limit',$limit,$id==='redis'?'Configured maxmemory; zero means no configured maxmemory.':'Configured item-storage limit.',$scope),
            array('Nominal headroom',$headroom,'Limit minus reported memory, clamped to zero. Not OS free memory or guaranteed writable bytes.',$scope),
            array('Cache hits',$count('hits'),'Cumulative server-reported hit count.',$scope),
            array('Cache misses',$count('misses'),'Cumulative server-reported miss count.',$scope),
            array('Hit ratio',$ratio!==null?self::num($ratio,1).'%':$na,'Hits divided by hits plus misses; no requests means unavailable.',$scope),
            array($id==='redis'?'Keys':'Items',$count('items'),$id==='redis'?'Reported key counts across visible databases; no keys enumerated.':'Current reported item count.',$scope),
            array('Evictions',$count('evictions'),'Cumulative reported eviction count.',$scope),
            array('Connected clients',$count('clients'),'Instance connections, including other workloads and possibly this monitor.',$scope),
            array('Uptime',isset($d['uptime'])?self::num($d['uptime']/3600,1).' h':$na,'Reported service uptime.',$scope),
            array('Sample time',self::text($s,$result['time']??null),'Time of the latest connection attempt, not a stored history.','Diagnostic sample')
        );
        if($id==='redis'){
            $rows[]=array('Peak allocated memory',$bytes('peak'),'Reported historical memory peak since service start.',$scope);
            $rows[]=array('Expired keys',$count('expired'),'Cumulative expired key count.',$scope);
            $rows[]=array('Keys with expiry',$count('with_expiry'),'Aggregate keys with a reported expiry.',$scope);
            $rows[]=array('Memory fragmentation ratio',isset($d['fragmentation'])?self::num($d['fragmentation'],2):$na,'Reported RSS divided by allocated memory; includes process overhead, not solely allocator fragmentation.',$scope);
            $rows[]=array('Operations per second',$count('ops'),'Instantaneous reported commands per second.',$scope);
            $rows[]=array('Blocked clients',$count('blocked'),'Clients waiting on blocking operations.',$scope);
            $rows[]=array('Network input',isset($d['input_kbps'])?self::num($d['input_kbps'],2).' KB/s':$na,'Service-reported instantaneous receive rate.',$scope);
            $rows[]=array('Network output',isset($d['output_kbps'])?self::num($d['output_kbps'],2).' KB/s':$na,'Service-reported instantaneous send rate.',$scope);
        }else{
            $rows[]=array('Reclaimed items',$count('reclaimed'),'Expired entries reclaimed by storage operations; not all expirations.',$scope);
            $rows[]=array('Total items stored',$count('total_items'),'Cumulative items stored, not current item count.',$scope);
            $rows[]=array('Get commands',$count('get_commands'),'Cumulative get commands.',$scope);
            $rows[]=array('Set commands',$count('set_commands'),'Cumulative set commands.',$scope);
            $rows[]=array('Bytes received',$bytes('bytes_read'),'Cumulative bytes received, not a transfer rate.',$scope);
            $rows[]=array('Bytes sent',$bytes('bytes_written'),'Cumulative bytes sent, not a transfer rate.',$scope);
        }
        $checks=array();
        if(isset($result['connection']))$checks[]=array('Transport connection',self::t(CacheServices::reason($result['connection'])),'Socket and, when selected, verified TLS handshake. Protocol success is reported separately.','Diagnostic connection',true);
        if(isset($result['authentication']))$checks[]=array('Authentication',self::t(CacheServices::reason($result['authentication'])),'Only supplied credentials are tested; a successful transport alone does not establish authentication.','Diagnostic connection',true);
        if(isset($result['reason']))$checks[]=array('Diagnostic result',self::t(CacheServices::reason($result['reason'])),'Safe failure category; raw server errors and credentials are not displayed.','Diagnostic connection',true);
        if(isset($result['sections'])){
            $names=array('server'=>'Server','memory'=>'Memory','stats'=>'Cache statistics','clients'=>'Clients','keyspace'=>'Keyspace');
            $success=0;
            foreach($names as $section=>$label){
                $state=$result['sections'][$section]??'not_attempted';
                if(in_array($state,array('reported','partial'),true))++$success;
                $checks[]=array('INFO '.$section,self::t(CacheServices::reason($state)),self::t($label).' · '.self::t('Read-only section response; only approved aggregate fields retained.'),'Cache instance',true);
            }
            array_unshift($checks,array('Statistics sections',sprintf(self::t('%s of 5 returned metrics'),$success),'Sections may be restricted or return only some fields. Available values are retained.','Cache instance',true));
            if(!empty($result['fallback']))$checks[]=array('Collection method',self::t('Legacy INFO fallback'),'The service rejected section syntax; one bounded compatibility request was used.','Diagnostic connection',true);
        }
        // Keep measured statistics ahead of diagnostic explanations.
        return array_merge($rows,$checks);
    }

    /** Settings results use the same available-first table as Infrastructure. */
    public static function connectionTestDetails(string $id,array $result): void
    {
        $rows=self::serviceRows(array('time'=>$result['time']??''),$id,$result);
        $available=array();$missing=array();
        foreach($rows as $r){if($r[4]??self::reported($r[1]))$available[]=$r;else $missing[]=$r;}
        ?><div class="wpi-cache-test-details">
        <p class="wpi-infra-note"><?php self::e(self::t('Connection test snapshot only. No settings or readings were saved. Instance totals are not website-specific.')); ?></p>
        <?php if($available)self::technicalTable($available,'Connection test measurements and diagnostics'); ?>
        <?php if($missing): ?><details class="wpi-infra-missing"><summary><span><?php self::e(sprintf(self::t('Unavailable readings (%s)'),count($missing))); ?></span><span class="wpi-infra-chevron" aria-hidden="true"></span></summary><?php self::technicalTable($missing,'Unavailable readings'); ?></details><?php endif; ?>
        </div><?php
    }

    /** Bounded ratios only. Missing denominators must not produce a zero gauge. */
    private static function cacheRatio($a,$b,bool $bounded=true): ?float
    {
        if(!is_numeric($a)||!is_numeric($b)||!is_finite((float)$a)||!is_finite((float)$b)||$a<0||$b<=0||($bounded&&$a>$b))return null;
        return Collector::percent((float)$a,(float)$b);
    }
    private static function cachePercent(?float $p,string $na): string
    { return $p===null?$na:self::num($p,1).'%'; }

    /** Option B: same ring geometry and accessible text, no arbitrary health score.
     * Deliberately separate from fast CPU/RAM gauge IDs.
     */
    private static function cacheRing(string $label,float $p,string $sub): void
    {
        $circ=2*M_PI*44;$arc=min(100,max(0,$p))*$circ/100;
        ?><div class="wpi-cache-ring" data-cache-indicator="<?php self::e($label); ?>">
        <svg class="wpi-infra-ring" viewBox="0 0 120 120" aria-hidden="true" focusable="false"><circle cx="60" cy="60" r="44" class="wpi-infra-ring-track"/><?php if($arc>0): ?><circle cx="60" cy="60" r="44" class="wpi-infra-ring-value" stroke-dasharray="<?php self::e(number_format($arc,4,'.','').' '.number_format($circ,4,'.','')); ?>" transform="rotate(-90 60 60)"/><?php endif; ?><text x="60" y="66" text-anchor="middle" class="wpi-infra-ring-text"><?php self::e(self::num($p,1)); ?><tspan class="wpi-infra-ring-percent">%</tspan></text></svg>
        <strong><?php self::e(self::t($label)); ?></strong><span class="wpi-infra-sr"><?php self::e(self::num($p,1).'%'); ?></span><small><?php self::e($sub); ?></small></div><?php
    }

    private static function cacheVisual(string $title,string $status,array $rings,array $facts,string $time,string $scope): void
    {
        $rings=array_values(array_filter($rings,static function($r){return $r[1]!==null;}));
        $facts=array_values(array_filter($facts,static function($r){return self::reported($r[1]);}));
        ?><section class="panel wpi-cache-visual"><div class="wpi-cache-visual-head"><div class="wpi-infra-head-copy"><?php self::icon('database'); ?><div><h3><?php self::e(self::t($title)); ?></h3><p class="wpi-muted"><?php self::e(self::t($scope)); ?></p></div></div><div class="wpi-cache-status"><strong><?php self::e($status); ?></strong><small><?php self::e($time); ?></small></div></div>
        <div class="wpi-cache-visual-body<?php if(!$facts)echo ' no-facts'; ?>">
        <div class="wpi-cache-rings"><?php foreach($rings as $r)self::cacheRing($r[0],$r[1],$r[2]); ?>
        <?php if(!$rings): ?><p class="wpi-cache-no-ratios"><?php self::e(self::t('No ratio indicators available. Reported values and diagnostic details are shown below.')); ?></p><?php endif; ?></div>
        <?php if($facts): ?><div class="wpi-cache-facts"><?php foreach($facts as $f)self::fact($f[0],$f[1]); ?></div><?php endif; ?></div>
        </section><?php
    }

    /** Split the existing service table into the approved metric groups without losing fields. */
    private static function cacheGroup(string $id,string $title,string $icon,array $rows,array $labels,array $facts,bool $open=false): void
    {
        $group=array_values(array_filter($rows,static function($r)use($labels){return in_array($r[0],$labels,true);}));
        if($group)self::detail($id,$title,$icon,$facts,$group,$open);
    }

    private static function serviceDashboard(array $s,string $id,string $title,array $result): void
    {
        $d=$result['stats']??array();$na=self::missing($s);$scope='Cache instance';
        $rows=self::serviceRows($s,$id,$result);
        $memory=self::cacheRatio($d['memory']??null,$d['limit']??null,false);
        $hit=isset($d['hits'],$d['misses'])?self::cacheRatio($d['hits'],$d['hits']+$d['misses']):null;
        $expiry=$id==='redis'?self::cacheRatio($d['with_expiry']??null,$d['items']??null):null;
        $used=isset($d['memory'])?self::bytes($d['memory']):$na;
        $limit=isset($d['limit'])?($d['limit']>0?self::bytes($d['limit']):self::t('No configured limit')):$na;
        $rows[]=array('Memory utilization',self::cachePercent($memory,$na),'Reported memory divided by a positive configured limit; not host RAM capacity.',$scope);
        if($id==='redis')$rows[]=array('Expiry coverage',self::cachePercent($expiry,$na),'Current keys with expiry divided by the reported key count; not an expiration rate.',$scope);
        $values=array_column($rows,1,0);
        $facts=array(array('Version',$values['Server version']),array('Round-trip time',$values['Round-trip time']),array('Connected clients',$values['Connected clients']));
        if($memory===null&&isset($d['memory']))array_unshift($facts,array('Memory used',$used));
        if($id==='memcached')$facts[]=array('Current items',$values['Items']);
        $rings=array(array('Memory utilization',$memory,$used.' / '.$limit),array('Cache hit ratio',$hit,self::t('Cumulative hit ratio')));
        if($id==='redis')$rings[]=array('Expiry coverage',$expiry,self::t('Current keys with expiry'));
        self::cacheVisual($title,self::cacheStatus($result),$rings,$facts,self::text($s,$result['time']??null),'Independent diagnostic connection · Cache instance');
        $memoryKeys=array('Memory used','Memory limit','Nominal headroom','Peak allocated memory','Memory fragmentation ratio','Memory utilization');
        $efficiencyKeys=array('Cache hits','Cache misses','Hit ratio','Evictions','Expired keys','Reclaimed items');
        $activityKeys=array('Connected clients','Round-trip time','Uptime','Blocked clients','Operations per second','Network input','Network output','Get commands','Set commands','Bytes received','Bytes sent');
        $itemKeys=array('Keys','Items','Keys with expiry','Expiry coverage','Total items stored');
        self::cacheGroup($id.'-memory','Memory','cpu',$rows,$memoryKeys,array(array('Used memory',$used),array('Configured limit',$limit)),true);
        self::cacheGroup($id.'-efficiency','Cache efficiency','gauge',$rows,$efficiencyKeys,array(array('Hit ratio',self::cachePercent($hit,$na)),array('Cache hits',$values['Cache hits'])));
        self::cacheGroup($id.'-activity','Clients & activity','activity',$rows,$activityKeys,array(array('Connected clients',$values['Connected clients']),array('Round-trip time',$values['Round-trip time'])));
        self::cacheGroup($id.'-items',$id==='redis'?'Keyspace':'Item activity','database',$rows,$itemKeys,array(array($id==='redis'?'Total keys':'Current items',$values[$id==='redis'?'Keys':'Items']),array($id==='redis'?'Keys with expiry':'Total stored',$values[$id==='redis'?'Keys with expiry':'Total items stored'])));
        $diagnostics=array_values(array_filter($rows,static function($r)use($memoryKeys,$efficiencyKeys,$activityKeys,$itemKeys){return !in_array($r[0],array_merge($memoryKeys,$efficiencyKeys,$activityKeys,$itemKeys),true);}));
        self::detail($id.'-diagnostics','Connection & diagnostics','activity',array(array('Connection',self::cacheStatus($result)),array('Statistics sections',$values['Statistics sections']??$na)),$diagnostics,empty($d)&&!empty($result));
    }

    private static function opcacheDashboard(array $s,array $cache): void
    {
        $d=$cache['op_details']??array();$na=self::missing($s);$scope='PHP OPcache instance';
        $reported=!empty($cache['op_status_reported']);
        $status=$reported?self::bool($s,$cache['opcache']??null,'Runtime enabled','Runtime disabled'):self::t($s?'Runtime status not reported':'Not measured');
        $n=static function(string $k)use($d,$na):string{return isset($d[$k])?self::num($d[$k]):$na;};
        $bytes=static function(string $k)use($d,$na):string{return isset($d[$k])?self::bytes($d[$k]):$na;};
        $flag=static function(string $k)use($d,$s):string{return self::bool($s,$d[$k]??null,'Yes','No');};
        $occupied=isset($d['used'],$d['wasted'])?self::cacheRatio($d['used']+$d['wasted'],$d['total']??null):null;
        $wasted=self::cacheRatio($d['wasted']??null,$d['total']??null);
        $hit=isset($d['hits'],$d['misses'])?self::cacheRatio($d['hits'],$d['hits']+$d['misses']):null;
        $scripts=isset($cache['op_scripts'])?self::num($cache['op_scripts']):$na;
        $memory=isset($d['used'],$d['wasted'])?self::bytes($d['used']+$d['wasted']):$na;
        self::cacheVisual('PHP OPcache',$status,array(
            array('Memory occupied',$occupied,$memory.' / '.$bytes('total')),
            array('Wasted memory',$wasted,self::t('Wasted bytes / total capacity')),
            array('Cache hit ratio',$hit,self::t('Cumulative hit ratio'))
        ),array(array('Cached scripts',$scripts),array('Cached keys',$n('keys')),array('Restart pending',$flag('restart_pending'))),
            self::text($s,$reported?($s['time']??null):null),'Native PHP runtime · In-memory OPcache instance');
        self::detail('opcache-memory','Memory','cpu',array(array('Occupied memory',$memory),array('Total capacity',$bytes('total'))),array(
            array('Used memory',$bytes('used'),'Reported used memory, excluding wasted bytes.',$scope),
            array('Wasted memory',$bytes('wasted'),'Reported unusable allocated memory.',$scope),
            array('Free memory',$bytes('free'),'Reported free shared memory.',$scope),
            array('Total capacity',$bytes('total'),'Used plus free plus wasted bytes.',$scope),
            array('Memory occupied',self::cachePercent($occupied,$na),'Used and wasted bytes divided by total capacity.',$scope),
            array('Wasted share',self::cachePercent($wasted,$na),'Wasted bytes divided by total capacity.',$scope)),true);
        self::detail('opcache-efficiency','Cache efficiency','gauge',array(array('Hit ratio',self::cachePercent($hit,$na)),array('Cache hits',$n('hits'))),array(
            array('Cache hits',$n('hits'),'Cumulative reported hits.',$scope),
            array('Cache misses',$n('misses'),'Cumulative reported misses.',$scope),
            array('Hit ratio',self::cachePercent($hit,$na),'Hits divided by hits plus misses; no requests means unavailable.',$scope)));
        self::detail('opcache-scripts','Script cache','database',array(array('Cached scripts',$scripts),array('Cached keys',$n('keys'))),array(
            array('Cached scripts',$scripts,'Aggregate cached script count; no paths collected.',$scope),
            array('Cached keys',$n('keys'),'Reported cached key count.',$scope),
            array('Maximum cached keys',$n('key_limit'),'Reported hash-table capacity; not a script count limit.',$scope),
            array('Cache full',$flag('cache_full'),'Reported cache-full flag.',$scope)));
        self::detail('opcache-restarts','Restart status','activity',array(array('Pending',$flag('restart_pending')),array('In progress',$flag('restart_in_progress'))),array(
            array('Restart pending',$flag('restart_pending'),'Reported pending restart.',$scope),
            array('Restart in progress',$flag('restart_in_progress'),'Reported restart in progress.',$scope),
            array('Out-of-memory restarts',$n('oom_restarts'),'Cumulative reported restart count.',$scope),
            array('Hash restarts',$n('hash_restarts'),'Cumulative reported hash restarts.',$scope),
            array('Manual restarts',$n('manual_restarts'),'Cumulative reported manual restarts.',$scope)));
        self::detail('opcache-diagnostics','Runtime & diagnostics','info',array(array('Runtime',$status)),array(
            array('Runtime status',$status,'Native status availability; configuration alone does not establish a working cache.','PHP runtime',!empty($s)),
            array('Configured / reported enable state',self::bool($s,$cache['opcache']??null),'Native configuration or runtime flag.','PHP runtime'),
            array('JIT enabled',$flag('jit_enabled'),'Only reported when native status supplies a JIT flag.','PHP runtime'),
            array('JIT active',$flag('jit_on'),'Runtime JIT state when reported.','PHP runtime'),
            array('Sample time',self::text($s,$reported?($s['time']??null):null),'Detailed snapshot timestamp.','Diagnostic sample')));
    }

    private static function cacheWorkspace(array $s,array $cache,array $redis,array $memcached): void
    {
        $services=array('redis'=>array('Redis / Valkey',self::cacheStatus($redis)),
            'memcached'=>array('Memcached',self::cacheStatus($memcached)),
            'opcache'=>array('OPcache',!empty($cache['op_status_reported'])?self::bool($s,$cache['opcache']??null,'Runtime enabled','Runtime disabled'):self::t($s?'Runtime status not reported':'Not measured')));
        ?><fieldset class="wpi-cache-workspace"><legend class="wpi-infra-sr"><?php self::e(self::t('Choose a cache service')); ?></legend>
        <?php foreach($services as $key=>$service): ?><input class="wpi-cache-choice" type="radio" name="wpi_cache_service" id="wpi-cache-select-<?php self::e($key); ?>" value="<?php self::e($key); ?>" aria-controls="wpi-cache-pane-<?php self::e($key); ?>"<?php if($key==='redis')echo ' checked'; ?>><?php endforeach; ?>
        <div class="panel wpi-cache-switch"><?php foreach($services as $key=>$service): ?><label for="wpi-cache-select-<?php self::e($key); ?>"><strong><?php self::e(self::t($service[0])); ?></strong><small><?php self::e($service[1]); ?></small></label><?php endforeach; ?></div>
        <div class="wpi-cache-panes">
        <section class="wpi-cache-pane" id="wpi-cache-pane-redis" aria-label="Redis / Valkey"><?php self::serviceDashboard($s,'redis','Redis / Valkey',$redis); ?></section>
        <section class="wpi-cache-pane" id="wpi-cache-pane-memcached" aria-label="Memcached"><?php self::serviceDashboard($s,'memcached','Memcached',$memcached); ?></section>
        <section class="wpi-cache-pane" id="wpi-cache-pane-opcache" aria-label="OPcache"><?php self::opcacheDashboard($s,$cache); ?></section>
        </div></fieldset><?php
    }

    private static function pane(string $id,array $s): void
    {
        $na=self::missing($s);
        $cpu=self::cpu($s); $mem=self::mem($s); $disk=$s['disk']??null; $swap=$s['swap']??null;
        $cgCpu=$s['cg_cpu']??null; $cgMem=$s['cg_memory']??null; $pids=$s['cg_processes']??null;
        $cache=$s['cache']??array();
        $redisService=$cache['services']['redis']??array();$memcachedService=$cache['services']['memcached']??array();
        $scope=$s?self::t('See individual readings'):$na;
        $cpuTxt=self::metric($s,$cpu,'cpu'); $memTxt=self::metric($s,$mem); $diskTxt=self::metric($s,$disk); $swapTxt=self::metric($s,$swap);
        $allocationScope=isset($cgCpu['limit'])?'Current cgroup':'Visible OS';
        $allocationLabel=isset($cgCpu['limit'])?'Local CPU quota':'Visible logical CPUs';
        $allocation=isset($cgCpu['limit'])?self::num($cgCpu['limit'],2).' '.self::t('cores (cgroup quota)'):(isset($s['cores'])?self::num($s['cores']).' '.self::t('visible logical CPUs'):$na);
        $load=isset($s['load'])?implode(' / ',array_map(static function($x){return self::num($x,2);},$s['load'])):$na;
        $php=self::text($s,$s['php_limit']??null);
        $ext=self::bool($s,$cache['external']??null,'In use','Not in use');
        $op=self::bool($s,$cache['opcache']??null);
        $backend=$na;
        if ($s) { $backend=self::t('Not verified'); }
        $io=isset($s['io'][0])?self::bytes($s['io'][0]).'/s':$na;
        $iops=isset($s['io'][1])?self::num($s['io'][1],1).' /s':$na;
        $rx=isset($s['network'][0])?self::bytes($s['network'][0]).'/s':$na;
        $tx=isset($s['network'][1])?self::bytes($s['network'][1]).'/s':$na;
        $integration=!empty($cache['integration'])?implode(', ',$cache['integration']):$na;
        $platform=$s?self::text($s,$s['os']??null).(!empty($s['cg_visible'])?' / '.self::t('cgroup v2 visible'):''):$na;
        $gauges=array(array('CPU',$cpu,'cpu','Visible OS / cgroup'),array('Memory',$mem,'bytes','Visible OS / cgroup'),array('Filesystem capacity',$disk,'bytes','WordPress filesystem','Unavailable / total bytes · not account quota'),array('Account inodes',null,'count','Hosting account','Not collected · provider source required'));
        switch($id) {
        case 'overview':
            self::head($id,'Hosting account quotas',self::t('Not collected'));
            self::gauges($s,'Resource utilization','Live compute gauges · other values from detailed snapshot',$gauges,true);
            ?><div class="wpi-infra-split" id="wpi-infra-overview-context"><?php
            self::listPanel('Hosting environment','Visible runtime',array(array('Platform',$platform,'OS visible to PHP'),array($allocationLabel,$allocation,$allocationScope),array('PHP memory limit',$php,'Per PHP request'),array('System load',$load,'Visible OS · 1 / 5 / 15 min')),'Native environment readings do not establish the hosting type or purchased plan.');
            self::listPanel('Caching infrastructure','Existing services only',array(array('WordPress object cache',$ext),array('Redis / Valkey',self::cacheStatus($redisService)),array('Memcached',self::cacheStatus($memcachedService)),array('OPcache',$op,'PHP configuration / runtime')),'A loaded client does not prove that the cache server is connected.');
            ?></div><?php
            self::detail('other','Other resource indicators','gauge',array(array('Swap',$swapTxt),array('Entry processes',$na)),array(
                array('Swap usage',$swapTxt,'Separate from physical memory.','Visible OS'),
                array('Entry processes',$na,'Requires a permitted provider-reported account limit.','Hosting account'),
                array('Disk I/O',$io,'Short interval delta of reported cgroup device counters. Stacked devices may overlap.','Current cgroup'),
                array('IOPS',$iops,'Operations per second; not a provider limit.','Current cgroup')));
            self::foot('Read-only. No shell access. Native readings may refer to a host, VM or container; the hosting-account allocation is not verified.');
            break;
        case 'system':
            self::head($id,'Scope',$scope);
            self::gauges($s,'Compute resources','Live compute gauges · disk from detailed snapshot',array($gauges[0],$gauges[1],array('Swap',$swap,'bytes','Visible OS'),$gauges[2]));
            $up=isset($s['uptime'])?self::num($s['uptime']/3600,1).' '.self::t('hours'):$na;
            self::detail('processor','Processor and load','cpu',array(array('Allocation',$allocation),array('Load average',$load)),array(
                array('CPU utilization',$cpuTxt,'Two short counter samples; not a load average.',self::scope($cpu,'Visible OS / cgroup')),
                array('CPU allocation',$allocation,'Visible logical CPU count or local cgroup quota, not an account plan.',$allocationScope),
                array('Load average',$load,'System workload averages over 1, 5 and 15 minutes.','Visible OS'),
                array('Uptime',$up,'Kernel-reported elapsed time, not website uptime.','Visible OS')),true);
            self::detail('memory','Memory and PHP','activity',array(array('Memory',$memTxt),array('PHP limit',$php)),array(
                array('Memory reading',$memTxt,'Visible OS total minus available memory, or current cgroup usage and local limit; not an account memory allowance.',self::scope($mem,'Visible OS / cgroup')),
                array('Swap',$swapTxt,'Zero total means not configured, not an unknown measurement.','Visible OS'),
                array('PHP memory limit',$php,'Maximum configured memory per request; -1 means no PHP limit.','PHP runtime'),
                array('PHP peak memory',isset($s['php_peak'])?self::bytes($s['php_peak']):$na,'Peak allocator usage observed during this request, not the site total.','WordPress request')));
            break;
        case 'storage':
            self::head($id,'Account storage quotas',self::t('Not collected'));
            ?><div class="wpi-infra-split"><?php self::gauges($s,'Storage capacity','Separate filesystem and account scopes',array($gauges[2],$gauges[3]));
            self::listPanel('Capacity sources','Native filesystem readings',array(
                array('Filesystem capacity',isset($disk['limit'])?self::bytes($disk['limit']):$na,'Mounted filesystem'),
                array('Available bytes',isset($disk['limit'],$disk['used'])?self::bytes($disk['limit']-$disk['used']):$na,'Reported available to PHP'),
                array('Unavailable capacity',isset($disk['used'])?self::bytes($disk['used']):$na,'Capacity minus available bytes; may include reservations'),
                array('Account disk quota',$na,'Hosting account · not collected'),array('Account inode quota',$na,'Hosting account · not collected'),
                array('Filesystem inode count',$na,'Mounted filesystem · not collected')),'Filesystem capacity is not the storage allowance in your hosting plan.');
            ?></div><?php
            $survey=$s['survey']??null;
            $labels=array('uploads'=>'Media uploads','backups'=>'Recognized backups (Updraft)','plugins'=>'Plugins','cache'=>'File caches','themes'=>'Themes','logs'=>'Recognized debug log','core_admin'=>'WordPress admin files','core_includes'=>'WordPress includes');
            ?><section class="panel wpi-infra-list" id="wpi-infra-storage-survey" data-survey-time="<?php self::e($survey?($s['time']??''):''); ?>"><div class="wpi-infra-section-head"><h3><?php self::e(self::t('WordPress storage breakdown')); ?></h3><p><?php self::e($survey?self::t('Last manual survey:').' '.($s['time']??''):self::t('Bounded inventory · separate from host quota')); ?></p></div>
                <?php if($survey && !empty($survey['categories'])):
                    $max=1; foreach($survey['categories'] as $r) $max=max($max,$r['bytes']);
                    foreach($labels as $key=>$name): $r=$survey['categories'][$key]??null;
                        $valid=$r&&$r['state']!=='not_measured'; $v=$valid?$r['bytes']:0; ?>
                        <div class="wpi-infra-bar-row"><div><span><?php self::e(self::t($name)); ?></span><strong><?php self::e($valid?self::bytes($v).($r['state']==='partial'?' · '.self::t('Partial'):''):$na); ?></strong></div><svg viewBox="0 0 1000 8" preserveAspectRatio="none" aria-hidden="true"><rect width="1000" height="8" class="wpi-infra-bar-track"/><?php if($valid&&$v>0): ?><rect width="<?php self::e(number_format(1000*$v/$max,2,'.','')); ?>" height="8" class="wpi-infra-bar-fill"/><?php endif; ?></svg></div>
                    <?php endforeach; ?><p class="wpi-infra-note"><?php self::e(sprintf(self::t('%s regular files observed; %s entries examined.'),self::num($survey['files']),self::num($survey['entries']))); ?> <?php self::e(self::t($survey['partial']?'Partial survey. Additional files may exist.':'Only the listed readable roots are included.')); ?></p>
                <?php else: ?><div class="wpi-infra-empty"><?php self::e(self::t($survey&&!empty($survey['restricted'])?'Shared multisite directories are excluded.':'No storage survey collected. Measure selected WordPress directories on demand.')); ?></div><?php endif; ?>
                <p class="wpi-infra-note"><?php self::e(self::t('Logical file sizes only, not allocated disk blocks. No symlink traversal, file contents, or account-wide inode claims. Database storage is available separately in Database diagnostics. The survey is not repeated by live refresh.')); ?></p>
                <?php if($s): ?><button type="submit" class="wpi-infra-secondary" form="wpi-infra-refresh" name="wpi_infra_action" value="storage"><?php self::e(self::t('Measure storage')); ?></button><?php endif; ?>
            </section><?php
            self::detail('inode','Inode usage and limits','disk',array(array('Used / limit',$na),array('Source',self::t('Not collected'))),array(
                array('Account inode utilization',$na,'Not collected; requires an authoritative account-level inode source.','Hosting account'),
                array('Account inode limit',$na,'Not collected; a full account inode allowance can prevent updates even with free bytes.','Hosting account'),
                array('Filesystem inode utilization',$na,'Not collected; filesystem inode counters would be separate from account inode limits.','Mounted filesystem'),
                array('WordPress file inventory',$survey&&empty($survey['restricted'])?self::num($survey['files']).' '.self::t('files observed'):$na,'Last manual survey; a bounded file count is not an authoritative inode quota.','WordPress installation')));
            break;
        case 'limits':
            self::head($id,'Account resource limits',self::t('Not collected'));
            self::detail('limits-cpu','Native CPU and memory','cpu',array(array($allocationLabel,$allocation),array(self::scope($mem,'Visible OS / cgroup').' memory',$memTxt)),array(
                array('Logical CPUs',isset($s['cores'])?self::num($s['cores']):$na,'Logical processors visible to the runtime; not an account quota.','Visible OS'),
                array('Physical memory',self::metric($s,$s['memory']??null),'Used versus total visible RAM.','Visible OS'),
                array('Local CPU quota',isset($cgCpu['limit'])?self::num($cgCpu['limit'],2).' '.self::t('cores'):$na,'Reported cgroup quota; ancestor or provider constraints may be stricter.','Current cgroup'),
                array('Cgroup memory',self::metric($s,$cgMem),'Reported current usage and local memory limit.','Current cgroup'),
                array('Throttled periods',isset($s['throttles'])?self::num($s['throttles']):$na,'Cumulative cgroup counter, not a fault count for the last day.','Current cgroup')),true);
            self::detail('limits-process','Concurrent processes','activity',array(array('Entry processes',$na),array('Tasks',self::metric($s,$pids,'count'))),array(
                array('Entry processes',$na,'Concurrent entries reported by the hosting provider.','Hosting account'),
                array('Cgroup tasks',self::metric($s,$pids,'count'),'PIDs controller counts tasks, not necessarily distinct processes.','Current cgroup')));
            self::detail('limits-io','Storage throughput','disk',array(array('Disk I/O',$io),array('IOPS',$iops)),array(
                array('Disk I/O',$io,'Short interval cgroup counter delta; stacked devices may overlap.','Current cgroup'),
                array('IOPS',$iops,'Observed operations per second, not provider allocation.','Current cgroup'),
                array('Account I/O limits',$na,'Provider-reported limit requires an authorized source.','Hosting account')));
            self::detail('limits-faults','Resource-limit faults','alert',array(array('Period',$na),array('Faults',$na)),array(
                array('Account faults',$na,'No provider fault history collected.','Hosting account')));
            self::foot('Only visible native limits and counters are shown. Provider account CPU, memory, process and throughput allowances and fault history are not collected.');
            break;
        case 'cache':
            self::head($id,'Read-only service monitoring',self::t('Configured services'));
            self::cacheWorkspace($s,$cache,$redisService,$memcachedService);
            self::detail('object-cache','WordPress object cache','database',array(array('External cache',$ext),array('Connection',$backend)),array(
                array('External object cache',$ext,'WordPress reports an external cache integration, not connectivity.','WordPress'),
                array('Object-cache drop-in',self::bool($s,$cache['dropin']??null,'Present','Not present'),'Presence does not prove a running service.','WordPress'),
                array('PhpRedis extension',self::bool($s,$cache['redis']??null,'Loaded','Not loaded'),'Client availability does not establish server availability.','PHP runtime'),
                array('Predis class',self::bool($s,$cache['predis']??null,'Loaded','Not loaded'),'A loaded client class is evidence of client availability only.','PHP runtime'),
                array('Recognized active integrations',$integration,'Known active plugin identities are clues, not a verified cache backend.','WordPress'),
                array('Service connection',$backend,'The service cards verify independent authorized connections; they do not prove which backend WordPress uses.','Configured service')));
            self::detail('other-cache','Other cache technologies','database',array(array('Memcached',self::bool($s,$cache['memcached']??null,'Client loaded','Client not loaded')),array('APCu',self::bool($s,$cache['apcu']??null,'Loaded','Not loaded'))),array(
                array('Memcached extension',self::bool($s,$cache['memcached']??null,'Loaded','Not loaded'),'Client extension only; see independent service card.','PHP runtime'),
                array('Memcache extension',self::bool($s,$cache['memcache']??null,'Loaded','Not loaded'),'No server connection verified.','PHP runtime'),
                array('APCu memory',self::metric($s,$cache['apcu_memory']??null),'Only permitted shared-memory statistics, no cache keys.','APCu instance'),
                array('APCu entries',isset($cache['apcu_entries'])?self::num($cache['apcu_entries']):$na,'Reported count, not site-specific.','APCu instance'),
                array('Page cache',$backend,'Integration and externally observed cache behavior require separate evidence.','Website')));
            ?><p class="wpi-infra-foot"><a href="<?php echo esc_url(admin_url('admin.php?page=wp-internals&wpi_view=settings&wpi_settings_category=integrations')); ?>"><?php self::e(self::t('Configure connections in Settings → Integrations')); ?></a></p><?php
            self::foot('Service statistics refresh with detailed snapshots, not compute-only live samples. A successful Settings test does not enable monitoring; use Save integrations and Refresh information.','info');
            self::foot('Instance statistics may include other workloads. No caching engine, cache flushing, service configuration or installation.','shield');
            break;
        case 'network':
            self::head($id,'Scope',$scope);
            self::detail('runtime','Web server and runtime','server',array(array('Platform',$platform),array('PHP',self::text($s,$s['php']??null))),array(
                array('Web server',self::text($s,$s['web']??null),'Software reported for this request.','Web runtime'),
                array('PHP version',self::text($s,$s['php']??null),'Current PHP runtime.','PHP'),
                array('PHP handler',self::text($s,$s['sapi']??null),'Server API reported by PHP.','PHP'),
                array('Hosting environment',$platform,'Visible OS and optional cgroup, not inferred hosting plan.','Host / container')),true);
            self::detail('network','Network counters','network',array(array('Receive',$rx),array('Send',$tx)),array(
                array('Network receive rate',$rx,'Short interval aggregate of visible non-loopback interfaces; virtual interfaces may overlap.','Visible network namespace'),
                array('Network send rate',$tx,'Not website-specific; no interface identities retained.','Visible network namespace'),
                array('Account bandwidth quota',$na,'Requires a permitted account-level source.','Hosting account')));
            self::detail('services','Service visibility','shield',array(array('Database',$s?self::t('WordPress running'):$na),array('Cache',$backend)),array(
                array('Database',$s?self::t('WordPress running'):$na,'No extra database connectivity test in this module.','WordPress'),
                array('Object cache',$backend,'No arbitrary network probing.','Configured service'),
                array('Other services',$backend,'No broad port scanning.','Host')));
            break;
        case 'history':
            self::head($id,'Monitoring',self::t('Session only'));
            ?><section class="panel wpi-infra-list"><div class="wpi-infra-section-head"><h3><?php self::e(self::t('Resource trend')); ?></h3><p id="wpi-infra-history-count"><?php self::e(self::t('No saved history')); ?></p></div>
            <div id="wpi-infra-history"><div class="wpi-infra-empty"><?php self::e(self::t('Enable live view to see a short trend from actual readings. No history is stored on the server.')); ?></div></div>
            <p class="wpi-infra-note"><?php self::e(self::t('Up to 12 samples in this browser page only. Different scopes are not combined. Missing readings remain gaps. Reloading or leaving the page clears the trend.')); ?></p></section><?php
            self::listPanel('Monitoring policy','Read-only',array(array('Default mode',self::t('Live view enabled by default')),array('Live sampling',self::t('Personal duration · visible dashboard only')),array('Historical collection',self::t('No server persistence')),array('Unavailable readings',self::t('Gaps, not zero')),array('Retention',self::t('12 browser-page samples'))));
            break;
        }
    }

    public static function render(): void
    {
        $allowed=Collector::permitted(); $data=array();
        $action=$_POST['wpi_infra_action']??'';
        $selected=$_POST['wpi_infra_section']??'overview';
        if (!is_string($selected)||!isset(self::SECTIONS[$selected])) $selected='overview';
        if ($allowed && ($_SERVER['REQUEST_METHOD']??'')==='POST' && in_array($action,array('refresh','storage'),true)) {
            check_admin_referer('wpi_infra_snapshot','wpi_infra_nonce');
            try { $data=Collector::collect($action==='storage'); } catch (\Throwable $error) { $data=array(); }
            if ($action==='storage') $selected='storage';
        }
        self::workspace($data,$selected,$allowed,$allowed?InfrastructureSettings::read():InfrastructureSettings::defaults());
    }

    /** Public rendering helper also used by isolated fixture tests; no request-driven data injection. */
    public static function workspace(array $data,string $selected='overview',bool $allowed=true,array $prefs=array()): void
    {
        $prefs=InfrastructureSettings::normalize($prefs);
        self::$missingOpen=$prefs['missing_open'];
        ?><section class="panel wpi-infra-header" aria-labelledby="wpi-infra-heading">
        <div class="wpi-infra-head-copy"><?php self::icon('server'); ?><div><h2 id="wpi-infra-heading"><?php self::e(self::t('Infrastructure')); ?></h2><p class="wpi-muted"><?php self::e(self::t('Understand hosting resources, capacity and existing services.')); ?></p></div></div>
        <?php if($allowed): ?><div class="wpi-infra-controls"><form id="wpi-infra-refresh" class="wpi-infra-actions" method="post" action="<?php echo esc_url(admin_url('admin.php?page=wp-internals&wpi_view=infrastructure')); ?>" data-sample-url="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-interval="<?php self::e($prefs['interval']); ?>" data-live-default="<?php self::e($prefs['live']?'1':'0'); ?>">
        <?php wp_nonce_field('wpi_infra_snapshot','wpi_infra_nonce',false); ?><input type="hidden" name="wpi_infra_section" value="<?php self::e($selected); ?>">
        <label class="wpi-infra-live" hidden><input type="checkbox" id="wpi-infra-live"<?php if($prefs['live'])echo ' checked'; ?>><?php self::e(self::t('Live view')); ?></label>
        <details id="wpi-infra-interval" class="wpi-infra-quick-duration" hidden><summary aria-label="<?php self::e(self::t('Change refresh interval')); ?>"><span id="wpi-infra-interval-label"><?php self::e(InfrastructureSettings::durationText($prefs['interval'])); ?></span><span class="wpi-infra-chevron" aria-hidden="true"></span></summary>
            <div class="wpi-infra-quick-pop"><strong><?php self::e(self::t('Custom refresh interval')); ?></strong><?php InfrastructureSettings::duration($prefs['interval'],'wpi-infra-duration'); ?>
            <p class="wpi-infra-duration-help" id="wpi-infra-duration-help" aria-live="polite"><?php self::e(self::t('Minimum interval: 1 second')); ?></p>
            <div class="wpi-infra-picker-actions"><button type="button" class="wpi-infra-plain-button" id="wpi-infra-apply"><?php self::e(self::t('Apply')); ?></button><button type="button" class="wpi-infra-text-button" id="wpi-infra-default"><?php self::e(self::t('Restore saved default')); ?></button></div><small><?php self::e(self::t('Applies to this page only. Save permanent preferences in Settings.')); ?></small></div>
        </details>
        <button type="submit" name="wpi_infra_action" value="refresh" class="primary"><?php self::icon('refresh'); ?><?php self::e(self::t('Refresh information')); ?></button>
        <a class="wpi-infra-settings-link" href="<?php echo esc_url(admin_url('admin.php?page=wp-internals&wpi_view=settings')); ?>" aria-label="<?php self::e(self::t('Infrastructure settings')); ?>" title="<?php self::e(self::t('Infrastructure settings')); ?>"><?php self::icon('settings'); ?></a></form>
        <div class="wpi-infra-session-status"><span class="wpi-infra-status-dot" id="wpi-infra-status-dot" aria-hidden="true"></span><span id="wpi-infra-live-status" role="status"><?php self::e(self::t('Manual refresh available')); ?></span></div></div><?php endif; ?></section>
        <?php if(!$allowed): ?><section class="panel"><h3><?php self::e(self::t('Infrastructure information is restricted')); ?></h3><p><?php self::e(self::t('The Site Health capability and, on multisite, super-administrator access are required. No measurements were collected.')); ?></p></section><?php return; endif; ?>
        <fieldset class="wpi-infra-workspace"><legend class="wpi-infra-sr"><?php self::e(self::t('Select an infrastructure category')); ?></legend>
        <?php foreach(self::SECTIONS as $id=>$d): ?><input class="wpi-infra-choice" type="radio" name="wpi_infra_category" id="wpi-infra-select-<?php self::e($id); ?>" aria-controls="wpi-infra-pane-<?php self::e($id); ?>" value="<?php self::e($id); ?>"<?php if($selected===$id) echo ' checked'; ?>><?php endforeach; ?>
        <div class="wpi-infra-layout"><div class="wpi-infra-categories"><?php foreach(self::SECTIONS as $id=>$d): ?><label class="wpi-infra-category" for="wpi-infra-select-<?php self::e($id); ?>"><?php self::icon($d[2]); ?><span><strong><?php self::e(self::t($d[0])); ?></strong><small><?php self::e(self::t($d[1])); ?></small></span><span class="wpi-infra-chevron" aria-hidden="true"></span></label><?php endforeach; ?></div>
        <?php self::panes($data,$prefs); ?></div></fieldset>
        <?php self::snapshot($data); ?>
        <div class="wpi-infra-bottom"><span id="wpi-infra-fast-time"><?php self::e(self::t('Live compute sample:').' '.($data['time']??self::t('Not measured'))); ?></span><span><?php self::e(self::t('Read-only · No shell access · No stored measurements')); ?></span></div>
        <?php
    }

    private static function panes(array $data,array $prefs): void
    {
        self::$missingOpen=$prefs['missing_open'];
        ?><div class="wpi-infra-panes" id="wpi-infra-panes"><?php foreach(self::SECTIONS as $id=>$d): ?><section class="wpi-infra-pane" id="wpi-infra-pane-<?php self::e($id); ?>" aria-labelledby="wpi-infra-title-<?php self::e($id); ?>"><?php self::pane($id,$data); ?></section><?php endforeach; ?></div><?php
    }

    private static function snapshot(array $data): void
    {
        $cpu=self::cpu($data);$mem=self::mem($data);
        ?><span class="wpi-infra-snapshot" id="wpi-infra-snapshot" data-time="<?php self::e($data['time']??''); ?>" data-cpu="<?php self::e($cpu['percent']??''); ?>" data-cpu-scope="<?php self::e($cpu['scope']??''); ?>" data-memory="<?php self::e($mem['percent']??''); ?>" data-memory-scope="<?php self::e($mem['scope']??''); ?>"><?php self::e($data?self::t('Detailed snapshot:').' '.$data['time']:self::t('No snapshot loaded')); ?></span><?php
    }

    /** The dedicated admin POST returns only the approved fragments, not a full admin page. */
    public static function payload(array $data,string $mode,array $prefs): array
    {
        if (!$data||empty($data['time'])) return array();
        $result=array('mode'=>$mode,'time'=>$data['time']);
        $cpu=self::cpu($data);$mem=self::mem($data);
        $result['sample']=array('time'=>$data['time'],'cpu'=>$cpu['percent']??null,'memory'=>$mem['percent']??null,
            'cpuScope'=>$cpu['scope']??'','memoryScope'=>$mem['scope']??'');
        if($mode==='fast') {
            $result['gauges']=array();
            foreach(array('cpu'=>array('CPU',$cpu,'cpu','Visible OS / cgroup'),'memory'=>array('Memory',$mem,'bytes','Visible OS / cgroup'),'swap'=>array('Swap',$data['swap']??null,'bytes','Visible OS')) as $key=>$g) {
                ob_start();self::gauge($data,$g[0],$g[1],$g[2],$g[3]);$result['gauges'][$key]=ob_get_clean();
            }
        } else {
            ob_start();self::panes($data,$prefs);self::snapshot($data);$result['markup']=ob_get_clean();
        }
        return $result;
    }

    public static function handleSample(): void
    {
        if (!Collector::permitted()) { wp_send_json_error(array('code'=>'restricted'),403);return; }
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST') { wp_send_json_error(array('code'=>'method'),405);return; }
        check_admin_referer('wpi_infra_snapshot','wpi_infra_nonce');
        $mode=$_POST['wpi_infra_sample']??'';
        if (!in_array($mode,array('fast','full','storage'),true)) { wp_send_json_error(array('code'=>'mode'),400);return; }
        try {
            // No settings read, disk survey, cache inspection or network/I/O sampling for fast compute-only requests.
            $data=Collector::collect($mode==='storage',$mode==='fast');
            $payload=self::payload($data,$mode,$mode==='fast'?InfrastructureSettings::defaults():InfrastructureSettings::read());
            if (!$payload) { wp_send_json_error(array('code'=>'unavailable'),503);return; }
        } catch (\Throwable $e) { wp_send_json_error(array('code'=>'unavailable'),503);return; }
        wp_send_json_success($payload);
    }

}
