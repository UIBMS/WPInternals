<?php
namespace UIBMS\WPInternals\Admin;
if (!defined('ABSPATH')) exit;
require_once dirname(__DIR__).'/Diagnostics/Infrastructure.php';
use UIBMS\WPInternals\Diagnostics\Infrastructure as InfrastructureCollector;

/** POL-01: an explicitly started, visible-page-only runtime observation. */
final class PhpPerformance
{
    const NONCE='wpi_php_sample';
    const GROUPS=array(
        'runtime'=>array('Runtime & security support',array('runtime.php_version','runtime.lifecycle')),
        'memory'=>array('Memory limits',array('runtime.memory')),
        'limits'=>array('Execution & request limits',array('runtime.request_limits')),
        'extensions'=>array('PHP extensions',array('runtime.extensions')),
        'wordpress'=>array('WordPress readiness',array('runtime.wordpress')),
        'advisor'=>array('Upgrade advisor',array('runtime.database_advisor'))
    );

    public static function permitted(): bool
    { return InfrastructureCollector::permitted(); }

    public static function handleSample(): void
    {
        nocache_headers();
        if (!self::permitted()) { wp_send_json_error(array('code'=>'restricted'),403);return; }
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST') { wp_send_json_error(array('code'=>'method'),405);return; }
        if (count($_GET)!==2 || ($_GET['page']??null)!=='wp-internals' || ($_GET['wpi_view']??null)!=='runtime' || !empty($_POST)) {
            wp_send_json_error(array('code'=>'route'),400);return;
        }
        $nonce=$_SERVER['HTTP_X_WPI_PHP_NONCE']??null;
        if (!is_string($nonce)||!wp_verify_nonce($nonce,self::NONCE)) { wp_send_json_error(array('code'=>'nonce'),403);return; }
        require_once dirname(__DIR__).'/Diagnostics/PhpPerformance.php';
        try { $sample=\UIBMS\WPInternals\Diagnostics\PhpPerformance::collect(); }
        catch (\Throwable $e) { wp_send_json_error(array('code'=>'unavailable'),503);return; }
        wp_send_json_success(array('version'=>Menu::VERSION,'sample'=>$sample));
    }

    private static function statusText(string $status): string
    {
        $labels=array('healthy'=>__('Healthy','wp-internals'),'information'=>__('Information','wp-internals'),
            'optimization'=>__('Opportunity','wp-internals'),'warning'=>__('Needs attention','wp-internals'),
            'critical'=>__('Critical','wp-internals'),'restricted'=>__('Restricted','wp-internals'),'not_verified'=>__('Not verified','wp-internals'));
        return $labels[$status]??__('Not verified','wp-internals');
    }

    private static function summary(array $ids,array $records): string
    {
        $parts=array();
        foreach ($ids as $id) {
            if (!isset($records[$id])) continue;
            $r=$records[$id];
            if (in_array($r['status'],array('critical','warning','optimization','restricted','not_verified'),true)) $parts[]=self::statusText($r['status']);
            $rows=DiagnosticPresentation::rows($r);
            $key=array('runtime.php_version'=>'php_version_id','runtime.lifecycle'=>'security_end','runtime.memory'=>'php_memory_bytes',
                'runtime.request_limits'=>'upload_bytes','runtime.wordpress'=>'wp_version','runtime.database_advisor'=>'version')[$id]??'';
            if ($id==='runtime.extensions') {
                $e=json_decode($r['evidence'],true);$loaded=0;$missing=0;
                foreach (\UIBMS\WPInternals\Diagnostics\RuntimeDiagnostics::EXTENSIONS as $ext) {
                    if (($e[$ext]??null)===true) ++$loaded;
                    elseif (($e[$ext]??null)===false) ++$missing;
                }
                $unknown=count(\UIBMS\WPInternals\Diagnostics\RuntimeDiagnostics::EXTENSIONS)-$loaded-$missing;
                if ($loaded+$missing>0) $parts[]=sprintf(__('%1$d loaded / %2$d not loaded','wp-internals'),$loaded,$missing);
                if ($unknown>0) $parts[]=sprintf(__('%d unverified','wp-internals'),$unknown);
            } else {
                foreach ($rows as $row) if ($row[4]===$key && $row[3]) { $parts[]=$row[1];break; }
            }
        }
        if (!$parts) return count(array_intersect($ids,array_keys($records)))?__('Recorded; review evidence','wp-internals'):__('Not checked','wp-internals');
        return implode(' · ',array_unique($parts));
    }

    private static function record(string $id,array $records,callable $status,callable $explain): void
    {
        if (!isset($records[$id])) { ?>
            <p data-php-check="<?php echo esc_html($id); ?>"><strong><?php echo esc_html(RuntimeText::title($id)); ?></strong> · <?php esc_html_e('Not checked yet','wp-internals'); ?></p>
        <?php return; }
        $r=$records[$id];$rows=DiagnosticPresentation::rows($r);
        if ($id==='runtime.extensions') {
            $e=json_decode($r['evidence'],true);
            $groups=array(array(),array(),array());
            foreach ($rows as $row) $groups[($e[$row[4]]??null)===true?0:1][]=$row;
            foreach (\UIBMS\WPInternals\Diagnostics\RuntimeDiagnostics::EXTENSIONS as $name)
                if (!is_bool($e[$name]??null)) $groups[2][]=array($name,__('Not verified','wp-internals'),__('No observation for this extension.','wp-internals'),false,$name,'unavailable');
            $rows=array_merge(...$groups);
        }
        ?>
        <article class="wpi-result php-record" data-php-check="<?php echo esc_html($id); ?>">
            <div class="record-head"><h3><?php echo esc_html(RuntimeText::title($id)); ?></h3><?php $status($r); ?></div>
            <p class="muted"><?php echo esc_html(sprintf(__('Recorded %s UTC · PHP runtime','wp-internals'),$r['measured_at'])); ?></p>
            <?php if ($rows): ?><table class="evidence"><thead><tr><th scope="col"><?php esc_html_e('Measurement','wp-internals'); ?></th><th scope="col"><?php esc_html_e('Value','wp-internals'); ?></th><th scope="col" class="explanation"><?php esc_html_e('Explanation','wp-internals'); ?></th></tr></thead><tbody>
            <?php foreach ($rows as $row): ?><tr data-evidence-key="<?php echo esc_html($row[4]); ?>"><th scope="row"><?php echo esc_html($row[0]); ?></th><td><?php echo esc_html($row[1]); ?></td><td class="explanation"><?php echo esc_html($row[2]); ?></td></tr><?php endforeach; ?>
            </tbody></table><?php else: ?><p class="muted"><?php esc_html_e('No interpretable measurements are recorded for this result.','wp-internals'); ?></p><?php endif; ?>
            <p><?php echo esc_html($explain($r)); ?></p>
            <details class="wpi-developer" id="<?php echo esc_html('wpi-php-'.str_replace('.','-',$id).'-technical'); ?>"><summary><?php esc_html_e('Developer details','wp-internals'); ?></summary><dl>
            <?php foreach (array('check_id'=>__('Check','wp-internals'),'code'=>__('Result code','wp-internals'),'source'=>__('Source','wp-internals'),'scope'=>__('Scope','wp-internals'),'confidence'=>__('Confidence','wp-internals'),'evidence'=>__('Raw evidence','wp-internals')) as $key=>$label): ?><div><dt><?php echo esc_html($label); ?></dt><dd><?php echo esc_html($r[$key]); ?></dd></div><?php endforeach; ?>
            </dl></details>
        </article><?php
    }

    public static function render(array $findings,callable $form,callable $status,callable $explain): void
    {
        require_once dirname(__DIR__).'/Diagnostics/Engine.php';
        require_once dirname(__DIR__).'/Diagnostics/Runtime.php';
        $records=array_column($findings,null,'check_id');
        $allowed=self::permitted()&&function_exists('wp_create_nonce');
        $nonce=$allowed?wp_create_nonce(self::NONCE):'';
        require_once __DIR__.'/MonitoringPreferences.php';
        $prefs=($allowed?MonitoringPreferences::read():MonitoringPreferences::defaults())['php'];
        ?>
        <div class="wpi-php-shell"><section class="wpi-php layout design-a" id="wpi-php-performance" data-interval="<?php echo esc_html($prefs['interval']); ?>" data-live-default="<?php echo esc_html($prefs['live']?'1':'0'); ?>" data-php-nonce="<?php echo esc_html($nonce); ?>" data-sample-url="<?php echo esc_url(admin_url('admin.php?page=wp-internals&wpi_view=runtime')); ?>" data-php-unavailable="<?php esc_html_e('Not available','wp-internals'); ?>" data-php-unmeasured="<?php esc_html_e('Not measured','wp-internals'); ?>" data-php-start="<?php esc_html_e('Start monitoring','wp-internals'); ?>" data-php-stop="<?php esc_html_e('Stop monitoring','wp-internals'); ?>">
        <section class="panel hero"><div class="head-copy"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="6" y="6" width="12" height="12"/><rect x="9" y="9" width="6" height="6"/><path d="M9 2v4m6-4v4M9 18v4m6-4v4M2 9h4m-4 6h4m12-6h4m-4 6h4"/></svg><div><h2><?php esc_html_e('PHP','wp-internals'); ?></h2><p><?php esc_html_e('Understand runtime performance, resource usage and configuration.','wp-internals'); ?></p></div></div><div class="hero-controls">
        <?php if ($allowed): ?><div class="select-label"><span><?php esc_html_e('Sample interval','wp-internals'); ?></span><details id="wpi-php-interval" class="wpi-infra-quick-duration">
            <summary aria-label="<?php esc_html_e('Change PHP refresh interval','wp-internals'); ?>"><span id="wpi-php-interval-label"><?php echo esc_html(MonitoringPreferences::durationText($prefs['interval'])); ?></span><span class="wpi-infra-chevron" aria-hidden="true"></span></summary>
            <div class="wpi-infra-quick-pop"><strong><?php esc_html_e('Custom refresh interval','wp-internals'); ?></strong><?php MonitoringPreferences::duration($prefs['interval'],'wpi-php-duration'); ?>
                <p class="wpi-infra-duration-help" id="wpi-php-duration-help" aria-live="polite"><?php esc_html_e('Minimum interval: 1 second','wp-internals'); ?></p>
                <div class="wpi-infra-picker-actions"><button type="button" class="wpi-infra-plain-button" id="wpi-php-apply" disabled><?php esc_html_e('Apply','wp-internals'); ?></button><button type="button" class="wpi-infra-text-button" id="wpi-php-default" disabled><?php esc_html_e('Restore saved default','wp-internals'); ?></button></div><small><?php esc_html_e('Applies to this page only. Save permanent preferences in Settings.','wp-internals'); ?></small></div>
            </details></div><button class="secondary" type="button" id="wpi-php-start" disabled aria-pressed="false"><?php esc_html_e('Start monitoring','wp-internals'); ?></button><a class="wpi-infra-settings-link" href="<?php echo esc_url(Settings::url('monitoring')); ?>" aria-label="<?php esc_html_e('Monitoring settings','wp-internals'); ?>" title="<?php esc_html_e('Monitoring settings','wp-internals'); ?>"><?php Settings::icon('settings'); ?></a><?php endif; ?>
        <?php $form(); ?></div></section>
        <p class="mock-note"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7h.01"/></svg><span id="wpi-php-state" role="status"><?php echo esc_html($allowed?__('Monitoring stopped. Start to observe local runtime activity; no results are saved.','wp-internals'):__('Live runtime measurements require host-level access and browser scripting. Recorded diagnostics remain available.','wp-internals')); ?></span></p>
        <header class="panel workspace-head"><div class="head-copy"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12h5l3-8 4 16 3-8h5"/></svg><div><h2><?php esc_html_e('Overview','wp-internals'); ?></h2><p><?php esc_html_e('PHP performance at a glance','wp-internals'); ?></p></div></div><small><?php esc_html_e('Read-only · session only','wp-internals'); ?></small></header>
        <section class="panel utilization"><div class="section-head"><div><h2><?php esc_html_e('Runtime utilization','wp-internals'); ?></h2><p><?php esc_html_e('Observed ratios, not a PHP health score','wp-internals'); ?></p></div><small id="wpi-php-snapshot"><?php esc_html_e('Not measured','wp-internals'); ?></small></div><div class="meters">
        <?php self::meter('workers'); ?>
<?php self::meter('memory'); ?>
<?php self::meter('opcache'); ?>
        </div><div class="scope-note"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7h.01"/></svg><p><?php esc_html_e('Worker activity is relative to the existing pool, not its configured maximum. PHP memory is allocated by one sampled request, not the memory of the entire pool.','wp-internals'); ?></p></div></section>
        <section class="panel facts-panel"><div class="section-head"><h2><?php esc_html_e('Runtime activity','wp-internals'); ?></h2><small><?php esc_html_e('Latest observation','wp-internals'); ?></small></div><div class="fact-grid">
        <div class="fact" data-fact="idle"><span class="muted"><?php esc_html_e('Idle workers','wp-internals'); ?></span><strong>—</strong><small><?php esc_html_e('FPM pool','wp-internals'); ?></small></div>
<div class="fact" data-fact="queue"><span class="muted"><?php esc_html_e('Queued requests','wp-internals'); ?></span><strong>—</strong><small><?php esc_html_e('FPM pool','wp-internals'); ?></small></div>
<div class="fact" data-fact="rate"><span class="muted"><?php esc_html_e('Connections / sec','wp-internals'); ?></span><strong>—</strong><small><?php esc_html_e('Observed interval','wp-internals'); ?></small></div>
<div class="fact" data-fact="elapsed"><span class="muted"><?php esc_html_e('Sampled request time','wp-internals'); ?></span><strong>—</strong><small><?php esc_html_e('Elapsed at observation','wp-internals'); ?></small></div>
<div class="fact" data-fact="peak"><span class="muted"><?php esc_html_e('Sampled peak memory','wp-internals'); ?></span><strong>—</strong><small><?php esc_html_e('PHP allocator','wp-internals'); ?></small></div>
<div class="fact" data-fact="hits"><span class="muted"><?php esc_html_e('OPcache hit ratio','wp-internals'); ?></span><strong>—</strong><small><?php esc_html_e('Cumulative, cache instance','wp-internals'); ?></small></div>
        </div></section><div class="section-heading"><h2><?php esc_html_e('Performance history','wp-internals'); ?></h2><small><?php esc_html_e('Up to 5 minutes · this browser session','wp-internals'); ?></small></div><div class="chart-grid">
        <section class="panel chart-panel" data-chart="workers"><div class="section-head"><div><h3><?php esc_html_e('Worker activity','wp-internals'); ?></h3><p><?php esc_html_e('FPM pool · count','wp-internals'); ?></p></div><strong class="chart-headline">—</strong></div><div class="chart-content"><svg class="chart" viewBox="0 0 580 205" role="img" aria-label="Worker activity"><text x="304" y="105" text-anchor="middle" class="axis"><?php esc_html_e('Not measured','wp-internals'); ?></text></svg><details class="chart-data" id="wpi-php-data-workers"><summary><?php esc_html_e('Observed values','wp-internals'); ?></summary><table><thead><tr><th scope="col"><?php esc_html_e('Time','wp-internals'); ?></th><th scope="col"><?php esc_html_e('Busy workers','wp-internals'); ?></th><th scope="col"><?php esc_html_e('Total workers','wp-internals'); ?></th></tr></thead><tbody><tr><td colspan="3"><?php esc_html_e('No samples yet','wp-internals'); ?></td></tr></tbody></table></details><div class="legend"><span><i class="swatch primary" aria-hidden="true"></i><?php esc_html_e('Busy workers','wp-internals'); ?></span><span><i class="swatch secondary" aria-hidden="true"></i><?php esc_html_e('Idle capacity within existing pool','wp-internals'); ?></span></div></div></section>
<section class="panel chart-panel" data-chart="execution"><div class="section-head"><div><h3><?php esc_html_e('Sampled request time','wp-internals'); ?></h3><p><?php esc_html_e('Admin sampling request · elapsed at observation','wp-internals'); ?></p></div><strong class="chart-headline">—</strong></div><div class="chart-content"><svg class="chart" viewBox="0 0 580 205" role="img" aria-label="Sampled request time"><text x="304" y="105" text-anchor="middle" class="axis"><?php esc_html_e('Not measured','wp-internals'); ?></text></svg><details class="chart-data" id="wpi-php-data-execution"><summary><?php esc_html_e('Observed values','wp-internals'); ?></summary><table><thead><tr><th scope="col"><?php esc_html_e('Time','wp-internals'); ?></th><th scope="col"><?php esc_html_e('Elapsed ms','wp-internals'); ?></th></tr></thead><tbody><tr><td colspan="2"><?php esc_html_e('No samples yet','wp-internals'); ?></td></tr></tbody></table></details></div></section>
<section class="panel chart-panel" data-chart="connections"><div class="section-head"><div><h3><?php esc_html_e('Connection throughput','wp-internals'); ?></h3><p><?php esc_html_e('FPM pool · interval rate','wp-internals'); ?></p></div><strong class="chart-headline">—</strong></div><div class="chart-content"><svg class="chart" viewBox="0 0 580 205" role="img" aria-label="Connection throughput"><text x="304" y="105" text-anchor="middle" class="axis"><?php esc_html_e('Not measured','wp-internals'); ?></text></svg><details class="chart-data" id="wpi-php-data-connections"><summary><?php esc_html_e('Observed values','wp-internals'); ?></summary><table><thead><tr><th scope="col"><?php esc_html_e('Time','wp-internals'); ?></th><th scope="col"><?php esc_html_e('Connections/sec','wp-internals'); ?></th></tr></thead><tbody><tr><td colspan="2"><?php esc_html_e('No samples yet','wp-internals'); ?></td></tr></tbody></table></details></div></section>
<section class="panel chart-panel" data-chart="queue"><div class="section-head"><div><h3><?php esc_html_e('Request queue','wp-internals'); ?></h3><p><?php esc_html_e('FPM pool · observed queue depth','wp-internals'); ?></p></div><strong class="chart-headline">—</strong></div><div class="chart-content"><svg class="chart" viewBox="0 0 580 205" role="img" aria-label="Request queue"><text x="304" y="105" text-anchor="middle" class="axis"><?php esc_html_e('Not measured','wp-internals'); ?></text></svg><details class="chart-data" id="wpi-php-data-queue"><summary><?php esc_html_e('Observed values','wp-internals'); ?></summary><table><thead><tr><th scope="col"><?php esc_html_e('Time','wp-internals'); ?></th><th scope="col"><?php esc_html_e('Queued requests','wp-internals'); ?></th></tr></thead><tbody><tr><td colspan="2"><?php esc_html_e('No samples yet','wp-internals'); ?></td></tr></tbody></table></details><div class="legend"><span><i class="swatch queue" aria-hidden="true"></i><?php esc_html_e('Queued requests','wp-internals'); ?></span></div></div></section>
<section class="panel chart-panel" data-chart="memory"><div class="section-head"><div><h3><?php esc_html_e('PHP memory trend','wp-internals'); ?></h3><p><?php esc_html_e('Sampled admin requests · allocation and peak','wp-internals'); ?></p></div><strong class="chart-headline">—</strong></div><div class="chart-content"><svg class="chart" viewBox="0 0 580 205" role="img" aria-label="PHP memory trend"><text x="304" y="105" text-anchor="middle" class="axis"><?php esc_html_e('Not measured','wp-internals'); ?></text></svg><details class="chart-data" id="wpi-php-data-memory"><summary><?php esc_html_e('Observed values','wp-internals'); ?></summary><table><thead><tr><th scope="col"><?php esc_html_e('Time','wp-internals'); ?></th><th scope="col"><?php esc_html_e('Allocated MiB','wp-internals'); ?></th><th scope="col"><?php esc_html_e('Peak MiB','wp-internals'); ?></th></tr></thead><tbody><tr><td colspan="3"><?php esc_html_e('No samples yet','wp-internals'); ?></td></tr></tbody></table></details><div class="legend"><span><i class="swatch primary" aria-hidden="true"></i><?php esc_html_e('Allocated memory','wp-internals'); ?></span><span><i class="swatch secondary" aria-hidden="true"></i><?php esc_html_e('Peak memory','wp-internals'); ?></span></div></div></section>
<section class="panel chart-panel" data-chart="opcache"><div class="section-head"><div><h3><?php esc_html_e('OPcache memory distribution','wp-internals'); ?></h3><p><?php esc_html_e('Cache instance · cumulative hit ratio','wp-internals'); ?></p></div><strong class="chart-headline">—</strong></div><div class="chart-content"><div class="donut-layout"><svg class="donut" viewBox="0 0 120 120" aria-hidden="true" focusable="false"><circle cx="60" cy="60" r="43" class="donut-track"/><circle cx="60" cy="60" r="43" class="donut-used" stroke-dasharray="0 270.177" transform="rotate(-90 60 60)" visibility="hidden"/><circle cx="60" cy="60" r="43" class="donut-waste" stroke-dasharray="0 270.177" transform="rotate(-90 60 60)" visibility="hidden"/><text x="60" y="58" text-anchor="middle" class="ring-text">—</text><text x="60" y="74" text-anchor="middle" class="axis"><?php esc_html_e('occupied','wp-internals'); ?></text></svg><dl class="donut-values"><div><dt><i class="swatch primary" aria-hidden="true"></i> <?php esc_html_e('Used','wp-internals'); ?></dt><dd data-op="used">—</dd></div><div><dt><i class="swatch queue" aria-hidden="true"></i> <?php esc_html_e('Wasted','wp-internals'); ?></dt><dd data-op="wasted">—</dd></div><div><dt><i class="swatch secondary" aria-hidden="true"></i> <?php esc_html_e('Free','wp-internals'); ?></dt><dd data-op="free">—</dd></div><div><dt><?php esc_html_e('Total capacity','wp-internals'); ?></dt><dd data-op="total">—</dd></div></dl></div><p class="footnote"><?php esc_html_e('Native aggregate OPcache status; shared cache instance, not this website alone.','wp-internals'); ?></p></div></section>
        </div><div class="diagnostics"><div class="section-heading"><h2><?php esc_html_e('Recorded PHP diagnostics','wp-internals'); ?></h2><small><?php echo esc_html(sprintf(__('%d / 7 recorded checks','wp-internals'),count($records))); ?></small></div>
        <?php foreach(self::GROUPS as $key=>$group): ?><details class="panel disclosure" id="<?php echo esc_html('wpi-php-'.$key); ?>"<?php if($key==='runtime')echo ' open'; ?>><summary>
        <?php self::groupIcon($key); ?><span class="disclosure-title"><?php echo esc_html(__($group[0],'wp-internals')); ?></span><span class="disclosure-summary"><?php echo esc_html(self::summary($group[1],$records)); ?></span><span class="chevron" aria-hidden="true"></span></summary><div class="disclosure-body"><?php foreach($group[1] as $id)self::record($id,$records,$status,$explain); ?>
        <?php if($key==='advisor'): ?>
        <ol class="wpi-upgrade-steps">
                                <li><?php esc_html_e('Confirm supported PHP and database versions with your host, including any vendor security backports.', 'wp-internals'); ?></li>
                                <li><?php esc_html_e('Back up your files and database and confirm that you can restore them.', 'wp-internals'); ?></li>
                                <li><?php esc_html_e('Test compatible WordPress, plugin and theme updates on a staging copy, then test one runtime upgrade at a time.', 'wp-internals'); ?></li>
                                <li><?php esc_html_e('Verify key website functions, administration, errors and performance before applying the tested change to production. Keep a rollback plan.', 'wp-internals'); ?></li>
                            </ol>
                            <p class="wpi-muted"><?php esc_html_e('Bundled upstream reference reviewed 2026-12-03; refresh within 180 days. Recorded support assessments apply to the measurement date. The advisor does not test installed plugin/theme compatibility or patch status.', 'wp-internals'); ?></p>
                            <p class="cluster"><a href="https://www.php.net/supported-versions.php"><?php esc_html_e('PHP support dates', 'wp-internals'); ?></a><a href="https://wordpress.org/about/requirements/"><?php esc_html_e('WordPress requirements', 'wp-internals'); ?></a><a href="https://mariadb.org/about/"><?php esc_html_e('MariaDB maintenance', 'wp-internals'); ?></a><a href="https://make.wordpress.org/hosting/handbook/server-environment/"><?php esc_html_e('Hosting Handbook', 'wp-internals'); ?></a></p>
        <?php endif; ?></div></details><?php endforeach; ?>
        <div class="panel related"><strong><?php esc_html_e('Related existing sections','wp-internals'); ?></strong>
            <span><a href="<?php echo esc_url(admin_url('admin.php?page=wp-internals&wpi_view=site_info')); ?>"><?php esc_html_e('Site Information → PHP','wp-internals'); ?></a><small><?php esc_html_e('Detailed configuration and extension versions','wp-internals'); ?></small></span>
            <?php if(self::permitted()): ?><span><a href="<?php echo esc_url(admin_url('admin.php?page=wp-internals&wpi_view=infrastructure')); ?>"><?php esc_html_e('Infrastructure → OPcache','wp-internals'); ?></a><small><?php esc_html_e('Cache runtime evidence','wp-internals'); ?></small></span><?php endif; ?>
            <span><a href="<?php echo esc_url(admin_url('admin.php?page=wp-internals&wpi_view=findings&wpi_tab=history&wpi_area=runtime')); ?>"><?php esc_html_e('Findings → History & changes','wp-internals'); ?></a><small><?php esc_html_e('Recorded diagnostic results','wp-internals'); ?></small></span>
        </div></div></section></div>
        <?php
    }

    private static function meter(string $key): void
    {
        $labels=array('workers'=>array('PHP workers','Existing FPM workers'),
            'memory'=>array('PHP memory','Sampled admin request'),'opcache'=>array('OPcache memory','Occupied cache capacity'));
        $item=$labels[$key]; ?>
        <div class="meter" data-meter="<?php echo esc_html($key); ?>"><svg class="ring" viewBox="0 0 120 120" aria-hidden="true" focusable="false">
        <?php for($i=0;$i<24;++$i): ?><line x1="60" y1="4" x2="60" y2="9" class="ring-tick" transform="rotate(<?php echo $i*15; ?> 60 60)"/><?php endfor; ?>
        <circle cx="60" cy="60" r="44" class="ring-track"/><circle cx="60" cy="60" r="44" class="ring-value" stroke-dasharray="0 276.460" transform="rotate(-90 60 60)" visibility="hidden"/>
        <text x="60" y="66" text-anchor="middle" class="ring-text">—</text></svg><strong><?php echo esc_html(__($item[0],'wp-internals')); ?></strong><span class="meter-value"><?php esc_html_e('Not measured','wp-internals'); ?></span><small><?php echo esc_html(__($item[1],'wp-internals')); ?></small><span class="wpi-php-sr" data-meter-description></span></div>
        <?php
    }

    private static function groupIcon(string $key): void
    {
        switch($key) {
        case 'runtime': echo '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 4 6v6c0 5 4 8 8 10 4-2 8-5 8-10V6l-8-3z"/><path d="m9 12 2 2 4-4"/></svg>';break;
        case 'memory': echo '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="7" width="18" height="10"/><path d="M6 17v3m4-3v3m4-3v3m4-3v3M7 10v4m5-4v4m5-4v4"/></svg>';break;
        case 'limits': echo '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 18a9 9 0 1 1 16 0M12 14l5-5"/><circle cx="12" cy="14" r="1"/></svg>';break;
        case 'extensions': echo '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 3 10 5-10 5L2 8l10-5zM2 12l10 5 10-5M2 16l10 5 10-5"/></svg>';break;
        case 'wordpress': echo '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18"/></svg>';break;
        case 'advisor': echo '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 4 6v6c0 5 4 8 8 10 4-2 8-5 8-10V6l-8-3z"/><path d="m9 12 2 2 4-4"/></svg>';break;
        }
    }
}
