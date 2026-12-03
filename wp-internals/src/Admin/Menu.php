<?php

namespace UIBMS\WPInternals\Admin;

if (!defined('ABSPATH')) {
    exit;
}

final class Menu
{
    const CAPABILITY = 'manage_options';
    const SLUG = 'wp-internals';
    const VERSION = '0.0.20';

    public static function register($pluginFile)
    {
        if (!current_user_can(self::CAPABILITY)) {
            return;
        }

        $screen = add_menu_page(
            __('WP Internals by UIBMS', 'wp-internals'),
            __('WP Internals', 'wp-internals'),
            self::CAPABILITY,
            self::SLUG,
            array(self::class, 'render'),
            'dashicons-chart-area'
        );

        if (!is_string($screen) || $screen === '') {
            return;
        }

        add_action('admin_enqueue_scripts', static function ($hookSuffix) use ($screen, $pluginFile) {
            if ($hookSuffix !== $screen || !current_user_can(self::CAPABILITY)) {
                return;
            }

            wp_enqueue_style(
                'wp-internals-uibms',
                plugins_url('assets/css/uibms.scoped.min.css', $pluginFile),
                array(),
                '05aafa60b114'
            );
            wp_enqueue_style(
                'wp-internals-custom',
                plugins_url('assets/css/uibms-custom.css', $pluginFile),
                array('wp-internals-uibms'),
                self::VERSION
            );
            wp_enqueue_style(
                'wp-internals-admin',
                plugins_url('assets/css/admin.css', $pluginFile),
                array('wp-internals-custom'),
                self::VERSION
            );
            if (($_GET['wpi_view']??'')==='infrastructure' && current_user_can('view_site_health_checks') && (!is_multisite() || is_super_admin())) {
                wp_enqueue_script('wp-internals-infrastructure', plugins_url('assets/js/infrastructure.js',$pluginFile), array(),self::VERSION,true);
            }
        });
    }

    public static function render()
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You are not allowed to view WP Internals.', 'wp-internals'), '', array('response' => 403));
            return;
        }

        require_once __DIR__ . '/Dashboard.php';
        if (in_array($_GET['wpi_view']??'',array('infrastructure','settings'),true)) {
            Dashboard::render();
            return;
        }
        require_once dirname(__DIR__) . '/Diagnostics/Service.php';
        Dashboard::render(\UIBMS\WPInternals\Diagnostics\Service::read());
    }

    public static function handleRun()
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You are not allowed to run diagnostics.', 'wp-internals'), '', array('response' => 403));
            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_die(esc_html__('A POST request is required.', 'wp-internals'), '', array('response' => 405));
            return;
        }
        check_admin_referer('wpi_run_diagnostics', 'wpi_nonce');
        $group = $_POST['wpi_group'] ?? 'runtime';
        if (!is_string($group) || !in_array($group, array('runtime', 'core', 'integrity', 'database', 'php', 'health_local', 'health_rest', 'health_loopback', 'health_dotorg'), true)) {
            wp_die(esc_html__('Unknown diagnostic group.', 'wp-internals'), '', array('response' => 400));
            return;
        }
        require_once dirname(__DIR__) . '/Diagnostics/Service.php';
        $outcome = \UIBMS\WPInternals\Diagnostics\Service::run($group);
        // Internal allowlisted codes only, not request-controlled redirect destinations.
        if (!in_array($outcome, array('saved', 'busy', 'restricted'), true)) {
            $outcome = 'restricted';
        }
        $view = strpos($group, 'health_') === 0 ? 'health' : ($group === 'integrity' ? 'core' : ($group === 'php' ? 'runtime' : $group));
        wp_safe_redirect(admin_url('admin.php?page=wp-internals&wpi_view=' . $view . '&wpi_run=' . $outcome), 303);
        exit;
    }
}
