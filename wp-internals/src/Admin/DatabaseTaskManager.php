<?php
namespace UIBMS\WPInternals\Admin;
if(!defined('ABSPATH'))exit;

final class DatabaseTaskManager
{
    const NONCE='wpi_database_observation';
    const METRICS=array(
        'latency'=>array('Database response','ms','A simple SELECT 1 round trip, including local query overhead. Not connection establishment or average application query latency.','WordPress database connection'),
        'activity'=>array('Statements / sec','/s','Rate of client statements reported by the database server, including monitoring. Compare similar traffic periods; not an individual website query rate.','Shared database server'),
        'connections'=>array('Open connections','','Currently open connections. Compare with the server connection limit; sleeping connections are included.','Shared database server'),
        'running'=>array('Running threads','','Currently active threads; the observation itself may contribute. A sustained rise with other symptoms warrants review.','Shared database server'),
        'slow'=>array('Slow queries / min','/min','Observed rate above configured query time thresholds; individual sessions may differ. No SQL text is collected.','Shared database server'),
        'buffer'=>array('Buffer pool occupancy','%','Occupied InnoDB pages, including internal use. High occupancy alone is normal and does not indicate memory pressure.','Shared InnoDB instance'),
        'hits'=>array('Buffer pool hit ratio','%','Estimated share of logical reads served from memory during the measured interval. No logical reads means not measured.','Shared InnoDB instance'),
        'locks'=>array('Current row lock waits','','InnoDB row lock waits present at observation time. Sustained waits may delay transactions.','Shared InnoDB instance'),
        'lock_rate'=>array('Row lock waits / min','/min','Rate of new InnoDB row lock waits. It is not a count of affected website visitors.','Shared InnoDB instance'),
        'temporary'=>array('Temporary tables / min','/min','Observed server rate of internal temporary tables; may be a normal part of query execution.','Shared database server'),
        'disk_temp'=>array('Disk temporary tables / min','/min','Reported on-disk internal temporary tables. Counter coverage varies by engine and configuration.','Shared database server'),
        'errors'=>array('Failed connections / min','/min','Rate of failed connection attempts reported by the server, not specifically failures for this website.','Shared database server'),
        'read'=>array('InnoDB read rate','B/s','Reported InnoDB data read bytes per second; not total physical disk activity.','Shared InnoDB instance'),
        'write'=>array('InnoDB write rate','B/s','Reported InnoDB data written bytes per second; not total physical disk activity.','Shared InnoDB instance')
    );
    public static function permitted(): bool
    {
        return current_user_can('manage_options')&&current_user_can('view_site_health_checks')
            &&(!is_multisite()||(function_exists('is_super_admin')&&is_super_admin()));
    }
    private static function e(string $s): void {echo esc_html(__($s,'wp-internals'));}
    public static function handle(): void
    {
        nocache_headers();
        if(!self::permitted()){wp_send_json_error(array('code'=>'restricted'),403);return;}
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){wp_send_json_error(array('code'=>'method'),405);return;}
        if(count($_GET)!==2||($_GET['page']??null)!=='wp-internals'||($_GET['wpi_view']??null)!=='database'||!empty($_POST)){
            wp_send_json_error(array('code'=>'route'),400);return;
        }
        $nonce=$_SERVER['HTTP_X_WPI_DATABASE_NONCE']??null;
        if(!is_string($nonce)||!wp_verify_nonce($nonce,self::NONCE)){wp_send_json_error(array('code'=>'nonce'),403);return;}
        require_once dirname(__DIR__).'/Monitoring/PhpStats.php';
        \UIBMS\WPInternals\Monitoring\PhpStats::excludeCurrent();
        require_once dirname(__DIR__).'/Diagnostics/DatabasePerformance.php';
        global $wpdb;
        try{$sample=\UIBMS\WPInternals\Diagnostics\DatabasePerformance::collect($wpdb);}
        catch(\Throwable $e){wp_send_json_error(array('code'=>'unavailable'),503);return;}
        wp_send_json_success(array('version'=>Menu::VERSION,'sample'=>$sample));
    }
    public static function render(): void
    {
        $allowed=self::permitted()&&function_exists('wp_create_nonce');
        ?>
        <section class="panel wpi-db-monitor" id="wpi-db-monitor" data-database-nonce="<?php echo esc_html($allowed?wp_create_nonce(self::NONCE):''); ?>" data-endpoint="<?php echo esc_url(admin_url('admin.php?page=wp-internals&wpi_view=database')); ?>">
            <header class="wpi-db-head"><div><h2><?php self::e('Database Task Manager'); ?></h2><p class="wpi-muted"><?php self::e('Live read-only observations of the current database connection and permitted shared server counters.'); ?></p></div>
                <?php if($allowed): ?><div class="wpi-db-actions" hidden><button type="button" class="primary" data-db-start><?php self::e('Start monitoring'); ?></button><button type="button" data-db-stop disabled><?php self::e('Stop'); ?></button></div><?php endif; ?>
            </header>
            <?php if(!$allowed): ?><p class="wpi-muted"><?php self::e('Shared database performance observations are restricted. Recorded site diagnostics remain available.'); ?></p><?php self::close(); return; endif; ?>
            <p class="wpi-muted" role="status" data-db-state data-idle="<?php self::e('Monitoring is off.'); ?>" data-running="<?php self::e('Collecting observations…'); ?>" data-observed="<?php self::e('Latest observation'); ?>" data-partial="<?php self::e('Partial observation; some counters are unavailable.'); ?>" data-unsupported="<?php self::e('Custom database routing is not supported.'); ?>" data-unavailable="<?php self::e('Observation unavailable. Monitoring stopped.'); ?>" data-paused="<?php self::e('Paused while the page is hidden.'); ?>" data-stopped="<?php self::e('Monitoring stopped.'); ?>"><?php self::e('Monitoring is off.'); ?></p>
            <noscript><p><?php self::e('Enable JavaScript to start the optional observation workspace. Recorded diagnostics below do not require it.'); ?></p></noscript>
            <p class="wpi-muted"><?php self::e('While enabled and visible, the page requests up to three fixed read-only queries per sample, at least ten seconds apart. No persistent history, new background jobs or query contents.'); ?></p>
            <div class="wpi-db-layout">
                <div class="wpi-db-metrics" role="group" aria-label="<?php self::e('Select a database measurement'); ?>">
                    <?php foreach(self::METRICS as $id=>$row): ?><button type="button" data-db-metric="<?php echo esc_html($id); ?>" aria-pressed="<?php echo $id==='latency'?'true':'false'; ?>" disabled data-unit="<?php echo esc_html($row[1]); ?>" data-explanation="<?php self::e($row[2]); ?>" data-scope="<?php self::e($row[3]); ?>"><span><?php self::e($row[0]); ?></span><strong data-db-value>—</strong></button><?php endforeach; ?>
                </div>
                <div class="wpi-db-detail">
                    <header class="wpi-db-chart-head"><div><h3 data-db-title><?php self::e(self::METRICS['latency'][0]); ?></h3><p class="wpi-muted" data-db-scope><?php self::e(self::METRICS['latency'][3]); ?></p></div><strong data-db-current>—</strong></header>
                    <svg class="wpi-db-chart" viewBox="0 0 640 224" role="img" aria-label="<?php self::e('Selected metric observations'); ?>" data-db-chart><text x="320" y="112" text-anchor="middle" data-db-empty><?php self::e('No observations yet'); ?></text></svg>
                    <dl class="wpi-db-facts"><div><dt><?php self::e('Lowest observed'); ?></dt><dd data-db-min>—</dd></div><div><dt><?php self::e('Highest observed'); ?></dt><dd data-db-max>—</dd></div><div><dt><?php self::e('Samples in view'); ?></dt><dd data-db-count>0</dd></div></dl>
                    <p data-db-explanation><?php self::e(self::METRICS['latency'][2]); ?></p>
                    <details><summary><?php self::e('Observed values'); ?></summary><table class="wpi-db-values"><thead><tr><th scope="col"><?php self::e('Time (UTC)'); ?></th><th scope="col"><?php self::e('Value'); ?></th></tr></thead><tbody data-db-rows></tbody></table></details>
                    <details><summary><?php self::e('Database configuration and measurement coverage'); ?></summary>
                        <dl class="wpi-db-facts"><div><dt><?php self::e('Maximum server connections'); ?></dt><dd data-db-limit="max_connections">—</dd></div><div><dt><?php self::e('InnoDB buffer pool size'); ?></dt><dd data-db-limit="innodb_buffer_pool_size">—</dd></div><div><dt><?php self::e('Global slow-query threshold (seconds)'); ?></dt><dd data-db-limit="long_query_time">—</dd></div></dl>
                        <p><?php self::e('Server-wide counters include other sites, users and monitoring. Rates require comparable successive observations from the same identifiable server without a counter reset. Missing or restricted data and gaps are not zero. Host permissions, proxies and engine differences may limit coverage.'); ?></p>
                    </details>
                </div>
            </div>
        </section>
        <?php
    }
    private static function close(): void {echo '</section>';}
}
