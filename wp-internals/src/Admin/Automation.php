<?php
namespace UIBMS\WPInternals\Admin;
if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/Settings.php';
use UIBMS\WPInternals\Automation\Scheduler;
use UIBMS\WPInternals\Automation\State;
use UIBMS\WPInternals\Automation\Grant;

final class Automation
{
    private static function t(string $s): string {return __($s,'wp-internals');}
    private static function e($s): void {echo esc_html((string)$s);}
    private static function title(string $id): string {return self::t(array('wordpress'=>'WordPress','database'=>'Database','php'=>'PHP')[$id]??'Unknown');}
    private static function status(string $s): string
    {
        return self::t(array('never'=>'Not run yet','disabled'=>'Disabled','pending'=>'Scheduled / pending','running'=>'Running',
            'saved'=>'Recorded','partial'=>'Partial result','failed'=>'Failed','restricted'=>'Restricted / reauthorization required',
            'deferred'=>'Deferred: diagnostic busy','indeterminate'=>'Interrupted / outcome unconfirmed','missing'=>'Native event missing; reconcile',
            'overdue'=>'Overdue','accepted'=>'Accepted by mail transport, not delivery confirmation',
            'suppressed'=>'No email submitted','unknown'=>'Submission outcome unconfirmed','unread'=>'Unread','read'=>'Read',
            'dismissed'=>'Dismissed','claimed'=>'Claimed; outcome not confirmed','ready'=>'Ready')[$s]??'Not verified');
    }
    private static function date(int $at): string
    {
        if(!$at)return self::t('Not recorded');
        return wp_date('Y-m-d H:i T',$at).' / '.gmdate('Y-m-d H:i',$at).' UTC';
    }
    private static function url(string $tab): string {return Settings::url('automation',$tab);}
    private static function begin(string $action): void
    {
        echo '<form method="post" class="wpi-automation-form" action="'.esc_url(admin_url('admin-post.php')).'">';
        echo '<input type="hidden" name="action" value="wpi_automation"><input type="hidden" name="wpi_action" value="'.esc_attr($action).'">';
        self::hidden('wpi_nonce',wp_create_nonce('wpi_automation_'.$action));
    }
    private static function hidden(string $key,string $value): void
    {echo '<input type="hidden" name="'.esc_attr($key).'" value="'.esc_attr($value).'">';}
    private static function button(string $label): void
    {echo '<button type="submit">'.esc_html(self::t($label)).'</button>';}
    private static function checkTitle(string $id): string
    {
        if(strpos($id,'core.')===0)return CoreText::title($id);
        if(strpos($id,'database.')===0)return DatabaseText::title($id);
        return RuntimeText::title($id);
    }
    private static function explanation(array $row): string
    {
        if(!isset($row['evidence'])){
            // Alerts deliberately do not duplicate measurement values; do not
            // fill missing evidence with zero or pretend older evidence is current.
            $notes=array('runtime_php_eol'=>'A scheduled PHP lifecycle observation reported an upstream security-support end date in the past.',
                'runtime_php_near_eol'=>'A scheduled PHP lifecycle observation reported an approaching support end date.',
                'runtime_mariadb_eol'=>'A scheduled database lifecycle observation reported a branch past its community maintenance end date.');
            if(strpos($row['check_id'],'core.')===0)return CoreText::description($row['code']);
            return self::t($notes[$row['code']]??'A scheduled check reported an issue. Review the retained scheduled evidence and its timestamp.');
        }
        if($row['code']==='budget_exhausted')return self::t('The cooperative diagnostic budget was reached; no verified conclusion is available.');
        if(in_array($row['status'],array('restricted','not_verified'),true)&&$row['code']==='check_failed')return self::t('The check could not be completed. Missing evidence is not a healthy result.');
        if(strpos($row['check_id'],'core.')===0)return CoreText::description($row['code']);
        if(strpos($row['check_id'],'database.')===0)return DatabaseText::description($row);
        return RuntimeText::description($row);
    }
    public static function render(): void
    {
        if(!current_user_can('manage_options'))return;
        require_once dirname(__DIR__).'/Automation/Scheduler.php';
        $tab=($_GET['wpi_tab']??'')==='notifications'?'notifications':'schedules';
        $u=wp_get_current_user();
        $email=$u->exists()?(string)$u->user_email:'';
        self::workspace(Scheduler::read(),$tab,$email,Grant::fingerprint($email),$_GET['wpi_auto_result']??'');
    }
    /** Presentation contract: use only recorded, already validated data. */
    public static function workspace(array $view,string $tab,string $email='',?string $confirmation=null,$outcome=''): void
    {
        ?>
        <section id="wpi-automation" class="stack" aria-labelledby="wpi-automation-heading">
            <header class="panel wpi-section-head"><div><h3 id="wpi-automation-heading"><?php self::e(self::t('Automation')); ?></h3>
                <p class="wpi-muted"><?php self::e(self::t('Optional scheduled diagnostics and local notifications. Nothing runs until you explicitly enable it.')); ?></p></div></header>
            <nav class="wpi-nav" aria-label="<?php self::e(self::t('Automation sections')); ?>">
                <?php foreach(array('schedules'=>'Schedules','notifications'=>'Notifications') as $id=>$label): ?>
                <a href="<?php echo esc_url(self::url($id)); ?>"<?php if($tab===$id)echo ' aria-current="page"'; ?>><?php self::e(self::t($label)); ?></a>
                <?php endforeach; ?>
            </nav>
            <?php if(in_array($outcome,array('saved','busy','restricted'),true)): ?>
            <div class="wpi-notice" role="status"<?php if($outcome==='saved')echo ' data-wpi-success'; ?>><p><?php self::e(self::t(array('saved'=>'Configuration saved. Review the current event and result status.',
                'busy'=>'Another automation operation is active. No change was confirmed.',
                'restricted'=>'The operation was not confirmed. Review permissions, stored state and native scheduling before reconciling.')[$outcome])); ?></p></div>
            <?php endif; ?>
            <?php if(($view['storage']??'restricted')==='restricted'||!isset($view['state'])): ?>
            <div class="panel" role="status"><h3><?php self::e(self::t('Automation storage unavailable')); ?></h3><p><?php self::e(self::t('No schedule or notification changes can be confirmed. Existing manual diagnostics are unaffected.')); ?></p></div>
            <?php else: $s=$view['state']; ?>
                <?php if($tab==='schedules'): ?>
                <div class="panel"><h3><?php self::e(self::t('Native scheduling')); ?></h3>
                    <p class="wpi-muted"><?php self::e(self::t('WordPress Cron is best-effort. Low traffic or hosting restrictions may delay execution. Intervals use elapsed hours, not a fixed wall-clock time. No external requests, repairs or complete Deep scans are scheduled.')); ?></p>
                    <?php if(defined('DISABLE_WP_CRON')&&DISABLE_WP_CRON): ?><p><?php self::e(self::t('Page-triggered Cron is disabled. Your host may provide a separate Cron trigger; execution has not been tested here.')); ?></p><?php endif; ?>
                    <?php self::begin('reconcile');self::button('Reconcile existing schedules'); ?></form>
                </div>
                <datalist id="wpi-auto-hours"><option value="1"><option value="6"><option value="12"><option value="24"><option value="168"></datalist>
                <?php foreach(State::PROFILES as $id=>$checks): $p=$s['profiles'][$id]; ?>
                <article class="panel stack wpi-automation-profile" data-profile="<?php echo esc_attr($id); ?>">
                    <header class="wpi-section-head"><h3><?php self::e(self::title($id)); ?></h3><span><?php self::e(self::status($view['profiles'][$id]??'never')); ?></span></header>
                    <?php self::begin('save_profile');self::hidden('wpi_profile',$id); ?>
                        <label><input type="checkbox" name="wpi_enabled" value="1"<?php if($p['enabled'])echo ' checked'; ?>> <?php self::e(self::t('Enable scheduled diagnostics')); ?></label>
                        <label for="wpi-hours-<?php echo esc_attr($id); ?>"><?php self::e(self::t('Interval (hours, 1–168)')); ?></label>
                        <input id="wpi-hours-<?php echo esc_attr($id); ?>" name="wpi_hours" type="number" min="1" max="168" step="1" list="wpi-auto-hours" value="<?php self::e($p['hours']); ?>" required>
                        <label for="wpi-first-<?php echo esc_attr($id); ?>"><?php self::e(self::t('First run in site timezone (optional)')); ?></label>
                        <input id="wpi-first-<?php echo esc_attr($id); ?>" name="wpi_first" type="datetime-local">
                        <p class="wpi-muted"><?php self::e(self::t('Leave empty to start after the interval. Saving an enabled profile authorizes a new schedule. Ambiguous daylight-saving times are rejected.')); ?></p>
                        <?php self::button('Save schedule'); ?>
                    </form>
                    <?php if($p['enabled']): self::begin('disable_profile');self::hidden('wpi_profile',$id);self::hidden('wpi_hours',(string)$p['hours']);self::button('Disable schedule'); ?></form><?php endif; ?>
                    <dl class="wpi-automation-facts">
                        <?php foreach(array('Next due'=>$p['due'],'Last started'=>$p['started'],'Last finished'=>$p['finished']) as $label=>$at): ?>
                        <dt><?php self::e(self::t($label)); ?></dt><dd><?php self::e(self::date($at)); ?></dd>
                        <?php endforeach; ?>
                        <dt><?php self::e(self::t('Last recorded outcome')); ?></dt><dd><?php self::e(self::status($p['outcome'])); ?></dd>
                    </dl>
                    <details><summary><?php self::e(self::t('Scheduled check coverage')); ?></summary>
                        <ul><?php foreach($checks as $check): ?><li><?php self::e(self::checkTitle($check)); ?></li><?php endforeach; ?></ul>
                        <p class="wpi-muted"><?php self::e(self::t('Limited profile only. Active connectivity, vulnerability, integrity, cache and media tests remain manual.')); ?></p>
                    </details>
                    <?php foreach(array('attempt'=>'Latest incomplete scheduled attempt','snapshot'=>'Latest retained scheduled evidence') as $slot=>$label): if($p[$slot]===null)continue; $snap=$p[$slot]; ?>
                    <details><summary><?php self::e(self::t($label)); ?></summary>
                        <p><?php self::e(self::date($snap['at'])); ?> · <?php self::e(self::t($snap['context']==='cli'?'WP-CLI context':'WP-Cron context')); ?></p>
                        <p class="wpi-muted"><?php self::e(self::t('This is scheduled runtime evidence, not an interactive web measurement. An incomplete later attempt may leave earlier usable evidence here.')); ?></p>
                        <?php foreach($snap['findings'] as $row): ?>
                        <div class="panel"><h4><?php self::e(self::checkTitle($row['check_id'])); ?></h4>
                            <a class="wpi-text-action" href="<?php echo esc_url(admin_url('admin.php?page=wp-internals&wpi_view=findings&wpi_tab=history&wpi_area='.array('wordpress'=>'core','database'=>'database','php'=>'runtime')[$id].'&wpi_check='.$row['check_id'].'&wpi_lane=scheduled_'.$snap['context'])); ?>"><?php self::e(self::t('Review scheduled history')); ?></a>
                            <p><?php self::e(self::t(array('healthy'=>'Healthy','information'=>'Information','optimization'=>'Opportunity','warning'=>'Warning','critical'=>'Critical','restricted'=>'Restricted','not_verified'=>'Not verified')[$row['status']])); ?></p>
                            <p><?php self::e(self::explanation($row)); ?></p>
                            <details><summary><?php self::e(self::t('Measurements')); ?></summary><dl class="wpi-automation-facts">
                            <?php foreach(EvidenceText::rows($row) as $fact): ?><dt><?php self::e($fact[0]); ?></dt><dd><?php self::e($fact[1]); ?></dd><?php endforeach; ?>
                            </dl></details>
                        </div>
                        <?php endforeach; ?>
                    </details>
                    <?php endforeach; ?>
                </article>
                <?php endforeach; ?>
                <?php else: ?>
                <article class="panel stack"><h3><?php self::e(self::t('Notification preferences')); ?></h3>
                    <?php self::begin('severity'); ?>
                    <fieldset><legend><?php self::e(self::t('Notify about')); ?></legend>
                    <?php foreach(array('warning'=>'Warnings and critical findings','critical'=>'Critical findings only') as $v=>$label): ?>
                        <label><input type="radio" name="wpi_severity" value="<?php echo esc_attr($v); ?>"<?php if($s['severity']===$v)echo ' checked'; ?>> <?php self::e(self::t($label)); ?></label>
                    <?php endforeach; ?>
                    </fieldset><?php self::button('Save preferences'); ?></form>
                </article>
                <article class="panel stack"><h3><?php self::e(self::t('Optional email digest')); ?></h3>
                    <p><?php self::e(self::status($view['mail_status']??'disabled')); ?></p>
                    <p class="wpi-muted"><?php self::e(self::t('Off by default. At most one daily submission to the confirmed current administrator account, only when new alerts exist. Mail acceptance is not proof of receipt.')); ?></p>
                    <p><?php self::e(self::t('Last submission attempt')); ?>: <?php self::e(self::date($s['mail']['last_attempt'])); ?></p>
                    <?php if($confirmation!==null): self::begin('enable_mail');self::hidden('wpi_confirmation',$confirmation); ?>
                        <label><input type="checkbox" name="wpi_consent" value="1" required> <?php self::e(sprintf(self::t('I authorize daily digests to my current account: %s'),$email)); ?></label>
                        <?php self::button('Enable email digest'); ?></form><?php endif; ?>
                    <?php if($s['mail']['enabled']): self::begin('disable_mail');self::button('Disable email digest'); ?></form><?php endif; ?>
                </article>
                <article class="panel stack"><h3><?php self::e(self::t('Local inbox')); ?></h3>
                    <p class="wpi-muted"><?php self::e(self::t('Up to 100 notifications, retained for 30 days with bounded cleanup. Unchanged issues do not create repeated alerts.')); ?></p>
                    <?php if($s['alert_status']!=='ready'): ?><p role="status"><?php self::e(self::t('Some alerts could not be recorded. Review storage capacity or permissions.')); ?></p><?php endif; ?>
                    <?php if(empty($view['alerts'])): ?><p><?php self::e(self::t('No notifications yet.')); ?></p><?php endif; ?>
                    <?php foreach($view['alerts']??array() as $row): ?>
                    <div class="panel stack"><header class="wpi-section-head"><h4><?php self::e(self::checkTitle($row['check_id'])); ?></h4><span><?php self::e(self::t($row['severity']==='critical'?'Critical':'Warning')); ?></span></header>
                        <p><?php self::e(self::title($row['profile'])); ?> · <?php self::e(self::t($row['context']==='cli'?'WP-CLI context':'WP-Cron context')); ?> · <?php self::e(self::date((int)$row['created_at'])); ?> · <?php self::e(self::status($row['state'])); ?></p>
                        <p><?php self::e(self::explanation($row)); ?></p>
                        <p class="wpi-muted"><?php self::e(self::t('Email')); ?>: <?php self::e(self::status($row['delivery'])); ?></p>
                        <?php if($row['state']!=='dismissed'): ?>
                        <?php if($row['state']==='unread'): self::begin('read');self::hidden('wpi_alert',$row['id']);self::button('Mark read'); ?></form><?php endif; ?>
                        <?php self::begin('dismiss');self::hidden('wpi_alert',$row['id']);self::button('Dismiss'); ?></form>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </article>
                <?php endif; ?>
            <?php endif; ?>
        </section>
        <?php
    }
    /** Every mutation has a native authenticated POST and command-specific nonce. */
    public static function handle(): void
    {
        if(!current_user_can('manage_options')){wp_die(esc_html__('You are not allowed to manage automation.','wp-internals'),'',array('response'=>403));return;}
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){wp_die(esc_html__('A POST request is required.','wp-internals'),'',array('response'=>405));return;}
        $action=$_POST['wpi_action']??'';
        $actions=array('save_profile','disable_profile','reconcile','severity','enable_mail','disable_mail','read','dismiss');
        if(!is_string($action)||!in_array($action,$actions,true)){wp_die(esc_html__('Unknown automation action.','wp-internals'),'',array('response'=>400));return;}
        check_admin_referer('wpi_automation_'.$action,'wpi_nonce');
        require_once dirname(__DIR__).'/Automation/Scheduler.php';
        $out='restricted';$tab='schedules';
        if(in_array($action,array('save_profile','disable_profile'),true)){
            $profile=$_POST['wpi_profile']??'';$hours=State::hours($_POST['wpi_hours']??null);
            $enabled=$action==='save_profile'&&($_POST['wpi_enabled']??'')==='1';
            $raw=$_POST['wpi_first']??'';$first=$raw===''?null:State::firstTime($raw,time(),wp_timezone());
            if(is_string($profile)&&$hours!==null&&($raw===''||$first!==null)&&in_array($_POST['wpi_enabled']??'',array('','1'),true))
                $out=Scheduler::configure($profile,$enabled,$hours,$first);
        }elseif($action==='reconcile')$out=Scheduler::reconcile();
        else{
            $tab='notifications';
            if($action==='severity'&&is_string($_POST['wpi_severity']??null))$out=Scheduler::severity($_POST['wpi_severity']);
            elseif($action==='enable_mail'&&($_POST['wpi_consent']??'')==='1'&&is_string($_POST['wpi_confirmation']??null))$out=Scheduler::configureMail(true,$_POST['wpi_confirmation']);
            elseif($action==='disable_mail')$out=Scheduler::configureMail(false);
            elseif(in_array($action,array('read','dismiss'),true)&&is_string($_POST['wpi_alert']??null))$out=Scheduler::mark($_POST['wpi_alert'],$action==='read'?'read':'dismissed');
        }
        if(!in_array($out,array('saved','busy','restricted'),true))$out='restricted';
        require_once __DIR__.'/Navigation.php';
        Navigation::complete(self::url($tab).'&wpi_auto_result='.$out);
    }
}
