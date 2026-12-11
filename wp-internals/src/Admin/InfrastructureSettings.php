<?php
namespace UIBMS\WPInternals\Admin;

if (!defined('ABSPATH')) { exit; }

require_once __DIR__.'/Settings.php';
require_once __DIR__.'/MonitoringPreferences.php';
require_once dirname(__DIR__).'/Diagnostics/Infrastructure.php';
use UIBMS\WPInternals\Diagnostics\Infrastructure as Collector;
require_once dirname(__DIR__).'/Diagnostics/CacheServices.php';
use UIBMS\WPInternals\Diagnostics\CacheServices;

/** Personal, site-scoped interface defaults; no diagnostic readings stored here. */
final class InfrastructureSettings
{
    const KEY=MonitoringPreferences::KEY;
    const MAX_HOURS=MonitoringPreferences::MAX_HOURS;
    const MAX_INTERVAL=MonitoringPreferences::MAX_INTERVAL;
    const SECTIONS=Settings::INFRA_SECTIONS;

    private static function t(string $s): string { return __($s,'wp-internals'); }
    private static function e($s): void { echo esc_html((string)$s); }

    // Compatibility wrappers for existing Infrastructure renderers and fixtures.
    public static function defaults(): array
    { return MonitoringPreferences::infrastructure(MonitoringPreferences::defaults()); }
    public static function validInterval($n): bool
    { return MonitoringPreferences::validInterval($n); }
    public static function normalize($saved): array
    { return MonitoringPreferences::infrastructure($saved); }
    public static function read(): array
    { return MonitoringPreferences::infrastructure(MonitoringPreferences::read()); }
    public static function parse(array $post): ?array
    { return MonitoringPreferences::parseInfrastructure($post); }
    public static function durationText(int $seconds): string
    { return MonitoringPreferences::durationText($seconds); }
    public static function duration(int $seconds,string $prefix,bool $named=false): void
    { MonitoringPreferences::duration($seconds,$prefix,$named); }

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
        $allowed=Settings::infrastructureAllowed();$prefs=MonitoringPreferences::defaults();$notice='';
        $section=$_POST['wpi_settings_category']??($_GET['wpi_settings_category']??'monitoring');
        $cachePrefs=CacheServices::defaults();$test=array();
        if (!is_string($section)||!isset(self::SECTIONS[$section])) $section='monitoring';
        if ($allowed) {
            $prefs=MonitoringPreferences::read();$cachePrefs=CacheServices::preferences();
            $action=$_POST['wpi_settings_action']??'';
            if (($_SERVER['REQUEST_METHOD']??'')==='POST'&&in_array($action,array('save','restore'),true)) {
                check_admin_referer('wpi_infrastructure_settings','wpi_settings_nonce');
                $new=$action==='restore'?MonitoringPreferences::defaults():MonitoringPreferences::parse($_POST,$prefs);
                if ($new===null) { $section='monitoring'; $notice='Enter a valid duration from 1 second to 99 hours, 59 minutes, 59 seconds. Preferences were not changed.'; }
                else {
                    if ($new!==$prefs) update_user_option(get_current_user_id(),self::KEY,$new,false);
                    $prefs=MonitoringPreferences::read();
                    $notice=$prefs===$new?($action==='restore'?'Default preferences restored.':'Preferences saved.'):'Preferences could not be saved.';
                }
            }
            if (($_SERVER['REQUEST_METHOD']??'')==='POST'&&$action==='save_php_passive') {
                check_admin_referer('wpi_infrastructure_settings','wpi_settings_nonce');
                require_once dirname(__DIR__).'/Monitoring/PhpStats.php';
                $section='monitoring';
                $ok=\UIBMS\WPInternals\Monitoring\PhpStats::configure($_POST['wpi_php_passive_rate']??null);
                $notice=$ok?'PHP collection preference saved.':'PHP collection preference could not be saved.';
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
        $prefs=MonitoringPreferences::normalize($prefs);
        Settings::header($allowed);
        if(!$allowed): ?><div class="wpi-infra-layout"><nav class="wpi-infra-categories" aria-label="<?php self::e(self::t('Settings categories')); ?>"><?php Settings::categoryLink('automation'); ?></nav><div class="wpi-infra-panes"><section class="panel"><h3><?php self::e(self::t('Infrastructure settings are restricted')); ?></h3><p><?php self::e(self::t('Site Health permission and, on multisite, super-administrator access are required.')); ?></p></section></div></div><?php return; endif; ?>
        <form class="wpi-infra-settings-form" method="post" novalidate action="<?php echo esc_url(admin_url('admin.php?page=wp-internals&wpi_view=settings')); ?>">
        <?php wp_nonce_field('wpi_infrastructure_settings','wpi_settings_nonce',false); ?>
        <?php if($notice!==''): ?><p class="panel wpi-infra-settings-notice" role="status"<?php if(in_array($notice,array('Preferences saved.','Default preferences restored.','PHP collection preference saved.','Site-wide cache monitoring preferences saved.'),true))echo ' data-wpi-success'; ?>><?php self::e(self::t($notice)); ?></p><?php endif; ?>
        <fieldset class="wpi-infra-settings-workspace"><legend class="wpi-infra-sr"><?php self::e(self::t('Choose a settings category')); ?></legend>
        <?php foreach(self::SECTIONS as $id=>$row): ?><input type="radio" class="wpi-infra-choice" id="wpi-settings-select-<?php self::e($id); ?>" name="wpi_settings_category" value="<?php self::e($id); ?>" aria-controls="wpi-settings-pane-<?php self::e($id); ?>"<?php if($id===$section)echo ' checked'; ?>><?php endforeach; ?>
        <div class="wpi-infra-layout"><div class="wpi-infra-categories"><?php foreach(self::SECTIONS as $id=>$row): ?><label class="wpi-infra-category" for="wpi-settings-select-<?php self::e($id); ?>"><?php Settings::icon($id); ?><span><strong><?php self::e(self::t($row[0])); ?></strong><small><?php self::e(self::t($row[1])); ?></small></span><span class="wpi-infra-chevron" aria-hidden="true"></span></label><?php endforeach; Settings::categoryLink('automation'); ?></div>
        <div class="wpi-infra-panes">
        <section class="wpi-infra-settings-pane" id="wpi-settings-pane-monitoring">
            <?php self::monitoringCard('Infrastructure',$prefs,'wpi_default_live','wpi-settings-duration','wpi_duration_',
                'Start collecting resource snapshots while you are viewing Infrastructure. Pausing affects only the current page.'); ?>
            <?php self::phpCard($prefs['php']); ?>
            <?php self::policies('Monitoring safeguards','Fixed behaviour, not extra settings.',array(
                array('Hidden tab','Infrastructure pauses when hidden. PHP display refresh suspends; passive collection remains independent.','Always enabled'),
                array('PHP collection','Only explicitly opted-in, sampled WordPress executions. No artificial collection or Cron dependency.','Site-wide'),
                array('Concurrent display requests','Wait for the current browser request to finish.','One per workspace'),
                array('Storage measurements','Live view never repeats directory surveys.','Manual only'),
                array('Infrastructure trends','Browser memory only, cleared when the page is left.','12 samples'),
                array('PHP trends','Up to twelve five-minute aggregate slots per workload and one lifetime extrema row. No individual requests.','Maximum 91 rows')
            ),'At intervals below 30 seconds, Infrastructure CPU, memory and swap gauges update separately; detailed snapshots refresh no more often than every 30 seconds. PHP display reads stored aggregates and bounded native runtime observations.'); ?>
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
                array('Server-side PHP history','Optional bounded numeric summaries and historical extrema; no individual requests, URLs or visitor identities.','Explicit site opt-in'),
                array('Background monitoring','No scheduled PHP sampling; actual WordPress requests trigger collection.','Request-driven'),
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
        <section class="panel wpi-infra-settings-save"><p class="wpi-muted"><?php self::e(self::t('Defaults: Infrastructure on · PHP display 30 seconds · site collection changed separately')); ?></p><div class="wpi-infra-actions"><button type="submit" name="wpi_settings_action" value="restore" formnovalidate><?php self::e(self::t('Restore defaults')); ?></button><button type="submit" name="wpi_settings_action" value="save" class="primary"><?php self::e(self::t('Save preferences')); ?></button></div></section>
        </form><?php
    }
    private static function monitoringCard(string $name,array $profile,string $liveKey,string $prefix,string $fieldPrefix,string $description): void
    {
        ?><section class="panel wpi-infra-settings-card" id="<?php self::e('wpi-monitoring-'.strtolower($name)); ?>">
        <?php self::sectionHead($name,'Personal monitoring preferences.'); ?>
        <div class="wpi-infra-setting-row"><div><strong><?php self::e(self::t('Enable live monitoring by default')); ?></strong><p><?php self::e(self::t($description)); ?></p></div><div class="wpi-infra-setting-control"><label class="wpi-infra-check"><input type="checkbox" name="<?php self::e($liveKey); ?>" value="1"<?php if($profile['live'])echo ' checked'; ?>><?php self::e(self::t('Enable by default')); ?></label></div></div>
        <div class="wpi-infra-setting-row"><div><strong><?php self::e(self::t('Default refresh interval')); ?></strong><p><?php self::e(self::t('Choose any duration of at least one second. The initial setting is 30 seconds. The dashboard can override it temporarily.')); ?></p></div><div class="wpi-infra-setting-control"><?php MonitoringPreferences::duration($profile['interval'],$prefix,true,$fieldPrefix); ?><small><?php self::e(self::t('Minimum 1 second · Maximum 99 h 59 min 59 s')); ?></small><p class="wpi-infra-note"><?php self::e(self::t('Very short intervals may increase server load. A request must finish before the next refresh.')); ?></p></div></div>
        </section><?php
    }

    private static function phpCard(array $profile): void
    {
        require_once dirname(__DIR__).'/Monitoring/PhpStats.php';
        $rate=\UIBMS\WPInternals\Monitoring\PhpStats::configured();
        $supported=PHP_INT_SIZE>=8&&!is_multisite();
        ?><section class="panel wpi-infra-settings-card" id="wpi-monitoring-php">
        <?php self::sectionHead('PHP','Site-wide collection and personal display preferences.'); ?>
        <div class="wpi-infra-setting-row"><div><strong><?php self::e(self::t('Always monitor PHP')); ?></strong><p><?php self::e(self::t('Collect a bounded statistical sample during actual WordPress requests, even when the administrator is offline. No scheduled jobs or individual request logs.')); ?></p></div>
        <div class="wpi-infra-setting-control">
        <?php if($supported): ?><label><?php self::e(self::t('Percentage of eligible requests')); ?><select name="wpi_php_passive_rate" id="wpi-php-passive-rate"><?php foreach(array(0=>'Disabled',1=>'1% (low overhead candidate)',5=>'5%',10=>'10%',100=>'100% (higher load)') as $n=>$label): ?><option value="<?php self::e($n); ?>"<?php if($rate===$n)echo ' selected'; ?>><?php self::e(self::t($label)); ?></option><?php endforeach; ?></select></label>
        <small><?php self::e(self::t('Sampling may miss extremes. Selected requests use an isolated native database connection and may add latency. Custom database drop-ins and persistent connections are not supported. Increase the rate only after measuring overhead.')); ?></small><button type="submit" class="primary" name="wpi_settings_action" value="save_php_passive"><?php self::e(self::t('Save PHP collection')); ?></button>
        <?php else: ?><span><?php self::e(self::t('Persistent PHP collection is not available in this environment. Native runtime status remains available to permitted administrators.')); ?></span><?php endif; ?>
        </div></div>
        <input type="hidden" name="wpi_php_default_live" value="<?php self::e($profile['live']?'1':'0'); ?>">
        <div class="wpi-infra-setting-row"><div><strong><?php self::e(self::t('Dashboard refresh interval')); ?></strong><p><?php self::e(self::t('This updates the display only. It never starts or stops passive collection.')); ?></p></div><div class="wpi-infra-setting-control"><?php MonitoringPreferences::duration($profile['interval'],'wpi-settings-php-duration',true,'wpi_php_duration_'); ?><small><?php self::e(self::t('Very frequent display requests may increase server load. Save preferences below.')); ?></small></div></div>
        </section><?php
    }

    private static function integrationCard(string $id,string $name,array $prefs,array $result): void
    {
        $sources=CacheServices::availability($id);
        $mode=$prefs['mode']??'auto';$monitor=!empty($prefs['monitor']);
        $label=$sources['auto']?self::t('Existing configuration detected'):self::t('No supported automatic endpoint');
        ?><section class="panel wpi-infra-settings-card wpi-cache-card" id="wpi-cache-<?php self::e($id); ?>">
            <header class="wpi-infra-settings-section-head"><div class="wpi-cache-title"><?php Settings::icon('integrations'); ?><h3><?php self::e(self::t($name)); ?></h3></div><p class="wpi-muted"><?php self::e($label); ?></p></header>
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
