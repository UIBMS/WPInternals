<?php
/** Disposable-only native WP HTTP interception. No shipped test switch. */
if (!defined('ABSPATH') || getenv('WPI_DISPOSABLE_TEST_SITE') !== 'yes') { exit; }
add_filter('pre_http_request', static function ($pre, $args, $url) {
    // All external requests on this disposable fixture are intercepted.
    // The production SiteHealth adapter must identify this as not verified.
    return new WP_Error('wpi_ci_intercepted', 'WPI_PRIVATE_NATIVE_HEALTH_FIXTURE');
}, 1, 3);
