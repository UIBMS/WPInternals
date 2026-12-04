<?php
namespace UIBMS\WPInternals\Admin;
if (!defined('ABSPATH')) { exit; }

final class RuntimeText
{
    public static function title(string $id): string
    {
        $titles=array('runtime.php_version'=>__('PHP runtime version','wp-internals'),
            'runtime.lifecycle'=>__('PHP security support','wp-internals'),
            'runtime.extensions'=>__('PHP extensions','wp-internals'),
            'runtime.memory'=>__('Memory limits','wp-internals'),
            'runtime.request_limits'=>__('Upload and request limits','wp-internals'),
            'runtime.wordpress'=>__('WordPress and PHP readiness','wp-internals'),
            'runtime.database_advisor'=>__('Database upgrade guidance','wp-internals'));
        return $titles[$id]??__('PHP diagnostic','wp-internals');
    }
    private static function version($id): string
    { return is_int($id)&&$id>=10000?sprintf('%d.%d.%d',intdiv($id,10000),intdiv($id%10000,100),$id%100):__('Unknown','wp-internals'); }
    private static function date($n): string
    { return is_int($n)&&$n>=10000101?sprintf('%04d-%02d-%02d',intdiv($n,10000),intdiv($n%10000,100),$n%100):__('Unknown','wp-internals'); }
    private static function bytes($n): string
    { return !is_int($n)?__('Not verified','wp-internals'):($n===-1?__('Unlimited by this setting','wp-internals'):($n===0?'0 B':size_format($n,1))); }
    public static function description(array $finding): string
    {
        $e=json_decode($finding['evidence'],true); if(!is_array($e)){$e=array();}
        $php=self::version($e['php_version_id']??null);
        $date=self::date($e['security_end']??null);
        switch ($finding['code']) {
            case 'runtime_version_observed': return sprintf(__('PHP %s was observed in the diagnostic request. This is not a compatibility assessment.','wp-internals'),$php);
            case 'runtime_php_eol': return sprintf(__('PHP %1$s is past its upstream security-support end date (%2$s). Ask your host about supported packages and plan a tested upgrade. Vendor backports have not been verified.','wp-internals'),$php,$date);
            case 'runtime_php_near_eol': return sprintf(__('PHP %1$s is approaching its upstream security-support end date (%2$s). Plan an upgrade on a staging copy.','wp-internals'),$php,$date);
            case 'runtime_php_security_only': return sprintf(__('PHP %1$s is in upstream security-only support through %2$s. Keep patches current and plan a compatible newer branch.','wp-internals'),$php,$date);
            case 'runtime_php_active': return sprintf(__('PHP %1$s was within upstream active support at measurement time. Published security support ends %2$s; installed patch status is not assessed.','wp-internals'),$php,$date);
            case 'runtime_reference_stale': return __('The bundled reference is outside its review window. Refresh WP Internals or consult official support documentation before making an upgrade decision.','wp-internals');
            case 'runtime_lifecycle_unknown': return __('This PHP branch is not covered by the bundled lifecycle reference. Confirm support with PHP and your hosting provider.','wp-internals');
            case 'runtime_extensions_observed':
                $missing=array();
                foreach(array('curl','dom','exif','fileinfo','gd','imagick','intl','json','mbstring','mysqli','openssl','sodium','xml','zip') as $ext){if(isset($e[$ext])&&$e[$ext]===false){$missing[]=$ext;}}
                return $missing?sprintf(__('Selected extensions not loaded: %s. Some are optional or have alternatives; review the Hosting Handbook and Site Health before changing your setup.','wp-internals'),implode(', ',$missing)):__('All selected extensions are loaded. This is not a complete extension or feature compatibility test.','wp-internals');
            case 'runtime_memory_observed': return sprintf(__('Effective PHP memory limit: %1$s. WordPress requested limits: %2$s for regular requests and %3$s for administration. These are configuration values, not measured usage or available RAM.','wp-internals'),self::bytes($e['php_memory_bytes']??null),self::bytes($e['wp_memory_bytes']??null),self::bytes($e['wp_max_memory_bytes']??null));
            case 'runtime_request_limits_observed': return sprintf(__('Upload limit: %1$s; POST limit: %2$s; execution limit: %3$s seconds; input variables: %4$s. Zero execution time means no PHP execution-time limit. Zero POST limit may disable that limit for some content types. Web server and host limits can still apply.','wp-internals'),self::bytes($e['upload_bytes']??null),self::bytes($e['post_bytes']??null),(string)($e['execution_seconds']??0),(string)($e['input_variables']??0));
            case 'runtime_limit_unknown': return __('One or more effective runtime limits could not be interpreted. Available numeric evidence is shown below; no limit change is recommended automatically.','wp-internals');
            case 'runtime_wordpress_php_baseline': return __('The reported PHP version is below WordPress.org’s recommended PHP 8.3 baseline (reference reviewed 2026-12-03). Test the installed WordPress, theme and plugins against a maintained PHP version before upgrading.','wp-internals');
            case 'runtime_wordpress_versions': return __('The reported PHP version meets the reviewed WordPress.org version baseline. This does not establish support for this exact WordPress release, theme, plugins or installed security patches.','wp-internals');
            case 'runtime_wordpress_unknown': return __('The installed WordPress version could not be interpreted. Review the version in the WordPress screen.','wp-internals');
            case 'runtime_mariadb_eol': return sprintf(__('The reported MariaDB branch is past its community maintenance end date (%s). Confirm vendor support and plan a backed-up, tested migration with your host.','wp-internals'),self::date($e['community_end']??null));
            case 'runtime_mariadb_maintained': return sprintf(__('The reported MariaDB branch was within published community maintenance at measurement time, through %s. Patch status and compatibility remain unverified.','wp-internals'),self::date($e['community_end']??null));
            case 'runtime_database_below_baseline': return __('The MySQL-compatible version is below the reviewed WordPress.org MySQL 8.4 recommendation. Confirm the actual vendor and lifecycle with your host before choosing an upgrade path.','wp-internals');
            case 'runtime_database_vendor_unknown': return __('The reported MySQL-compatible version meets the numeric baseline. The server vendor, security-support contract and upgrade compatibility have not been verified.','wp-internals');
            case 'runtime_database_lifecycle_unknown': return __('The reported database branch is not covered by the bundled community lifecycle reference. Consult your database vendor or host.','wp-internals');
            case 'runtime_database_unknown': return __('The database version could not be verified. No database upgrade recommendation is inferred.','wp-internals');
        }
        return '';
    }
}
