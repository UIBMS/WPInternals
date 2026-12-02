<?php
// CI-only deterministic checksum endpoint simulation; never distributed.
if (!defined('ABSPATH')) { exit; }
add_filter('pre_http_request', static function ($pre, $args, $url) {
    $expected = 'https://api.wordpress.org/core/checksums/1.0/?' . http_build_query(
        array('version' => get_bloginfo('version'), 'locale' => get_locale()), '', '&', PHP_QUERY_RFC3986);
    if ($url !== $expected) { return $pre; }
    if ($args['timeout'] !== 3 || $args['redirection'] !== 0 || !$args['sslverify']
        || $args['limit_response_size'] !== 1048576 || $args['user-agent'] !== 'WP Internals/0.0.5') {
        return new WP_Error('wpi_ci_bad_request', 'Unexpected checksum request contract');
    }
    $checksums = array();
    foreach (array('wp-settings.php', 'wp-includes/version.php', 'wp-includes/load.php', 'wp-admin/admin.php',
        'wp-includes/default-constants.php', 'wp-blog-header.php') as $file) {
        $checksums[$file] = md5_file(ABSPATH . $file);
    }
    return array('headers' => array(), 'body' => json_encode(array('checksums' => $checksums)),
        'response' => array('code' => 200, 'message' => 'OK'), 'cookies' => array(), 'filename' => null);
}, 10, 3);
