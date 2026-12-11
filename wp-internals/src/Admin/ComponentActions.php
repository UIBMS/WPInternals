<?php
namespace UIBMS\WPInternals\Admin;
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/Components.php';
require_once dirname(__DIR__).'/Diagnostics/ComponentWork.php';
use UIBMS\WPInternals\Diagnostics\ComponentWork as Work;
use UIBMS\WPInternals\Diagnostics\ComponentAdvisory;
use UIBMS\WPInternals\Diagnostics\CoreIntelligence;

/** Explicit native maintenance and manual advisory actions; separate from diagnostic POSTs. */
final class ComponentActions
{
    private static function t(string $s): string{return __($s,'wp-internals');}
    private static function e($v): void{echo esc_html((string)$v);}
    private static function hidden(string $key,string $value): void
    {echo '<input type="hidden" name="'.esc_attr($key).'" value="'.esc_attr($value).'">';}
    private static function start(string $op,string $category): void
    {
        self::hidden('action','wpi_component_work');self::hidden('wpi_operation',$op);self::hidden('wpi_category',$category);
        wp_nonce_field('wpi_component_work_'.$op.'_'.$category,'wpi_nonce',false);
    }
    private static function button(string $label,string $extra=''): void
    {echo '<button type="submit"'.$extra.'>'.esc_html(self::t($label)).'</button>';}
    private static function status(string $s): string
    {
        return self::t(array('saved'=>'Verified operation completed','requested'=>'Native update check requested; inspect the resulting cache',
            'restricted'=>'Action not authorized or current identity/offer not confirmed','failed'=>'Operation not confirmed; review native WordPress updates and retained operation history',
            'busy'=>'Another component operation is active','cached'=>'Recently checked; retained result reused','unreachable'=>'Provider unavailable; previous usable results retained',
            'rate_limited'=>'Provider rate limit reached; previous usable results retained','started'=>'Operation started; completion not confirmed',
            'recorded'=>'Provider result recorded','partial'=>'Partial provider coverage','stale'=>'Stale provider result',
            'no_advisory_list'=>'No advisory list returned; coverage not verified','identity_unverified'=>'Public component identity not verified',
            'unverified'=>'Provider response not verified')[$s]??'Not verified');
    }
    private static function notice(): void
    {
        $state=$_GET['wpi_work_result']??'';
        if(is_string($state)&&in_array($state,array('saved','requested','restricted','failed','busy','cached','unreachable','rate_limited'),true)){
            ?><p role="status" class="wpi-notice"<?php if($state==='saved'&&($_GET['wpi_category']??'')!=='components.vulnerabilities')echo ' data-wpi-success'; ?>><?php self::e(self::status($state)); ?>.</p><?php
        }
    }
    public static function context(string $id,?array $report): ?array
    {return Work::allowed($id)?Work::controls($id,$report):null;}
    public static function bulkForm(string $id): void
    {
        ?><form id="wpi-component-bulk" class="wpi-component-work-controls" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
            <?php self::hidden('page','wp-internals');self::hidden('wpi_view','components');self::hidden('wpi_category',$id);self::hidden('wpi_preview','1'); ?>
            <?php self::button('Review selected updates'); ?>
            <span class="wpi-muted"><?php self::e(self::t('Select up to three available updates on this page. You will review exact versions before applying.')); ?></span>
        </form><?php
    }
    public static function rowControls(string $id,array $row,array $controls): void
    {
        $v=$controls[Work::identity($row)]??null;
        ?><td role="cell" class="wpi-component-auto"><?php Components::cellLabel('Auto-update'); ?>
            <?php if($v&&is_string($v['auto_token'])): ?>
            <form class="wpi-component-inline-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php self::start('auto',$id);self::hidden('wpi_targets[]',$v['auto_token']); ?>
                <button type="submit" class="wpi-component-switch" role="switch" aria-checked="<?php echo $v['enabled']?'true':'false'; ?>" aria-label="<?php self::e(self::t('Stored auto-update preference for').' '.$row['name']); ?>"><span><?php self::e(self::t($v['enabled']?'On':'Off')); ?></span><span class="wpi-component-switch-track" aria-hidden="true"></span></button>
            </form>
            <?php else: self::e(self::t('Not verified')); endif; ?>
        </td><td role="cell" class="wpi-component-offer"><?php Components::cellLabel('Update'); ?>
            <?php if($v&&is_string($v['update_token'])): ?>
            <label class="wpi-component-work-choice"><input type="checkbox" form="wpi-component-bulk" name="wpi_select[]" value="<?php echo esc_attr($v['update_token']); ?>"><span><span class="wpi-component-version"><?php self::e($v['target']); ?></span><small class="wpi-component-id"><?php self::e(self::t('Select for update')); ?> · <?php self::e($row['name']); ?></small></span></label>
            <button type="submit" form="wpi-component-bulk" name="wpi_one" value="<?php echo esc_attr($v['update_token']); ?>" aria-label="<?php self::e(self::t('Review update for').' '.$row['name']); ?>"><?php self::e(self::t('Update')); ?></button>
            <?php else: self::e(self::t($row['kind']==='plugin'&&$row['id']===Work::SELF?'Use native plugin administration':'No actionable offer confirmed')); endif; ?>
        </td><?php
    }
    private static function preview(string $id,array $controls): void
    {
        if(($_GET['wpi_preview']??'')!=='1')return;
        $one=$_GET['wpi_one']??null;$tokens=$one!==null?array($one):($_GET['wpi_select']??array());
        $items=is_array($tokens)?Work::selected($controls,$tokens,'update_token'):null;
        ?><section class="panel stack" aria-label="<?php self::e(self::t('Confirm component updates')); ?>"><h4><?php self::e(self::t('Review selected updates')); ?></h4>
        <?php if(!$items): ?><p role="status"><?php self::e(self::t('Select one to three current offers. A changed or unavailable offer must be selected again.')); ?></p>
        <?php else: ?><ul>
            <?php foreach($items as $item): ?><li><?php self::e($item['row']['name'].' · '.$item['row']['version'].' → '.$item['target']); ?></li><?php endforeach; ?>
        </ul>
        <p><?php self::e(self::t('WordPress will download the selected native packages. Back up your site first. Updates run one at a time and stop on failure. Native recovery depends on WordPress and hosting; a backup is not created by this screen.')); ?></p>
        <form class="stack" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php self::start('update',$id);foreach($items as $item)self::hidden('wpi_targets[]',$item['update_token']); ?>
            <label class="wpi-component-work-choice"><input type="checkbox" name="wpi_confirm" value="1" required><span><?php self::e(self::t('I authorize these exact component updates.')); ?></span></label>
            <div class="cluster"><?php self::button('Confirm updates',' class="primary"'); ?><a href="<?php echo esc_url(Components::url($id)); ?>"><?php self::e(self::t('Cancel')); ?></a></div>
        </form><?php endif; ?></section><?php
    }
    public static function maintenanceControls(string $id): void
    {
        self::notice();
        ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php self::start('refresh',$id);self::button('Check for updates'); ?>
        </form>
        <a href="<?php echo esc_url(is_multisite()?network_admin_url('update-core.php'):admin_url('update-core.php')); ?>"><?php self::e(self::t('Open WordPress Updates')); ?></a><?php
    }
    public static function maintenanceExplanation(): void
    {
        ?><p><?php self::e(self::t('Saved auto-update preferences may be overridden by hosting, WordPress or plugin policy. Recorded inventory versions do not change until you run a new inventory check.')); ?></p>
        <p><?php self::e(self::t('The explicit native check can send installed component metadata and site context to WordPress.org or configured update providers. An unavailable response is not proof that all components are current.')); ?></p><?php
    }
    public static function maintenance(string $id,array $controls,?array $history=null,bool $embedded=false): void
    {
        if(!$embedded): ?><section class="panel stack wpi-component-toolbar"><h4><?php self::e(self::t('Native maintenance')); ?></h4>
            <div class="wpi-component-work-controls"><?php self::maintenanceControls($id); ?></div>
            <details class="wpi-component-disclosure"><summary><?php self::e(self::t('About native maintenance')); ?></summary><?php self::maintenanceExplanation(); ?></details>
        </section><?php endif;
        self::preview($id,$controls);
        if($id==='components.updates'){
            $rows=$history??Work::audit();
            ?><details class="panel wpi-component-work-details"><summary><?php self::e(self::t('Recent maintenance operations')); ?></summary>
            <?php if(!$rows): ?><p><?php self::e(self::t('No retained operation record.')); ?></p><?php else: ?>
                <div class="wpi-component-table"><table role="table"><thead role="rowgroup"><tr role="row"><th role="columnheader" scope="col"><?php self::e(self::t('Time (UTC)')); ?></th><th role="columnheader" scope="col"><?php self::e(self::t('Operation')); ?></th><th role="columnheader" scope="col"><?php self::e(self::t('Component')); ?></th><th role="columnheader" scope="col"><?php self::e(self::t('Requested change')); ?></th><th role="columnheader" scope="col"><?php self::e(self::t('Outcome')); ?></th></tr></thead><tbody role="rowgroup">
                <?php foreach(array_reverse($rows) as $r): ?><tr role="row"><td role="cell"><?php Components::cellLabel('Time (UTC)'); ?><?php self::e(gmdate('Y-m-d H:i:s',$r['at'])); ?></td><td role="cell"><?php Components::cellLabel('Operation'); ?><?php self::e(self::t(array('auto'=>'Auto-update','update'=>'Update','refresh'=>'Check for updates')[$r['op']])); ?></td><th role="rowheader" scope="row"><span class="wpi-component-name"><?php self::e($r['name']); ?></span></th><td role="cell"><?php Components::cellLabel('Requested change'); ?><?php self::e($r['before'].' → '.$r['after']); ?></td><td role="cell"><?php Components::cellLabel('Outcome'); ?><?php self::e(self::status($r['state'])); ?></td></tr><?php endforeach; ?></tbody></table></div>
            <?php endif; ?></details><?php
        }
    }
    public static function advisoryAllowed(): bool
    {require_once dirname(__DIR__).'/Diagnostics/ComponentAdvisory.php';return ComponentAdvisory::allowed();}
    private static function advisoryResult(?array $report): void
    {
        if(!$report){self::e(self::t('Not checked'));return;}
        $fresh=$report['state']==='recorded'&&time()-$report['at']<=ComponentAdvisory::MAX_AGE&&$report['source_at']>0&&time()-$report['source_at']<=CoreIntelligence::FRESH_SECONDS;
        if($fresh)self::e($report['total']?sprintf(self::t('%d matching recorded advisories'),$report['total']):self::t('No matching advisories returned by this source'));
        else self::e(self::status($report['state']==='recorded'?'stale':$report['state']));
        ?><small class="wpi-component-id"><?php self::e(self::t('Checked').' '.gmdate('Y-m-d',$report['at']).' UTC'); ?></small>
        <details class="wpi-component-identity"><summary><?php self::e(self::t('Source and timestamps')); ?></summary>
            <small class="wpi-component-id"><?php self::e(self::t('Checked').' '.gmdate('Y-m-d H:i:s',$report['at']).' UTC'); ?></small>
            <?php if($report['source_at']>0): ?><small class="wpi-component-id"><?php self::e(self::t('Source updated').' '.gmdate('Y-m-d H:i:s',$report['source_at']).' UTC'); ?></small><?php endif; ?>
        </details>
        <?php if($report['advisories']): ?><details class="wpi-component-work-details"><summary><?php self::e(self::t('Recorded advisory details')); ?></summary><ul>
            <?php foreach($report['advisories'] as $a): ?><li><strong><?php self::e($a['name']); ?></strong><br>
                <?php self::e($a['score']===null?self::t('CVSS not provided'):'CVSS '.number_format($a['score'],1)); ?> · <?php self::e(trim($a['min'].' '.$a['max'])); ?>
                <?php if($a['unfixed']===true): ?> · <?php self::e(self::t('Provider reports no known fix')); ?><?php endif; ?>
                <?php foreach($a['cves'] as $cve): ?> · <a href="<?php echo esc_url('https://nvd.nist.gov/vuln/detail/'.$cve); ?>" target="_blank" rel="noopener noreferrer"><?php self::e($cve); ?></a><?php endforeach; ?>
                <?php if($a['link']!==null): ?> · <a href="<?php echo esc_url($a['link']); ?>" target="_blank" rel="noopener noreferrer"><?php self::e(self::t('Advisory source')); ?></a><?php endif; ?>
            </li><?php endforeach; ?>
            <?php if($report['omitted']): ?><li><?php self::e(sprintf(self::t('%d additional parsed matches omitted from retained details.'),$report['omitted'])); ?></li><?php endif; ?>
        </ul></details><?php endif;
    }
    public static function advisoryWorkspace(bool $allowed,?array $items=null,?array $reports=null): void
    {
        require_once dirname(__DIR__).'/Diagnostics/ComponentAdvisory.php';
        ?><section class="panel stack wpi-component-toolbar"><h3><?php self::e(self::t('Vulnerabilities')); ?></h3>
            <p><?php self::e(self::t('Public advisory lookup only; not a malware scan or proof of security.')); ?></p>
            <?php if(!$allowed): ?><p role="status"><?php self::e(self::t('Component advisory checks restricted by installation-wide permissions.')); ?></p></section><?php return; endif;
            self::notice(); ?>
            <details class="wpi-component-disclosure"><summary><?php self::e(self::t('About advisory checks')); ?></summary><p><?php self::e(self::t('Compare recorded plugin and theme versions with public WPVulnerability advisory ranges. Only an explicitly selected, verified public directory slug is sent to WPVulnerability. Custom or ambiguous products are not queried. No site URL, credentials or file contents are sent by this lookup.')); ?></p></details>
            <div class="cluster"><a href="<?php echo esc_url(Components::url('components.plugins')); ?>"><?php self::e(self::t('Plugin inventory')); ?></a>
                <a href="<?php echo esc_url(Components::url('components.themes')); ?>"><?php self::e(self::t('Theme inventory')); ?></a>
                <a href="https://www.wpvulnerability.com/license/" target="_blank" rel="noopener noreferrer">WPVulnerability</a>
                <a href="https://www.wordfence.com/threat-intel/vulnerabilities" target="_blank" rel="noopener noreferrer">Wordfence</a>
                <a href="https://patchstack.com/database/" target="_blank" rel="noopener noreferrer">Patchstack</a>
            </div>
        </section><?php
        $items=$items??ComponentAdvisory::candidates();$reports=$reports??ComponentAdvisory::read();
        $checked=0;$matches=0;$unknown=0;$eligible=0;
        foreach($items as $item){
            $r=$reports['latest'][ComponentAdvisory::key($item['row'])]??null;
            if($item['slug']!==null)++$eligible;
            if($item['slug']!==null&&$r&&$r['state']==='recorded'&&time()-$r['at']<=ComponentAdvisory::MAX_AGE&&$r['source_at']>0&&time()-$r['source_at']<=CoreIntelligence::FRESH_SECONDS){++$checked;if($r['total'])++$matches;}
            else ++$unknown;
        }
        ?><section class="panel stack"><h4><?php self::e(self::t('Recorded component coverage')); ?></h4>
        <?php if(!$items): ?><p><?php self::e(self::t('Run the Plugins and Themes inventory checks first. No component discovery occurs on this screen.')); ?></p>
        <?php else: ?>
            <div class="wpi-component-advisory-facts">
                <?php foreach(array('Retained components'=>count($items),'Current recorded source results'=>$checked,'With matching advisories'=>$matches,'Unverified or not checked'=>$unknown) as $label=>$n): ?>
                    <div><strong><?php self::e($n); ?></strong><?php self::e(self::t($label)); ?></div>
                <?php endforeach; ?>
            </div>
            <form class="stack" data-wpi-advisory-batch method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php self::start('advisory',ComponentAdvisory::CATEGORY); ?>
                <label class="wpi-component-work-choice"><input type="checkbox" name="wpi_confirm" value="1" required><span><?php self::e(self::t('I authorize public advisory lookup for the selected components.')); ?></span></label>
                <div class="cluster"><?php self::button('Scan selected',' class="primary" name="wpi_batch" value="selected" data-wpi-batch');self::button('Scan all eligible',' name="wpi_batch" value="all" data-wpi-batch'); ?></div>
                <noscript><p><?php self::e(self::t('For multiple components enable JavaScript. Individual Check buttons also work without JavaScript.')); ?></p></noscript>
                <p class="wpi-component-work-status wpi-muted" role="status" aria-live="polite" data-wpi-progress><?php self::e(sprintf(self::t('%d eligible public identities. One request at a time; stops when the page is hidden or the provider is unavailable.'),$eligible)); ?></p>
                <div class="wpi-component-table"><table role="table"><thead role="rowgroup"><tr role="row"><th role="columnheader" scope="col"><?php self::e(self::t('Component')); ?></th><th role="columnheader" scope="col"><?php self::e(self::t('Recorded version')); ?></th><th role="columnheader" scope="col"><?php self::e(self::t('Advisory status')); ?></th><th role="columnheader" scope="col"><?php self::e(self::t('Action')); ?></th></tr></thead><tbody role="rowgroup">
                <?php foreach($items as $token=>$item): $row=$item['row'];$key=ComponentAdvisory::key($row);$latest=$reports['latest'][$key]??null;$good=$reports['usable'][$key]??null; ?>
                    <tr role="row"><th role="rowheader" scope="row">
                        <label class="wpi-component-work-choice"><input type="checkbox" name="wpi_targets[]" value="<?php echo esc_attr($token); ?>"<?php if($item['slug']===null)echo ' disabled'; ?>><span><?php Components::componentName($row); ?><small class="wpi-component-id"><?php self::e($row['kind']); ?></small></span></label>
                        <?php Components::identityDetails($row); ?>
                    </th><td role="cell" class="wpi-component-state"><?php Components::cellLabel('Recorded version'); ?><span class="wpi-component-version"><?php self::e($row['version']); ?></span></td><td role="cell" class="wpi-component-advisory-result"><?php Components::cellLabel('Advisory status'); ?>
                        <?php if($item['slug']===null): self::e(self::status('identity_unverified')); ?><small class="wpi-component-id"><?php self::e(self::t('Check native updates and refresh inventory; private/custom coverage may remain unavailable.')); ?></small>
                        <?php else: self::advisoryResult($latest); endif; ?>
                        <?php if($good&&(!$latest||$latest['at']!==$good['at'])): ?><details><summary><?php self::e(self::t('Earlier usable result, not a new scan')); ?></summary><?php self::advisoryResult($good); ?></details><?php endif; ?>
                    </td><td role="cell" class="wpi-component-offer"><?php Components::cellLabel('Action'); ?><?php if($item['slug']!==null): ?><button type="submit" name="wpi_one" value="<?php echo esc_attr($token); ?>" aria-label="<?php self::e(self::t('Check advisories for').' '.$row['name']); ?>"><?php self::e(self::t('Check')); ?></button><?php else:self::e(self::t('Not eligible'));endif; ?></td></tr>
                <?php endforeach; ?></tbody></table></div>
            </form>
        <?php endif; ?></section><?php
    }
    public static function handle(): void
    {
        if(!current_user_can('manage_options')){wp_die(esc_html__('You are not allowed to manage components.','wp-internals'),'',array('response'=>403));return;}
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){wp_die(esc_html__('A POST request is required.','wp-internals'),'',array('response'=>405));return;}
        $id=$_POST['wpi_category']??'';$op=$_POST['wpi_operation']??'';
        if(!is_string($id)||!is_string($op)||!in_array($op,array('auto','update','refresh','advisory'),true)||
            ($op==='advisory'?$id!=='components.vulnerabilities':!in_array($id,Work::CATEGORIES,true))){
            wp_die(esc_html__('Unknown component action.','wp-internals'),'',array('response'=>400));return;
        }
        if($op==='advisory'?!self::advisoryAllowed():!Work::allowed($id)){
            wp_die(esc_html__('Component action restricted.','wp-internals'),'',array('response'=>403));return;
        }
        check_admin_referer('wpi_component_work_'.$op.'_'.$id,'wpi_nonce');
        $one=$_POST['wpi_one']??null;$tokens=$one!==null?array($one):($_POST['wpi_targets']??array());
        $async=($_POST['wpi_async']??'')==='1';$state='restricted';
        if(is_array($tokens)&&count($tokens)<=Work::MAX_BATCH&&count(array_filter($tokens,array(Work::class,'validToken')))===count($tokens)&&
            (!$async||$op==='advisory')&&(!in_array($op,array('update','advisory'),true)||($_POST['wpi_confirm']??'')==='1')){
            try{
                if($op==='advisory'){if(count($tokens)===1)$state=ComponentAdvisory::scan(reset($tokens));}
                else $state=Work::perform($id,$op,$tokens);
            }catch(\Throwable $error){$state='failed';}
        }
        if(!in_array($state,array('saved','requested','restricted','failed','busy','cached','unreachable','rate_limited'),true))$state='restricted';
        if($async&&$op==='advisory'){wp_send_json(array('state'=>$state,'message'=>self::status($state)));return;}
        require_once __DIR__.'/Navigation.php';
        Navigation::complete(Components::url($id,array('wpi_work_result'=>$state)));
    }
}
