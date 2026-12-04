<?php
namespace UIBMS\WPInternals\Admin;

if (!defined('ABSPATH')) { exit; }
require_once dirname(__DIR__).'/Diagnostics/CoreAudit.php';
require_once dirname(__DIR__).'/Diagnostics/CoreIntegrityScan.php';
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
        $phases=array('quick_a'=>__('Configuration and installation','wp-internals'),'quick_b'=>__('Scheduled tasks, URLs, functionality and roles','wp-internals'),'security_audit'=>__('Security policies and stored account privileges','wp-internals'),'updates'=>__('WordPress update intelligence','wp-internals'),'manifest'=>__('Fetch official checksums','wp-internals'),'hash'=>__('Compare expected core files','wp-internals'),'inventory'=>__('Inventory unexpected core files','wp-internals'),'finalize'=>__('Save integrity report','wp-internals'),'file_survey'=>__('Core file and permission survey','wp-internals'),'file_finalize'=>__('Save file changes and permissions','wp-internals'),'vulnerabilities'=>__('WPVulnerability core advisories','wp-internals'),'vulnerability_nvd'=>__('NVD core advisory lookup','wp-internals'),'complete'=>__('Finished','wp-internals'),'cancelled'=>__('Cancelled','wp-internals'),'invalidated'=>__('Installation version or locale changed','wp-internals'));
        return $phases[$phase]??__('Unknown scan state','wp-internals');
    }
    private static function startForm(string $id=''): void
    {
        echo '<form class="wpi-action wpi-core-action" method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        echo '<input type="hidden" name="action" value="wpi_run_diagnostics">';
        wp_nonce_field('wpi_run_diagnostics','wpi_nonce',false);
        if ($id!=='') {
            echo '<input type="hidden" name="wpi_scan_id" value="'.esc_html($id).'">';
            $choice=$_GET['wpi_category']??'';
            if(is_string($choice)&&in_array($choice,CoreAudit::CATEGORIES,true))echo '<input type="hidden" name="wpi_choice" value="'.esc_html($choice).'">';
        }
    }
    private static function button(string $group,string $label,bool $primary=false,bool $disabled=false): void
    {
        echo '<button type="submit" name="wpi_group" value="'.esc_html($group).'"'.($primary?' class="primary"':'').($disabled?' disabled':'').'>'.esc_html($label).'</button>';
    }
    private static function activePhase(string $phase): bool
    {
        return in_array($phase,array('quick_a','quick_b','security_audit','updates','manifest','hash','inventory','finalize','file_survey','file_finalize','vulnerabilities','vulnerability_nvd'),true);
    }
    private static function modeName(string $mode): string
    {
        $names=array('deep'=>__('Deep scan','wp-internals'),'quick'=>__('Quick check','wp-internals'),'updates'=>__('Update check','wp-internals'),'integrity'=>__('Core integrity','wp-internals'),'permissions'=>__('Core filesystem survey','wp-internals'),'vulnerabilities'=>__('Vulnerability check','wp-internals'));
        return $names[$mode]??__('Diagnostic scan','wp-internals');
    }
    public static function controls(array $state): void
    {
        $phase=$state['session']['phase']??'';$active=self::activePhase($phase);$network=CoreAudit::networkAccess();
        ?>
        <section class="panel wpi-core-controls wpi-core-command" aria-labelledby="wpi-core-controls-heading">
            <header class="wpi-core-compact-head">
                <div><h2 id="wpi-core-controls-heading"><?php esc_html_e('WordPress Diagnostics','wp-internals'); ?></h2><p class="wpi-muted"><?php esc_html_e('Installation, integrity and configuration. Results are saved locally.','wp-internals'); ?></p></div>
                <?php if ($active): ?>
                    <p class="wpi-muted"><?php esc_html_e('A detailed scan is saved. Resume it, take the next step, or run a separate Quick check.','wp-internals'); ?></p>
                    <?php self::startForm(); ?><button type="submit" id="wpi-core-quick-paused" name="wpi_group" value="core_audit_quick"><?php esc_html_e('Quick check','wp-internals'); ?></button></form>

                <?php else: self::startForm(); ?>
                    <label class="wpi-core-select-label" for="wpi-core-mode"><?php esc_html_e('Scan mode','wp-internals'); ?></label>
                    <select id="wpi-core-mode" name="wpi_group">
                        <option value="core_audit_quick"><?php esc_html_e('Quick check','wp-internals'); ?></option>
                        <option value="core_audit_deep"<?php if(!$network)echo ' disabled'; ?>><?php esc_html_e('Deep scan','wp-internals'); ?></option>
                        <option value="core_audit_custom"><?php esc_html_e('Custom check','wp-internals'); ?></option>
                        <option value="core_audit_refresh"<?php if(!$network)echo ' disabled'; ?>><?php esc_html_e('Check for updates','wp-internals'); ?></option>
                    </select>
                    <label class="wpi-core-select-label" for="wpi-core-choice" data-core-custom><?php esc_html_e('Category','wp-internals'); ?></label>
                    <select id="wpi-core-choice" name="wpi_choice" data-core-custom><?php foreach (CoreAudit::CATEGORIES as $id): ?><option value="<?php echo esc_html($id); ?>"<?php if(!$network&&in_array($id,\UIBMS\WPInternals\Diagnostics\CoreAccess::NETWORK_CHECKS,true))echo ' disabled'; ?>><?php echo esc_html(CoreText::title($id)); ?></option><?php endforeach; ?></select>
                    <label class="wpi-core-auto-choice" id="wpi-core-auto-choice" hidden><input type="checkbox" id="wpi-core-autocontinue" checked> <?php esc_html_e('Run automatically','wp-internals'); ?></label>
                    <button class="primary" type="submit" id="wpi-core-start"><?php esc_html_e('Run check','wp-internals'); ?></button>
                    </form>
                <?php endif; ?>
            </header>
            <p class="wpi-muted wpi-core-command-note" id="wpi-core-external-note"><?php esc_html_e('External scans use WordPress.org, WPVulnerability and NVD; see privacy below.','wp-internals'); ?></p>
            <details class="wpi-core-mode-help"><summary><?php esc_html_e('Scan modes and privacy','wp-internals'); ?></summary>
                <div class="wpi-core-detailbody wpi-core-help-grid">
                    <div><strong><?php esc_html_e('Quick check','wp-internals'); ?></strong><p><?php esc_html_e('Eleven local categories in two bounded groups. No explicit external requests or recursive file scan.','wp-internals'); ?></p></div>
                    <div><strong><?php esc_html_e('Deep scan','wp-internals'); ?></strong><p><?php esc_html_e('Local checks, advanced security policies and account privileges, updates, scoped core checksums, recursive core permissions, file-change comparison and core advisories. Runs bounded steps automatically after an explicit start, or choose manual Next step. Leaving or hiding this page pauses continuation.','wp-internals'); ?></p></div>
                    <div><strong><?php esc_html_e('Custom check','wp-internals'); ?></strong><p><?php esc_html_e('Select a category. Integrity and vulnerability checks contact external services; the filesystem permissions and advanced security surveys are local.','wp-internals'); ?></p></div>
                    <div><strong><?php esc_html_e('Privacy','wp-internals'); ?></strong><p><?php esc_html_e('WordPress.org receives core version and locale (PHP version for updates). WPVulnerability and NVD receive only the core version/product identifier. Destinations see network metadata. No site content or credentials are sent. Opening the page runs no checks.','wp-internals'); ?></p></div>
                </div>
            </details>
            <?php if (!$network): ?><p class="wpi-muted"><?php esc_html_e('Installation-wide scans require a multisite super administrator. Site-level checks remain available.','wp-internals'); ?></p><?php endif; ?>
            <?php $quick=$state['quick']??null;if(is_array($quick)): ?>
                <p id="wpi-core-quick-result" class="wpi-muted" role="status"><?php
                    $qstate=$quick['state']??'incomplete';
                    $qlabels=array('complete'=>__('Finished','wp-internals'),'partial'=>__('Finished with unavailable checks','wp-internals'),'incomplete'=>__('Incomplete; retry if needed','wp-internals'),'running'=>__('Started; completion not confirmed','wp-internals'));
                    echo esc_html(sprintf(__('Last Quick check: %s · %d / %d recorded · %d unavailable · %s UTC','wp-internals'),$qlabels[$qstate]??$qlabels['incomplete'],(int)($quick['recorded']??0),(int)($quick['intended']??11),(int)($quick['unavailable']??0),$quick['updated_at']??''));
                ?></p>
            <?php endif; ?>
        </section>
        <?php
    }
    public static function session(array $state): void
    {
        $session=$state['session']??null;$phase=$session['phase']??'';if($phase==='')return;
        $active=self::activePhase($phase);$network=CoreAudit::networkAccess();
        $label=$active?__('Awaiting continuation','wp-internals'):($phase==='complete'?__('Finished','wp-internals'):($phase==='cancelled'?__('Cancelled','wp-internals'):__('Invalidated','wp-internals')));
        $expected=max(0,(int)($session['expected']??0));$processed=max(0,min($expected,(int)($session['processed']??0)));
        $totalStages=array('deep'=>!empty($session['security_plan'])?8:7,'integrity'=>2,'permissions'=>1,'vulnerabilities'=>2,'updates'=>1)[$session['mode']??'']??0;
        ?>
        <section id="wpi-core-session" class="panel wpi-core-session wpi-core-session-compact" aria-labelledby="wpi-core-session-heading" data-active="<?php echo $active?'1':'0'; ?>" data-phase="<?php echo esc_html($phase); ?>" data-saved="<?php echo esc_html($session['updated_at']??''); ?>" data-wait-seconds="<?php echo esc_html($phase==='vulnerability_nvd'?max(0,min(6,(int)($session['nvd_next_at']??0)-time())):0); ?>" data-scan-id="<?php echo esc_html($session['scan_id']??''); ?>">
            <div class="wpi-core-session-top">
                <div class="wpi-core-session-main">
                    <div class="wpi-core-session-title"><h2 id="wpi-core-session-heading"><?php echo esc_html(self::modeName((string)($session['mode']??''))); ?></h2><span id="wpi-core-state" class="wpi-core-state" data-running="<?php esc_html_e('Running','wp-internals'); ?>" data-paused="<?php esc_html_e('Awaiting continuation','wp-internals'); ?>"><?php echo esc_html($label); ?></span></div>
                    <p class="wpi-core-phase"><strong><?php echo esc_html(self::phase($phase)); ?></strong></p>
                    <div class="wpi-core-session-meta"><span><span data-core-field="completed_stages"><?php echo esc_html((int)($session['completed_stages']??0)); ?></span><?php if($totalStages>0): ?> / <?php echo esc_html($totalStages); ?><?php endif; ?> <?php esc_html_e('completed stages','wp-internals'); ?></span><span><span data-core-field="saved_steps"><?php echo esc_html((int)($session['saved_steps']??0)); ?></span> <?php esc_html_e('saved steps','wp-internals'); ?></span><span><span data-core-field="unavailable_stages"><?php echo esc_html((int)($session['unavailable_stages']??0)); ?></span> <?php esc_html_e('unavailable','wp-internals'); ?></span><span><?php esc_html_e('Saved','wp-internals'); ?> <time data-core-field="updated_at"><?php echo esc_html($session['updated_at']??''); ?></time> UTC</span></div>
                </div>
                <?php if ($active&&$network&&is_string($session['scan_id']??null)): ?>
                    <div class="wpi-core-session-actions wpi-core-resume-actions">
                        <button type="button" class="primary" id="wpi-core-auto" hidden><?php esc_html_e('Resume scan','wp-internals'); ?></button>
                        <button type="button" id="wpi-core-pause" hidden><?php esc_html_e('Pause scan','wp-internals'); ?></button>
                        <?php self::startForm($session['scan_id']);self::button('core_audit_continue',__('Next step','wp-internals'));echo '</form>'; ?>
                        <?php self::startForm($session['scan_id']);self::button('core_audit_cancel',__('Cancel scan','wp-internals'));echo '</form>'; ?>
                    </div>
                <?php endif; ?>
            </div>
            <div class="wpi-core-progress" data-progress-phase="hash"<?php if($phase!=='hash'||$expected===0)echo ' hidden'; ?>>
                <label for="wpi-core-progress-bar"><?php esc_html_e('Expected files processed','wp-internals'); ?> <span id="wpi-core-progress-label"><?php echo esc_html($processed.' / '.$expected); ?></span></label>
                <progress id="wpi-core-progress-bar" max="<?php echo esc_html(max(1,$expected)); ?>" value="<?php echo esc_html($processed); ?>"><?php echo esc_html($processed.' / '.$expected); ?></progress>
            </div>
            <p class="wpi-core-phase-metrics" data-progress-phase="inventory"<?php if($phase!=='inventory')echo ' hidden'; ?>><?php esc_html_e('Inventory entries visited:','wp-internals'); ?> <strong data-core-field="inventory_entries"><?php echo esc_html((int)($session['inventory_entries']??0)); ?></strong></p>
            <p class="wpi-core-phase-metrics" data-progress-phase="file"<?php if(!in_array($phase,array('file_survey','file_finalize'),true))echo ' hidden'; ?>><?php esc_html_e('Filesystem paths:','wp-internals'); ?> <strong data-core-field="file_entries"><?php echo esc_html((int)($session['file_entries']??0)); ?></strong> · <?php esc_html_e('Bytes read:','wp-internals'); ?> <strong data-core-field="file_bytes"><?php echo esc_html((int)($session['file_bytes']??0)); ?></strong> · <?php esc_html_e('Directories visited:','wp-internals'); ?> <strong data-core-field="file_dirs_done"><?php echo esc_html((int)($session['file_dirs_done']??0)); ?></strong></p>
            <p class="wpi-core-phase-metrics" data-progress-phase="nvd"<?php if($phase!=='vulnerability_nvd')echo ' hidden'; ?>><?php esc_html_e('NVD records:','wp-internals'); ?> <strong data-core-field="nvd_received"><?php echo esc_html((int)($session['nvd_received']??0)); ?></strong> / <span data-core-field="nvd_total"><?php echo esc_html($session['nvd_total']??'—'); ?></span> · <?php esc_html_e('Pages:','wp-internals'); ?> <span data-core-field="nvd_pages"><?php echo esc_html((int)($session['nvd_pages']??0)); ?></span></p>
            <?php if($active&&$network&&is_string($session['scan_id']??null)): ?>
                <p id="wpi-core-auto-status" class="wpi-muted" role="status" aria-live="polite" data-running="<?php esc_html_e('Running next bounded step…','wp-internals'); ?>" data-waiting="<?php esc_html_e('Waiting for the next permitted NVD request…','wp-internals'); ?>" data-paused="<?php esc_html_e('Paused. Completed steps are saved.','wp-internals'); ?>" data-error="<?php esc_html_e('Response not confirmed. Refresh to see the saved position before retrying.','wp-internals'); ?>"
                    data-busy="<?php esc_html_e('Another request is running. Progress is retained; try again after it finishes.','wp-internals'); ?>"
                    data-session-changed="<?php esc_html_e('The saved scan has changed. Refresh before continuing.','wp-internals'); ?>"
                    data-no-progress="<?php esc_html_e('The scanner made no progress in this step. Progress is retained; retry once or review the host limits.','wp-internals'); ?>"
                    data-working-state-missing="<?php esc_html_e('Required working data is missing. Previous reports are preserved; cancel and start a fresh scan if necessary.','wp-internals'); ?>"
                    data-storage-unavailable="<?php esc_html_e('The server could not save this step. Check diagnostic storage or server resource limits.','wp-internals'); ?>"
                    data-capability="<?php esc_html_e('The required permission is unavailable.','wp-internals'); ?>"
                    data-auth="<?php esc_html_e('Request rejected. Refresh to renew the WordPress session and nonce.','wp-internals'); ?>"
                    data-http="<?php esc_html_e('Unexpected HTTP response:','wp-internals'); ?>"
                    data-step="<?php esc_html_e('One step saved. Use Next step or Resume scan.','wp-internals'); ?>"><?php if($phase==='vulnerability_nvd'&&(int)($session['nvd_next_at']??0)>time())esc_html_e('Waiting for the next permitted NVD request…','wp-internals'); ?></p>
            <?php endif; ?>
            <details class="wpi-core-session-detail"><summary><?php esc_html_e('Session details','wp-internals'); ?></summary>
                <div class="wpi-core-detailbody">
                    <dl class="wpi-core-progress-facts">
                    <?php foreach (array('mode'=>__('Mode','wp-internals'),'version'=>__('WordPress version','wp-internals'),'started_at'=>__('Started (UTC)','wp-internals'),'updated_at'=>__('Last saved (UTC)','wp-internals'),'completed_stages'=>__('Stages completed','wp-internals'),'unavailable_stages'=>__('Unavailable stages','wp-internals'),'inventory_entries'=>__('Inventory entries visited','wp-internals'),'file_entries'=>__('Filesystem paths visited','wp-internals'),'file_bytes'=>__('Filesystem bytes read','wp-internals'),'nvd_pages'=>__('NVD pages read','wp-internals'),'nvd_received'=>__('NVD records read','wp-internals'),'nvd_total'=>__('NVD reported total','wp-internals')) as $key=>$name): if(strpos($key,'nvd_')===0&&$phase!=='vulnerability_nvd'&&!array_key_exists($key,$session))continue;if(strpos($key,'file_')===0&&!in_array($phase,array('file_survey','file_finalize'),true)&&!array_key_exists($key,$session))continue; ?>
                        <div><dt><?php echo esc_html($name); ?></dt><dd<?php if($key!=='mode')echo ' data-core-field="'.esc_html($key).'"'; ?>><?php echo esc_html($key==='mode'?self::modeName((string)($session[$key]??'')):(isset($session[$key])&&is_scalar($session[$key])?$session[$key]:__('Not available','wp-internals'))); ?></dd></div>
                    <?php endforeach; ?>
                    </dl>
                    <?php if ($active&&$network&&is_string($session['scan_id']??null)): ?>
                        <p><?php esc_html_e('Next step advances one bounded request, not an entire stage. Saved step counts from older releases were not recorded. Cancelling leaves previous completed reports intact. A finished scan may contain incomplete or unavailable results. The unavailable count includes incomplete observations even when a warning was recorded.','wp-internals'); ?></p>
                    <?php elseif($phase==='invalidated'): ?><p><?php esc_html_e('The installed version or locale changed. Start another scan; previous evidence remains dated.','wp-internals'); ?></p><?php endif; ?>
                </div>
            </details>
        </section>
        <?php
    }
    private static function providerReason(array $attempt): string
    {
        $labels=array(
            'invalid_envelope'=>__('Unexpected API response envelope','wp-internals'),
            'provider_error'=>__('Provider reported an API error','wp-internals'),
            'missing_product_data'=>__('No product data returned; coverage unknown','wp-internals'),
            'version_mismatch'=>__('Returned product version could not be matched','wp-internals'),
            'missing_advisory_list'=>__('Expected advisory list missing','wp-internals'),
            'null_advisory_list'=>__('The provider replied for this version but returned no advisory list. Coverage remains unverified.','wp-internals'),
            'unconfirmed_product'=>__('A null list did not identify the requested core version','wp-internals'),
            'complete'=>__('All reported NVD pages observed','wp-internals'),
            'invalid_advisory_list'=>__('Invalid advisory list type','wp-internals'),
            'record_limit'=>__('Provider record limit exceeded','wp-internals'),
            'invalid_timestamp'=>__('Missing or invalid provider timestamp','wp-internals'),
            'empty_body'=>__('Empty response body','wp-internals'),
            'invalid_json'=>__('Response was not supported JSON','wp-internals'),
            'response_limit'=>__('Response exceeded the safe size limit','wp-internals'),
            'invalid_nvd_page'=>__('NVD pagination or response format could not be validated','wp-internals'),
            'more_pages'=>__('More NVD pages remain; use a vulnerability scan to retrieve them','wp-internals'),
            'last_page'=>__('Last page observed','wp-internals'),
            'inconsistent'=>__('NVD result set changed or contained duplicate records','wp-internals'),
            'page_failed'=>__('A later NVD page was unavailable; earlier observations retained','wp-internals'),
            'page_limit'=>__('Maximum pages reached; coverage incomplete','wp-internals'),
            'storage_limit'=>__('Local report capacity reached; coverage incomplete','wp-internals')
        );
        return $labels[$attempt['reason']??'']??'';
    }
    private static function providerLabels(): array
    {
        return array('parsed'=>__('Response parsed','wp-internals'),'no_advisory_list'=>__('No advisory list returned','wp-internals'),'partial'=>__('Partial response','wp-internals'),'stale'=>__('Parsed; source timestamp stale','wp-internals'),'unreachable'=>__('Connection unavailable','wp-internals'),'http_error'=>__('HTTP error','wp-internals'),'rate_limited'=>__('Rate limited','wp-internals'),'invalid_response'=>__('Unsupported or invalid response','wp-internals'),'unsupported_version'=>__('Version not supported','wp-internals'),'not_tested'=>__('Not tested','wp-internals'));
    }
    private static function manualAdvisoryLinks(): void
    {
        ?>
        <div class="wpi-core-links" id="wpi-advisory-reference-links">
            <a href="https://www.wordfence.com/threat-intel/vulnerabilities/wordpress-core" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Wordfence core advisories','wp-internals'); ?></a>
            <a href="https://www.patchstack.com/database/wordpress/wordpress/wordpress/vulnerabilities" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Patchstack core advisories','wp-internals'); ?></a>
            <a href="https://nvd.nist.gov/vuln/search" target="_blank" rel="noopener noreferrer"><?php esc_html_e('NVD search','wp-internals'); ?></a>
            <a href="https://www.wpvulnerability.com/sources/" target="_blank" rel="noopener noreferrer"><?php esc_html_e('WPVulnerability sources','wp-internals'); ?></a>
        </div>
        <?php
    }
    public static function providers(array $state): void
    {
        if(!CoreAudit::networkAccess())return;
        $names=array('wpvulnerability'=>'WPVulnerability','nvd'=>'NIST NVD');
        $labels=self::providerLabels();
        ?>
        <details class="wpi-core-provider-details"><summary><?php esc_html_e('Advisory providers','wp-internals'); ?></summary>
            <div class="wpi-core-detailbody">
                <p><?php esc_html_e('Verify a provider from this server without advancing a scan or replacing saved findings. Only the installed core version is sent. WordPress HTTP hooks may affect the response.','wp-internals'); ?></p>
                <?php foreach($names as $provider=>$name):
                    $attempt=$state['providers'][$provider]??null;$status=$attempt['state']??'not_tested';if(!isset($labels[$status]))$status='not_tested';
                    ?>
                    <div class="wpi-core-provider" id="wpi-provider-<?php echo esc_html($provider); ?>" data-state="<?php echo esc_html($status); ?>" data-reason="<?php echo esc_html(is_array($attempt)&&self::providerReason($attempt)!==''?($attempt['reason']??''):''); ?>" data-attempt="<?php echo esc_html($attempt['attempt_id']??''); ?>">
                        <div><strong><?php echo esc_html($name); ?></strong><p><?php echo esc_html($labels[$status]); ?><?php if(isset($attempt['http_status']))echo ' · HTTP '.esc_html((int)$attempt['http_status']); ?></p>
                        <?php if(is_array($attempt)&&self::providerReason($attempt)!==''): ?><p><?php echo esc_html(self::providerReason($attempt)); ?></p><?php endif; ?>
                        <?php if(isset($attempt['received'],$attempt['total'])): ?><p class="wpi-muted"><?php echo esc_html(sprintf(__('%d / %d records observed · %d page(s)','wp-internals'),$attempt['received'],$attempt['total'],$attempt['pages']??1)); ?></p><?php endif; ?>
                        <?php if(isset($attempt['checked_at'])): ?><p class="wpi-muted"><?php echo esc_html($attempt['checked_at'].' UTC · '.($attempt['version']??__('Unknown version','wp-internals'))); ?></p><?php endif; ?></div>
                        <?php self::startForm(); ?><input type="hidden" name="wpi_choice" value="<?php echo esc_html($provider); ?>"><?php self::button('core_audit_provider_probe',__('Verify','wp-internals'));echo '</form>'; ?>
                    </div>
                <?php endforeach; ?>
                <p><?php esc_html_e('Automatic checks use only WPVulnerability and NVD. The aggregator may attribute records to Wordfence, Patchstack, WPScan, CVE, EUVD and JVN. External references open in your browser for manual verification; no feed is downloaded and no API key is required.','wp-internals'); ?></p>
                <?php self::manualAdvisoryLinks(); ?>
                <p><?php esc_html_e('This product uses data from the NVD API but is not endorsed or certified by the NVD.','wp-internals'); ?></p>
            </div>
        </details>
        <?php
    }
    public static function links(array $finding): void
    {
        $id=$finding['check_id'];
        if (!in_array($id,CoreAudit::CATEGORIES,true)) return;
        ?>
        <div class="wpi-core-links">
            <?php if (CoreAudit::networkAccess() || !in_array($id,\UIBMS\WPInternals\Diagnostics\CoreAccess::NETWORK_CHECKS,true)): ?><a href="<?php echo self::url(array('wpi_history'=>$id,'wpi_category'=>$id),'#wpi-core-history'); ?>"><?php esc_html_e('Saved check history','wp-internals'); ?></a><?php endif; ?>
            <?php if (isset(self::REPORTS[$id])&&($id==='core.audit_cron'||CoreAudit::networkAccess())): $key=self::REPORTS[$id]; ?>
                <a href="<?php echo self::url(array('wpi_detail'=>$key,'wpi_category'=>$id),'#wpi-core-report'); ?>"><?php esc_html_e('Open saved detailed report','wp-internals'); ?></a>
            <?php endif; ?>
            <?php if(in_array($id,array('core.audit_integrity','core.audit_permissions'),true)&&CoreAudit::networkAccess()): ?><a href="<?php echo self::url(array('wpi_detail'=>'file_latest','wpi_category'=>$id),'#wpi-core-report'); ?>"><?php esc_html_e('File changes and recursive permissions','wp-internals'); ?></a><?php endif; ?>
            <?php if(in_array($id,array('core.audit_security','core.audit_roles'),true)&&CoreAudit::networkAccess()&&current_user_can('list_users')): ?><a href="<?php echo self::url(array('wpi_detail'=>'security_latest','wpi_category'=>$id),'#wpi-core-report'); ?>"><?php esc_html_e('Advanced security and account privileges','wp-internals'); ?></a><?php endif; ?>
            <?php if ($id==='core.audit_vulnerabilities'): ?><a href="https://www.wpvulnerability.com/" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Advisory source: WPVulnerability','wp-internals'); ?></a><?php endif; ?>
            <?php if($id==='core.audit_functionality'&&CoreAudit::networkAccess()): ?><a href="<?php echo self::url(array('wpi_detail'=>'functions','wpi_category'=>$id),'#wpi-core-report'); ?>"><?php esc_html_e('Open internal function tests','wp-internals'); ?></a><?php endif; ?>
            <?php if (in_array($id,array('core.audit_cron','core.audit_functionality','core.audit_urls'),true)&&current_user_can('view_site_health_checks')): ?><a href="<?php echo esc_url(admin_url('admin.php?page=wp-internals&wpi_view=health')); ?>"><?php esc_html_e('Related native Site Health tests','wp-internals'); ?></a><?php endif; ?>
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
        $complete=\UIBMS\WPInternals\Diagnostics\CoreIntegrityScan::complete($report);
        echo '<p class="wpi-muted" data-integrity-coverage="'.($complete?'complete':'partial').'">'.esc_html($complete?__('Checksum and inventory coverage complete within the bounded scope.','wp-internals'):__('Incomplete coverage: an observed warning can coexist with unverified files or inventory. Do not treat omitted observations as clean results.','wp-internals')).'</p>';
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
        echo esc_html(!empty($report['fresh'])&&empty($report['partial'])?__('Recorded response complete within its scope.','wp-internals'):__('Provider data is stale or incomplete.','wp-internals')).'</p>';
        if(isset($report['provider_attempts'])&&is_array($report['provider_attempts'])){
            echo '<div class="wpi-core-provider-summary">';
            foreach($report['provider_attempts'] as $attempt)if(is_array($attempt)){
                echo '<p>'.esc_html(($attempt['provider']==='nvd'?'NVD':'WPVulnerability').' · '.(self::providerLabels()[$attempt['state']??'']??__('Unknown response','wp-internals')).' · '.($attempt['checked_at']??'').' UTC');
                if(isset($attempt['received'],$attempt['total']))echo ' · '.esc_html(sprintf(__('%d / %d records, %d pages','wp-internals'),$attempt['received'],$attempt['total'],$attempt['pages']??1));
                $reason=self::providerReason($attempt);if($reason!=='')echo ' · '.esc_html($reason);
                echo '</p>';
            }
            echo '</div>';
        }
        if (isset($report['source_updated'])&&is_int($report['source_updated'])) echo '<p class="wpi-muted">'.esc_html(sprintf((($report['timestamp_kind']??'')==='response_generated'?__('NVD response generated: %s UTC','wp-internals'):__('Provider data timestamp: %s UTC','wp-internals')),gmdate('Y-m-d H:i:s',$report['source_updated']))).'</p>';
        echo '<p class="wpi-muted">'.esc_html(__('Known version-level advisory candidates, not proof of exploitability or compromise. Product/configuration prerequisites may apply. CVSS and CISA KEV indicators reflect reported data; review vendor patches. NVD response generation time does not certify database freshness. No report is a security guarantee.','wp-internals')).'</p>';
        $page=self::paginate($rows,$key,'core.audit_vulnerabilities','all');
        self::tableStart(array(__('Advisory','wp-internals'),__('CVSS','wp-internals'),__('Affected range','wp-internals'),__('References','wp-internals')));
        foreach ($page as $entry) {
            if (!is_array($entry)) continue;
            $range=trim(($entry['min_operator']??'').' '.($entry['min_version']??'').' '.($entry['max_operator']??'').' '.($entry['max_version']??''));
            $range=$range!==''?$range:__('Version-specific provider match','wp-internals');
            echo '<tr><td><strong>'.esc_html($entry['name']??'').'</strong>';
            if (is_array($entry['cves']??null)&&$entry['cves']) echo '<div>'.esc_html(implode(', ',$entry['cves'])).'</div>';
            if(!empty($entry['providers'])&&is_array($entry['providers']))echo '<div class="wpi-muted">'.esc_html(implode(', ',$entry['providers'])).'</div>';
            if(!empty($entry['origins'])&&is_array($entry['origins']))echo '<div class="wpi-muted">'.esc_html(sprintf(__('Referenced sources: %s','wp-internals'),implode(', ',$entry['origins']))).'</div>';
            if(!empty($entry['kev']))echo '<div class="wpi-core-kev">'.esc_html(__('CISA known exploited','wp-internals')).'</div>';
            echo '</td><td>'.esc_html($entry['score']??__('Not scored','wp-internals'));
            if(isset($entry['epss'])&&(is_float($entry['epss'])||is_int($entry['epss'])))echo '<div class="wpi-muted">'.esc_html(sprintf(__('EPSS %s%%','wp-internals'),number_format_i18n($entry['epss']*100,1))).'</div>';
            echo '</td><td>'.esc_html($range);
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
    private static function fileSurvey(array $r,string $key): void
    {
        $category='core.audit_permissions';$counts=$r['counts']??array();
        echo '<div class="wpi-core-links"><a href="'.self::url(array('wpi_detail'=>'file_latest','wpi_category'=>$category),'#wpi-core-report').'">'.esc_html(__('Latest survey','wp-internals')).'</a><a href="'.self::url(array('wpi_detail'=>'file_usable','wpi_category'=>$category),'#wpi-core-report').'">'.esc_html(__('Last complete survey','wp-internals')).'</a></div>';
        echo '<p>'.esc_html(!empty($r['complete'])?__('Core filesystem survey complete within its scope.','wp-internals'):__('Core filesystem survey incomplete; unavailable evidence remains unknown.','wp-internals')).'</p>';
        echo '<p class="wpi-muted">'.esc_html(__('Scope: standard root core files and recursive wp-admin/wp-includes. No uploads, plugin/theme files, configuration contents, unrelated root files or followed symbolic links. SHA-256 based fingerprints compare local contents (files over 8 MiB use fixed-size chunk fingerprints); official checksum verification remains a separate report. Mode bits and process access do not establish ACLs or hosting-account isolation.','wp-internals')).'</p>';
        echo '<p>'.esc_html(sprintf(__('%d paths observed · %d files hashed · %d hashes unavailable · %d permission/access observations','wp-internals'),$counts['survey_paths']??0,$counts['survey_hashed']??0,$counts['survey_hash_unverified']??0,$r['issue_total']??0)).'</p>';
        $reasons=array('root_changed'=>__('Installation root changed or unavailable','wp-internals'),'entry_unavailable'=>__('A path was unavailable','wp-internals'),'entry_changed'=>__('An entry changed during observation','wp-internals'),'directory_changed'=>__('Directory changed during inventory','wp-internals'),'directory_unavailable'=>__('Directory unavailable','wp-internals'),'directory_listing_limit'=>__('Directory listing limit reached','wp-internals'),'directory_limit'=>__('Directory count limit reached','wp-internals'),'entry_limit'=>__('Entry limit reached','wp-internals'),'snapshot_limit'=>__('Snapshot size limit reached','wp-internals'),'unsupported_path'=>__('Unsupported relative path','wp-internals'),'unfollowed_entry'=>__('Symbolic link or special file not followed','wp-internals'));
        if(isset($reasons[$r['reason']??'']))echo '<p class="wpi-muted">'.esc_html($reasons[$r['reason']]).'</p>';
        $comparison=$r['comparison']??'no_baseline';
        $labels=array('no_baseline'=>__('No earlier comparable complete survey; a complete result establishes the baseline.','wp-internals'),'incompatible'=>__('Earlier baseline belongs to a different core version, locale or installation identity; no direct comparison.','wp-internals'),'complete'=>__('Compared with the last complete survey of this version and locale.','wp-internals'),'partial'=>__('Partial comparison. Missing entries are not classified as removed when inventory coverage is incomplete.','wp-internals'));
        echo '<p>'.esc_html($labels[$comparison]??$labels['no_baseline']).'</p>';
        if(in_array($comparison,array('complete','partial'),true)){
            $c=$r['change_counts']??array();
            echo '<p>'.esc_html(sprintf(__('Baseline: %s UTC · %d changed paths (%d added, %d removed, %d content, %d mode, %d type, %d access/ownership observations). Categories can overlap.','wp-internals'),$r['baseline_at']??'',$r['change_total']??0,$c['added']??0,$c['removed']??0,$c['content']??0,$c['mode']??0,$c['type']??0,$c['access']??0)).'</p>';
        }
        if(!empty($r['details_limited']))echo '<p class="wpi-muted">'.esc_html(__('Detail retention limited to 1,000 entries per list; aggregate counts include all observed entries.','wp-internals')).'</p>';
        $filter=$_GET['wpi_filter']??'permissions';if(!is_string($filter)||!in_array($filter,array('permissions','changes'),true))$filter='permissions';
        echo '<div class="wpi-core-links">';
        foreach(array('permissions'=>__('Permission observations','wp-internals'),'changes'=>__('File changes','wp-internals')) as $f=>$label)echo '<a href="'.self::url(array('wpi_detail'=>$key,'wpi_category'=>$category,'wpi_filter'=>$f),'#wpi-core-report').'"'.($filter===$f?' aria-current="true"':'').'>'.esc_html($label).'</a>';
        echo '</div>';
        $rows=$r[$filter==='changes'?'changes':'issues']??array();
        $names=array('added'=>__('Added','wp-internals'),'removed'=>__('Removed','wp-internals'),'content'=>__('Content fingerprint changed','wp-internals'),'mode'=>__('Mode changed','wp-internals'),'type'=>__('Entry type changed','wp-internals'),'access'=>__('Access/ownership observations changed','wp-internals'),'world_write'=>__('Other-write mode','wp-internals'),'group_write'=>__('Group-write mode','wp-internals'),'owner_difference'=>__('Owner differs from root','wp-internals'),'group_difference'=>__('Group differs from root','wp-internals'),'unreadable'=>__('Unreadable to PHP','wp-internals'),'owner_unknown'=>__('Ownership unavailable','wp-internals'),'hash_unverified'=>__('Fingerprint unavailable','wp-internals'),'symlink'=>__('Symbolic link not followed','wp-internals'),'special'=>__('Special entry not opened','wp-internals'),'unknown'=>__('Entry not verified','wp-internals'));
        $page=self::paginate($rows,$key,$category,$filter);
        self::tableStart($filter==='changes'?array(__('Relative core path','wp-internals'),__('Changes','wp-internals')):array(__('Relative core path','wp-internals'),__('Type','wp-internals'),__('Mode','wp-internals'),__('Observations','wp-internals')));
        foreach($page as $path=>$row){
            $types=$filter==='changes'?$row:$row[2];$description=array();foreach($types as $t)$description[]=$names[$t]??__('Unverified','wp-internals');
            if($filter==='changes')self::row(array($path,implode(' · ',$description)));
            else self::row(array($path,$row[0],is_int($row[1])?sprintf('%04o',$row[1]):__('Not available','wp-internals'),implode(' · ',$description)));
        }
        self::tableEnd();
        if(!$rows)echo '<p class="wpi-muted">'.esc_html(__('No retained observations in this view. Review comparison and coverage before drawing conclusions.','wp-internals')).'</p>';
        if(is_array($r['fixed_path_sample']??null)){
            echo '<details class="wpi-core-history-row"><summary>'.esc_html(__('Selected installation paths (nonrecursive sample)','wp-internals')).'</summary>';
            echo '<p class="wpi-muted">'.esc_html(__('The original fixed-path check includes configuration mode metadata and selected content directories without reading their contents.','wp-internals')).'</p>';
            $sample=array('check_id'=>'core.audit_permissions','status'=>'information','code'=>'core_audit_permission_observed','source'=>'wordpress','scope'=>'site','confidence'=>'limited','evidence'=>json_encode($r['fixed_path_sample']),'measured_at'=>$r['completed_at']??'');
            self::tableStart(array(__('Measurement','wp-internals'),__('Value','wp-internals'),__('Explanation','wp-internals')));
            foreach(DiagnosticPresentation::rows($sample) as $row)self::row(array_slice($row,0,3));
            self::tableEnd();echo '</details>';
        }
        echo '<p class="wpi-muted">'.esc_html(__('Differences are observations, not proof of compromise. No files or permissions were changed.','wp-internals')).'</p>';
    }
    private static function securityReport(array $r,string $key): void
    {
        $category='core.audit_security';
        echo '<div class="wpi-core-links"><a href="'.self::url(array('wpi_detail'=>'security_latest','wpi_category'=>$category),'#wpi-core-report').'">'.esc_html(__('Latest security survey','wp-internals')).'</a><a href="'.self::url(array('wpi_detail'=>'security_usable','wpi_category'=>$category),'#wpi-core-report').'">'.esc_html(__('Last complete security survey','wp-internals')).'</a></div>';
        echo '<p>'.esc_html(!empty($r['complete'])?__('Security survey complete within its bounded scope.','wp-internals'):__('Security survey partial; unavailable observations are not clean results.','wp-internals')).'</p>';
        echo '<p class="wpi-muted">'.esc_html(__('Stored grants merge roles and individual overrides before runtime authorization. Up to 128 current-site membership records; no network-wide enumeration. Session and application-password metadata row presence does not establish active sessions or valid credentials. No identifiers, credential values, passwords, session payloads or account names are retained.','wp-internals')).'</p>';
        foreach(array('policies'=>__('Authentication and hardening policies','wp-internals'),'roles'=>__('Role definitions','wp-internals'),'members'=>__('Membership and direct grants','wp-internals')) as $section=>$title){
            echo '<h3>'.esc_html($title).'</h3>';
            self::tableStart(array(__('Measurement','wp-internals'),__('Observation','wp-internals'),__('Scope','wp-internals')));
            $values=$r[$section]??array();
            // The renderer uses the same fixed field labels and evidence formatter
            // as other diagnostics, in chunks within the Finding contract.
            foreach(array_chunk(is_array($values)?$values:array(),12,true) as $chunk){
                $finding=array('check_id'=>'core.audit_security','status'=>'information','code'=>'core_security_policy_observed','source'=>'core_security_audit','scope'=>'site','confidence'=>'limited','evidence'=>json_encode($chunk),'measured_at'=>$r['checked_at']??'');
                foreach(DiagnosticPresentation::rows($finding) as $row)self::row(array_slice($row,0,3));
            }
            self::tableEnd();
        }
        echo '<h3>'.esc_html(__('Selected stored primitive grants','wp-internals')).'</h3>';
        $caps=array('manage_options'=>__('Manage options','wp-internals'),'promote_users'=>__('Promote users','wp-internals'),'edit_users'=>__('Edit users','wp-internals'),'create_users'=>__('Create users','wp-internals'),'delete_users'=>__('Delete users','wp-internals'),'remove_users'=>__('Remove users','wp-internals'),'install_plugins'=>__('Install plugins','wp-internals'),'activate_plugins'=>__('Activate plugins','wp-internals'),'update_plugins'=>__('Update plugins','wp-internals'),'delete_plugins'=>__('Delete plugins','wp-internals'),'edit_plugins'=>__('Edit plugins','wp-internals'),'install_themes'=>__('Install themes','wp-internals'),'switch_themes'=>__('Switch themes','wp-internals'),'edit_themes'=>__('Edit themes','wp-internals'),'update_core'=>__('Update core','wp-internals'),'manage_network'=>__('Manage network','wp-internals'),'unfiltered_html'=>__('Unfiltered HTML','wp-internals'));
        self::tableStart(array(__('Capability','wp-internals'),__('Evaluated members with stored grant','wp-internals')));
        foreach($caps as $cap=>$label)self::row(array($label,$r['capabilities'][$cap]??__('Not available','wp-internals')));
        self::tableEnd();
        echo '<p class="wpi-muted">'.esc_html(__('Filter presence, mode bits and stored grants are observations, not proof of effective policy or external exposure. No login, password-strength, REST, XML-RPC or session validity test was performed. No repairs were made.','wp-internals')).'</p>';
    }
    private static function cronContext(array $r): void
    {
        $c=$r['execution_context']??null;
        echo '<h3>'.esc_html(__('Scheduler and execution context','wp-internals')).'</h3>';
        if(!is_array($c)){echo '<p>'.esc_html(__('Run a new Scheduled tasks check to collect execution context.','wp-internals')).'</p>';return;}
        $scheduler=array('external_required'=>'Page-triggered Cron disabled; an external scheduler is required but not verified','alternate'=>'Alternate WP-Cron configured; execution not established','page_triggered'=>'Page-triggered WP-Cron not disabled; execution not established');
        $lock=array('unavailable'=>'Not verified','not_observed'=>'No lock observed','observed'=>'Lock observed; timeout not verified','recent'=>'Recent lock observed','possibly_stale'=>'Potentially stale lock; not proof of failure','future_timestamp'=>'Future timestamp; clock or lock anomaly');
        self::tableStart(array(__('Observation','wp-internals'),__('Recorded value','wp-internals')));
        self::row(array(__('Scheduler configuration','wp-internals'),__($scheduler[$c['scheduler']??'']??'Not verified','wp-internals')));
        self::row(array(__('Cron lock','wp-internals'),__($lock[$c['lock_state']??'']??'Not verified','wp-internals')));
        $sources=array('option'=>'Native option snapshot','object_cache'=>'External object-cache snapshot','unavailable'=>'Not verified');
        self::row(array(__('Lock observation source','wp-internals'),__($sources[$c['lock_source']??'']??'Not verified','wp-internals')));
        foreach(array('lock_age_seconds'=>'Lock age (seconds)','lock_timeout_seconds'=>'Lock timeout (seconds)','due_events'=>'Due sampled events','overdue_recurring'=>'Overdue recurring sampled events','oldest_overdue_seconds'=>'Oldest sampled overdue delay (seconds)','invalid_intervals'=>'Invalid or missing recurring intervals') as $k=>$label)
            self::row(array(__($label,'wp-internals'),$c[$k]??__('Not available','wp-internals')));
        foreach(array('unregistered_schedules'=>'Recurring schedules not visible in admin','interval_mismatches'=>'Differences from current registered interval') as $k=>$label)
            self::row(array(__($label,'wp-internals'),!empty($c['schedule_reference_available'])?($c[$k]??__('Not available','wp-internals')):__('Not verified','wp-internals')));
        self::tableEnd();
        echo '<p class="wpi-muted">'.esc_html(__('Snapshot only. Counts describe the visited sample, not execution history. A lock may belong to a legitimate running task. Schedule definitions and callback visibility may differ in Cron context. Do not infer a broken scheduler or clear a lock from these observations.','wp-internals')).'</p>';
    }
    private static function cronProbe(?array $r): void
    {
        if(!CoreAudit::networkAccess())return;
        $status=$r['status']??'not_verified';
        $labels=array('not_verified'=>'No readable test record','pending'=>'Awaiting execution','not_observed'=>'Execution not observed within the test window','observed'=>'Test callback observed','observed_late'=>'Test callback observed after the test window','cancelled'=>'Test cancelled','schedule_failed'=>'Test scheduling not verified');
        echo '<section id="wpi-cron-test"><h3>'.esc_html(__('Isolated Cron execution test','wp-internals')).'</h3><p class="wpi-muted">'.esc_html(__('Explicitly schedules one WP Internals callback, due in 15 seconds. The normal WordPress or external scheduler must execute it; WP Internals does not trigger other jobs or run Cron itself. The test window is ten minutes after the due time. One record is retained, and this is not continuous monitoring.','wp-internals')).'</p>';
        echo '<p id="wpi-cron-test-status" role="status" data-state="'.esc_html($status).'">'.esc_html(__($labels[$status]??'Not verified','wp-internals')).'</p>';
        if(is_array($r)){
            self::tableStart(array(__('Test observation','wp-internals'),__('Value','wp-internals')));
            foreach(array('requested_at'=>'Requested (UTC)','scheduled_at'=>'Due (UTC)','deadline'=>'Observation deadline (UTC)','executed_at'=>'Callback observed (UTC)') as $k=>$label)
                self::row(array(__($label,'wp-internals'),isset($r[$k])&&is_int($r[$k])?gmdate('Y-m-d H:i:s',$r[$k]):__('Not observed','wp-internals')));
            if(isset($r['executed_at'],$r['scheduled_at']))self::row(array(__('Execution delay (seconds)','wp-internals'),max(0,$r['executed_at']-$r['scheduled_at'])));
            self::tableEnd();
        }
        echo '<p class="wpi-muted">'.esc_html(__('Refresh this report to read the saved result. A missing observation does not identify the cause; an observed test does not certify other jobs, frequency, duration or external scheduler identity.','wp-internals')).'</p>';
        if($status!=='pending'){self::startForm();self::button('core_audit_cron_test_start',__('Schedule isolated test','wp-internals'));echo '</form>';}
        if(in_array($status,array('pending','not_observed'),true)&&isset($r['id'])){
            self::startForm();echo '<input type="hidden" name="wpi_choice" value="'.esc_html($r['id']).'">';
            self::button('core_audit_cron_test_cancel',__('Cancel this test','wp-internals'));echo '</form>';
        }
        echo '</section>';
    }
    private static function functionReport(array $state): void
    {
        $reports=$state['function_reports']??array();
        $labels=array('function.json'=>'JSON round-trip','function.serialization'=>'Serialization round-trip','function.text_html'=>'Text, UTF-8 and HTML processing','function.blocks'=>'Block parser and serializer','function.shortcode'=>'Shortcode attribute parser','function.url_date'=>'URL and date utilities','function.metadata'=>'Options and content metadata','function.cache'=>'Object cache round-trip','function.media'=>'Media editor resize');
        $status=array('healthy'=>'Observed success','information'=>'Observed information','warning'=>'Observed mismatch or cleanup concern','restricted'=>'Prerequisite restricted or unavailable','not_verified'=>'Not verified');
        $explain=array('function_test_observed'=>'Controlled operation matched the expected result.','function_test_mismatch'=>'Controlled result differed from the expected fixture. Review native filters, overrides and runtime support.','function_test_metadata_observed'=>'Selected native metadata APIs returned valid shapes; feature settings may legitimately vary.','function_test_metadata_unverified'=>'Selected metadata was unavailable or unexpected. Review site configuration.','function_test_cache_unverified'=>'Cache add or read was not confirmed. If add was uncertain, cleanup cannot be confirmed; a 60-second expiry was requested. No existing application key was overwritten or deleted.','function_test_cleanup_unverified'=>'Deletion of the exact owned cache key was not confirmed. Review the cache backend; no flush was attempted.','function_test_fixture_unverified'=>'Bundled fixture could not be verified. Check plugin installation.','function_test_editor_unavailable'=>'Native PNG editor support unavailable; optional support is not assumed.','function_test_editor_unverified'=>'The native editor could not open the fixed image. Review media capabilities.','function_test_resize_unverified'=>'In-memory resize could not be verified. Review native editor support.','budget_exhausted'=>'Cooperative test budget exceeded; this result is incomplete.','prerequisite_unavailable'=>'Required native functions unavailable.','check_failed'=>'Test did not return verifiable evidence. Review the relevant native API.');
        echo '<section id="wpi-function-tests"><h3>'.esc_html(__('Internal function tests','wp-internals')).'</h3><p class="wpi-muted">'.esc_html(__('These explicit tests use small synthetic fixtures. Routine scans only observe configuration. Results are saved for this site and do not certify every WordPress operation.','wp-internals')).'</p>';
        foreach(array('function_latest'=>array('Local functional tests','core_audit_function_tests','Run local function tests','Seven bounded local operations; no active cache or media probe.'),
                      'function_usable'=>array('Last usable local result','','','Retained when a newer local suite is incomplete.'),
                      'function_cache'=>array('Isolated object cache test','core_audit_cache_test','Test object cache','Adds one synthetic key with a requested 60-second expiry, reads and removes only that key. Same-request evidence does not establish cross-request persistence.'),
                      'function_media'=>array('Isolated media processing test','core_audit_media_test','Test media processing','Decodes and resizes one bundled 16 × 16 PNG in memory. No upload, attachment, output file or user media access.')) as $slot=>$group){
            $r=$reports[$slot]??null;
            echo '<section class="wpi-core-history-row" id="wpi-'.$slot.'" data-state="'.(is_array($r)?(!empty($r['complete'])?'complete':'partial'):'not_tested').'"><h3>'.esc_html(__($group[0],'wp-internals')).'</h3><p class="wpi-muted">'.esc_html(__($group[3],'wp-internals')).'</p>';
            if(is_array($r)){
                echo '<p class="wpi-muted">'.esc_html(sprintf(__('Recorded %s UTC · current site','wp-internals'),$r['checked_at']??'')).' · '.esc_html(!empty($r['complete'])?__('All test outcomes recorded','wp-internals'):__('Incomplete evidence','wp-internals')).'</p>';
                self::tableStart(array(__('Test','wp-internals'),__('Result','wp-internals'),__('Explanation','wp-internals'),__('Duration (ms)','wp-internals')));
                $rows=$r['results']??array();
                usort($rows,static function($a,$b){$rank=static function($r){return in_array($r['status']??'',array('restricted','not_verified'),true)?1:0;};return $rank($a)<=>$rank($b);});
                foreach($rows as $row){
                    $id=$row['check_id']??'';if(!isset($labels[$id]))continue;
                    $e=json_decode($row['evidence']??'{}',true);
                    $note=__($explain[$row['code']??'']??'Not verified','wp-internals');
                    if($id==='function.cache'&&isset($e['cleanup_verified']))$note.=' '.__($e['cleanup_verified']?'Owned key cleanup verified.':'Owned key cleanup not verified.','wp-internals');
                    if($id==='function.cache'&&isset($e['external_cache']))$note.=' '.__($e['external_cache']?'External object cache active.':'Native request cache context.','wp-internals');
                    self::row(array(__($labels[$id],'wp-internals'),__($status[$row['status']??'']??'Not verified','wp-internals'),$note,$e['duration_ms']??__('Not available','wp-internals')));
                }
                self::tableEnd();
            }else echo '<p>'.esc_html(__('Not tested — no readable saved result.','wp-internals')).'</p>';
            if($group[1]!==''){self::startForm();self::button($group[1],__($group[2],'wp-internals'),$slot==='function_latest');echo '</form>';}
            echo '</section>';
        }
        echo '<h3>'.esc_html(__('Related existing diagnostics','wp-internals')).'</h3><p class="wpi-muted">'.esc_html(__('These are previously saved results from their original modules, not new functional tests.','wp-internals')).'</p>';
        self::tableStart(array(__('Check','wp-internals'),__('Saved status','wp-internals'),__('Recorded (UTC)','wp-internals'),__('Scope','wp-internals')));
        foreach(array('database.connection'=>'Database connection','health.rest_availability'=>'REST API','health.loopback_requests'=>'Loopback','health.dotorg_communication'=>'WordPress.org connection') as $id=>$label){
            $r=$state['function_related'][$id]??null;
            self::row(array(__($label,'wp-internals'),$r['status']??__('Not tested','wp-internals'),$r['measured_at']??__('Not available','wp-internals'),$r['scope']??__('Not available','wp-internals')));
        }
        self::tableEnd();
        echo '<div class="wpi-core-links"><a href="'.esc_url(admin_url('admin.php?page=wp-internals&wpi_view=database')).'">'.esc_html(__('Open Database diagnostics','wp-internals')).'</a><a href="'.esc_url(admin_url('admin.php?page=wp-internals&wpi_view=health')).'">'.esc_html(__('Open native Site Health tests','wp-internals')).'</a></div></section>';
    }
    public static function details(array $state): void
    {
        $key=$state['detail_key']??'';
        if (in_array($key,array('integrity','integrity_previous','vulnerabilities','vulnerabilities_previous','vulnerabilities_wpv','vulnerabilities_nvd','cron','updates','file_latest','file_usable','security_latest','security_usable','functions'),true)) {
            $r=$state['detail']??null;
            echo '<section id="wpi-core-report" class="panel wpi-core-report"><h2>'.esc_html(__('Saved detailed report','wp-internals')).'</h2>';
            if($key==='functions'){self::functionReport($state);}
            else {
            if (strpos($key,'integrity')===0||strpos($key,'vulnerabilities')===0) {
                $base=strpos($key,'integrity')===0?'integrity':'vulnerabilities';$category='core.audit_'.$base;
                echo '<div class="wpi-core-links"><a href="'.self::url(array('wpi_detail'=>$base,'wpi_category'=>$category),'#wpi-core-report').'">'.esc_html(__('Latest report','wp-internals')).'</a><a href="'.self::url(array('wpi_detail'=>$base.'_previous','wpi_category'=>$category),'#wpi-core-report').'">'.esc_html(__('Previous usable report','wp-internals')).'</a>';
                if($base==='vulnerabilities')foreach(array('vulnerabilities_wpv'=>'WPVulnerability last usable','vulnerabilities_nvd'=>'NVD last usable') as $slot=>$label)echo '<a href="'.self::url(array('wpi_detail'=>$slot,'wpi_category'=>$category),'#wpi-core-report').'">'.esc_html(__($label,'wp-internals')).'</a>';
                echo '</div>';
            }
            if (!is_array($r)) echo '<p>'.esc_html(__('No readable report in this slot. Run the corresponding check explicitly.','wp-internals')).'</p>';
            else {
                if (isset($r['version'])) echo '<p class="wpi-muted">'.esc_html(sprintf(__('Recorded WordPress version: %s. Verify that it still matches your installation.','wp-internals'),$r['version'])).'</p>';
                $time=$r['completed_at']??$r['checked_at']??'';
                echo '<p class="wpi-muted">'.esc_html(sprintf(__('Recorded %s UTC','wp-internals'),$time)).'</p>';
                if (strpos($key,'integrity')===0) self::integrity($r,$key);
                elseif (strpos($key,'vulnerabilities')===0) self::vulnerabilities($r,$key);
                elseif (in_array($key,array('file_latest','file_usable'),true)) self::fileSurvey($r,$key);
                elseif (in_array($key,array('security_latest','security_usable'),true)) self::securityReport($r,$key);
                elseif ($key==='cron') {
                    self::cronContext($r);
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
            if($key==='cron')self::cronProbe($state['cron_probe']??null);
            }
            echo '</section>';
        }
        if (isset($state['history_key'])&&in_array($state['history_key'],CoreAudit::CATEGORIES,true)) {
            echo '<section id="wpi-core-history" class="panel wpi-core-report"><h2>'.esc_html(sprintf(__('Saved history — %s','wp-internals'),CoreText::title($state['history_key']))).'</h2><p class="wpi-muted">'.esc_html(__('Up to twenty stored results for this check, including the latest attempt and previous usable evidence. Dates are retained; old records are not fresh assessments.','wp-internals')).'</p>';
            foreach ($state['history']??array() as $record) {
                echo '<details class="wpi-core-history-row"><summary>'.esc_html($record['measured_at'].' UTC · '.$record['status']).'</summary><p>'.esc_html(CoreText::description($record['code'])).'</p>';
                self::tableStart(array(__('Measurement','wp-internals'),__('Value','wp-internals'),__('Explanation','wp-internals')));
                foreach (DiagnosticPresentation::rows($record) as $row) self::row(array_slice($row,0,3));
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
                    <?php self::tableStart(array(__('Measurement','wp-internals'),__('Value','wp-internals'),__('Explanation','wp-internals')));foreach (DiagnosticPresentation::rows($record) as $row) self::row(array_slice($row,0,3));self::tableEnd(); ?>
                    <p class="wpi-muted"><?php echo esc_html($record['check_id'].' · '.$record['code']); ?></p>
                </details>
            <?php endforeach; ?>
        </details>
        <?php
    }
}
