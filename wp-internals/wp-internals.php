<?php
/**
 * Plugin Name: WP Internals by UIBMS
 * Description: WordPress diagnostics, optimization and repair. Administration foundation.
 * Version: 0.0.3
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
