<?php
/** Disposable-only native WP HTTP interception. No shipped test switch. */
if (!defined('ABSPATH') || getenv('WPI_DISPOSABLE_TEST_SITE') !== 'yes') { exit; }
add_filter('pre_http_request', static function ($pre, $args, $url) {
    // All external requests on this disposable fixture are intercepted.
    // The production SiteHealth adapter must identify this as not verified.
    return new WP_Error('wpi_ci_intercepted', 'WPI_PRIVATE_NATIVE_HEALTH_FIXTURE');
}, 1, 3);

/** Compare effective settings in the same actual HTTP request, not the CLI SAPI. */
add_action('admin_post_wpi_run_diagnostics', static function () {
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST'||($_POST['wpi_group']??'')!=='php'||!current_user_can('manage_options'))return;
    if (!isset($_POST['wpi_nonce'])||!is_string($_POST['wpi_nonce'])||!wp_verify_nonce($_POST['wpi_nonce'],'wpi_run_diagnostics'))return;
    $limits=array();
    foreach(array('memory_limit','upload_max_filesize','post_max_size') as $key){
        $value=ini_get($key);
        $limits[$key]=$value==='-1'?-1:wp_convert_hr_to_bytes($value);
    }
    foreach(array('max_execution_time','max_input_vars') as $key)$limits[$key]=(int)ini_get($key);
    update_option('wpi_ci_dia05_http_limits',$limits,false);
}, 0);
