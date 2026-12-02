<?php
/**
 * Plugin Name: WP Internals by UIBMS
 * Description: WordPress diagnostics, optimization and repair. Foundation build only.
 * Version: 0.0.1
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: UIBMS
 * Text Domain: wp-internals
 */

// A direct request must never execute plugin code.
if (!defined('ABSPATH')) {
    exit;
}

// DIA-00: deliberately inert. No hooks, assets, queries, jobs or network calls.
// DIA-01 will introduce the conditionally loaded administration bootstrap.
