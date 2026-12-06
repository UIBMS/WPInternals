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
        require_once dirname(__DIR__).'/Monitoring/PhpStats.php';
        \UIBMS\WPInternals\Monitoring\PhpStats::excludeCurrent();
        require_once dirname(__DIR__).'/Diagnostics/PhpPerformance.php';
        try { $sample=\UIBMS\WPInternals\Diagnostics\PhpPerformance::collect(); }
        catch (\Throwable $e) { wp_send_json_error(array('code'=>'unavailable'),503);return; }
        wp_send_json_success(array('version'=>Menu::VERSION,'sample'=>$sample));
    }

    /** Read stored statistics and native runtime status, never record this request. */
    public static function handleReport(): void
    {
        nocache_headers();
        if(!self::permitted()){wp_send_json_error(array('code'=>'restricted'),403);return;}
        if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){wp_send_json_error(array('code'=>'method'),405);return;}
        if(count($_GET)!==2||($_GET['page']??null)!=='wp-internals'||($_GET['wpi_view']??null)!=='runtime'||!empty($_POST)){
            wp_send_json_error(array('code'=>'route'),400);return;
        }
        $nonce=$_SERVER['HTTP_X_WPI_PHP_NONCE']??null;
        if(!is_string($nonce)||!wp_verify_nonce($nonce,self::NONCE)){wp_send_json_error(array('code'=>'nonce'),403);return;}
        require_once dirname(__DIR__).'/Monitoring/PhpStats.php';
        require_once dirname(__DIR__).'/Diagnostics/PhpPerformance.php';
        \UIBMS\WPInternals\Monitoring\PhpStats::excludeCurrent();
        try{
            $report=\UIBMS\WPInternals\Monitoring\PhpStats::report();
            $runtime=\UIBMS\WPInternals\Diagnostics\PhpPerformance::collect(false);
            wp_send_json_success(array('version'=>Menu::VERSION,'report'=>$report,'runtime'=>$runtime));
        }catch(\Throwable $e){wp_send_json_error(array('code'=>'unavailable'),503);}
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
        require_once __DIR__.'/PhpTaskManager.php';
        ?>
        <div class="wpi-php-shell"><section class="wpi-php layout design-c" id="wpi-php-performance" data-interval="<?php echo esc_html($prefs['interval']); ?>" data-live-default="<?php echo esc_html($prefs['live']?'1':'0'); ?>" data-php-nonce="<?php echo esc_html($nonce); ?>" data-report-url="<?php echo esc_url(admin_url('admin.php?page=wp-internals&wpi_view=runtime')); ?>">
        <?php PhpTaskManager::render($allowed,$form); ?>
        <div class="diagnostics"><div class="section-heading"><h2><?php esc_html_e('Recorded PHP diagnostics','wp-internals'); ?></h2><small><?php echo esc_html(sprintf(__('%d / 7 recorded checks','wp-internals'),count($records))); ?></small></div>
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
