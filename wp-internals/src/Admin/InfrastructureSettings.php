<?php
namespace UIBMS\WPInternals\Admin;

if (!defined('ABSPATH')) { exit; }

require_once dirname(__DIR__).'/Diagnostics/Infrastructure.php';
use UIBMS\WPInternals\Diagnostics\Infrastructure as Collector;
require_once dirname(__DIR__).'/Diagnostics/CacheServices.php';
use UIBMS\WPInternals\Diagnostics\CacheServices;

/** Personal, site-scoped interface defaults; no diagnostic readings stored here. */
final class InfrastructureSettings
{
    const KEY='wpi_infrastructure_preferences';
    const MAX_HOURS=99;
    const MAX_INTERVAL=359999;
    const SECTIONS=array(
        'monitoring'=>array('Monitoring','Refresh and session defaults'),
        'display'=>array('Information display','Layout and availability'),
        'privacy'=>array('Data & privacy','Read-only monitoring policy'),
        'integrations'=>array('Integrations','Cache service connectivity'),
    );

    private static function t(string $s): string { return __($s,'wp-internals'); }
    private static function e($s): void { echo esc_html((string)$s); }

    public static function defaults(): array
    { return array('live'=>true,'interval'=>30,'missing_open'=>false); }

    public static function validInterval($n): bool
    { return is_int($n)&&$n>=1&&$n<=self::MAX_INTERVAL; }

    public static function normalize($saved): array
    {
        $d=self::defaults();
        if (!is_array($saved)) return $d;
        foreach (array('live','missing_open') as $k) {
            if (isset($saved[$k])&&is_bool($saved[$k])) $d[$k]=$saved[$k];
        }
        if (self::validInterval($saved['interval']??null)) $d['interval']=$saved['interval'];
        return $d;
    }

    public static function read(): array
    {
        // No settings read for unauthorized users or outside this workspace.
        if (!Collector::permitted()||!function_exists('get_user_option')) return self::defaults();
        return self::normalize(get_user_option(self::KEY));
    }

    /** Parse only plain, bounded decimal fields; no coercion of arrays or invalid values. */
    public static function parse(array $post): ?array
    {
        $n=array();
        foreach (array('hours'=>self::MAX_HOURS,'minutes'=>59,'seconds'=>59) as $key=>$max) {
            $v=$post['wpi_duration_'.$key]??null;
            if (!is_string($v)||!preg_match('/\A[0-9]{1,2}\z/D',$v)||(int)$v>$max) return null;
            $n[$key]=(int)$v;
        }
        $interval=$n['hours']*3600+$n['minutes']*60+$n['seconds'];
        $live=$post['wpi_default_live']??'0'; $display=$post['wpi_missing_open']??null;
        if (!self::validInterval($interval)||!in_array($live,array('0','1'),true)||!in_array($display,array('0','1'),true)) return null;
        return array('live'=>$live==='1','interval'=>$interval,'missing_open'=>$display==='1');
    }

    public static function durationText(int $seconds): string
    {
        $h=intdiv($seconds,3600);$m=intdiv($seconds%3600,60);$s=$seconds%60;
        $parts=array();
        if ($h) $parts[]=sprintf(self::t('%s h'),$h);
        if ($m) $parts[]=sprintf(self::t('%s min'),$m);
        if ($s||!$parts) $parts[]=sprintf(self::t('%s s'),$s);
        return implode(' ',$parts);
    }

    public static function duration(int $seconds,string $prefix,bool $named=false): void
    {
        $units=array('hours'=>array(intdiv($seconds,3600),self::MAX_HOURS,'Hours','hr'),
            'minutes'=>array(intdiv($seconds%3600,60),59,'Minutes','min'),
            'seconds'=>array($seconds%60,59,'Seconds','sec'));
        ?><div class="wpi-infra-duration" role="group" aria-label="<?php self::e(self::t('Refresh interval duration')); ?>">
        <?php $first=true;foreach($units as $key=>$unit):if(!$first): ?><span class="wpi-infra-duration-colon" aria-hidden="true">:</span><?php endif;$first=false; ?>
            <label class="wpi-infra-duration-unit"><input id="<?php self::e($prefix.'-'.$key); ?>" type="number" inputmode="numeric" min="0" max="<?php self::e($unit[1]); ?>" step="1" value="<?php self::e(str_pad((string)$unit[0],2,'0',STR_PAD_LEFT)); ?>" aria-label="<?php self::e(self::t($unit[2])); ?>"<?php if($named): ?> name="<?php self::e('wpi_duration_'.$key); ?>" required<?php endif; ?>><small><?php self::e(self::t($unit[3])); ?></small></label>
        <?php endforeach; ?></div><?php
    }

    private static function icon(string $name): void
    {
        $paths=array(
            'monitoring'=>'<path d="M2 12h5l3-8 4 16 3-8h5"/>',
            'display'=>'<rect x="3" y="4" width="18" height="16"/><path d="M3 9h18M10 9v11"/>',
            'privacy'=>'<path d="M12 3 4 6v6c0 4 3 7 8 9 5-2 8-5 8-9V6zM9 12l2 2 4-4"/>',
            'integrations'=>'<rect x="9" y="2" width="6" height="6"/><rect x="2" y="16" width="6" height="6"/><rect x="16" y="16" width="6" height="6"/><path d="M12 8v4H5v4m7-4h7v4"/>',
            'settings'=>'<circle cx="12" cy="12" r="3"/><path d="M12 2v3m0 14v3M2 12h3m14 0h3M5 5l2 2m10 10 2 2M5 19l2-2M17 7l2-2"/><circle cx="12" cy="12" r="8"/>',
        );
        echo '<svg class="wpi-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.($paths[$name]??$paths['settings']).'</svg>';
    }

    private static function sectionHead(string $title,string $desc): void
    { ?><header class="wpi-infra-settings-section-head"><h3><?php self::e(self::t($title)); ?></h3><p class="wpi-muted"><?php self::e(self::t($desc)); ?></p></header><?php }

    private static function policies(string $title,string $desc,array $rows,string $note=''): void
    {
        ?><section class="panel wpi-infra-settings-card"><?php self::sectionHead($title,$desc); ?><dl class="wpi-infra-policy-list">
        <?php foreach($rows as $row): ?><div class="wpi-infra-policy-row"><dt><?php self::e(self::t($row[0])); ?><small><?php self::e(self::t($row[1])); ?></small></dt><dd><?php self::e(self::t($row[2])); ?></dd></div><?php endforeach; ?></dl>
        <?php if($note!==''): ?><p class="wpi-infra-note"><?php self::e(self::t($note)); ?></p><?php endif; ?></section><?php
    }

    public static function render(): void
    {
        $allowed=Collector::permitted();$prefs=self::defaults();$notice='';
        $section=$_POST['wpi_settings_category']??($_GET['wpi_settings_category']??'monitoring');
        $cachePrefs=CacheServices::defaults();$test=array();
        if (!is_string($section)||!isset(self::SECTIONS[$section])) $section='monitoring';
        if ($allowed) {
            $prefs=self::read();$cachePrefs=CacheServices::preferences();
            $action=$_POST['wpi_settings_action']??'';
            if (($_SERVER['REQUEST_METHOD']??'')==='POST'&&in_array($action,array('save','restore'),true)) {
                check_admin_referer('wpi_infrastructure_settings','wpi_settings_nonce');
                $new=$action==='restore'?self::defaults():self::parse($_POST);
                if ($new===null) { $section='monitoring'; $notice='Enter a valid duration from 1 second to 99 hours, 59 minutes, 59 seconds. Preferences were not changed.'; }
                else {
                    if ($new!==$prefs) update_user_option(get_current_user_id(),self::KEY,$new,false);
                    $prefs=self::read();
                    $notice=$prefs===$new?($action==='restore'?'Default preferences restored.':'Preferences saved.'):'Preferences could not be saved.';
                }
            }
            if (($_SERVER['REQUEST_METHOD']??'')==='POST'&&in_array($action,array('save_cache','test_redis','test_memcached'),true)) {
                check_admin_referer('wpi_infrastructure_settings','wpi_settings_nonce');
                $section='integrations';
                $new=CacheServices::parse($_POST);
                if($new===null) {$notice='Invalid service preferences. Nothing was changed.';}
                elseif($action==='save_cache'){
                    if(function_exists('update_option'))update_option(CacheServices::OPTION,$new,false);
                    $cachePrefs=CacheServices::preferences();
                    $notice=$cachePrefs===$new?'Site-wide cache monitoring preferences saved.':'Cache monitoring preferences could not be saved.';
                }else{
                    $cachePrefs=$new;$service=$action==='test_redis'?'redis':'memcached';
                    $test[$service]=CacheServices::probe($service,$new[$service]['mode']);
                    $notice='Connection test completed. See measured statistics and diagnostic details below. No preferences or cache data were changed.';
                }
            }
        }
        self::workspace($prefs,$section,$allowed,$notice,$cachePrefs,$test);
    }

    public static function workspace(array $prefs,string $section='monitoring',bool $allowed=true,string $notice='',array $cachePrefs=array(),array $test=array()): void
    {
        $prefs=self::normalize($prefs);
        ?><section class="panel wpi-infra-header" aria-labelledby="wpi-settings-heading"><div class="wpi-infra-head-copy"><?php self::icon('settings'); ?><div><h2 id="wpi-settings-heading"><?php self::e(self::t('Infrastructure settings')); ?></h2><p class="wpi-muted"><?php self::e(self::t('Manage your monitoring and display preferences.')); ?></p></div></div><a class="wpi-infra-back" href="<?php echo esc_url(admin_url('admin.php?page=wp-internals&wpi_view=infrastructure')); ?>"><?php self::e(self::t('Back to Infrastructure')); ?> &rarr;</a></section>
        <?php if(!$allowed): ?><section class="panel"><h3><?php self::e(self::t('Infrastructure settings are restricted')); ?></h3><p><?php self::e(self::t('Site Health permission and, on multisite, super-administrator access are required.')); ?></p></section><?php return; endif; ?>
        <form class="wpi-infra-settings-form" method="post" novalidate action="<?php echo esc_url(admin_url('admin.php?page=wp-internals&wpi_view=settings')); ?>">
        <?php wp_nonce_field('wpi_infrastructure_settings','wpi_settings_nonce',false); ?>
        <?php if($notice!==''): ?><p class="panel wpi-infra-settings-notice" role="status"><?php self::e(self::t($notice)); ?></p><?php endif; ?>
        <fieldset class="wpi-infra-settings-workspace"><legend class="wpi-infra-sr"><?php self::e(self::t('Choose a settings category')); ?></legend>
        <?php foreach(self::SECTIONS as $id=>$row): ?><input type="radio" class="wpi-infra-choice" id="wpi-settings-select-<?php self::e($id); ?>" name="wpi_settings_category" value="<?php self::e($id); ?>" aria-controls="wpi-settings-pane-<?php self::e($id); ?>"<?php if($id===$section)echo ' checked'; ?>><?php endforeach; ?>
        <div class="wpi-infra-layout"><div class="wpi-infra-categories"><?php foreach(self::SECTIONS as $id=>$row): ?><label class="wpi-infra-category" for="wpi-settings-select-<?php self::e($id); ?>"><?php self::icon($id); ?><span><strong><?php self::e(self::t($row[0])); ?></strong><small><?php self::e(self::t($row[1])); ?></small></span><span class="wpi-infra-chevron" aria-hidden="true"></span></label><?php endforeach; ?></div>
        <div class="wpi-infra-panes">
        <section class="wpi-infra-settings-pane" id="wpi-settings-pane-monitoring">
            <section class="panel wpi-infra-settings-card"><?php self::sectionHead('Live monitoring','Personal defaults for opening Infrastructure.'); ?>
                <div class="wpi-infra-setting-row"><div><strong><?php self::e(self::t('Live view on opening Infrastructure')); ?></strong><p><?php self::e(self::t('Start collecting resource snapshots while you are viewing the dashboard. Pausing live view affects only the current page.')); ?></p></div><div class="wpi-infra-setting-control"><label class="wpi-infra-check"><input type="checkbox" name="wpi_default_live" value="1"<?php if($prefs['live'])echo ' checked'; ?>><?php self::e(self::t('Enable by default')); ?></label></div></div>
                <div class="wpi-infra-setting-row"><div><strong><?php self::e(self::t('Default refresh interval')); ?></strong><p><?php self::e(self::t('Choose any duration of at least one second. The initial setting is 30 seconds. The dashboard can override it temporarily.')); ?></p></div><div class="wpi-infra-setting-control"><?php self::duration($prefs['interval'],'wpi-settings-duration',true); ?><small><?php self::e(self::t('Minimum 1 second · Maximum 99 h 59 min 59 s')); ?></small><p class="wpi-infra-note"><?php self::e(self::t('Very short intervals may increase server load. A request must finish before the next refresh.')); ?></p></div></div>
            </section>
            <?php self::policies('Monitoring safeguards','Fixed behaviour, not extra settings.',array(
                array('Pause when the tab is hidden','Resume only when the dashboard becomes visible.','Always enabled'),
                array('Stop when leaving Infrastructure','No scheduled or background collection.','Always enabled'),
                array('Concurrent requests','Wait for the current browser request to finish.','One at a time'),
                array('Storage measurements','Live view never repeats directory surveys.','Manual only'),
                array('Session trends','Browser memory only, cleared when the page is left.','12 samples')
            ),'At intervals below 30 seconds, CPU, memory and swap gauges update separately. Detailed measurements refresh no more often than every 30 seconds automatically; their timestamps remain visible.'); ?>
        </section>
        <section class="wpi-infra-settings-pane" id="wpi-settings-pane-display">
            <section class="panel wpi-infra-settings-card"><?php self::sectionHead('Information display','Technical table preferences.'); ?>
                <div class="wpi-infra-setting-row"><div><strong><?php self::e(self::t('Unavailable readings')); ?></strong><p><?php self::e(self::t('Available measurements appear first in every expanded card. Unavailable readings retain their scope and explanation.')); ?></p></div><div class="wpi-infra-setting-control wpi-infra-radio-stack">
                <label><input type="radio" name="wpi_missing_open" value="0"<?php if(!$prefs['missing_open'])echo ' checked'; ?>><span><?php self::e(self::t('Collapsed by default')); ?><small><?php self::e(self::t('Keep unavailable readings behind a secondary disclosure.')); ?></small></span></label>
                <label><input type="radio" name="wpi_missing_open" value="1"<?php if($prefs['missing_open'])echo ' checked'; ?>><span><?php self::e(self::t('Show details by default')); ?><small><?php self::e(self::t('Display the full secondary table when opening a card.')); ?></small></span></label></div></div>
            </section>
            <?php self::policies('Information structure','Measurement, value, scope and explanation.',array(array('Technical table · Available first','Responsive stacked rows on narrow screens.','Always enabled'))); ?>
        </section>
        <section class="wpi-infra-settings-pane" id="wpi-settings-pane-privacy">
            <?php self::policies('Data & privacy','The read-only boundary remains fixed.',array(
                array('Server-side performance history','Session readings are not saved to the database.','Disabled'),
                array('Background monitoring','No scheduled sampling.','Disabled'),
                array('Scope and source','Server, container and account resources are not equivalent.','Always displayed'),
                array('Unavailable measurements','Missing data is not zero or healthy.','Never estimated'),
                array('Preference storage','Only interface defaults, not collected readings.','Per administrator / site')
            ),'No shell access, server configuration or cache mutations. Only explicitly authorized cache endpoints receive fixed diagnostic protocol commands; no telemetry.'); ?>
        </section>
        <section class="wpi-infra-settings-pane" id="wpi-settings-pane-integrations">
            <?php self::integrationCard('redis','Redis / Valkey',$cachePrefs['redis']??CacheServices::defaults()['redis'],$test['redis']??array()); ?>
            <?php self::integrationCard('memcached','Memcached',$cachePrefs['memcached']??CacheServices::defaults()['memcached'],$test['memcached']??array()); ?>
            <section class="panel wpi-infra-settings-save"><p class="wpi-muted"><?php self::e(self::t('Integration preferences apply to this site, not just this administrator.')); ?></p><button id="wpi-cache-save" type="submit" class="primary" name="wpi_settings_action" value="save_cache"><?php self::e(self::t('Save integrations')); ?></button></section>
            <?php self::policies('Collection sources','Native local caches need no connection settings.',array(
                array('OPcache and APCu','Existing PHP runtime information.','Native'),
                array('Redis / Valkey','Single-instance TCP, verified TLS or Unix socket.','Supported'),
                array('Memcached','Single-instance text protocol, TCP, verified TLS or Unix socket.','Supported'),
                array('Provider quotas and inodes','No account usage inferred from filesystem capacity.','Future adapter')
            ),'No service installation, key access, cache flushes or credentials in the database. Complex Redis topologies, URL-only configuration, client-certificate TLS and Memcached SASL require future adapters.'); ?>
        </section>
        </div></div></fieldset>
        <section class="panel wpi-infra-settings-save"><p class="wpi-muted"><?php self::e(self::t('Defaults: live view enabled · 30 seconds')); ?></p><div class="wpi-infra-actions"><button type="submit" name="wpi_settings_action" value="restore" formnovalidate><?php self::e(self::t('Restore defaults')); ?></button><button type="submit" name="wpi_settings_action" value="save" class="primary"><?php self::e(self::t('Save preferences')); ?></button></div></section>
        </form><?php
    }
    private static function integrationCard(string $id,string $name,array $prefs,array $result): void
    {
        $sources=CacheServices::availability($id);
        $mode=$prefs['mode']??'auto';$monitor=!empty($prefs['monitor']);
        $label=$sources['auto']?self::t('Existing configuration detected'):self::t('No supported automatic endpoint');
        ?><section class="panel wpi-infra-settings-card wpi-cache-card" id="wpi-cache-<?php self::e($id); ?>">
            <header class="wpi-infra-settings-section-head"><div class="wpi-cache-title"><?php self::icon('integrations'); ?><h3><?php self::e(self::t($name)); ?></h3></div><p class="wpi-muted"><?php self::e($label); ?></p></header>
            <div class="wpi-infra-setting-row"><div><strong><?php self::e(self::t('Connection mode')); ?></strong><p><?php self::e(self::t('Select a supported existing configuration or a server-approved endpoint. No arbitrary host probing.')); ?></p></div><div class="wpi-infra-setting-control wpi-infra-radio-stack">
                <?php foreach(array('auto'=>array('Automatic detection',$sources['auto']?'Supported configuration detected.':'No supported explicit configuration detected.'),
                    'manual'=>array('Manual connection',$sources['manual']?'Server-approved profile available.':'Requires a WPI_CACHE_ENDPOINTS profile in secure server configuration.'),
                    'disabled'=>array('Disabled','Do not connect to this service.')) as $value=>$row): ?>
                    <label><input type="radio" name="<?php self::e('wpi_cache_'.$id.'_mode'); ?>" value="<?php self::e($value); ?>"<?php if($mode===$value)echo ' checked'; ?>><span><?php self::e(self::t($row[0])); ?><small><?php self::e(self::t($row[1])); ?></small></span></label>
                <?php endforeach; ?>
            </div></div>
            <div class="wpi-infra-setting-row"><div><strong><?php self::e(self::t('Authentication and transport')); ?></strong><p><?php self::e(self::t('Use credentials and transport from the approved configuration. Passwords are never displayed or saved here. TLS certificates must be verified.')); ?></p></div><div class="wpi-infra-setting-control"><span><?php self::e(self::t($sources['manual']?'Server-approved profile available':'Server-approved profile not configured')); ?></span><small><?php self::e(self::t('Manual endpoints are defined by the site operator, not browser-submitted addresses.')); ?></small></div></div>
            <div class="wpi-infra-setting-row"><div><strong><?php self::e(self::t('Enable service monitoring')); ?></strong><p><?php self::e(self::t('After saving, collect a short read-only sample during detailed Infrastructure refreshes. Never during one-second compute-only sampling.')); ?></p></div><div class="wpi-infra-setting-control"><label class="wpi-infra-check"><input type="checkbox" name="<?php self::e('wpi_cache_'.$id.'_monitor'); ?>" value="1"<?php if($monitor)echo ' checked'; ?>><?php self::e(self::t('Monitor this service')); ?></label><small><?php self::e(self::t('Disabled mode always takes precedence.')); ?></small></div></div>
            <?php if($result): ?><div class="wpi-cache-result" role="status"><strong><?php self::e(self::t(CacheServices::label($result))); ?></strong><small><?php self::e($result['time']??''); ?><?php if(isset($result['latency'])): ?> · <?php self::e(number_format_i18n($result['latency'],2).' ms'); ?><?php endif; ?><?php if(isset($result['stats']['version'])): ?> · <?php self::e(self::t($result['stats']['engine']).' '.$result['stats']['version']); ?><?php endif; ?></small></div><?php endif; ?>
            <?php if($result):
                require_once __DIR__.'/Infrastructure.php';
                Infrastructure::connectionTestDetails($id,$result);
            endif; ?>
            <div class="wpi-cache-actions"><button class="wpi-infra-plain-button" type="submit" name="wpi_settings_action" value="<?php self::e('test_'.$id); ?>"><?php self::e(self::t('Test connection')); ?></button><small><?php self::e(self::t('Tests the selected mode once and shows the available measurements. To collect them in Infrastructure, enable monitoring and Save integrations.')); ?></small></div>
        </section><?php
    }

}
