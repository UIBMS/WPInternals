<?php
namespace UIBMS\WPInternals\Admin;
if (!defined('ABSPATH')) { exit; }
final class SiteInformation
{
    // Never display raw debug values, database names/users/hosts, paths, private
    // fields, network inventory or arbitrary third-party debug sections.
    const SECTIONS = array(
        'wp-core'=>array('WordPress',array('version','site_language','user_language','timezone','home_url','site_url','permalink','https_status','multisite','user_registration','blog_public','default_comment_status','environment_type')),
        'wp-server'=>array('Server and PHP',array('server_architecture','httpd_software','php_version','php_sapi','max_input_variables','time_limit','memory_limit','admin_memory_limit','max_input_time','upload_max_filesize','php_post_max_size','curl_version','suhosin','imagick_availability','pretty_permalinks','htaccess_extra_rules','static_robotstxt')),
        'wp-database'=>array('Database',array('extension','server_version','client_version','database_charset','database_collate','max_allowed_packet','max_connections')),
        'wp-active-theme'=>array('Active theme',array('name','version','author','parent_theme','auto_update')),
        'wp-parent-theme'=>array('Parent theme',array('name','version','author','auto_update')),
        'wp-media'=>array('Media handling',array('image_editor','imagick_module_version','imagemagick_version','imagick_version','file_uploads','post_max_size','upload_max_filesize','max_effective_size','max_file_uploads','gd_version','gd_formats','ghostscript_version')),
        'wp-constants'=>array('WordPress configuration',array('WP_DEBUG','WP_DEBUG_DISPLAY','WP_CACHE','SCRIPT_DEBUG','WP_MEMORY_LIMIT','WP_MAX_MEMORY_LIMIT','WP_ENVIRONMENT_TYPE')),
        'wp-filesystem'=>array('Filesystem permissions',array('wordpress','wp-content','uploads','plugins','themes','fonts','mu-plugins')),
        'wp-plugins-active'=>array('Active plugins',null),
        'wp-plugins-inactive'=>array('Inactive plugins',null),
        'wp-mu-plugins'=>array('Must-use plugins',null),
        'wp-themes-inactive'=>array('Inactive themes',null),
        'wp-dropins'=>array('Drop-ins',null),
    );
    private static function clean($value): ?string
    {
        if (is_bool($value)) { return $value ? __('Yes','wp-internals') : __('No','wp-internals'); }
        if (!is_scalar($value)) { return null; }
        $value=trim(wp_strip_all_tags((string)$value,true));
        if ($value==='' || strlen($value)>512) { return null; }
        return $value;
    }
    public static function select($raw): array
    {
        if (!is_array($raw)) { return array(); }
        $out=array();
        foreach (self::SECTIONS as $key=>$spec) {
            $section=$raw[$key]??null;
            if (!is_array($section) || !empty($section['private']) || !is_array($section['fields']??null)) { continue; }
            $fields=$section['fields']; $rows=array();
            if ($spec[1]!==null) { $fields=array_intersect_key($fields,array_fill_keys($spec[1],true)); }
            $limited=count($fields)>50;
            foreach (array_slice($fields,0,50,true) as $fieldKey=>$field) {
                if (!is_array($field)||!empty($field['private'])) { continue; }
                $label=self::clean($field['label']??null); $value=self::clean($field['value']??null);
                if ($value!==null && in_array($fieldKey,array('home_url','site_url'),true)) {
                    $url=parse_url($value);
                    if (!is_array($url)||!in_array($url['scheme']??'',array('http','https'),true)||empty($url['host'])||isset($url['user'])||isset($url['pass'])||isset($url['query'])||isset($url['fragment'])) { continue; }
                }
                if ($value!==null && in_array($fieldKey,array('memory_limit','admin_memory_limit','upload_max_filesize','php_post_max_size','post_max_size','WP_MEMORY_LIMIT','WP_MAX_MEMORY_LIMIT'),true)) {
                    if ($value==='-1') { $value=__('Unlimited by this setting','wp-internals'); }
                    elseif (preg_match('/\A([0-9]+)([KMG])\z/iD',$value,$m)) { $value=$m[1].' '.strtoupper($m[2]).'B'; }
                }
                if ($label!==null && $value!==null) { $rows[]=array($label,$value,$spec[1]!==null?$fieldKey:null); }
            }
            if ($rows) { $out[]=array('key'=>$key,'title'=>__($spec[0],'wp-internals'),'rows'=>$rows,'limited'=>$limited); }
        }
        return $out;
    }
    public static function collect(): array
    {
        if (!current_user_can('manage_options') || !current_user_can('view_site_health_checks')) { return array(); }
        require_once dirname(__DIR__).'/Diagnostics/SiteHealth.php';
        $schedule=array(\UIBMS\WPInternals\Diagnostics\SiteHealthCheck::class,'noSchedule');
        $noHttp=static function ($pre) { return new \WP_Error('wpi_info_http_restricted','Network requests are not part of this information refresh.'); };
        add_filter('pre_schedule_event',$schedule,PHP_INT_MAX,2);
        add_filter('pre_http_request',$noHttp,PHP_INT_MAX,1);
        try {
            if (!class_exists('WP_Site_Health',false)) { require_once ABSPATH.'wp-admin/includes/class-wp-site-health.php'; }
            if (!class_exists('WP_Debug_Data',false)) { require_once ABSPATH.'wp-admin/includes/class-wp-debug-data.php'; }
            return self::select(\WP_Debug_Data::debug_data());
        } catch (\Throwable $error) { return array(); }
        finally { remove_filter('pre_http_request',$noHttp,PHP_INT_MAX); remove_filter('pre_schedule_event',$schedule,PHP_INT_MAX); }
    }
    /** Group only the already privacy-filtered fields; never collect extra data. */
    public static function overview(array $sections): array
    {
        $wanted = array(
            array('wp-core', 'version', __('WordPress version','wp-internals')),
            array('wp-server', 'php_version', __('PHP version','wp-internals')),
            array('wp-database', 'server_version', __('Database version','wp-internals')),
            array('wp-active-theme', 'name', __('Active theme','wp-internals')),
        );
        $values = array();
        foreach ($sections as $section) {
            foreach ($section['rows'] as $row) {
                if ($row[2] !== null) { $values[$section['key']][$row[2]] = $row[1]; }
            }
        }
        $out = array();
        foreach ($wanted as $item) {
            if (isset($values[$item[0]][$item[1]])) {
                $out[] = array($item[2], $values[$item[0]][$item[1]]);
            }
        }
        return $out;
    }
    public static function groups(array $sections): array
    {
        $definitions = array(
            array(__('WordPress','wp-internals'), __('Site address, language and core settings','wp-internals'), array('wp-core')),
            array(__('Hosting and database','wp-internals'), __('Server, PHP, database and resource limits','wp-internals'), array('wp-server','wp-database')),
            array(__('Themes and plugins','wp-internals'), __('Active and inactive components','wp-internals'), array('wp-active-theme','wp-parent-theme','wp-themes-inactive','wp-plugins-active','wp-plugins-inactive','wp-mu-plugins','wp-dropins')),
            array(__('Media','wp-internals'), __('Image libraries and upload settings','wp-internals'), array('wp-media')),
            array(__('Configuration and permissions','wp-internals'), __('WordPress settings and filesystem access','wp-internals'), array('wp-constants','wp-filesystem')),
        );
        $indexed = array();
        foreach ($sections as $section) { $indexed[$section['key']] = $section; }
        $out = array();
        foreach ($definitions as $def) {
            $members = array(); $count = 0;
            foreach ($def[2] as $key) {
                if (isset($indexed[$key])) {
                    $members[] = $indexed[$key];
                    $count += count($indexed[$key]['rows']);
                }
            }
            if ($members) { $out[] = array('title'=>$def[0],'description'=>$def[1],'sections'=>$members,'count'=>$count); }
        }
        return $out;
    }
    public static function render(): void
    {
        $allowed = current_user_can('manage_options') && current_user_can('view_site_health_checks');
        $requested = ($_SERVER['REQUEST_METHOD']??'')==='POST' && ($_POST['wpi_info_action']??'')==='refresh';
        $sections = array();
        if ($requested && $allowed) {
            check_admin_referer('wpi_refresh_site_info','wpi_info_nonce');
            $sections = self::collect();
        }
        $overview = self::overview($sections);
        $groups = self::groups($sections);
        ?>
        <section class="panel wpi-info-card" aria-labelledby="wpi-info-heading">
            <header class="wpi-info-header">
                <div><h2 id="wpi-info-heading"><?php esc_html_e('Site information','wp-internals'); ?></h2><p class="wpi-muted"><?php esc_html_e('Your website and hosting environment at a glance.','wp-internals'); ?></p></div>
                <?php if ($allowed): ?>
                    <form method="post" class="wpi-action" action="<?php echo esc_url(admin_url('admin.php?page=wp-internals&wpi_view=site_info')); ?>">
                        <?php wp_nonce_field('wpi_refresh_site_info','wpi_info_nonce',false); ?><input type="hidden" name="wpi_info_action" value="refresh">
                        <button class="primary" type="submit"><?php esc_html_e($sections?'Refresh information':($requested?'Try again':'Load information'),'wp-internals'); ?></button>
                    </form>
                <?php endif; ?>
            </header>
            <?php if ($sections): ?>
                <?php if ($overview): ?>
                    <dl class="wpi-info-overview" aria-label="<?php echo esc_html(__('Key site information','wp-internals')); ?>">
                        <?php foreach ($overview as $item): ?><div><dt><?php echo esc_html($item[0]); ?></dt><dd><?php echo esc_html($item[1]); ?></dd></div><?php endforeach; ?>
                    </dl>
                <?php endif; ?>
                <div class="wpi-info-details">
                    <h3><?php esc_html_e('Explore details','wp-internals'); ?></h3>
                    <?php foreach ($groups as $group): ?>
                        <details class="wpi-info-group">
                            <summary><span class="wpi-info-summary"><strong><?php echo esc_html($group['title']); ?></strong><span><?php echo esc_html($group['description']); ?></span></span><span class="wpi-info-count"><?php echo esc_html(sprintf(__('%d shown','wp-internals'),$group['count'])); ?></span></summary>
                            <div class="wpi-info-sections">
                                <?php foreach ($group['sections'] as $section): ?>
                                    <section class="wpi-info-subsection">
                                        <?php if (count($group['sections'])>1): ?><h4><?php echo esc_html($section['title']); ?></h4><?php endif; ?>
                                        <dl class="wpi-info-rows">
                                            <?php foreach ($section['rows'] as $row): ?><div><dt><?php echo esc_html($row[0]); ?></dt><dd><?php echo esc_html($row[1]); ?></dd></div><?php endforeach; ?>
                                        </dl>
                                        <?php if ($section['limited']): ?><p class="wpi-muted"><?php esc_html_e('Showing up to 50 entries; more may exist.','wp-internals'); ?></p><?php endif; ?>
                                    </section>
                                <?php endforeach; ?>
                            </div>
                        </details>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="wpi-info-empty"><h3><?php esc_html_e(!$allowed?'Site information access is restricted':($requested?'Information unavailable':'No snapshot loaded'),'wp-internals'); ?></h3><p><?php esc_html_e(!$allowed?'The WordPress Site Health capability is required.':($requested?'WordPress did not return usable information. Try again or consult your host.':'Load a snapshot to see your WordPress version, hosting configuration and installed components.'),'wp-internals'); ?></p></div>
            <?php endif; ?>
            <?php if ($allowed): ?>
                <footer class="wpi-info-footer"><span><?php esc_html_e('WordPress Site Health · On-demand snapshot · Not stored','wp-internals'); ?></span><details class="wpi-info-about"><summary><?php esc_html_e('About this snapshot','wp-internals'); ?></summary><p><?php esc_html_e('The native collector runs once per request, including installed-extension callbacks. Only selected non-private fields are shown. WP Internals does not store or send this snapshot, and does not request directory-size scans.','wp-internals'); ?></p></details></footer>
            <?php endif; ?>
        </section>
        <?php
    }
}
