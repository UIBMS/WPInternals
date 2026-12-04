<?php
namespace UIBMS\WPInternals\Admin;
if (!defined('ABSPATH')) { exit; }

/** Shared Settings navigation; independent forms and permissions per section. */
final class Settings
{
    const INFRA_SECTIONS=array(
        'monitoring'=>array('Monitoring','Refresh and session defaults'),
        'display'=>array('Information display','Layout and availability'),
        'privacy'=>array('Data & privacy','Read-only monitoring policy'),
        'integrations'=>array('Integrations','Cache service connectivity'),
    );
    const AUTOMATION=array('Automation','Schedules and notifications');
    private static function t(string $s): string {return __($s,'wp-internals');}
    private static function e($s): void {echo esc_html((string)$s);}
    public static function isAutomation(array $query): bool
    {
        return ($query['wpi_view']??'')==='automation' ||
            (($query['wpi_view']??'')==='settings' && ($query['wpi_settings_category']??'')==='automation');
    }
    public static function url(string $section,string $tab='schedules'): string
    {
        if($section!=='automation'&&!isset(self::INFRA_SECTIONS[$section]))$section='monitoring';
        $path='admin.php?page=wp-internals&wpi_view=settings&wpi_settings_category='.$section;
        if($section==='automation')$path.='&wpi_tab='.($tab==='notifications'?'notifications':'schedules');
        return admin_url($path);
    }
    public static function infrastructureAllowed(): bool
    {
        return current_user_can('manage_options')&&current_user_can('view_site_health_checks')
            &&(!is_multisite()||(function_exists('is_super_admin')&&is_super_admin()));
    }
    public static function icon(string $name): void
    {
        $paths=array(
            'monitoring'=>'<path d="M2 12h5l3-8 4 16 3-8h5"/>',
            'display'=>'<rect x="3" y="4" width="18" height="16"/><path d="M3 9h18M10 9v11"/>',
            'privacy'=>'<path d="M12 3 4 6v6c0 4 3 7 8 9 5-2 8-5 8-9V6zM9 12l2 2 4-4"/>',
            'integrations'=>'<rect x="9" y="2" width="6" height="6"/><rect x="2" y="16" width="6" height="6"/><rect x="16" y="16" width="6" height="6"/><path d="M12 8v4H5v4m7-4h7v4"/>',
            'automation'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18m-9 3v4l3 2"/>',
            'settings'=>'<circle cx="12" cy="12" r="3"/><path d="M12 2v3m0 14v3M2 12h3m14 0h3M5 5l2 2m10 10 2 2M5 19l2-2M17 7l2-2"/><circle cx="12" cy="12" r="8"/>',
        );
        echo '<svg class="wpi-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.($paths[$name]??$paths['settings']).'</svg>';
    }

    public static function header(bool $back=false): void
    {
        ?><section class="panel wpi-infra-header" aria-labelledby="wpi-settings-heading"><div class="wpi-infra-head-copy"><?php self::icon('settings'); ?><div><h2 id="wpi-settings-heading"><?php self::e(self::t('Settings')); ?></h2><p class="wpi-muted"><?php self::e(self::t('Manage monitoring, display, integrations and automation.')); ?></p></div></div><?php if($back): ?><a class="wpi-infra-back" href="<?php echo esc_url(admin_url('admin.php?page=wp-internals&wpi_view=infrastructure')); ?>"><?php self::e(self::t('Back to Infrastructure')); ?> &rarr;</a><?php endif; ?></section><?php
    }
    public static function categoryLink(string $section,bool $active=false): void
    {
        $row=$section==='automation'?self::AUTOMATION:(self::INFRA_SECTIONS[$section]??null);
        if($row===null)return;
        ?><a class="wpi-infra-category wpi-settings-category-link" href="<?php echo esc_url(self::url($section)); ?>"<?php if($active)echo ' aria-current="page"'; ?>><?php self::icon($section); ?><span><strong><?php self::e(self::t($row[0])); ?></strong><small><?php self::e(self::t($row[1])); ?></small></span><span class="wpi-infra-chevron" aria-hidden="true"></span></a><?php
    }
    public static function automationWorkspace(callable $render,bool $infrastructureAllowed): void
    {
        self::header(false);
        ?><div class="wpi-infra-settings-workspace"><div class="wpi-infra-layout">
            <nav class="wpi-infra-categories" aria-label="<?php self::e(self::t('Settings categories')); ?>">
                <?php if($infrastructureAllowed)foreach(self::INFRA_SECTIONS as $section=>$row)self::categoryLink($section); ?>
                <?php self::categoryLink('automation',true); ?>
            </nav>
            <div class="wpi-infra-panes wpi-settings-automation-pane"><?php $render(); ?></div>
        </div></div><?php
    }
    public static function render(): void
    {
        if(!current_user_can('manage_options'))return;
        if(self::isAutomation($_GET)){
            require_once __DIR__.'/Automation.php';
            self::automationWorkspace(static function(){Automation::render();},self::infrastructureAllowed());
            return;
        }
        require_once __DIR__.'/InfrastructureSettings.php';
        InfrastructureSettings::render();
    }
}
