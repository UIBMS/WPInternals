<?php
/**
 * Plugin Name: WP Internals by UIBMS
 * Description: WordPress diagnostics, optimization and repair. On-demand and optional scheduled diagnostics.
 * Version: 0.0.52
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: UIBMS
 * Text Domain: wp-internals
 */

namespace UIBMS\WPInternals;

if (!defined('ABSPATH')) {
    exit;
}

// Optional passive PHP collection. Core already loaded its autoloaded options
// to resolve active plugins; never load the collector for an absent consent.
if (PHP_INT_SIZE>=8&&function_exists('wp_load_alloptions')) {
    $wpiPhpOptions=wp_load_alloptions();
    $wpiPhpRate=is_array($wpiPhpOptions)?($wpiPhpOptions['uibms_wpi_php_passive_rate']??null):null;
    unset($wpiPhpOptions);
    if(in_array($wpiPhpRate,array('1','5','10','100',1,5,10,100),true)&&!is_multisite()){
        // Select before including the collector: unsampled requests do not load it.
        $wpiPhpSelected=false;
        try{$wpiPhpSelected=(int)$wpiPhpRate===100||random_int(1,100)<=(int)$wpiPhpRate;}catch(\Throwable $e){}
        if($wpiPhpSelected){
            require_once __DIR__.'/src/Monitoring/PhpStats.php';
            Monitoring\PhpStats::register((int)$wpiPhpRate);
        }
        unset($wpiPhpSelected);
    }
    unset($wpiPhpRate);
}

// A deliberately scheduled, one-shot diagnostic callback is registered only
// in native Cron or WP-CLI execution contexts. No frontend hook, query, or I/O.
if ((defined('DOING_CRON') && DOING_CRON) || (defined('WP_CLI') && WP_CLI)) {
    add_action('uibms_wpi_cron_probe', static function ($token) {
        require_once __DIR__ . '/src/Diagnostics/CoreCronProbe.php';
        Diagnostics\CoreCronProbe::observe($token);
    }, 10, 1);
    add_action('uibms_wpi_automation_dispatch', static function ($token) {
        require_once __DIR__.'/src/Automation/Scheduler.php';
        Automation\Scheduler::dispatch($token);
    },10,1);
    add_action('uibms_wpi_automation_digest', static function ($token) {
        require_once __DIR__.'/src/Automation/Scheduler.php';
        Automation\Scheduler::digest($token);
    },10,1);
    if (defined('DOING_CRON') && DOING_CRON) {
        return;
    }
}

// Ordinary public requests load nothing else. AJAX, network and user admin
// are intentionally excluded; this batch exposes a site-level dashboard only.
$wpiAdmin=is_admin();
// Native lifecycle registration only in administration/CLI, no frontend I/O.
// Activation/deactivation callbacks load automation only on the exact native hook.
if (($wpiAdmin || (defined('WP_CLI') && WP_CLI)) && function_exists('register_activation_hook') && function_exists('register_deactivation_hook')) {
    register_activation_hook(__FILE__,static function($networkWide=false){
        require_once __DIR__.'/src/Automation/Scheduler.php';
        Automation\Scheduler::lifecycle((bool)$networkWide,true);
        require_once __DIR__.'/src/Monitoring/PhpStats.php';
        Monitoring\PhpStats::lifecycle();
    });
    register_deactivation_hook(__FILE__,static function($networkWide=false){
        require_once __DIR__.'/src/Automation/Scheduler.php';
        Automation\Scheduler::lifecycle((bool)$networkWide,false);
        require_once __DIR__.'/src/Monitoring/PhpStats.php';
        Monitoring\PhpStats::lifecycle();
    });
}
if (!$wpiAdmin || wp_doing_ajax() || is_network_admin() || is_user_admin()) {
    return;
}

add_action('admin_menu', static function () {
    if (!current_user_can('manage_options')) {
        return;
    }
    require_once __DIR__ . '/src/Admin/Menu.php';
    Admin\Menu::register(__FILE__);
});

// The authorized write route is registered only in site administration.
add_action('admin_post_wpi_run_diagnostics', static function () {
    require_once __DIR__ . '/src/Admin/Menu.php';
    Admin\Menu::handleRun();
});

/** Authenticated, read-only fragment response. Registered only in site admin. */
add_action('admin_post_wpi_infra_sample', static function () {
    require_once __DIR__ . '/src/Admin/Infrastructure.php';
    Admin\Infrastructure::handleSample();
});

add_action('admin_post_wpi_automation',static function(){
    require_once __DIR__.'/src/Admin/Automation.php';
    Admin\Automation::handle();
});

add_action('admin_post_wpi_component_work',static function(){
    require_once __DIR__.'/src/Admin/ComponentActions.php';
    Admin\ComponentActions::handle();
});

add_action('admin_post_wpi_database_maintenance',static function(){
    require_once __DIR__.'/src/Admin/DatabaseMaintenanceView.php';
    Admin\DatabaseMaintenanceView::handle();
});
