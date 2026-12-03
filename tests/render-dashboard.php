<?php
// Local browser fixture: uses actual plugin markup, approximates WP admin chrome.
// Never distributed with the plugin.
define('ABSPATH', dirname(__DIR__) . '/');
function current_user_can($cap) { return in_array($cap, array('manage_options', 'view_site_health_checks'), true); }
function __($s, $domain) { return $s; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function esc_html_e($s, $domain) { echo esc_html($s); }
function get_bloginfo($key) { return '7.1.5'; }
function admin_url($path) { return 'http://example.invalid/wp-admin/' . $path; }
function esc_url($s) { return esc_html($s); }
function wp_nonce_field($action, $name, $referer) { echo '<input type="hidden" name="wpi_nonce" value="fixture">'; }
require dirname(__DIR__) . '/wp-internals/src/Admin/Menu.php';
require dirname(__DIR__) . '/wp-internals/src/Admin/Dashboard.php';
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>WP Internals - local render fixture</title><link rel="stylesheet" href="wp-internals/assets/css/uibms.scoped.min.css"><link rel="stylesheet" href="wp-internals/assets/css/uibms-custom.css"><link rel="stylesheet" href="wp-internals/assets/css/admin.css"><style>body{margin:0;background:#f0f0f1;color:#3c434a;font:13px system-ui,sans-serif}.fixture-chrome{background:#1d2327;color:#fff;padding:12px 16px}.wrap{margin:10px 20px 20px}.wrap h1{font-size:23px;font-weight:400}.wrap h2{color:#1d2327;font-size:1.3em}p{font-size:13px;line-height:1.5}details{margin:1em 0}@media(max-width:480px){.wrap{margin:10px}}</style></head><body><div class="fixture-chrome" id="outside">Local render fixture - native admin chrome approximation</div><?php UIBMS\WPInternals\Admin\Dashboard::render(); ?></body></html>
