<?php
namespace UIBMS\WPInternals\Admin;

if (!defined('ABSPATH')) { exit; }
require_once dirname(__DIR__).'/Diagnostics/CoreAudit.php';
use UIBMS\WPInternals\Diagnostics\CoreAudit;

final class CoreAuditView
{
    const REPORTS=array('core.audit_version'=>'updates','core.audit_integrity'=>'integrity','core.audit_vulnerabilities'=>'vulnerabilities','core.audit_cron'=>'cron');
    public static function prepare(array $records): array
    {
        $current=array();$legacy=array();$ordered=array();
        foreach ($records as $record) {
            if (in_array($record['check_id'],CoreAudit::CATEGORIES,true)) $current[$record['check_id']]=$record;
            else $legacy[]=$record;
        }
        foreach (CoreAudit::CATEGORIES as $id) {
            $ordered[]=$current[$id]??array('check_id'=>$id,'status'=>'not_verified','code'=>'core_audit_not_run','source'=>'wordpress','scope'=>'site','confidence'=>'unknown','evidence'=>'{}','measured_at'=>'');
        }
        return array('actual'=>array_values($current),'ordered'=>$ordered,'legacy'=>$legacy);
    }
    private static function url(array $query,string $anchor=''): string
    { return esc_url(admin_url('admin.php?'.http_build_query(array_merge(array('page'=>'wp-internals','wpi_view'=>'core'),$query),'','&',PHP_QUERY_RFC3986)).$anchor); }
    public static function phase(string $phase): string
    {
        $phases=array('quick_a'=>__('Configuration and installation','wp-internals'),'quick_b'=>__('Scheduled tasks, URLs, functionality and roles','wp-internals'),'updates'=>__('WordPress update intelligence','wp-internals'),'manifest'=>__('Fetch official checksums','wp-internals'),'hash'=>__('Compare expected core files','wp-internals'),'inventory'=>__('Inventory unexpected core files','wp-internals'),'finalize'=>__('Save integrity report','wp-internals'),'vulnerabilities'=>__('WordPress core advisories','wp-internals'),'complete'=>__('Finished','wp-internals'),'cancelled'=>__('Cancelled','wp-internals'),'invalidated'=>__('Installation version or locale changed','wp-internals'));
        return $phases[$phase]??__('Unknown scan state','wp-internals');
    }
    private static function startForm(string $id=''): void
    {
        echo '<form class="wpi-action wpi-core-action" method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        echo '<input type="hidden" name="action" value="wpi_run_diagnostics">';
        wp_nonce_field('wpi_run_diagnostics','wpi_nonce',false);
        if ($id!=='') echo '<input type="hidden" name="wpi_scan_id" value="'.esc_html($id).'">';
    }
    private static function button(string $group,string $label,bool $primary=false,bool $disabled=false): void
    {
        echo '<button type="submit" name="wpi_group" value="'.esc_html($group).'"'.($primary?' class="primary"':'').($disabled?' disabled':'').'>'.esc_html($label).'</button>';
    }
    public static function controls(array $state): void
    {
        $session=$state['session']??null;
        $phase=is_array($session)&&is_string($session['phase']??null)?$session['phase']:'';
        $active=in_array($phase,array('quick_a','quick_b','updates','manifest','hash','inventory','finalize','vulnerabilities'),true);
        $network=CoreAudit::networkAccess();
        ?>
        <section class="panel wpi-core-controls" aria-labelledby="wpi-core-controls-heading">
            <header><h2 id="wpi-core-controls-heading"><?php esc_html_e('Run WordPress diagnostics','wp-internals'); ?></h2><p class="wpi-muted"><?php esc_html_e('Read-only checks, stored locally. No checks run just by opening this page.','wp-internals'); ?></p></header>
            <div class="wpi-core-modes">
                <div><h3><?php esc_html_e('Quick check','wp-internals'); ?></h3><p class="wpi-muted"><?php esc_html_e('Eleven local categories in two bounded stages. No explicit external requests or recursive file scan.','wp-internals'); ?></p>
                    <?php self::startForm();self::button('core_audit_quick',__('Run quick check','wp-internals'),true,$active);echo '</form>'; ?>
                </div>
                <div><h3><?php esc_html_e('Deep scan','wp-internals'); ?></h3><p class="wpi-muted"><?php esc_html_e('Local checks, update query, scoped core checksums, file inventory and core advisories. Continue in bounded steps; leaving this page pauses the scan.','wp-internals'); ?></p>
                    <?php self::startForm();self::button('core_audit_deep',__('Start deep scan','wp-internals'),false,$active||!$network);echo '</form>'; ?>
                </div>
                <div><h3><?php esc_html_e('Custom check','wp-internals'); ?></h3><p class="wpi-muted"><?php esc_html_e('Choose one category. Integrity and vulnerability choices make an explicit external request.','wp-internals'); ?></p>
                    <?php self::startForm(); ?>
                    <label class="wpi-core-select-label" for="wpi-core-choice"><?php esc_html_e('Diagnostic category','wp-internals'); ?></label>
                    <select id="wpi-core-choice" name="wpi_choice"><?php foreach (CoreAudit::CATEGORIES as $id): ?><option value="<?php echo esc_html($id); ?>"><?php echo esc_html(CoreText::title($id)); ?></option><?php endforeach; ?></select>
                    <?php self::button('core_audit_custom',__('Run selected check','wp-internals'),false,$active);echo '</form>'; ?>
                </div>
            </div>
            <div class="wpi-core-extra">
                <?php self::startForm();self::button('core_audit_refresh',__('Check for updates now','wp-internals'),false,$active||!$network);echo '</form>'; ?>
                <p class="wpi-muted"><?php esc_html_e('External checks use HTTPS. WordPress.org receives the installed core version and locale (PHP version for updates); WPVulnerability receives the core version. No site content or credentials are sent by these requests. Server network metadata is visible to the destination.','wp-internals'); ?></p>
            </div>
            <?php if (!$network): ?><p class="wpi-muted"><?php esc_html_e('Installation-wide scans require a multisite super administrator. Site-level checks remain available.','wp-internals'); ?></p><?php endif; ?>
        </section>
        <?php if ($phase!==''): ?>
            <section id="wpi-core-session" class="panel wpi-core-session" aria-labelledby="wpi-core-session-heading" data-active="<?php echo $active?'1':'0'; ?>">
                <h2 id="wpi-core-session-heading"><?php esc_html_e('Last scan session','wp-internals'); ?></h2>
                <p class="wpi-core-phase"><strong><?php echo esc_html(self::phase($phase)); ?></strong></p>
                <dl class="wpi-core-progress-facts">
                    <?php foreach (array('mode'=>__('Mode','wp-internals'),'version'=>__('WordPress version','wp-internals'),'started_at'=>__('Started (UTC)','wp-internals'),'updated_at'=>__('Last saved (UTC)','wp-internals'),'completed_stages'=>__('Stages completed','wp-internals'),'unavailable_stages'=>__('Unavailable stages','wp-internals'),'inventory_entries'=>__('Inventory entries visited','wp-internals')) as $key=>$label): ?>
                        <div><dt><?php echo esc_html($label); ?></dt><dd data-core-field="<?php echo esc_html($key); ?>"><?php echo esc_html(isset($session[$key])&&is_scalar($session[$key])?$session[$key]:__('Not available','wp-internals')); ?></dd></div>
                    <?php endforeach; ?>
                </dl>
                <?php $expected=max(0,(int)($session['expected']??0));$processed=max(0,min($expected,(int)($session['processed']??0))); ?>
                <div class="wpi-core-progress" <?php if ($expected===0) echo 'hidden'; ?>>
                    <label for="wpi-core-progress-bar"><?php esc_html_e('Expected files processed','wp-internals'); ?> <span id="wpi-core-progress-label"><?php echo esc_html($processed.' / '.$expected); ?></span></label>
                    <progress id="wpi-core-progress-bar" max="<?php echo esc_html(max(1,$expected)); ?>" value="<?php echo esc_html($processed); ?>"><?php echo esc_html($processed.' / '.$expected); ?></progress>
                </div>
                <?php if ($active&&$network&&is_string($session['scan_id']??null)): ?>
                    <p class="wpi-muted"><?php esc_html_e('Progress is saved after every step. A finished scan may still contain unavailable or warning results. Cancelling leaves previous completed reports intact.','wp-internals'); ?></p>
                    <div class="wpi-core-session-actions">
                        <?php self::startForm($session['scan_id']);self::button('core_audit_continue',__('Continue next step','wp-internals'),true);echo '</form>'; ?>
                        <?php self::startForm($session['scan_id']);self::button('core_audit_cancel',__('Cancel scan','wp-internals'));echo '</form>'; ?>
                        <button type="button" id="wpi-core-auto" hidden><?php esc_html_e('Run remaining steps','wp-internals'); ?></button>
                        <button type="button" id="wpi-core-pause" hidden><?php esc_html_e('Pause','wp-internals'); ?></button>
                        <span id="wpi-core-auto-status" role="status" aria-live="polite" data-running="<?php esc_html_e('Running next bounded step…','wp-internals'); ?>" data-paused="<?php esc_html_e('Paused. Progress is saved after each completed step.','wp-internals'); ?>" data-error="<?php esc_html_e('The next step could not be confirmed. Refresh or continue manually.','wp-internals'); ?>"></span>
                    </div>
                    <p class="wpi-muted"><?php esc_html_e('You can leave and return later, or continue one step at a time.','wp-internals'); ?></p>
                <?php elseif ($phase==='invalidated'): ?><p class="wpi-muted"><?php esc_html_e('The installed version or locale changed during scanning. Start a new scan; older evidence remains dated.','wp-internals'); ?></p><?php endif; ?>
            </section>
        <?php endif;
    }
    public static function links(array $finding): void
    {
        $id=$finding['check_id'];
        if (!in_array($id,CoreAudit::CATEGORIES,true)) return;
        ?>
        <div class="wpi-core-links">
            <a href="<?php echo self::url(array('wpi_history'=>$id,'wpi_category'=>$id),'#wpi-core-history'); ?>"><?php esc_html_e('Saved check history','wp-internals'); ?></a>
            <?php if (isset(self::REPORTS[$id])): $key=self::REPORTS[$id]; ?>
                <a href="<?php echo self::url(array('wpi_detail'=>$key,'wpi_category'=>$id),'#wpi-core-report'); ?>"><?php esc_html_e('Open saved detailed report','wp-internals'); ?></a>
            <?php endif; ?>
            <?php if ($id==='core.audit_vulnerabilities'): ?><a href="https://www.wpvulnerability.com/" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Advisory source: WPVulnerability','wp-internals'); ?></a><?php endif; ?>
            <?php if ($id==='core.audit_cron'||$id==='core.audit_functionality'): ?><a href="<?php echo esc_url(admin_url('admin.php?page=wp-internals&wpi_view=health')); ?>"><?php esc_html_e('Related native Site Health tests','wp-internals'); ?></a><?php endif; ?>
        </div>
        <?php
    }
    private static function row(array $values): void
    { echo '<tr>';foreach ($values as $v) echo '<td>'.esc_html(is_scalar($v)?$v:__('Not available','wp-internals')).'</td>';echo '</tr>'; }
    private static function tableStart(array $headers): void
    { echo '<div class="wpi-core-table-scroll"><table class="wpi-core-table"><thead><tr>';foreach ($headers as $h) echo '<th scope="col">'.esc_html($h).'</th>';echo '</tr></thead><tbody>'; }
    private static function tableEnd(): void { echo '</tbody></table></div>'; }
    private static function paginate(array $rows,string $detail,string $category,string $filter): array
    {
        $requested=$_GET['wpi_page']??'1';
        $page=is_string($requested)&&preg_match('/\A[1-9]\d{0,3}\z/D',$requested)?(int)$requested:1;
        $pages=max(1,(int)ceil(count($rows)/50));$page=min($page,$pages);
        $links=array('wpi_detail'=>$detail,'wpi_category'=>$category,'wpi_filter'=>$filter);
        echo '<div class="wpi-core-pagination"><span>'.esc_html(sprintf(__('%d records · Page %d of %d','wp-internals'),count($rows),$page,$pages)).'</span>';
        if ($page>1) echo '<a href="'.self::url($links+array('wpi_page'=>$page-1),'#wpi-core-report').'">'.esc_html(__('Previous','wp-internals')).'</a>';
        if ($page<$pages) echo '<a href="'.self::url($links+array('wpi_page'=>$page+1),'#wpi-core-report').'">'.esc_html(__('Next','wp-internals')).'</a>';
        echo '</div>';
        return array_slice($rows,($page-1)*50,50,true);
    }
    private static function integrity(array $report,string $key): void
    {
        $category='core.audit_integrity';
        $filter=$_GET['wpi_filter']??'issues';
        if (!is_string($filter)||!in_array($filter,array('issues','all','matching','unexpected'),true)) $filter='issues';
        echo '<p>'.esc_html(sprintf(__('Expected files: %d; matching: %d; modified: %d; missing: %d; unverified: %d; unexpected observations: %d.','wp-internals'),$report['expected_count']??0,$report['counts']['matching']??0,$report['counts']['modified']??0,$report['counts']['missing']??0,$report['counts']['unverified']??0,$report['unexpected_total']??0)).'</p>';
        echo '<p class="wpi-muted">'.esc_html(__('Root and WordPress core directories only. Content, plugins, themes, configuration file contents and arbitrary external paths are excluded. Results are an incremental snapshot, not independent malware detection.','wp-internals')).'</p>';
        echo '<div class="wpi-core-links">';
        foreach (array('issues'=>__('Nonmatching / unverified / permissions','wp-internals'),'all'=>__('All expected results','wp-internals'),'matching'=>__('Matching','wp-internals'),'unexpected'=>__('Unexpected entries','wp-internals')) as $f=>$label) echo '<a href="'.self::url(array('wpi_detail'=>$key,'wpi_category'=>$category,'wpi_filter'=>$f),'#wpi-core-report').'"'.($filter===$f?' aria-current="true"':'').'>'.esc_html($label).'</a>';
        echo '</div>';
        $rows=array();
        if ($filter==='unexpected') $rows=is_array($report['unexpected']??null)?$report['unexpected']:array();
        elseif (is_array($report['results']??null)) { $flagged=array_fill_keys(is_array($report['world_writable']??null)?$report['world_writable']:array(),true); foreach ($report['results'] as $path=>$result) if ($filter==='all'||($filter==='matching'&&$result==='matching')||($filter==='issues'&&($result!=='matching'||isset($flagged[$path])))) $rows[$path]=$result; }
        $page=self::paginate($rows,$key,$category,$filter);
        self::tableStart(array(__('Relative core path','wp-internals'),__('Observation','wp-internals'),__('World writable','wp-internals')));
        $world=is_array($report['world_writable']??null)?array_fill_keys($report['world_writable'],true):array();
        foreach ($page as $path=>$result) self::row(array($path,$result,$filter==='unexpected'?__('Not assessed','wp-internals'):(isset($world[$path])?__('Yes','wp-internals'):__('Not flagged','wp-internals'))));
        self::tableEnd();
        if (!$rows) echo '<p class="wpi-muted">'.esc_html(__('No retained entries in this filter. Check the report completeness before drawing a conclusion.','wp-internals')).'</p>';
    }
    private static function vulnerabilities(array $report,string $key): void
    {
        $rows=is_array($report['advisories']??null)?$report['advisories']:array();
        echo '<p>'.esc_html(sprintf(__('%d advisory records reported for the stored core version.','wp-internals'),count($rows))).' ';
        echo esc_html(!empty($report['fresh'])?__('Provider timestamp within seven days.','wp-internals'):__('Provider data is stale or incomplete.','wp-internals')).'</p>';
        if (isset($report['source_updated'])&&is_int($report['source_updated'])) echo '<p class="wpi-muted">'.esc_html(sprintf(__('Provider data timestamp: %s UTC','wp-internals'),gmdate('Y-m-d H:i:s',$report['source_updated']))).'</p>';
        echo '<p class="wpi-muted">'.esc_html(__('Known version-level advisories from WPVulnerability, not proof of exploitability or compromise. No report is a security guarantee; review references and vendor patches.','wp-internals')).'</p>';
        $page=self::paginate($rows,$key,'core.audit_vulnerabilities','all');
        self::tableStart(array(__('Advisory','wp-internals'),__('CVSS','wp-internals'),__('Affected range','wp-internals'),__('References','wp-internals')));
        foreach ($page as $entry) {
            if (!is_array($entry)) continue;
            $range=trim(($entry['min_operator']??'').' '.($entry['min_version']??'').' '.($entry['max_operator']??'').' '.($entry['max_version']??''));
            $range=$range!==''?$range:__('Version-specific provider match','wp-internals');
            echo '<tr><td><strong>'.esc_html($entry['name']??'').'</strong>';
            if (is_array($entry['cves']??null)&&$entry['cves']) echo '<div>'.esc_html(implode(', ',$entry['cves'])).'</div>';
            echo '</td><td>'.esc_html($entry['score']??__('Not scored','wp-internals')).'</td><td>'.esc_html($range);
            if (($entry['unfixed']??null)===true) echo '<div>'.esc_html(__('No known fix reported','wp-internals')).'</div>';
            echo '</td><td>';
            $links=array_merge(array($entry['link']??null),is_array($entry['references']??null)?$entry['references']:array());
            foreach (array_unique(array_filter($links,'is_string')) as $url) {
                if (strpos($url,'https://')!==0) continue;
                echo '<a href="'.esc_url($url).'" target="_blank" rel="noopener noreferrer">'.esc_html(__('Advisory reference','wp-internals')).'</a> ';
            }
            echo '</td></tr>';
        }
        self::tableEnd();
    }
    public static function details(array $state): void
    {
        $key=$state['detail_key']??'';
        if (in_array($key,array('integrity','integrity_previous','vulnerabilities','vulnerabilities_previous','cron','updates'),true)) {
            $r=$state['detail']??null;
            echo '<section id="wpi-core-report" class="panel wpi-core-report"><h2>'.esc_html(__('Saved detailed report','wp-internals')).'</h2>';
            if (strpos($key,'integrity')===0||strpos($key,'vulnerabilities')===0) {
                $base=strpos($key,'integrity')===0?'integrity':'vulnerabilities';$category='core.audit_'.$base;
                echo '<div class="wpi-core-links"><a href="'.self::url(array('wpi_detail'=>$base,'wpi_category'=>$category),'#wpi-core-report').'">'.esc_html(__('Latest report','wp-internals')).'</a><a href="'.self::url(array('wpi_detail'=>$base.'_previous','wpi_category'=>$category),'#wpi-core-report').'">'.esc_html(__('Previous usable report','wp-internals')).'</a></div>';
            }
            if (!is_array($r)) echo '<p>'.esc_html(__('No readable report in this slot. Run the corresponding check explicitly.','wp-internals')).'</p>';
            else {
                if (isset($r['version'])) echo '<p class="wpi-muted">'.esc_html(sprintf(__('Recorded WordPress version: %s. Verify that it still matches your installation.','wp-internals'),$r['version'])).'</p>';
                $time=$r['completed_at']??$r['checked_at']??'';
                echo '<p class="wpi-muted">'.esc_html(sprintf(__('Recorded %s UTC','wp-internals'),$time)).'</p>';
                if (strpos($key,'integrity')===0) self::integrity($r,$key);
                elseif (strpos($key,'vulnerabilities')===0) self::vulnerabilities($r,$key);
                elseif ($key==='cron') {
                    echo '<p class="wpi-muted">'.esc_html(__('Up to 100 recognized WordPress core events are retained from the bounded inventory. Custom events are counted only; arguments and custom names are not stored. Lateness is not proof of failure.','wp-internals')).'</p>';
                    self::tableStart(array(__('Core hook','wp-internals'),__('Scheduled (UTC)','wp-internals'),__('Recurrence (seconds)','wp-internals'),__('Overdue observation','wp-internals')));
                    foreach (is_array($r['events']??null)?$r['events']:array() as $event) self::row(array($event['hook']??'',isset($event['scheduled_at'])?gmdate('Y-m-d H:i:s',(int)$event['scheduled_at']):'', $event['interval']??__('Single / unknown','wp-internals'),!empty($event['overdue'])?__('Yes','wp-internals'):__('No','wp-internals')));
                    self::tableEnd();
                } else {
                    self::tableStart(array(__('Offer type','wp-internals'),__('Reported version','wp-internals')));
                    foreach (is_array($r['offers']??null)?$r['offers']:array() as $offer) self::row(array($offer['type']??'',$offer['version']??''));
                    self::tableEnd();
                }
            }
            echo '</section>';
        }
        if (isset($state['history_key'])&&in_array($state['history_key'],CoreAudit::CATEGORIES,true)) {
            echo '<section id="wpi-core-history" class="panel wpi-core-report"><h2>'.esc_html(sprintf(__('Saved history — %s','wp-internals'),CoreText::title($state['history_key']))).'</h2><p class="wpi-muted">'.esc_html(__('Up to twenty stored results for this check, including the latest attempt and previous usable evidence. Dates are retained; old records are not fresh assessments.','wp-internals')).'</p>';
            foreach ($state['history']??array() as $record) {
                echo '<details class="wpi-core-history-row"><summary>'.esc_html($record['measured_at'].' UTC · '.$record['status']).'</summary><p>'.esc_html(CoreText::description($record['code'])).'</p>';
                self::tableStart(array(__('Measurement','wp-internals'),__('Value','wp-internals'),__('Explanation','wp-internals')));
                foreach (EvidenceText::rows($record) as $row) self::row($row);
                self::tableEnd();echo '</details>';
            }
            echo '</section>';
        }
    }
    public static function legacy(array $records): void
    {
        ?>
        <details class="panel wpi-core-legacy"><summary><?php esc_html_e('Earlier baseline checks and sampled verification','wp-internals'); ?></summary>
            <p class="wpi-muted"><?php esc_html_e('Existing records are retained; the original eight-check operation and six-file sample are available for comparison.','wp-internals'); ?></p>
            <?php self::startForm();self::button('core',__('Run original baseline','wp-internals'));echo '</form>';self::startForm();self::button('integrity',__('Verify six-file sample','wp-internals'));echo '</form>'; ?>
            <?php foreach ($records as $record): ?>
                <details class="wpi-core-history-row"><summary><?php echo esc_html(CoreText::title($record['check_id']).' · '.$record['status'].' · '.$record['measured_at'].' UTC'); ?></summary>
                    <p><?php echo esc_html(CoreText::description($record['code'])); ?></p>
                    <?php self::tableStart(array(__('Measurement','wp-internals'),__('Value','wp-internals'),__('Explanation','wp-internals')));foreach (EvidenceText::rows($record) as $row) self::row($row);self::tableEnd(); ?>
                    <p class="wpi-muted"><?php echo esc_html($record['check_id'].' · '.$record['code']); ?></p>
                </details>
            <?php endforeach; ?>
        </details>
        <?php
    }
}
