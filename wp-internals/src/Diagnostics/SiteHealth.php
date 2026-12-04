<?php
namespace UIBMS\WPInternals\Diagnostics;

if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/Engine.php';

/** Fixed native checks only. Never invoke arbitrary registered Site Health callbacks. */
final class SiteHealthCheck implements Check
{
    const GROUPS = array(
        'health_local' => array('health.scheduled_events', 'health.ssl_support'),
        'health_rest' => array('health.rest_availability'),
        'health_loopback' => array('health.loopback_requests'),
        'health_dotorg' => array('health.dotorg_communication'),
    );
    const METHODS = array(
        'health.scheduled_events' => 'get_test_scheduled_events',
        'health.ssl_support' => 'get_test_ssl_support',
        'health.rest_availability' => 'get_test_rest_availability',
        'health.loopback_requests' => 'get_test_loopback_requests',
        'health.dotorg_communication' => 'get_test_dotorg_communication',
    );
    const NETWORK = array('health.rest_availability', 'health.loopback_requests', 'health.dotorg_communication');
    const HTTP_TIMEOUT = 3;
    const RESPONSE_LIMIT = 1048576;
    private $id;

    public function __construct(string $id)
    {
        if (!isset(self::METHODS[$id])) { throw new \InvalidArgumentException('Unknown native health check'); }
        $this->id = $id;
    }
    public function id(): string { return $this->id; }
    public function available(): bool
    {
        return current_user_can('manage_options') && current_user_can('view_site_health_checks');
    }
    private function result(string $status, string $code, array $evidence, string $confidence='limited'): Finding
    { return new Finding($this->id, $status, $code, 'wordpress_site_health', 'site', $confidence, $evidence); }

    /** Prevent this explicit operation from initiating core's weekly health event. */
    public static function noSchedule($pre, $event)
    { return is_object($event) && ($event->hook ?? '') === 'wp_site_health_scheduled_check' ? false : $pre; }

    private static function origin($url): ?string
    {
        if (!is_string($url)) { return null; }
        $p = wp_parse_url($url);
        if (!is_array($p) || ($p['scheme'] ?? '') !== 'https' || empty($p['host']) || isset($p['user']) || isset($p['pass'])) { return null; }
        return strtolower($p['host']) . ':' . ($p['port'] ?? 443);
    }

    /** Native methods return markup and potentially sensitive error data; retain status only. */
    public static function normalize(string $id, $native, array $evidence): Finding
    {
        $status = is_array($native) && ($native['test'] ?? '') === substr($id, 7) ? ($native['status'] ?? '') : '';
        $map = array('good'=>array('healthy','health_native_good'), 'recommended'=>array('warning','health_native_recommended'), 'critical'=>array('critical','health_native_critical'));
        if (!is_string($status) || !isset($map[$status]) || !empty($evidence['request_intercepted']) || !empty($evidence['request_blocked'])) {
            return new Finding($id,'not_verified','health_native_unknown','wordpress_site_health','site','unknown',$evidence);
        }
        // A failed scheduled-events inspection is not evidence that scheduling is broken.
        if ($id === 'health.scheduled_events' && $status === 'critical') {
            return new Finding($id,'not_verified','health_native_unknown','wordpress_site_health','site','unknown',$evidence);
        }
        // Core only checks that the WordPress.org transport returned without WP_Error.
        $severity = $id === 'health.dotorg_communication' && $status === 'good' ? 'information' : $map[$status][0];
        return new Finding($id,$severity,$map[$status][1],'wordpress_site_health','site','limited',$evidence + array('native_status'=>array('good'=>1,'recommended'=>2,'critical'=>3)[$status]));
    }

    public function run(): Finding
    {
        if (!$this->available()) { return $this->result('restricted','health_permission_unavailable',array(),'unknown'); }
        $network = in_array($this->id,self::NETWORK,true);
        $target = null;
        if ($this->id === 'health.rest_availability') { $target = add_query_arg(array('context'=>'edit'),rest_url('wp/v2/types/post')); }
        if ($this->id === 'health.loopback_requests') { $target = site_url('wp-cron.php'); }
        if ($this->id === 'health.dotorg_communication') { $target = 'https://api.wordpress.org'; }
        if ($network && $this->id !== 'health.dotorg_communication') {
            $origin = self::origin(admin_url());
            // Native REST/loopback methods may forward the current authenticated cookies.
            if ($origin === null || self::origin($target) !== $origin) {
                return $this->result('restricted','health_same_origin_required',array(),'unknown');
            }
        }
        $evidence = array('native_check'=>true,'active_network_test'=>$network);
        if ($network) { $evidence['http_timeout_seconds'] = self::HTTP_TIMEOUT; }
        $count = 0;
        $intercepted = false;
        $blocked = false;
        $args = static function ($args, $url) use ($target) {
            if ($target !== null && $url === $target) {
                $args['timeout'] = self::HTTP_TIMEOUT;
                $args['redirection'] = 0;
                $args['sslverify'] = true;
                $args['limit_response_size'] = self::RESPONSE_LIMIT;
                if ($target === 'https://api.wordpress.org') { $args['cookies']=array(); $args['headers']=array('Cache-Control'=>'no-cache'); $args['body']=null; $args['user-agent']='WP Internals/0.0.10'; }
            }
            return $args;
        };
        $guard = static function ($pre, $args, $url) use ($target,&$count,&$intercepted,&$blocked) {
            if ($target === null || $url !== $target || $count >= 1 || ($args['redirection'] ?? null) !== 0 || empty($args['sslverify']) || ($args['timeout'] ?? 99) > self::HTTP_TIMEOUT) {
                $blocked = true;
                return new \WP_Error('wpi_health_http_restricted','Request outside the explicit health-check scope.');
            }
            ++$count;
            if ($pre !== false) { $intercepted = true; }
            return $pre;
        };
        add_filter('pre_schedule_event',array(self::class,'noSchedule'),PHP_INT_MAX,2);
        add_filter('http_request_args',$args,PHP_INT_MAX,2);
        add_filter('pre_http_request',$guard,PHP_INT_MAX,3);
        try {
            if (!class_exists('WP_Site_Health',false)) { require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php'; }
            $health = \WP_Site_Health::get_instance();
            $method = self::METHODS[$this->id];
            if (!is_callable(array($health,$method))) { return $this->result('restricted','health_method_unavailable',array(),'unknown'); }
            $native = $health->$method();
            $evidence['request_intercepted'] = $intercepted;
            $evidence['request_blocked'] = $blocked;
            $evidence['http_requests'] = $count;
            if ($network && $count !== 1) { return $this->result('not_verified','health_native_unknown',$evidence,'unknown'); }
            return self::normalize($this->id,$native,$evidence);
        } finally {
            remove_filter('pre_http_request',$guard,PHP_INT_MAX);
            remove_filter('http_request_args',$args,PHP_INT_MAX);
            remove_filter('pre_schedule_event',array(self::class,'noSchedule'),PHP_INT_MAX);
        }
    }
}
