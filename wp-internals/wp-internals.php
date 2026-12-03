<?php
/**
 * Plugin Name: WP Internals by UIBMS
 * Description: WordPress diagnostics, optimization and repair. On-demand diagnostic foundation.
 * Version: 0.0.18
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: UIBMS
 * Text Domain: wp-internals
 */

namespace UIBMS\WPInternals;

if (!defined('ABSPATH')) {
    exit;
}

// Ordinary public requests load nothing else. AJAX, network and user admin
// are intentionally excluded; this batch exposes a site-level dashboard only.
if (!is_admin() || wp_doing_ajax() || is_network_admin() || is_user_admin()) {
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
