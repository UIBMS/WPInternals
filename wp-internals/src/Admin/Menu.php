<?php

namespace UIBMS\WPInternals\Admin;

if (!defined('ABSPATH')) {
    exit;
}

final class Menu
{
    const CAPABILITY = 'manage_options';
    const SLUG = 'wp-internals';
    const VERSION = '0.0.52';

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

        // Use the native screen lifecycle, never a global admin-ajax bootstrap.
        add_action('load-'.$screen, static function () {
            if (($_SERVER['HTTP_X_WPI_DATABASE_OBSERVATION']??'')==='1') {
                require_once __DIR__.'/DatabaseTaskManager.php';
                DatabaseTaskManager::handle();
                return;
            }
            if (($_SERVER['HTTP_X_WPI_PHP_REPORT']??'')==='1') {
                require_once __DIR__.'/PhpPerformance.php';
                PhpPerformance::handleReport();
                return;
            }
            if (($_SERVER['HTTP_X_WPI_PHP_SAMPLE']??'')==='1') {
                require_once __DIR__.'/PhpPerformance.php';
                PhpPerformance::handleSample();
                return;
            }
            if (($_SERVER['HTTP_X_WPI_NAVIGATION']??'')!=='1') return;
            require_once __DIR__.'/Navigation.php';
            Navigation::serve(array(self::class,'render'));
        });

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
            wp_enqueue_script('wp-internals-navigation',plugins_url('assets/js/navigation.js',$pluginFile),array(),self::VERSION,true);
            if (($_GET['wpi_view']??'')==='core') {
                wp_enqueue_script('wp-internals-core-scan',plugins_url('assets/js/core-scan.js',$pluginFile),array('wp-internals-navigation'),self::VERSION,true);
            }
            if (($_GET['wpi_view']??'')==='components'&&($_GET['wpi_category']??'')==='components.vulnerabilities') {
                wp_enqueue_script('wp-internals-component-advisory',plugins_url('assets/js/component-advisory.js',$pluginFile),array('wp-internals-navigation'),self::VERSION,true);
            }
            if (($_GET['wpi_view']??'')==='database' && current_user_can('view_site_health_checks') && (!is_multisite() || is_super_admin())) {
                wp_enqueue_script('wp-internals-database-performance',plugins_url('assets/js/database-performance.js',$pluginFile),array('wp-internals-navigation'),self::VERSION,true);
            }
            if (($_GET['wpi_view']??'')==='runtime' && current_user_can('view_site_health_checks') && (!is_multisite() || is_super_admin())) {
                wp_enqueue_script('wp-internals-php-performance', plugins_url('assets/js/php-performance.js',$pluginFile), array('wp-internals-navigation'),self::VERSION,true);
            }
            if (($_GET['wpi_view']??'')==='infrastructure' && current_user_can('view_site_health_checks') && (!is_multisite() || is_super_admin())) {
                wp_enqueue_script('wp-internals-infrastructure', plugins_url('assets/js/infrastructure.js',$pluginFile), array('wp-internals-navigation'),self::VERSION,true);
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
        if (in_array($_GET['wpi_view']??'',array('infrastructure','settings','automation','components'),true) || (($_GET['wpi_view']??'')==='findings' && ($_GET['wpi_tab']??'')==='history')) {
            Dashboard::render();
            return;
        }
        require_once dirname(__DIR__) . '/Diagnostics/Service.php';
        $view=\UIBMS\WPInternals\Diagnostics\Service::read();
        if (($_GET['wpi_view']??'')==='core') {
            require_once dirname(__DIR__).'/Diagnostics/CoreWorkflow.php';
            $detail=$_GET['wpi_detail']??''; $history=$_GET['wpi_history']??'';
            $view['core_audit']=\UIBMS\WPInternals\Diagnostics\CoreWorkflow::read(is_string($detail)?$detail:'',is_string($history)?$history:'');
        }
        Dashboard::render($view);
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
        $group = $_POST['wpi_group'] ?? 'runtime';
        if (!is_string($group) || !in_array($group, array('runtime', 'core', 'integrity', 'database', 'php', 'health_local', 'health_rest', 'health_loopback', 'health_dotorg','core_audit_quick','core_audit_custom','core_audit_deep','core_audit_continue','core_audit_cancel','core_audit_refresh','core_audit_provider_probe','core_audit_cron_test_start','core_audit_cron_test_cancel','core_audit_function_tests','core_audit_cache_test','core_audit_media_test','components.plugins','components.special','components.themes','components.requirements','components.dependencies','components.updates','components.files','components.ownership'), true)) {
            wp_die(esc_html__('Unknown diagnostic group.', 'wp-internals'), '', array('response' => 400));
            return;
        }
        check_admin_referer(strpos($group,'components.')===0?'wpi_run_components_'.$group:'wpi_run_diagnostics','wpi_nonce');
        require_once dirname(__DIR__) . '/Diagnostics/Service.php';
        $choice=$_POST['wpi_choice']??'';$scanId=$_POST['wpi_scan_id']??'';
        if (!is_string($choice)||!is_string($scanId)) { wp_die(esc_html__('Invalid diagnostic selection.','wp-internals'),'',array('response'=>400));return; }
        $async=($_POST['wpi_async']??'')==='1';
        if ($async&&$group!=='core_audit_continue') { wp_die(esc_html__('Unsupported asynchronous action.','wp-internals'),'',array('response'=>400));return; }
        $outcome = \UIBMS\WPInternals\Diagnostics\Service::run($group,$choice,$scanId);
        if ($async) {
            require_once __DIR__.'/CoreAuditView.php';
            $state=\UIBMS\WPInternals\Diagnostics\CoreWorkflow::read();
            $session=$state['session']??null;
            if ($outcome!=='saved'||!is_array($session)||($session['scan_id']??null)!==$scanId) { wp_send_json_error(array('outcome'=>$outcome,'reason'=>\UIBMS\WPInternals\Diagnostics\CoreWorkflow::reason()),409);return; }
            wp_send_json_success(array('session'=>$session,'phase_label'=>CoreAuditView::phase($session['phase']),'active'=>\UIBMS\WPInternals\Diagnostics\CoreWorkflow::active($session),'wait_seconds'=>\UIBMS\WPInternals\Diagnostics\CoreWorkflow::continuationDelay($session)));return;
        }
        // Internal allowlisted codes only, not request-controlled redirect destinations.
        if (!in_array($outcome, array('saved', 'busy', 'restricted'), true)) {
            $outcome = 'restricted';
        }
        $view = strpos($group, 'health_') === 0 ? 'health' : ($group === 'integrity' || strpos($group,'core_audit_')===0 ? 'core' : ($group === 'php' ? 'runtime' : $group));
        if(strpos($group,'components.')===0)$view='components';
        $category=$group==='core_audit_provider_probe'?'&wpi_category=core.audit_vulnerabilities':'';
        if(in_array($group,array('core_audit_custom','core_audit_continue','core_audit_cancel'),true)&&in_array($choice,\UIBMS\WPInternals\Diagnostics\CoreAudit::CATEGORIES,true))$category='&wpi_category='.rawurlencode($choice);
        if($group==='core_audit_refresh')$category='&wpi_category=core.audit_version';
        if(in_array($group,array('core_audit_cron_test_start','core_audit_cron_test_cancel'),true))$category='&wpi_category=core.audit_cron&wpi_detail=cron';
        if(in_array($group,array('core_audit_function_tests','core_audit_cache_test','core_audit_media_test'),true))$category='&wpi_category=core.audit_functionality&wpi_detail=functions';
        if(strpos($group,'components.')===0)$category='&wpi_category='.rawurlencode($group);
        $extra='';
        if(strpos($group,'core_audit_')===0){
            if($outcome==='restricted')$extra.='&wpi_reason='.\UIBMS\WPInternals\Diagnostics\CoreWorkflow::reason();
            if($outcome==='saved'&&$group==='core_audit_quick')$extra.='&wpi_quick=1';
            $token=$_POST['wpi_auto_token']??'';
            if($outcome==='saved'&&in_array($group,array('core_audit_deep','core_audit_custom'),true)&&is_string($token)&&preg_match('/\A[a-f0-9]{32}\z/D',$token)){
                $state=\UIBMS\WPInternals\Diagnostics\CoreWorkflow::read();
                $session=$state['session']??null;
                if(\UIBMS\WPInternals\Diagnostics\CoreWorkflow::active($session))$extra.='&wpi_autostart='.$token.'&wpi_auto_scan='.$session['scan_id'];
            }
        }
        require_once __DIR__.'/Navigation.php';
        Navigation::complete(admin_url('admin.php?page=wp-internals&wpi_view=' . $view . '&wpi_run=' . $outcome . $category . $extra));
    }
}
