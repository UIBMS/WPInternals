<?php
namespace UIBMS\WPInternals\Admin;

if (!defined('ABSPATH')) {
    exit;
}

/** UI-001 review: presentation only, using the existing bounded findings. */
final class Dashboard
{
    private static function icon($name)
    {
        $paths = array(
            'brand' => '<path d="M3 12h4l3-7 4 14 3-7h4"/>',
            'overview' => '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/>',
            'core' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18"/>',
            'database' => '<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v7c0 1.7 3.6 3 8 3s8-1.3 8-3V5M4 12v7c0 1.7 3.6 3 8 3s8-1.3 8-3v-7"/>',
            'runtime' => '<rect x="6" y="6" width="12" height="12"/><rect x="9" y="9" width="6" height="6"/><path d="M9 2v4m6-4v4M9 18v4m6-4v4M2 9h4m-4 6h4m12-6h4m-4 6h4"/>',
            'components' => '<path d="M9 3v4m6-4v4M7 7h10v4a5 5 0 0 1-10 0zM12 16v5m-4 0h8"/>',
            'health' => '<path d="M3 12h4l3-7 4 14 3-7h4"/><rect x="2" y="2" width="20" height="20" rx="2"/>',
            'site_info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/>',
            'infrastructure' => '<rect x="3" y="4" width="18" height="7"/><rect x="3" y="13" width="18" height="7"/><path d="M7 7.5h.01M7 16.5h.01M11 7.5h6M11 16.5h6"/>',
            'automation' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18m-9 3v4l3 2"/>',
            'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3m0 14v3M2 12h3m14 0h3M5 5l2 2m10 10 2 2M5 19l2-2M17 7l2-2"/><circle cx="12" cy="12" r="8"/>',
            'findings' => '<path d="M14 3H5v18h14V8zM14 3v5h5M8 12h8M8 16h8"/>',
            'arrow' => '<path d="M4 12h15m-6-6 6 6-6 6"/>',
            'shield' => '<path d="M12 3 4 6v6c0 4 3 7 8 9 5-2 8-5 8-9V6zM9 12l2 2 4-4"/>',
            'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
            'empty' => '<circle cx="10" cy="10" r="6"/><path d="m15 15 5 5M8 10h4"/>',
            'check' => '<path d="m5 12 4 4L19 6"/>',
            'warning' => '<path d="m12 3 10 18H2zM12 9v4m0 4h.01"/>',
            'refresh' => '<path d="M20 7v5h-5M4 17v-5h5"/><path d="M5 8a8 8 0 0 1 13-3l2 3M19 16a8 8 0 0 1-13 3l-2-3"/>',
            'folder' => '<path d="M3 5h6l2 3h10v12H3zM7 12h10M7 16h6"/>',
            'lock' => '<rect x="5" y="10" width="14" height="11" rx="1"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/>',
            'shield-alert' => '<path d="M12 3 4 6v6c0 4 3 7 8 9 5-2 8-5 8-9V6zM12 8v5m0 3h.01"/>',
            'wrench' => '<path d="M14 6a5 5 0 0 0-6 6l-5 5 4 4 5-5a5 5 0 0 0 6-6l-3 3-4-4z"/>',
            'link' => '<path d="m9 15 6-6M7 17l-1 1a4 4 0 0 1-6-6l5-5a4 4 0 0 1 6 0M17 7l1-1a4 4 0 0 1 6 6l-5 5a4 4 0 0 1-6 0" transform="translate(2 2) scale(.83)"/>',
            'layers' => '<path d="m12 3 10 5-10 5L2 8zM2 12l10 5 10-5M2 16l10 5 10-5"/>',
            'users' => '<circle cx="9" cy="7" r="3"/><path d="M3 20v-3a6 6 0 0 1 12 0v3M16 4a3 3 0 0 1 0 6M18 14a5 5 0 0 1 3 5"/>',
            'network' => '<rect x="9" y="2" width="6" height="5"/><rect x="2" y="17" width="6" height="5"/><rect x="16" y="17" width="6" height="5"/><path d="M12 7v5H5v5M12 12h7v5"/>',
            'table' => '<rect x="3" y="4" width="18" height="16"/><path d="M3 9h18M3 14h18M10 9v11"/>',
            'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/>',
        );
        // Static, allowlisted artwork only; no request-controlled SVG markup.
        echo '<svg class="wpi-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ($paths[$name] ?? $paths['info']) . '</svg>';
    }

    private static function link($view)
    {
        return esc_url(admin_url('admin.php?page=wp-internals&wpi_view=' . $view));
    }

    private static function group($id)
    {
        if (strpos($id, 'components.') === 0) { return 'components'; }
        if (strpos($id, 'health.') === 0) { return 'health'; }
        if (strpos($id, 'database.') === 0) { return 'database'; }
        if (strpos($id, 'runtime.') === 0) { return 'runtime'; }
        return 'core';
    }

    private static function status($status,bool $compact=false,bool $notRun=false)
    {
        $labels = array(
            'healthy' => __('Healthy', 'wp-internals'), 'information' => __('Information', 'wp-internals'),
            'optimization' => __('Opportunity', 'wp-internals'), 'warning' => __('Needs attention', 'wp-internals'),
            'critical' => __('Critical', 'wp-internals'), 'restricted' => __('Restricted', 'wp-internals'),
            'not_verified' => __('Not verified', 'wp-internals'),
        );
        $key = isset($labels[$status]) ? $status : 'not_verified';
        $icon = $key === 'healthy' ? 'check' : (in_array($key, array('critical', 'warning', 'optimization'), true) ? 'warning' : 'info');
        $label=$notRun?__('Not checked','wp-internals'):$labels[$key];
        echo '<span class="wpi-status" data-status="' . esc_html($key) . '"'.($compact?' title="'.esc_html($label).'"':'').'>'; self::icon($icon);
        if ($compact) echo '<span class="wpi-nav-status-text">'.esc_html($label).'</span>';
        else echo esc_html($label);
        echo '</span>';
    }

    private static function title($finding)
    {
        $id = $finding['check_id'];
        if(strpos($id,'components.')===0){require_once __DIR__.'/ComponentText.php';return ComponentText::title($id);}
        if (strpos($id, 'runtime.') === 0) { return RuntimeText::title($id); }
        if (strpos($id, 'health.') === 0) { return HealthText::title($id); }
        return strpos($id, 'database.') === 0 ? DatabaseText::title($id) : CoreText::title($id);
    }

    private static function explanation($finding)
    {
        $id = $finding['check_id'];
        if(strpos($id,'components.')===0){require_once __DIR__.'/ComponentText.php';return ComponentText::description($finding);}
        $description = strpos($id, 'health.') === 0 ? HealthText::description($finding) : (strpos($id, 'runtime.') === 0 ? RuntimeText::description($finding) : (strpos($id, 'database.') === 0 ? DatabaseText::description($finding) : CoreText::description($finding['code'])));
        if ($description !== '') { return $description; }
        if ($finding['code'] === 'budget_exhausted') { return __('The diagnostic limit was reached before this check could be verified.', 'wp-internals'); }
        if ($finding['status'] === 'restricted') { return __('A required capability was unavailable. Review the environment before retrying.', 'wp-internals'); }
        return __('No verified conclusion is available for this check.', 'wp-internals');
    }

    private static function form($group, $label, $primary = true)
    {
        ?>
        <form class="wpi-action" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="wpi_run_diagnostics">
            <?php wp_nonce_field('wpi_run_diagnostics', 'wpi_nonce', false); ?>
            <button type="submit" name="wpi_group" value="<?php echo esc_html($group); ?>"<?php if ($primary) echo ' class="primary"'; ?>><?php echo esc_html($label); ?><?php self::icon('arrow'); ?></button>
        </form>
        <?php
    }

    private static function findings($records, $heading, $empty)
    {
        ?>
        <section class="panel wpi-results" aria-labelledby="wpi-results-heading">
            <header class="wpi-section-head"><div><h2 id="wpi-results-heading"><?php echo esc_html($heading); ?></h2><p class="wpi-muted"><?php esc_html_e('Latest available records, not a complete site assessment.', 'wp-internals'); ?></p></div><span class="wpi-count"><?php echo esc_html(count($records)); ?></span></header>
            <?php if (!$records) : ?>
                <div class="wpi-empty"><?php self::icon('empty'); ?><h3><?php esc_html_e('Nothing to review yet', 'wp-internals'); ?></h3><p><?php echo esc_html($empty); ?></p></div>
            <?php else : ?>
                <div class="wpi-result-list">
                    <?php foreach ($records as $finding) : ?>
                        <article class="wpi-result">
                            <div class="wpi-result-heading"><h3><?php echo esc_html(self::title($finding)); ?></h3><?php self::status($finding['status']); ?></div>
                            <p><?php echo esc_html(self::explanation($finding)); ?></p>
                            <p class="wpi-muted"><?php echo esc_html(sprintf(__('Recorded %s UTC', 'wp-internals'), $finding['measured_at'])); ?><?php if ($finding['source'] === 'wordpress_site_health') echo ' · ' . esc_html(__('WordPress Site Health','wp-internals')); ?></p>
                            <details class="wpi-measurements"><summary><?php esc_html_e('Measurements', 'wp-internals'); ?></summary>
                                <?php $measurements=EvidenceText::rows($finding); if ($measurements): ?>
                                    <dl class="wpi-evidence-list"><?php foreach ($measurements as $row): ?><div><dt><?php echo esc_html($row[0]); ?><?php if ($row[2]!==''): ?><span class="wpi-measurement-help"><?php echo esc_html($row[2]); ?></span><?php endif; ?></dt><dd><?php echo esc_html($row[1]); ?></dd></div><?php endforeach; ?></dl>
                                <?php else: ?><p class="wpi-muted"><?php esc_html_e('No interpretable measurements are recorded for this result.','wp-internals'); ?></p><?php endif; ?>
                                <details class="wpi-developer"><summary><?php esc_html_e('Developer details', 'wp-internals'); ?></summary>
                                    <dl><?php foreach (array('check_id' => __('Check', 'wp-internals'), 'code' => __('Result code', 'wp-internals'), 'source' => __('Source', 'wp-internals'), 'scope' => __('Scope', 'wp-internals'), 'confidence' => __('Confidence', 'wp-internals'), 'evidence' => __('Raw evidence', 'wp-internals')) as $key => $label) : ?>
                                        <div><dt><?php echo esc_html($label); ?></dt><dd><?php echo esc_html($finding[$key]); ?></dd></div>
                                    <?php endforeach; ?></dl>
                                </details>
                            </details>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <?php
    }


    /** UI-019: summary describes only the records currently available to this view. */
    private static function diagnosticSummary(array $records,?int $expected=null)
    {
        $attention = 0; $unverified = 0; $last = '';
        foreach ($records as $record) {
            if (in_array($record['status'],array('critical','warning','optimization'),true)) { ++$attention; }
            if (in_array($record['status'],array('not_verified','restricted'),true)) { ++$unverified; }
            if ($record['measured_at'] > $last) { $last = $record['measured_at']; }
        }
        ?>
        <section id="wpi-diagnostic-summary" class="panel wpi-diagnostic-stats" aria-label="<?php esc_html_e('Recorded diagnostic summary','wp-internals'); ?>">
            <dl>
                <div><dt><?php esc_html_e('Recorded checks','wp-internals'); ?></dt><dd><?php echo esc_html($expected===null?(string)count($records):count($records).' / '.$expected); ?></dd><dd class="wpi-diagnostic-stat-note"><?php echo esc_html($expected!==null&&$expected>count($records)?sprintf(__('%d not checked yet','wp-internals'),$expected-count($records)):__('Latest available records','wp-internals')); ?></dd></div>
                <div><dt><?php esc_html_e('Attention','wp-internals'); ?></dt><dd><?php echo esc_html($attention); ?></dd><dd class="wpi-diagnostic-stat-note"><?php esc_html_e('Issues and opportunities','wp-internals'); ?></dd></div>
                <div><dt><?php esc_html_e('Not verified / restricted','wp-internals'); ?></dt><dd><?php echo esc_html($unverified); ?></dd><dd class="wpi-diagnostic-stat-note"><?php esc_html_e('Unavailable evidence','wp-internals'); ?></dd></div>
                <div><dt><?php esc_html_e('Latest recorded','wp-internals'); ?></dt><dd class="wpi-diagnostic-date"><?php echo esc_html($last !== '' ? $last . ' UTC' : __('No recorded findings','wp-internals')); ?></dd><dd class="wpi-diagnostic-stat-note"><?php esc_html_e('Not a complete site assessment','wp-internals'); ?></dd></div>
            </dl>
        </section>
        <?php
    }

    /** Stable evidence identifiers select one observed fact; no inferred status or invented value. */
    private static function diagnosticFact(array $finding,array $rows): ?array
    {
        $keys = array(
            'core.version'=>'version','core.https'=>'both_urls_https','core.debug'=>'wp_debug',
            'core.memory'=>'php_limit_bytes','core.cron'=>'page_triggered_cron_disabled',
            'core.filesystem'=>'core_root_writable','core.dropins'=>'external_object_cache_active',
            'core.connectivity'=>'actual_connectivity','core.integrity'=>'matched',
            'core.audit_version'=>'version','core.audit_integrity'=>'matched','core.audit_installation'=>'config_file_present','core.audit_configuration'=>'environment_code','core.audit_permissions'=>'world_writable_paths','core.audit_security'=>'default_role_privileged','core.audit_vulnerabilities'=>'vulnerability_count','core.audit_cron'=>'overdue_events','core.audit_maintenance'=>'core_update_policy','core.audit_urls'=>'both_urls_https','core.audit_functionality'=>'registered_image_sizes','core.audit_roles'=>'administrator_count','core.audit_multisite'=>'multisite_enabled',
            'database.version'=>'version','database.connection'=>'round_trip_ms',
            'database.tables'=>'estimated_data_index_bytes','database.options'=>'autoload_bytes',
            'database.transients'=>'expired_markers','database.revisions'=>'revisions',
            'runtime.php_version'=>'php_version_id','runtime.lifecycle'=>'security_end',
            'runtime.memory'=>'php_memory_bytes','runtime.request_limits'=>'upload_bytes',
            'runtime.wordpress'=>'wp_version','runtime.database_advisor'=>'community_end',
        );
        $key = $keys[$finding['check_id']] ?? (strpos($finding['check_id'],'health.') === 0 ? 'native_status' : '');
        foreach ($rows as $row) {
            if ($key !== '' && $row[4] === $key) { return $row; }
        }
        return null;
    }

    private static function coreObservationSource(array $finding): string
    {
        if(($finding['measured_at']??'')===''||strpos($finding['check_id']??'','core.audit_')!==0)return '';
        $source=$finding['source']??'';
        $labels=array('wordpress_checksums'=>'Official checksum comparison','core_filesystem_survey'=>'Bounded local filesystem survey','core_security_audit'=>'Bounded stored-privilege and security survey','core_advisory_sources'=>'Advisory provider responses','wpvulnerability'=>'Advisory provider attempt');
        if(isset($labels[$source]))return __($labels[$source],'wp-internals');
        if($source==='wordpress')return strpos($finding['code']??'','core_audit_update_')===0?__('WordPress.org update-service attempt','wp-internals'):__('Local configuration snapshot','wp-internals');
        return '';
    }
    private static function diagnosticScope(array $finding): string
    {
        $labels = array('site'=>__('WordPress site','wp-internals'),'database'=>__('Database','wp-internals'),'runtime'=>__('PHP runtime','wp-internals'));
        return $labels[$finding['scope']] ?? $finding['scope'];
    }

    /** UI-020 Option B: use compact cards, preserve all recorded measurements. */
    private static function diagnosticCards(array $rows,array $finding)
    {
        $groups=DiagnosticPresentation::groups($finding['check_id'],$rows);
        if (!$groups) return;
        ?>
        <div class="panel wpi-evidence-groups"<?php if(count($groups)===3&&$finding['check_id']==='core.audit_installation') echo ' data-layout="installation"'; ?>>
            <?php foreach ($groups as $group): ?>
                <section class="wpi-evidence-card">
                    <header><h4><?php echo esc_html($group['title']); ?></h4><span class="wpi-muted"><?php echo esc_html(count($group['rows'])); ?></span></header>
                    <dl class="wpi-evidence-rows">
                        <?php foreach ($group['rows'] as $row): ?>
                            <div class="wpi-evidence-row" data-evidence-key="<?php echo esc_html($row[4]); ?>">
                                <dt><?php echo esc_html($row[0]); ?></dt>
                                <dd class="wpi-diagnostic-value" data-tone="<?php echo esc_html($row[5]); ?>"><?php if($row[5]==='positive') self::icon('check'); elseif($row[5]==='attention') self::icon('warning'); ?><span><?php echo esc_html($row[1]); ?></span></dd>
                                <?php if ($row[2]!==''): ?><dd class="wpi-evidence-note"><?php echo esc_html($row[2]); ?></dd><?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </dl>
                </section>
            <?php endforeach; ?>
        </div>
        <?php
    }

    /** Native radio selection mirrors Site Information. No JS, requests or saved preference. */
    private static function diagnosticWorkspace(array $records,$heading,$empty,bool $coreAudit=false,array $auditState=array())
    {
        // The current modules have at most nine checks. Keep every record accessible
        // through the original disclosure renderer if a future module exceeds this UI cap.
        if (!$records || count($records) > 16) { self::findings($records,$heading,$empty); return; }
        $records = array_values($records);
        $selected=0;
        if ($coreAudit && is_string($_GET['wpi_category']??null)) foreach ($records as $i=>$record) if ($record['check_id']===$_GET['wpi_category']) $selected=$i;
        ?>
        <section id="wpi-diagnostic-workspace" class="wpi-diagnostic-workspace" aria-labelledby="wpi-results-heading">
            <?php foreach ($records as $i=>$finding): ?>
                <input class="wpi-diagnostic-choice" type="radio" name="wpi_diagnostic_selection" id="wpi-diagnostic-select-<?php echo esc_html($i); ?>" aria-labelledby="wpi-diagnostic-label-<?php echo esc_html($i); ?>" aria-controls="wpi-diagnostic-pane-<?php echo esc_html($i); ?>"<?php if ($i===$selected) echo ' checked'; ?>>
            <?php endforeach; ?>
            <div class="wpi-diagnostic-layout">
                <div class="panel wpi-diagnostic-index">
                    <header class="wpi-diagnostic-index-heading"><h2 id="wpi-results-heading"><?php echo esc_html($heading); ?> <span class="wpi-count"><?php echo esc_html(count($records)); ?></span></h2></header>
                    <?php if ($coreAudit): ?><div class="wpi-diagnostic-search" hidden><label for="wpi-diagnostic-filter"><?php esc_html_e('Find a check','wp-internals'); ?></label><input id="wpi-diagnostic-filter" type="search" autocomplete="off" placeholder="<?php esc_html_e('Find a check…','wp-internals'); ?>"><p id="wpi-diagnostic-no-match" class="wpi-muted" role="status" hidden><?php esc_html_e('No matching categories. Clear the search to see all checks.','wp-internals'); ?></p></div><?php endif; ?>
                    <?php $area=''; foreach ($records as $i=>$finding): $nav=DiagnosticPresentation::nav($finding['check_id'],self::group($finding['check_id']));
                        if ($nav[0]!==''&&$nav[0]!==$area) { $area=$nav[0]; ?><h3 class="wpi-diagnostic-area"><?php echo esc_html($area); ?></h3><?php } ?>
                        <label class="wpi-diagnostic-item" data-area="<?php echo esc_html($nav[0]); ?>" for="wpi-diagnostic-select-<?php echo esc_html($i); ?>" id="wpi-diagnostic-label-<?php echo esc_html($i); ?>">
                            <span class="wpi-diagnostic-tile"><?php self::icon($nav[1]); ?></span>
                            <span class="wpi-diagnostic-item-copy"><strong><?php echo esc_html(self::title($finding)); ?></strong></span>
                            <span class="wpi-diagnostic-nav-status"><?php if ($finding['status']==='information') { self::icon('arrow'); ?><span class="wpi-nav-status-text"><?php esc_html_e('Information','wp-internals'); ?></span><?php } else { self::status($finding['status'],true,$finding['measured_at']===''); } ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div class="wpi-diagnostic-panes">
                    <?php foreach ($records as $i=>$finding):
                        $rows=DiagnosticPresentation::rows($finding);
                        $available=array_values(array_filter($rows,static function($row){return $row[3];}));
                        $unavailable=array_values(array_filter($rows,static function($row){return !$row[3];}));
                    ?>
                        <article class="wpi-result wpi-diagnostic-pane" id="wpi-diagnostic-pane-<?php echo esc_html($i); ?>" aria-labelledby="wpi-diagnostic-title-<?php echo esc_html($i); ?>">
                            <header class="panel wpi-diagnostic-selected">
                                <div class="wpi-diagnostic-heading-copy"><div class="wpi-diagnostic-heading-line"><?php self::icon(DiagnosticPresentation::nav($finding['check_id'],self::group($finding['check_id']))[1]); ?><h3 id="wpi-diagnostic-title-<?php echo esc_html($i); ?>"><?php echo esc_html(self::title($finding)); ?></h3><?php self::status($finding['status'],false,$finding['measured_at']===''); ?></div>
                                    <p class="wpi-muted wpi-diagnostic-recorded"><?php echo esc_html(self::diagnosticScope($finding)); ?> · <?php echo esc_html($finding['measured_at']!==''?sprintf(__('Recorded %s UTC','wp-internals'),$finding['measured_at']):__('Not run yet','wp-internals')); ?><?php if ($finding['source']==='wordpress_site_health') echo ' · '.esc_html(__('WordPress Site Health','wp-internals')); $observed=self::coreObservationSource($finding);if($observed!=='')echo ' · '.esc_html($observed); ?></p>
                                    <div class="wpi-diagnostic-context"><p><?php echo esc_html(self::explanation($finding)); ?></p>
                                    <?php if ($finding['check_id']==='core.connectivity' && current_user_can('view_site_health_checks')): ?><a class="wpi-text-action" href="<?php echo self::link('health'); ?>"><?php esc_html_e('Open Site Health','wp-internals'); ?><?php self::icon('arrow'); ?></a><?php endif; ?>
                                    </div>
                                </div>

                            </header>
                            <section class="wpi-diagnostic-technical" aria-label="<?php esc_html_e('Measurements','wp-internals'); ?>">
                                <header class="wpi-evidence-heading"><h3><?php esc_html_e('Measurements','wp-internals'); ?></h3><span class="wpi-muted"><?php echo esc_html(sprintf(__('%d available','wp-internals'),count($available))); ?><?php if ($unavailable) echo ' · '.esc_html(sprintf(__('%d unavailable','wp-internals'),count($unavailable))); ?></span></header>
                                <?php if ($available): self::diagnosticCards($available,$finding); else: ?><div class="panel"><p class="wpi-muted"><?php esc_html_e('No measurements available for this result.','wp-internals'); ?></p></div><?php endif; ?>
                                <div class="panel wpi-diagnostic-disclosures">
                                <?php if ($unavailable): ?>
                                    <details class="wpi-diagnostic-unavailable"><summary><?php echo esc_html(sprintf(__('Not available / not verified (%d)','wp-internals'),count($unavailable))); ?></summary><?php self::diagnosticCards($unavailable,$finding); ?></details>
                                <?php endif; ?>
                                <details class="wpi-developer"><summary><?php esc_html_e('Developer details','wp-internals'); ?></summary>
                                    <dl><?php foreach (array('check_id'=>__('Check','wp-internals'),'code'=>__('Result code','wp-internals'),'source'=>__('Source','wp-internals'),'scope'=>__('Scope','wp-internals'),'confidence'=>__('Confidence','wp-internals'),'evidence'=>__('Raw evidence','wp-internals')) as $key=>$label): ?>
                                        <div><dt><?php echo esc_html($label); ?></dt><dd><?php echo esc_html($finding[$key]); ?></dd></div>
                                    <?php endforeach; ?></dl>
                                </details>
                                <?php if ($coreAudit) { if($finding['check_id']==='core.audit_vulnerabilities')CoreAuditView::providers($auditState);CoreAuditView::links($finding); } ?>
                                </div>
                            </section>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <?php
    }

    public static function render(array $view = array('storage' => 'uninitialized', 'findings' => array()))
    {
        if (!current_user_can(Menu::CAPABILITY)) {
            wp_die(esc_html__('You are not allowed to view WP Internals.', 'wp-internals'), '', array('response' => 403));
            return;
        }
        require_once __DIR__ . '/CoreText.php';
        require_once __DIR__ . '/DatabaseText.php';
        require_once __DIR__ . '/RuntimeText.php';
        require_once __DIR__ . '/EvidenceText.php';
        require_once __DIR__ . '/DiagnosticPresentation.php';
        require_once __DIR__ . '/HealthText.php';
        $modules = array(
            'core' => array('title' => __('WordPress', 'wp-internals'), 'description' => __('Core configuration, updates and site functionality.', 'wp-internals'), 'action' => __('Run WordPress checks', 'wp-internals'), 'intro' => __('Review WordPress settings and observed configuration without changing your site.', 'wp-internals')),
            'database' => array('title' => __('Database', 'wp-internals'), 'description' => __('Storage, options, transients and revisions.', 'wp-internals'), 'action' => __('Run database checks', 'wp-internals'), 'intro' => __('Understand the database behind your site with bounded, read-only measurements.', 'wp-internals')),
            'runtime' => array('title' => __('PHP', 'wp-internals'), 'description' => __('Runtime settings, extensions and upgrade guidance.', 'wp-internals'), 'action' => __('Run PHP diagnostics', 'wp-internals'), 'intro' => __('Understand your PHP environment and plan safer software upgrades. No configuration is changed.', 'wp-internals')),
        );
        // UI-024: presentation order only; existing route keys remain unchanged.
        $navigation = array('overview' => __('Overview', 'wp-internals'), 'site_info' => __('Site information', 'wp-internals'), 'core' => $modules['core']['title'], 'components' => __('Themes & Plugins','wp-internals'), 'database' => $modules['database']['title'], 'runtime' => $modules['runtime']['title'], 'infrastructure' => __('Infrastructure', 'wp-internals'), 'health' => __('Site Health', 'wp-internals'), 'findings' => __('Findings', 'wp-internals'), 'settings' => __('Settings', 'wp-internals'));
        $navigationGroups = array(
            array(__('General','wp-internals'),array('overview','site_info')),
            array(__('Diagnostics','wp-internals'),array('core','components','database','runtime','infrastructure','health')),
            array(__('Management','wp-internals'),array('findings','settings'))
        );
        $requested = $_GET['wpi_view'] ?? 'overview';
        // Compatibility alias for existing bookmarks and earlier mail links.
        if($requested==='automation')$requested='settings';
        $active = is_string($requested) && isset($navigation[$requested]) ? $requested : 'overview';
        $storage = $view['storage'];
        // Preserve only the newest returned record per check. The storage layer remains bounded.
        $latest = array();
        foreach ($view['findings'] as $record) {
            if (!isset($latest[$record['check_id']])) { $latest[$record['check_id']] = $record; }
        }
        // Keep earlier observations accessible even after related native health tests.
        $records = array_values($latest);
        $groups = array('core' => array(), 'database' => array(), 'runtime' => array(), 'components'=>array(), 'health' => array());
        $attention = 0;
        foreach ($records as $record) {
            $groups[self::group($record['check_id'])][] = $record;
            if (in_array($record['status'], array('critical', 'warning', 'optimization'), true)) { ++$attention; }
        }
        $last = $records ? $records[0]['measured_at'] . ' UTC' : __('No recorded findings', 'wp-internals');
        ?>
        <div class="wrap wpi-wrap">
            <div id="wpi-dashboard" class="stack" data-wpi-view="<?php echo esc_html($active); ?>" data-wpi-version="<?php echo esc_html(Menu::VERSION); ?>" data-wpi-nav-nonce="<?php echo esc_html(function_exists('wp_create_nonce')?wp_create_nonce('wpi_navigation'):''); ?>" data-uibms data-theme="light" data-palette="custom" data-density="compact" data-shape="sharp" data-border="subtle" data-shadow="default" data-typography="default" data-effects="minimal" data-material="default">
                <header class="wpi-header panel">
                    <div class="wpi-identity"><span class="wpi-brand"><?php self::icon('brand'); ?></span><div><h1><?php esc_html_e('WP Internals', 'wp-internals'); ?></h1><p><?php esc_html_e('Website intelligence by UIBMS', 'wp-internals'); ?></p></div></div>
                    <div class="wpi-header-meta"><span class="wpi-version">v<?php echo esc_html(Menu::VERSION); ?></span><span class="wpi-local"><?php self::icon('shield'); ?><?php esc_html_e('Local diagnostics', 'wp-internals'); ?></span></div>
                    <details class="wpi-header-menu" data-wpi-header-menu>
                        <summary class="wpi-header-menu-summary"><span class="wpi-nav-current"><?php echo esc_html($navigation[$active]); ?></span><span class="wpi-menu-label"><?php esc_html_e('Sections','wp-internals'); ?></span><span class="wpi-menu-icon" aria-hidden="true"><span></span><span></span></span></summary>
                        <nav class="wpi-nav" aria-label="<?php esc_html_e('WP Internals sections', 'wp-internals'); ?>">
                            <?php foreach ($navigationGroups as $group) : ?>
                                <div class="wpi-nav-group">
                                    <p class="wpi-nav-group-label"><?php echo esc_html($group[0]); ?></p>
                                    <div class="wpi-nav-group-links">
                                        <?php foreach ($group[1] as $key) : ?>
                                            <a href="<?php echo self::link($key); ?>"<?php if ($key === $active) echo ' aria-current="page"'; ?>><?php self::icon($key); ?><span><?php echo esc_html($navigation[$key]); ?></span></a>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </nav>
                    </details>
                </header>
                <?php if ($storage === 'restricted') : ?><div class="wpi-notice" role="status"><?php self::icon('warning'); ?><p><?php esc_html_e('Diagnostic storage is unavailable or restricted. Missing data is not a healthy result.', 'wp-internals'); ?></p></div><?php endif; ?>
                <?php $outcome = $_GET['wpi_run'] ?? ''; if ($outcome === 'saved') : ?><div class="wpi-notice" role="status"><?php self::icon('check'); ?><p><?php esc_html_e('Diagnostic results saved. Review the session progress and latest available records below.', 'wp-internals'); ?></p></div>
                <?php elseif ($outcome === 'busy') : ?><div class="wpi-notice" role="status"><?php self::icon('clock'); ?><p><?php esc_html_e('A diagnostic request or saved scan is already active. Resume the saved scan or retry after the request finishes.', 'wp-internals'); ?></p></div>
                <?php elseif ($outcome === 'restricted') : ?><div class="wpi-notice" role="status"><?php self::icon('warning'); ?><p><?php
                    $reasons=array('session_changed'=>__('The saved scan changed. Refresh before continuing.','wp-internals'),'no_progress'=>__('The scanner made no progress in this step. Saved evidence is retained; retry once or review host limits.','wp-internals'),'working_state_missing'=>__('Required working data is missing. Earlier reports remain intact.','wp-internals'),'capability'=>__('Required diagnostic permissions are unavailable.','wp-internals'));
                    $reason=$_GET['wpi_reason']??'';
                    echo esc_html(is_string($reason)&&isset($reasons[$reason])?$reasons[$reason]:__('Results could not be saved. Check storage availability or permissions.','wp-internals')); ?></p></div><?php endif; ?>
                <?php if ($active === 'overview') : ?>
                    <section class="panel wpi-hero" aria-labelledby="wpi-overview-heading">
                        <div class="wpi-hero-copy"><span class="wpi-eyebrow"><?php esc_html_e('YOUR WEBSITE AT A GLANCE', 'wp-internals'); ?></span><h2 id="wpi-overview-heading"><?php esc_html_e('Know your website better.', 'wp-internals'); ?></h2>
                            <p class="wpi-intro"><?php esc_html_e('Understand what is working, what needs attention and where to start. You decide when to run a check.', 'wp-internals'); ?></p>
                            <?php self::form('core_audit_quick', __('Run WordPress quick check', 'wp-internals')); ?>
                            <p class="wpi-footnote"><?php self::icon('shield'); ?><?php esc_html_e('Automatic diagnostics are optional; no automatic repairs or setting changes.', 'wp-internals'); ?></p>
                        </div>
                        <aside class="wpi-overview-state" aria-label="<?php esc_html_e('Recent diagnostic activity', 'wp-internals'); ?>">
                            <span class="wpi-eyebrow"><?php esc_html_e('RECENT ACTIVITY', 'wp-internals'); ?></span>
                            <?php if (!$records) : ?>
                                <span class="wpi-state-icon"><?php self::icon('empty'); ?></span><h3><?php echo esc_html($storage === 'uninitialized' ? __('Not yet analyzed', 'wp-internals') : ($storage === 'restricted' ? __('Records unavailable', 'wp-internals') : __('No recent records', 'wp-internals'))); ?></h3><p><?php echo esc_html($storage === 'uninitialized' ? __('Run your first check to start collecting evidence.', 'wp-internals') : ($storage === 'restricted' ? __('Check storage availability before interpreting diagnostic results.', 'wp-internals') : __('Run a check to collect or refresh your findings.', 'wp-internals'))); ?></p>
                            <?php else : ?>
                                <div class="wpi-metrics"><div><strong><?php echo esc_html(count($records)); ?></strong><span><?php esc_html_e('Recent checks', 'wp-internals'); ?></span></div><div><strong><?php echo esc_html($attention); ?></strong><span><?php esc_html_e('Needs review', 'wp-internals'); ?></span></div></div>
                                <p><?php esc_html_e('Counts reflect the latest available records only.', 'wp-internals'); ?></p><a class="wpi-text-action" href="<?php echo self::link('findings'); ?>"><?php esc_html_e('Review findings', 'wp-internals'); ?><?php self::icon('arrow'); ?></a>
                            <?php endif; ?>
                        </aside>
                    </section>
                    <section aria-labelledby="wpi-areas-heading" class="wpi-section"><header class="wpi-section-head"><div><h2 id="wpi-areas-heading"><?php esc_html_e('Explore your site', 'wp-internals'); ?></h2><p class="wpi-muted"><?php esc_html_e('Choose an area to see its checks and results.', 'wp-internals'); ?></p></div></header>
                        <div class="wpi-module-grid">
                            <?php foreach ($modules as $key => $module) : ?><article class="panel wpi-module"><div class="wpi-module-top"><span class="wpi-module-icon"><?php self::icon($key); ?></span><span class="wpi-small-label"><?php echo esc_html($groups[$key] ? sprintf(__('%d recent checks', 'wp-internals'), count($groups[$key])) : ($storage === 'uninitialized' ? __('Not checked yet', 'wp-internals') : __('No recent records', 'wp-internals'))); ?></span></div><h3><?php echo esc_html($module['title']); ?></h3><p><?php echo esc_html($module['description']); ?></p><a class="wpi-module-link" href="<?php echo self::link($key); ?>"><?php echo esc_html(sprintf(__('Explore %s', 'wp-internals'), $module['title'])); ?><?php self::icon('arrow'); ?></a></article><?php endforeach; ?>
                        </div>
                    </section>
                    <section class="wpi-module-grid" aria-label="<?php esc_html_e('Native WordPress information','wp-internals'); ?>">
                        <article class="panel wpi-module"><div class="wpi-module-top"><span class="wpi-module-icon"><?php self::icon('health'); ?></span><span class="wpi-small-label"><?php echo esc_html(sprintf(__('%d recent checks','wp-internals'),count($groups['health']))); ?></span></div><h3><?php esc_html_e('Site Health','wp-internals'); ?></h3><p><?php esc_html_e('Verify REST API, loopback and other native WordPress checks.','wp-internals'); ?></p><a class="wpi-module-link" href="<?php echo self::link('health'); ?>"><?php esc_html_e('Explore Site Health','wp-internals'); ?><?php self::icon('arrow'); ?></a></article>
                        <article class="panel wpi-module"><div class="wpi-module-top"><span class="wpi-module-icon"><?php self::icon('site_info'); ?></span></div><h3><?php esc_html_e('Site information','wp-internals'); ?></h3><p><?php esc_html_e('Review native WordPress, server, database, themes, plugins and media information.','wp-internals'); ?></p><a class="wpi-module-link" href="<?php echo self::link('site_info'); ?>"><?php esc_html_e('View site information','wp-internals'); ?><?php self::icon('arrow'); ?></a></article>
                        <article class="panel wpi-module"><div class="wpi-module-top"><span class="wpi-module-icon"><?php self::icon('infrastructure'); ?></span></div><h3><?php esc_html_e('Infrastructure','wp-internals'); ?></h3><p><?php esc_html_e('Observe permitted hosting resource measurements and existing cache services.','wp-internals'); ?></p><a class="wpi-module-link" href="<?php echo self::link('infrastructure'); ?>"><?php esc_html_e('View infrastructure','wp-internals'); ?><?php self::icon('arrow'); ?></a></article>
                    </section>
                    <section class="panel wpi-environment" aria-labelledby="wpi-environment-heading"><header class="wpi-section-head"><div><h2 id="wpi-environment-heading"><?php esc_html_e('Your environment', 'wp-internals'); ?></h2><p class="wpi-muted"><?php esc_html_e('Reported software versions, not compatibility assessments.', 'wp-internals'); ?></p></div></header><dl class="wpi-environment-grid"><div><dt><?php esc_html_e('WordPress', 'wp-internals'); ?></dt><dd><?php echo esc_html(get_bloginfo('version')); ?></dd></div><div><dt><?php esc_html_e('PHP', 'wp-internals'); ?></dt><dd><?php echo esc_html(PHP_VERSION); ?></dd></div><div><dt><?php esc_html_e('Latest finding', 'wp-internals'); ?></dt><dd class="wpi-last"><?php echo esc_html($last); ?></dd></div></dl></section>
                <?php elseif ($active === 'components') : require_once __DIR__ . '/Components.php'; Components::render(); ?>
                <?php elseif ($active === 'site_info') : require_once __DIR__ . '/SiteInformation.php'; SiteInformation::render(); ?>
                <?php elseif ($active === 'infrastructure') : require_once __DIR__ . '/Infrastructure.php'; Infrastructure::render(); ?>
                <?php elseif ($active === 'settings') : require_once __DIR__ . '/Settings.php'; Settings::render(); ?>
                <?php elseif ($active === 'health') : $cached=HealthText::cachedSummary(); ?>
                    <section class="panel wpi-module-hero"><div class="wpi-module-intro"><span class="wpi-module-icon"><?php self::icon('health'); ?></span><div><h2><?php esc_html_e('Site Health','wp-internals'); ?></h2><p><?php esc_html_e('Review selected native WordPress checks without changing your site.','wp-internals'); ?></p></div></div><span class="wpi-footnote"><?php self::icon('shield'); ?><?php esc_html_e('Explicit tests only','wp-internals'); ?></span></section>
                    <?php self::diagnosticSummary($groups['health']); ?>
                    <section class="panel wpi-results" aria-labelledby="wpi-cached-health-heading"><header class="wpi-section-head"><div><h2 id="wpi-cached-health-heading"><?php esc_html_e('WordPress health summary','wp-internals'); ?></h2><p class="wpi-muted"><?php esc_html_e('Cached native Site Health counts. Collection date is unknown; these are not the results of a new scan.','wp-internals'); ?></p></div></header>
                        <?php if ($cached!==null): ?><dl class="wpi-environment-grid"><div><dt><?php esc_html_e('Good results','wp-internals'); ?></dt><dd><?php echo esc_html($cached['good']); ?></dd></div><div><dt><?php esc_html_e('Recommended improvements','wp-internals'); ?></dt><dd><?php echo esc_html($cached['recommended']); ?></dd></div><div><dt><?php esc_html_e('Critical issues','wp-internals'); ?></dt><dd><?php echo esc_html($cached['critical']); ?></dd></div></dl><?php else: ?><p class="wpi-muted"><?php esc_html_e('No readable cached summary is available. You can run individual checks below.','wp-internals'); ?></p><?php endif; ?>
                    </section>
                    <section class="wpi-results wpi-diagnostic-health" aria-labelledby="wpi-health-heading"><header class="wpi-section-head"><div><h2 id="wpi-health-heading"><?php esc_html_e('Native tests','wp-internals'); ?></h2><p class="wpi-muted"><?php esc_html_e('Run selected native WordPress tests directly here. Network checks use a short timeout and verified HTTPS; results cover only the requested test.','wp-internals'); ?></p></div><span class="wpi-module-icon"><?php self::icon('health'); ?></span></header>
                    <?php if (current_user_can('view_site_health_checks')) : ?>
                        <div class="wpi-health-actions">
                            <?php foreach (array(
                                array('health_local',__('Scheduled events and TLS capability','wp-internals'),__('Review late or missed scheduled events and local HTTPS transport capability.','wp-internals'),__('Run local checks','wp-internals')),
                                array('health_rest',__('REST API connectivity','wp-internals'),__('Send the native authenticated request to your own site.','wp-internals'),__('Test REST API','wp-internals')),
                                array('health_loopback',__('Loopback requests','wp-internals'),__('Check whether WordPress can make a request back to its own server.','wp-internals'),__('Test loopback','wp-internals')),
                                array('health_dotorg',__('WordPress.org connection','wp-internals'),__('Make one request to the official update-service host without sending login credentials.','wp-internals'),__('Test connection','wp-internals')),
                            ) as $check): ?><div class="panel"><div><h3><?php echo esc_html($check[1]); ?></h3><p class="wpi-muted"><?php echo esc_html($check[2]); ?></p></div><?php self::form($check[0],$check[3],$check[0]==='health_local'); ?></div><?php endforeach; ?>
                        </div>
                    <?php else: ?><p><?php esc_html_e('The WordPress Site Health capability is required to run these tests.','wp-internals'); ?></p><?php endif; ?>
                    <p class="wpi-muted"><?php esc_html_e('A native result is not a full-site assessment. No settings are changed by WP Internals and no third-party Site Health tests are run automatically.','wp-internals'); ?></p></section>
                    <?php self::diagnosticWorkspace($groups['health'],__('Native Site Health findings','wp-internals'),__('Choose a native check above to start.','wp-internals')); ?>
                <?php elseif ($active === 'core') : require_once __DIR__.'/CoreAuditView.php'; $prepared=CoreAuditView::prepare($groups['core']); $auditState=$view['core_audit']??array(); ?>
                    <?php CoreAuditView::controls($auditState); ?><div class="wpi-core-split"><?php CoreAuditView::session($auditState); self::diagnosticSummary($prepared['actual'],count($prepared['ordered'])); ?></div><?php self::diagnosticWorkspace($prepared['ordered'],__('Diagnostics','wp-internals'),__('Run a check to collect evidence.','wp-internals'),true,$auditState); CoreAuditView::details($auditState); CoreAuditView::legacy($prepared['legacy']); ?>
                    <?php if (current_user_can('view_site_health_checks')) : ?><a class="wpi-text-action" href="<?php echo self::link('health'); ?>"><?php esc_html_e('Run native connectivity checks in WP Internals', 'wp-internals'); ?><?php self::icon('arrow'); ?></a><?php endif; ?>
                <?php elseif (isset($modules[$active])) : $module = $modules[$active]; ?>
                    <section class="panel wpi-module-hero"><div class="wpi-module-intro"><span class="wpi-module-icon"><?php self::icon($active); ?></span><div><h2><?php echo esc_html($module['title']); ?></h2><p><?php echo esc_html($module['intro']); ?></p></div></div><?php self::form($active === 'runtime' ? 'php' : $active, $module['action']); ?></section>
                    <?php self::diagnosticSummary($groups[$active]); self::diagnosticWorkspace($groups[$active], __('Latest findings', 'wp-internals'), __('Run the check above to start reviewing this area.', 'wp-internals')); ?>
                    <?php if ($active === 'runtime') : ?>
                        <section class="panel wpi-results" aria-labelledby="wpi-upgrade-heading">
                            <header class="wpi-section-head"><div><h2 id="wpi-upgrade-heading"><?php esc_html_e('Upgrade advisor', 'wp-internals'); ?></h2><p class="wpi-muted"><?php esc_html_e('A safe path forward, not an automatic upgrade.', 'wp-internals'); ?></p></div><?php self::icon('shield'); ?></header>
                            <ol class="wpi-upgrade-steps">
                                <li><?php esc_html_e('Confirm supported PHP and database versions with your host, including any vendor security backports.', 'wp-internals'); ?></li>
                                <li><?php esc_html_e('Back up your files and database and confirm that you can restore them.', 'wp-internals'); ?></li>
                                <li><?php esc_html_e('Test compatible WordPress, plugin and theme updates on a staging copy, then test one runtime upgrade at a time.', 'wp-internals'); ?></li>
                                <li><?php esc_html_e('Verify key website functions, administration, errors and performance before applying the tested change to production. Keep a rollback plan.', 'wp-internals'); ?></li>
                            </ol>
                            <p class="wpi-muted"><?php esc_html_e('Bundled upstream reference reviewed 2026-12-03; refresh within 180 days. Recorded support assessments apply to the measurement date. The advisor does not test installed plugin/theme compatibility or patch status.', 'wp-internals'); ?></p>
                            <p class="cluster"><a href="https://www.php.net/supported-versions.php"><?php esc_html_e('PHP support dates', 'wp-internals'); ?></a><a href="https://wordpress.org/about/requirements/"><?php esc_html_e('WordPress requirements', 'wp-internals'); ?></a><a href="https://mariadb.org/about/"><?php esc_html_e('MariaDB maintenance', 'wp-internals'); ?></a><a href="https://make.wordpress.org/hosting/handbook/server-environment/"><?php esc_html_e('Hosting Handbook', 'wp-internals'); ?></a></p>
                        </section>
                    <?php endif; ?>

                <?php elseif ($active==='findings' && ($_GET['wpi_tab']??'')==='history') : require_once __DIR__.'/History.php'; History::render(); ?>
                <?php else : ?>
                    <div class="cluster" role="group" aria-label="<?php esc_html_e('Findings sections','wp-internals'); ?>"><span aria-current="page"><?php esc_html_e('Latest findings','wp-internals'); ?></span><a href="<?php echo esc_url(admin_url('admin.php?page=wp-internals&wpi_view=findings&wpi_tab=history')); ?>"><?php esc_html_e('History & changes','wp-internals'); ?></a></div>
                    <section class="panel wpi-module-hero"><div class="wpi-module-intro"><span class="wpi-module-icon"><?php self::icon('findings'); ?></span><div><h2><?php esc_html_e('Recorded findings', 'wp-internals'); ?></h2><p><?php esc_html_e('Review evidence from recent diagnostics, with technical details when you need them.', 'wp-internals'); ?></p></div></div><a class="wpi-text-action" href="<?php echo self::link('overview'); ?>"><?php esc_html_e('Explore diagnostics', 'wp-internals'); ?><?php self::icon('arrow'); ?></a></section>
                    <?php self::findings($records, __('Recent findings', 'wp-internals'), __('Choose a diagnostic area to collect your first findings.', 'wp-internals')); ?>
                <?php endif; ?>
                <?php if(in_array($active,array('core','database','runtime','health'),true)): ?><a class="wpi-text-action" href="<?php echo esc_url(admin_url('admin.php?page=wp-internals&wpi_view=findings&wpi_tab=history&wpi_area='.$active)); ?>"><?php esc_html_e('Review recorded history','wp-internals'); ?></a><?php endif; ?>
                <footer class="wpi-footer"><span><?php self::icon('shield'); ?><?php esc_html_e('WP Internals by UIBMS', 'wp-internals'); ?></span><details><summary><?php esc_html_e('About diagnostic data', 'wp-internals'); ?></summary><p><?php esc_html_e('Your first run initializes two dedicated database tables. Results stay local to this site. Up to 500 findings are retained. The latest attempt and last usable observation per check are protected from routine pruning; older history has 30-day retention. Detailed core reports use separate bounded storage. Scheduled diagnostics are opt-in and stored separately. History captures only authorized committed observations, with bounded retention and context-specific comparisons. No automatic optimizer or repairs are active.', 'wp-internals'); ?></p></details></footer>
            </div>
        </div>
        <?php
    }
}
