<?php
namespace UIBMS\WPInternals\Admin;
if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/InformationReference.php';

/** An on-demand, read-only view of reviewed fields, not a phpinfo/debug dump. */
final class SiteInformation
{
    const SECTIONS = array(
        'wp-core'=>array('Site settings',array('version','site_language','user_language','timezone','permalink','https_status','multisite','user_registration','blog_public','default_comment_status','environment_type','site_status','user_count','site_count','network_count','dotorg_communication')),
        'wp-server'=>array('Server environment',array('server_architecture','httpd_software','pretty_permalinks','htaccess_extra_rules','static_robotstxt','time_difference')),
        'wp-php-native'=>array('Additional runtime information',array('curl_version','suhosin','imagick_availability','ini_get')),
        'wp-database'=>array('Database server and connection',array('extension','server_version','client_version','database_charset','database_collate','max_allowed_packet','max_connections')),
        'wp-active-theme'=>array('Active theme',array('name','version','author','author_website','parent_theme','theme_features','auto_update')),
        'wp-parent-theme'=>array('Parent theme',array('name','version','author','author_website','auto_update')),
        'wp-media'=>array('Image and upload support',array('image_editor','imagick_module_version','imagemagick_version','imagick_version','file_uploads','post_max_size','upload_max_filesize','max_effective_size','max_file_uploads','gd_version','gd_formats','ghostscript_version','image_format_transforms')),
        'wp-constants'=>array('WordPress constants',array('WP_DEBUG','WP_DEBUG_DISPLAY','WP_CACHE','SCRIPT_DEBUG','WP_MEMORY_LIMIT','WP_MAX_MEMORY_LIMIT','WP_ENVIRONMENT_TYPE','CONCATENATE_SCRIPTS','COMPRESS_SCRIPTS','COMPRESS_CSS','WP_DEVELOPMENT_MODE','WP_DEVELOPMENT_MODE_CONTEXT')),
        'wp-filesystem'=>array('Directory permissions',array('wordpress','wp-content','uploads','plugins','themes','fonts','mu-plugins')),
        'wp-plugins-active'=>array('Active plugins',null),
        'wp-plugins-inactive'=>array('Inactive plugins',null),
        'wp-mu-plugins'=>array('Must-use plugins',null),
        'wp-themes-inactive'=>array('Inactive themes',null),
        'wp-dropins'=>array('Drop-ins',null),
    );
    const DEFINITIONS = array(
        'wordpress'=>array('WordPress','Installation, site addresses and core settings',array('wp-core','wp-site-links','wp-installation')),
        'themes'=>array('Themes','Active, parent and inactive themes',array('wp-active-theme','wp-parent-theme','wp-themes-inactive')),
        'plugins'=>array('Plugins','Active, inactive, must-use plugins and drop-ins',array('wp-plugins-active','wp-plugins-inactive','wp-mu-plugins','wp-dropins')),
        'php'=>array('PHP','Runtime, configuration, limits and extensions',array('wp-php-runtime','wp-php-limits','wp-php-opcache','wp-php-errors','wp-php-security','wp-php-session','wp-php-files','wp-php-native','wp-php-extensions')),
        'database'=>array('MySQL / MariaDB','Database version, driver, character set and limits',array('wp-database','wp-db-encoding','wp-db-global')),
        'server'=>array('Web server','Server software and environment',array('wp-server','wp-server-protocol')),
        'media'=>array('Media','Image processing and upload support',array('wp-media')),
        'configuration'=>array('Configuration','WordPress constants, maintenance and caching',array('wp-constants','wp-config-extra')),
        'filesystem'=>array('Filesystem','Installation directories and access permissions',array('wp-directories','wp-filesystem')),
    );
    private static function clean($value): ?string
    {
        if (is_bool($value)) { return $value ? __('Yes','wp-internals') : __('No','wp-internals'); }
        if (!is_scalar($value)) { return null; }
        $value=trim(wp_strip_all_tags((string)$value,true));
        if ($value==='' || strlen($value)>1024 || preg_match('/[\x00-\x1f\x7f]/',$value)) { return null; }
        return $value;
    }
    private static function memory($value): ?string
    {
        if ($value==='-1') { return __('Unlimited by this setting','wp-internals'); }
        if ($value==='0') { return '0'; }
        if (is_string($value) && preg_match('/\A([0-9]+)([KMG])\z/iD',$value,$m)) { return $m[1].' '.strtoupper($m[2]).'B'; }
        return self::clean($value);
    }
    public static function select($raw): array
    {
        if (!is_array($raw)) { return array(); }
        $out=array();
        foreach (self::SECTIONS as $key=>$spec) {
            $section=$raw[$key==='wp-php-native'?'wp-server':$key]??null;
            if (!is_array($section) || !empty($section['private']) || !is_array($section['fields']??null)) { continue; }
            $fields=$section['fields']; $rows=array();
            if ($spec[1]!==null) { $fields=array_intersect_key($fields,array_fill_keys($spec[1],true)); }
            $limited=count($fields)>50;
            foreach (array_slice($fields,0,50,true) as $fieldKey=>$field) {
                if (!is_array($field)||!empty($field['private'])) { continue; }
                $label=self::clean($field['label']??null); $value=self::clean($field['value']??null);
                if ($value!==null && in_array($fieldKey,array('memory_limit','admin_memory_limit','upload_max_filesize','php_post_max_size','post_max_size','WP_MEMORY_LIMIT','WP_MAX_MEMORY_LIMIT'),true)) { $value=self::memory($value); }
                if ($label!==null && $value!==null) { $rows[]=array($label,$value,$spec[1]!==null?$fieldKey:null); }
            }
            if ($rows) { $out[]=array('key'=>$key,'title'=>__($spec[0],'wp-internals'),'rows'=>$rows,'limited'=>$limited); }
        }
        return $out;
    }
    private static function hostAccess(): bool
    {
        // Site administrators on multisite must not receive shared host paths unless they are also network super admins.
        return function_exists('is_multisite') && (!is_multisite() || (function_exists('is_super_admin') && is_super_admin()));
    }
    private static function field(array &$rows, string $key, string $label, $value, string $kind='text'): void
    {
        if ($kind==='url') {
            if (!is_string($value)) { return; }
            $p=parse_url($value);
            if (!is_array($p)||!in_array($p['scheme']??'',array('http','https'),true)||empty($p['host'])||isset($p['user'])||isset($p['pass'])||isset($p['fragment'])) { return; }
            // Plain-permalink REST roots may contain exactly this public routing query.
            if (isset($p['query']) && ($key!=='rest_url' || !in_array($p['query'],array('rest_route=/','rest_route=%2F','rest_route=%2f'),true))) { return; }
            if (self::clean($value)!==$value) { return; }
        }
        if ($kind==='path') {
            if (!is_string($value)||!preg_match('~\A(?:/|[A-Za-z]:[\\\\/])~D',$value)||strpos($value,'://')!==false||self::clean($value)!==$value) { return; }
        }
        $value=self::clean($value);
        if ($value!==null) { $rows[]=array(__($label,'wp-internals'),$value,$key,$kind); }
    }
    private static function section(array &$out,string $key,string $title,array $rows,bool $limited=false): void
    {
        if ($rows) { $out[]=array('key'=>$key,'title'=>__($title,'wp-internals'),'rows'=>$rows,'limited'=>$limited); }
    }
    /** Read only an explicit allowlist of effective settings, not all INI data. */
    private static function iniRows(array $defs): array
    {
        $rows=array();
        if (!function_exists('ini_get')) { return $rows; }
        foreach ($defs as $key=>$spec) {
            $value=ini_get($key);
            if ($value===false) { continue; }
            $kind=$spec[1];
            if ($kind==='bool') {
                $v=strtolower(trim($value));
                if (in_array($v,array('1','on','yes','true'),true)) { $value=__('Enabled','wp-internals'); }
                elseif (in_array($v,array('','0','off','no','false','none'),true)) { $value=__('Disabled','wp-internals'); }
                elseif ($key==='display_errors' && $v==='stderr') { $value='stderr'; }
                else { continue; }
            } elseif ($kind==='size') {
                if (!preg_match('/\A-1\z|\A[0-9]+[KMG]?\z/iD',$value)) { continue; }
                $value=self::memory($value);
            } elseif ($kind==='number') {
                if (!preg_match('/\A-?[0-9]+\z/D',$value)) { continue; }
                if ($key==='max_execution_time' && $value==='0') { $value=__('No time limit','wp-internals'); }
                elseif ($key==='max_input_time' && $value==='-1') { $value=__('Uses maximum execution time','wp-internals'); }
                elseif (isset($spec[2])) { $value.=' '. __($spec[2],'wp-internals'); }
            } elseif ($kind==='presence') {
                $value=$value===''?__('Not configured','wp-internals'):__('Configured','wp-internals');
            } elseif ($kind==='enum') {
                if (!preg_match('/\A[A-Za-z0-9_.-]{1,48}\z/D',$value)) { continue; }
            } else { continue; }
            self::field($rows,$key,$spec[0],$value);
        }
        return $rows;
    }
    /** One fixed, read-only query on the existing connection; no server identities. */
    private static function databaseRows(): array
    {
        global $wpdb;
        if (!self::hostAccess() || !is_object($wpdb) || !is_callable(array($wpdb,'get_results')) || !is_callable(array($wpdb,'suppress_errors'))) { return array(); }
        $defs=InformationReference::DATABASE;
        $sql="SHOW GLOBAL VARIABLES WHERE Variable_name IN ('".implode("','",array_keys($defs))."')";
        $old=$wpdb->suppress_errors(true);
        try { $results=$wpdb->get_results($sql,'ARRAY_A'); }
        catch (\Throwable $error) { return array(); }
        finally { $wpdb->suppress_errors($old); }
        if (!is_array($results)) { return array(); }
        $values=array();
        foreach (array_slice($results,0,count($defs)*2) as $result) {
            if (!is_array($result)||!is_string($result['Variable_name']??null)||!is_scalar($result['Value']??null)) { continue; }
            $key=strtolower($result['Variable_name']);
            if (!isset($defs[$key])||isset($values[$key])) { continue; }
            $v=(string)$result['Value']; $type=$defs[$key][1];
            if ($type==='bool') {
                if (in_array(strtoupper($v),array('ON','1'),true)) { $v=__('Enabled','wp-internals'); }
                elseif (in_array(strtoupper($v),array('OFF','0'),true)) { $v=__('Disabled','wp-internals'); }
                else { continue; }
            } elseif (in_array($type,array('number','bytes','seconds'),true)) {
                if (!preg_match('/\A[0-9]{1,20}\z/D',$v)) { continue; }
                if ($type==='bytes') {
                    $formatted=function_exists('size_format')?size_format((float)$v,1):false;
                    $v=$formatted&&((float)$v>0)?$formatted:$v.' '.__('bytes','wp-internals');
                } elseif ($type==='seconds') { $v.=' '.__('seconds','wp-internals'); }
            } elseif ($type==='seconds_decimal') {
                if (!preg_match('/\A[0-9]{1,12}(?:\.[0-9]{1,9})?\z/D',$v)) { continue; }
                $v.=' '.__('seconds','wp-internals');
            } elseif ($type==='identifier') {
                if (!preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D',$v)) { continue; }
            } elseif ($type==='sql_mode') {
                if (!preg_match('/\A[A-Z0-9_,]{0,1024}\z/D',$v)) { continue; }
                if ($v==='') { $v=__('No SQL modes set','wp-internals'); }
            } else { continue; }
            $values[$key]=$v;
        }
        $rows=array();
        foreach ($defs as $key=>$def) {
            if (isset($values[$key])) { self::field($rows,$key,$def[0],$values[$key]); }
        }
        return $rows;
    }
    /** Only ordinary HTTP(S) product URLs; no credentials, tokens or local paths. */
    private static function productUrl($value): ?string
    {
        if (!is_string($value)||strlen($value)>1024||preg_match('~[\x00-\x20\x7f\\\\]~',$value)) { return null; }
        $p=parse_url($value);
        if (!is_array($p)||!in_array(strtolower($p['scheme']??''),array('http','https'),true)||!preg_match('/\A[A-Za-z0-9.-]+\.[A-Za-z]{2,63}\z/D',$p['host']??'')||isset($p['user'])||isset($p['pass'])||isset($p['query'])||isset($p['fragment'])||isset($p['port'])) { return null; }
        return $value;
    }
    private static function description($value): ?string
    {
        if (!is_string($value)||strlen($value)>16384) { return null; }
        $value=trim(preg_replace('/\s+/u',' ',wp_strip_all_tags($value,true))??'');
        if (strlen($value)>600) {
            $value=function_exists('mb_strcut')?mb_strcut($value,0,597,'UTF-8').'...':substr($value,0,597).'...';
            if (!preg_match('//u',$value)) { return null; }
        }
        return self::clean($value);
    }
    private static function directoryLink($cache,string $file,string $kind): ?string
    {
        if (!is_object($cache)) { return null; }
        foreach (array('response','no_update') as $bucket) {
            $items=$cache->$bucket??null;
            if (!is_array($items)||!isset($items[$file])) { continue; }
            $item=(array)$items[$file]; $url=self::productUrl($item['url']??null);
            if ($url!==null && preg_match('~\Ahttps://wordpress\.org/'.($kind==='theme'?'themes':'plugins').'/([a-z0-9][a-z0-9-]*)/?\z~D',$url,$match)) {
                if (isset($item['slug'])&&$item['slug']!==$match[1]) { continue; }
                return $url;
            }
        }
        return null;
    }
    private static function componentReference(string $name,string $file,string $kind,$description,$website,$cache,string $default): array
    {
        $description=self::description($description);
        $text=$description!==null?$description:$default;
        $url=self::productUrl($website);
        if ($url!==null) { return array($text,$url,__('Website','wp-internals')); }
        $url=self::directoryLink($cache,$file,$kind);
        if ($url!==null) { return array($text,$url,__('WordPress directory (cached listing)','wp-internals')); }
        return array($text,'https://wordpress.org/'.($kind==='theme'?'themes':'plugins').'/search/'.rawurlencode($name).'/',__('Search WordPress directory','wp-internals'));
    }
    /** Match unique local names only; never guess a directory slug or fetch metadata remotely. */
    private static function annotateComponents(array $sections): array
    {
        $plugins=array(); $themes=array();
        $pluginCache=function_exists('get_site_transient')?get_site_transient('update_plugins'):false;
        $themeCache=function_exists('get_site_transient')?get_site_transient('update_themes'):false;
        foreach (array('get_plugins'=>'normal','get_mu_plugins'=>'mu','get_dropins'=>'dropin') as $fn=>$kind) {
            if (!function_exists($fn)) { continue; }
            $inventory=call_user_func($fn);
            if (!is_array($inventory)) { continue; }
            foreach (array_slice($inventory,0,1000,true) as $file=>$meta) {
                if (!is_string($file)||!is_array($meta)) { continue; }
                $name=self::clean($meta['Name']??null);
                if (!$name) { continue; }
                $group=$kind==='normal'?(function_exists('is_plugin_active')&&is_plugin_active($file)?'wp-plugins-active':'wp-plugins-inactive'):($kind==='mu'?'wp-mu-plugins':'wp-dropins');
                if ($kind==='normal'&&!function_exists('is_plugin_active')) { continue; }
                $plugins[$group][$name][]=array($file,$meta);
            }
        }
        if (function_exists('wp_get_themes')) {
            $inventory=wp_get_themes();
            if (is_array($inventory)) {
                foreach (array_slice($inventory,0,1000,true) as $file=>$theme) {
                    if (!is_string($file)||!is_object($theme)||!is_callable(array($theme,'get'))) { continue; }
                    $name=self::clean($theme->get('Name'));
                    if (!$name) { continue; }
                    foreach (array_unique(array($name,$name.' ('.$file.')')) as $alias) { $themes[$alias][]=array($file,$theme); }
                }
            }
        }
        foreach ($sections as &$section) {
            $key=$section['key'];
            foreach ($section['rows'] as &$row) {
                $default=InformationReference::describe($key,$row)[0];
                if (in_array($key,array('wp-plugins-active','wp-plugins-inactive','wp-mu-plugins','wp-dropins'),true)) {
                    $matches=$plugins[$key][$row[0]]??array();
                    if (count($matches)===1) {
                        list($file,$meta)=$matches[0];
                        $row[4]=self::componentReference($row[0],$file,'plugin',$meta['Description']??null,$meta['PluginURI']??null,$pluginCache,$default);
                        if ($key==='wp-dropins'&&$row[4][2]===__('Search WordPress directory','wp-internals')) { $row[4]=array($row[4][0],null,null); }
                    } elseif ($key!=='wp-dropins') {
                        $row[4]=self::componentReference($row[0],'','plugin',null,null,false,$default);
                    }
                } elseif ($key==='wp-themes-inactive'||(in_array($key,array('wp-active-theme','wp-parent-theme'),true)&&$row[2]==='name')) {
                    $name=$key==='wp-themes-inactive'?$row[0]:$row[1];
                    $matches=$themes[$name]??array();
                    if (count($matches)===1) {
                        list($file,$theme)=$matches[0];
                        $row[4]=self::componentReference(self::clean($theme->get('Name'))??$name,$file,'theme',$theme->get('Description'),$theme->get('ThemeURI'),$themeCache,$default);
                    } else { $row[4]=self::componentReference($name,'','theme',null,null,false,$default); }
                }
            }
            unset($row);
        }
        unset($section);
        return $sections;
    }
    private static function supplemental(array $out): array
    {
        $host=self::hostAccess();
        $rows=array();
        // Explicit current-site URLs, not a bypass of native private flags.
        foreach (array('home_url'=>array('Home URL','home_url'),'site_url'=>array('WordPress URL','site_url'),'admin_url'=>array('Administration URL','admin_url'),'rest_url'=>array('REST API URL','rest_url'),'wp_login_url'=>array('Login URL','wp_login_url'),'content_url'=>array('Content URL','content_url')) as $key=>$item) {
            if (function_exists($item[1])) { self::field($rows,$key,$item[0],call_user_func($item[1],''),'url'); }
        }
        $uploads=function_exists('wp_get_upload_dir')?wp_get_upload_dir():array();
        if (is_array($uploads) && empty($uploads['error'])) { self::field($rows,'uploads_url','Uploads base URL',$uploads['baseurl']??null,'url'); }
        self::section($out,'wp-site-links','Site addresses',$rows);
        if ($host) {
            $rows=array(); self::field($rows,'wordpress_path','WordPress installation path',ABSPATH,'path');
            self::section($out,'wp-installation','Installation',$rows);
            $rows=array();
            foreach (array('WP_CONTENT_DIR'=>'Content directory','WP_PLUGIN_DIR'=>'Plugins directory','WPMU_PLUGIN_DIR'=>'Must-use plugins directory') as $key=>$label) {
                if (defined($key)) { self::field($rows,$key,$label,constant($key),'path'); }
            }
            if (function_exists('get_theme_root')) { self::field($rows,'themes_path','Themes directory',get_theme_root(),'path'); }
            if (function_exists('get_stylesheet_directory')) { self::field($rows,'active_theme_path','Active theme directory',get_stylesheet_directory(),'path'); }
            if (is_array($uploads) && empty($uploads['error'])) { self::field($rows,'uploads_path','Uploads base directory',$uploads['basedir']??null,'path'); }
            self::section($out,'wp-directories','Directory locations',$rows);
        }
        $rows=array();
        self::field($rows,'php_version','PHP version',PHP_VERSION);
        self::field($rows,'php_sapi','PHP handler',PHP_SAPI);
        self::field($rows,'architecture','Integer architecture',PHP_INT_SIZE*8 .' bit');
        self::field($rows,'thread_safety','Thread safety',(bool)PHP_ZTS);
        self::field($rows,'debug_build','Debug build',(bool)PHP_DEBUG);
        if (function_exists('zend_version')) { self::field($rows,'zend_version','Zend Engine version',zend_version()); }
        self::section($out,'wp-php-runtime','Runtime',$rows);
        self::section($out,'wp-php-limits','Memory, execution and request limits',self::iniRows(array(
            'memory_limit'=>array('Memory limit','size'),'max_execution_time'=>array('Maximum execution time','number','seconds'),'max_input_time'=>array('Maximum input time','number','seconds'),
            'max_input_vars'=>array('Maximum input variables','number'),'max_input_nesting_level'=>array('Input nesting limit','number'),
            'upload_max_filesize'=>array('Upload file size limit','size'),'post_max_size'=>array('POST size limit','size'),'max_file_uploads'=>array('Maximum simultaneous file uploads','number'),
            'file_uploads'=>array('File uploads','bool'),'default_socket_timeout'=>array('Default socket timeout','number','seconds'),
            'realpath_cache_size'=>array('Realpath cache size','size'),'realpath_cache_ttl'=>array('Realpath cache lifetime','number','seconds'),
        )));
        self::section($out,'wp-php-opcache','OPcache and JIT',self::iniRows(array(
            'opcache.enable'=>array('OPcache enabled','bool'),'opcache.enable_cli'=>array('OPcache for CLI','bool'),'opcache.memory_consumption'=>array('OPcache memory (MB)','number'),
            'opcache.interned_strings_buffer'=>array('Interned strings buffer (MB)','number'),'opcache.max_accelerated_files'=>array('Maximum cached scripts','number'),
            'opcache.validate_timestamps'=>array('Validate timestamps','bool'),'opcache.revalidate_freq'=>array('Revalidation interval','number','seconds'),
            'opcache.save_comments'=>array('Save comments','bool'),'opcache.jit'=>array('JIT mode','enum'),'opcache.jit_buffer_size'=>array('JIT buffer size','size'),
        )));
        self::section($out,'wp-php-errors','Error handling and logging',self::iniRows(array(
            'display_errors'=>array('Display errors','bool'),'display_startup_errors'=>array('Display startup errors','bool'),'log_errors'=>array('Log errors','bool'),
            'error_reporting'=>array('Error reporting mask','number'),'error_log'=>array('Error log destination','presence'),'html_errors'=>array('HTML error formatting','bool'),
            'zend.assertions'=>array('Zend assertions mode','number'),
        )));
        self::section($out,'wp-php-security','Security-related settings',self::iniRows(array(
            'expose_php'=>array('Expose PHP','bool'),'allow_url_fopen'=>array('URL file access','bool'),'allow_url_include'=>array('URL includes','bool'),
            'open_basedir'=>array('Directory access restriction','presence'),'disable_functions'=>array('Disabled functions list','presence'),
        )));
        self::section($out,'wp-php-session','Session configuration',self::iniRows(array(
            'session.save_handler'=>array('Session storage handler','enum'),'session.use_strict_mode'=>array('Strict session mode','bool'),
            'session.use_only_cookies'=>array('Cookie-only sessions','bool'),'session.use_trans_sid'=>array('URL session identifiers','bool'),
            'session.cookie_secure'=>array('Secure cookie flag','bool'),'session.cookie_httponly'=>array('HTTP-only cookie flag','bool'),
            'session.cookie_samesite'=>array('SameSite cookie policy','enum'),'session.cookie_lifetime'=>array('Cookie lifetime (seconds)','number'),
            'session.gc_maxlifetime'=>array('Session garbage collection lifetime','number','seconds'),
        )));
        if ($host) {
            $rows=array();
            if (function_exists('php_ini_loaded_file')) { self::field($rows,'php_ini','Loaded PHP configuration file',php_ini_loaded_file(),'path'); }
            // Configuration path names only; never read file contents or inspect environment variables.
            $files=function_exists('php_ini_scanned_files')?php_ini_scanned_files():false;
            $files=is_string($files)&&strlen($files)<=65536?preg_split('/,\s*/',trim($files)):array();
            foreach (array_slice($files,0,32) as $i=>$file) { self::field($rows,'ini_'.$i,'Additional INI file',trim($file),'path'); }
            self::section($out,'wp-php-files','Configuration files',$rows,count($files)>32);
        }
        $rows=array(); $extensions=function_exists('get_loaded_extensions')?get_loaded_extensions():array();
        if (is_array($extensions)) {
            $zend=function_exists('get_loaded_extensions')?get_loaded_extensions(true):array();
            $extensions=array_values(array_unique(array_merge($extensions,is_array($zend)?$zend:array()),SORT_STRING));
            sort($extensions,SORT_NATURAL|SORT_FLAG_CASE);
            foreach (array_slice($extensions,0,160) as $extension) {
                if (!is_string($extension)||!preg_match('/\A[A-Za-z0-9_. -]{1,64}\z/D',$extension)) { continue; }
                $version=function_exists('phpversion')?phpversion($extension):false;
                $version=is_string($version)&&preg_match('/\A[A-Za-z0-9_.+ -]{1,100}\z/D',$version)?$version:__('Loaded; version not reported','wp-internals');
                self::field($rows,'extension',$extension,$version);
            }
            self::section($out,'wp-php-extensions','Loaded PHP extensions',$rows,count($extensions)>160);
        }
        // Current WP database encoding, without database names, users, host or passwords.
        $rows=array(); global $wpdb;
        if (isset($wpdb) && is_object($wpdb)) {
            foreach (array('charset'=>'WordPress connection character set','collate'=>'WordPress connection collation') as $key=>$label) {
                $value=$wpdb->$key??null;
                if (is_string($value)&&preg_match('/\A[A-Za-z0-9_]{1,64}\z/D',$value)) { self::field($rows,$key,$label,$value); }
            }
        }
        self::section($out,'wp-db-encoding','WordPress database configuration',$rows);
        $globalRows=self::databaseRows();
        if ($globalRows) {
            $reported=array_column($globalRows,2);
            foreach ($out as &$section) {
                if ($section['key']==='wp-database') { $section['rows']=array_values(array_filter($section['rows'],static function($row) use ($reported) { return !in_array($row[2],$reported,true); })); }
            }
            unset($section);
            self::section($out,'wp-db-global','Global database server settings',$globalRows);
        }
        $rows=array();
        self::field($rows,'os_family','Operating system family',PHP_OS_FAMILY);
        if (isset($_SERVER['SERVER_PROTOCOL'])&&is_string($_SERVER['SERVER_PROTOCOL'])&&preg_match('~\AHTTP/[0-9.]+\z~D',$_SERVER['SERVER_PROTOCOL'])) { self::field($rows,'http_protocol','Request protocol',$_SERVER['SERVER_PROTOCOL']); }
        self::section($out,'wp-server-protocol','Runtime environment',$rows);
        $rows=array();
        foreach (array('DISALLOW_FILE_EDIT','DISALLOW_FILE_MODS','AUTOMATIC_UPDATER_DISABLED','WP_AUTO_UPDATE_CORE','DISABLE_WP_CRON','ALTERNATE_WP_CRON','WP_POST_REVISIONS','AUTOSAVE_INTERVAL','EMPTY_TRASH_DAYS','WP_HTTP_BLOCK_EXTERNAL','FORCE_SSL_ADMIN','WP_DEBUG_LOG') as $key) {
            if (!defined($key)) { continue; }
            $value=constant($key);
            if ($key==='WP_DEBUG_LOG') { $value=(bool)$value; }
            if (is_bool($value)||is_int($value)||($key==='WP_AUTO_UPDATE_CORE'&&$value==='minor')) { self::field($rows,$key,$key,$value); }
        }
        if (function_exists('wp_using_ext_object_cache')) { self::field($rows,'object_cache','External object cache in use',wp_using_ext_object_cache()); }
        self::section($out,'wp-config-extra','Maintenance, security and cache settings',$rows);
        try { return self::annotateComponents($out); } catch (\Throwable $error) { return $out; }
    }
    public static function collect(): array
    {
        if (!current_user_can('manage_options') || !current_user_can('view_site_health_checks')) { return array(); }
        require_once dirname(__DIR__).'/Diagnostics/SiteHealth.php';
        $schedule=array(\UIBMS\WPInternals\Diagnostics\SiteHealthCheck::class,'noSchedule');
        $noHttp=static function ($pre) { return new \WP_Error('wpi_info_http_restricted','Network requests are not part of this information refresh.'); };
        add_filter('pre_schedule_event',$schedule,PHP_INT_MAX,2);
        add_filter('pre_http_request',$noHttp,PHP_INT_MAX,1);
        $native=array();
        try {
            if (!class_exists('WP_Site_Health',false)) { require_once ABSPATH.'wp-admin/includes/class-wp-site-health.php'; }
            if (!class_exists('WP_Debug_Data',false)) { require_once ABSPATH.'wp-admin/includes/class-wp-debug-data.php'; }
            $native=self::select(\WP_Debug_Data::debug_data());
            return self::supplemental($native);
        } catch (\Throwable $error) { return $native; }
        finally { remove_filter('pre_http_request',$noHttp,PHP_INT_MAX); remove_filter('pre_schedule_event',$schedule,PHP_INT_MAX); }
    }
    public static function groups(array $sections): array
    {
        if (!$sections) { return array(); }
        $indexed=array(); foreach ($sections as $section) { $indexed[$section['key']]=$section; }
        $wanted=array('wordpress'=>array('wp-core','version'),'themes'=>array('wp-active-theme','name'),'php'=>array('wp-php-runtime','php_version'),'database'=>array('wp-database','server_version'),'server'=>array('wp-server','httpd_software'),'media'=>array('wp-media','image_editor'),'configuration'=>array('wp-core','environment_type'));
        // UI-016: headings show a reported fact, not an inferred health rating.
        $headingLabels=array('wordpress'=>'WordPress version','themes'=>'Active theme','php'=>'PHP version','database'=>'Server version','server'=>'Web server','media'=>'Image editor','configuration'=>'Environment');
        $out=array();
        foreach (self::DEFINITIONS as $id=>$def) {
            $members=array(); $count=0; $fact=null;
            foreach ($def[2] as $key) {
                if (isset($indexed[$key])) { $members[]=$indexed[$key]; $count+=count($indexed[$key]['rows']); }
            }
            if (isset($wanted[$id],$indexed[$wanted[$id][0]])) {
                foreach ($indexed[$wanted[$id][0]]['rows'] as $row) {
                    if ($row[2]===$wanted[$id][1]) { $fact=$row; break; }
                }
            }
            $summary=$fact?$fact[1]:($count?sprintf(__('%d fields shown','wp-internals'),$count):__('Not reported','wp-internals'));
            if ($id==='plugins' && $count) { $summary=sprintf(__($count===1?'%d entry shown':'%d entries shown','wp-internals'),$count); }
            // Reuse only the selected, permitted snapshot values. Counts refer to displayed rows.
            if ($fact && isset($headingLabels[$id]) && is_string($fact[1]??null) && $fact[1]!=='' && strlen($fact[1])<=80 && !in_array($fact[3]??'',array('url','path'),true)) {
                $headingFact=array(__($headingLabels[$id],'wp-internals'),$fact[1]);
            } elseif ($count) {
                $headingFact=array(__($id==='plugins'?'Entries shown':'Fields shown','wp-internals'),number_format_i18n($count,0));
            } else {
                $headingFact=array(__('Information','wp-internals'),__('Not reported','wp-internals'));
            }
            $out[]=array('id'=>$id,'title'=>__($def[0],'wp-internals'),'description'=>__($def[1],'wp-internals'),'sections'=>$members,'count'=>$count,'summary'=>$summary,'heading_fact'=>$headingFact);
        }
        return $out;
    }
    /** UI-015: select only existing, reviewed values by stable field ID.
     * Counts represent the displayed snapshot, not an inventory total.
     */
    public static function cardFacts(array $section): array
    {
        $keys = array(
            'wp-core'=>array('version'=>'WordPress version','https_status'=>'HTTPS'),
            'wp-active-theme'=>array('name'=>'Theme','version'=>'Version'),
            'wp-parent-theme'=>array('name'=>'Theme','version'=>'Version'),
            'wp-php-runtime'=>array('php_version'=>'PHP version','php_sapi'=>'Handler'),
            'wp-php-limits'=>array('memory_limit'=>'Memory limit','upload_max_filesize'=>'Upload limit'),
            'wp-php-opcache'=>array('opcache.enable'=>'OPcache','opcache.memory_consumption'=>'Memory (MB)'),
            'wp-php-errors'=>array('display_errors'=>'Display errors','log_errors'=>'Log errors'),
            'wp-php-security'=>array('expose_php'=>'Expose PHP','allow_url_include'=>'URL includes'),
            'wp-php-session'=>array('session.save_handler'=>'Storage handler','session.cookie_httponly'=>'HTTP-only cookie'),
            'wp-php-native'=>array('curl_version'=>'cURL version','imagick_availability'=>'Imagick'),
            'wp-database'=>array('server_version'=>'Server version','database_charset'=>'Character set'),
            'wp-db-encoding'=>array('charset'=>'Character set','collate'=>'Collation'),
            'wp-db-global'=>array('max_connections'=>'Maximum connections','innodb_buffer_pool_size'=>'InnoDB buffer pool'),
            'wp-server'=>array('httpd_software'=>'Web server','server_architecture'=>'Architecture'),
            'wp-server-protocol'=>array('os_family'=>'Operating system','http_protocol'=>'Protocol'),
            'wp-media'=>array('image_editor'=>'Image editor','max_effective_size'=>'Upload limit'),
            'wp-constants'=>array('WP_DEBUG'=>'Debug mode','WP_MEMORY_LIMIT'=>'WP memory limit'),
            'wp-config-extra'=>array('object_cache'=>'External object cache','DISABLE_WP_CRON'=>'Disable WP-Cron'),
            'wp-filesystem'=>array('wordpress'=>'WordPress directory','uploads'=>'Uploads directory'),
        );
        $facts = array();
        foreach ($keys[$section['key']] ?? array() as $key=>$label) {
            foreach ($section['rows'] as $row) {
                if (($row[2]??null)!==$key || !is_string($row[1]??null) || $row[1]==='' || strlen($row[1])>80 || in_array($row[3]??'',array('url','path'),true)) { continue; }
                $facts[]=array(__($label,'wp-internals'),$row[1]);
                break;
            }
        }
        // Inventory, paths, and unavailable summary fields: never invent a value.
        if (!$facts) {
            $count=number_format_i18n(count($section['rows']),0);
            $facts[]=array(__('Fields shown','wp-internals'),$count);
        }
        if (!empty($section['limited'])) {
            // Keep the summary short even when a selected inventory is capped.
            if (count($facts)>=2) { array_pop($facts); }
            $facts[]=array(__('List','wp-internals'),__('Capped','wp-internals'));
        }
        return $facts;
    }

    private static function cardIcon(string $section, string $category): string
    {
        $icons=array(
            'wp-php-runtime'=>'php','wp-php-limits'=>'gauge','wp-php-opcache'=>'bolt',
            'wp-php-errors'=>'log','wp-php-security'=>'shield','wp-php-session'=>'session',
            'wp-php-files'=>'filesystem','wp-php-native'=>'configuration','wp-php-extensions'=>'plugins',
            'wp-core'=>'wordpress','wp-site-links'=>'link','wp-installation'=>'filesystem',
            'wp-db-global'=>'configuration','wp-db-encoding'=>'database','wp-server-protocol'=>'server',
            'wp-constants'=>'configuration','wp-config-extra'=>'shield',
        );
        return $icons[$section]??$category;
    }

    private static function cardHeader(array $section, string $category): void
    {
        ?>
        <summary class="wpi-info-card-summary">
            <span class="wpi-info-card-title"><?php self::icon(self::cardIcon($section['key'],$category)); ?><span><?php echo esc_html($section['title']); ?></span></span>
            <span class="wpi-info-card-facts"><?php foreach (self::cardFacts($section) as $fact): ?><span class="wpi-info-card-fact"><span class="wpi-info-card-label"><?php echo esc_html($fact[0]); ?></span><strong><?php echo esc_html($fact[1]); ?></strong></span><?php endforeach; ?></span>
            <span class="wpi-info-card-chevron" aria-hidden="true"></span>
        </summary>
        <?php
    }

    private static function icon(string $id): void
    {
        $icons=array('wordpress'=>'<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18"/>','themes'=>'<rect x="3" y="4" width="18" height="16" rx="1"/><path d="M3 9h18M9 9v11"/>','plugins'=>'<path d="M9 3v6m6-6v6M7 9h10v3a5 5 0 0 1-10 0V9m5 8v4"/>','php'=>'<rect x="6" y="6" width="12" height="12"/><rect x="9" y="9" width="6" height="6"/><path d="M9 2v4m6-4v4M9 18v4m6-4v4M2 9h4m-4 6h4m12-6h4m-4 6h4"/>','database'=>'<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v14c0 4 16 4 16 0V5M4 12c0 4 16 4 16 0"/>','server'=>'<rect x="3" y="4" width="18" height="7"/><rect x="3" y="13" width="18" height="7"/><path d="M6 7.5h2m4 0h6M6 16.5h2m4 0h6"/>','media'=>'<rect x="3" y="4" width="18" height="16"/><circle cx="8" cy="9" r="2"/><path d="m3 17 6-5 4 4 4-6 4 4"/>','configuration'=>'<path d="M3 6h18M3 12h18M3 18h18"/><circle cx="8" cy="6" r="2" fill="currentColor"/><circle cx="15" cy="12" r="2" fill="currentColor"/><circle cx="10" cy="18" r="2" fill="currentColor"/>','filesystem'=>'<path d="M3 5h7l2 3h9v12H3z"/>');
        $icons+=array(
            'gauge'=>'<path d="M4 17a8 8 0 1 1 16 0M12 14l4-4"/><circle cx="12" cy="14" r="1"/>',
            'bolt'=>'<path d="m13 2-9 12h7l-1 8 10-12h-7z"/>',
            'log'=>'<path d="M6 3h8l4 4v14H6zM14 3v5h4M9 12h6M9 16h6"/>',
            'shield'=>'<path d="M12 3 4 6v5c0 5 3 8 8 10 5-2 8-5 8-10V6z"/>',
            'session'=>'<circle cx="9" cy="9" r="4"/><path d="m12 12 7 7m-2-2 3-3m-5 1 2-2"/>',
            'link'=>'<path d="m10 13 4-4m-6 7-1 1a4 4 0 0 1-6-6l4-4a4 4 0 0 1 6 0m5 1 1-1a4 4 0 0 1 6 6l-4 4a4 4 0 0 1-6 0" transform="translate(0 1)"/>',
        );
        echo '<svg class="wpi-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.($icons[$id]??'').'</svg>';
    }
    public static function render(): void
    {
        $allowed=current_user_can('manage_options') && current_user_can('view_site_health_checks');
        $requested=($_SERVER['REQUEST_METHOD']??'')==='POST' && ($_POST['wpi_info_action']??'')==='refresh';
        $sections=array();
        if ($requested&&$allowed) { check_admin_referer('wpi_refresh_site_info','wpi_info_nonce'); $sections=self::collect(); }
        $groups=self::groups($sections);
        ?>
        <section class="panel wpi-info-header" aria-labelledby="wpi-info-heading">
            <div><h2 id="wpi-info-heading"><?php esc_html_e('Site information','wp-internals'); ?></h2><p class="wpi-muted"><?php esc_html_e('A detailed snapshot of your website and hosting environment.','wp-internals'); ?></p></div>
            <?php if ($allowed): ?><form method="post" class="wpi-action" action="<?php echo esc_url(admin_url('admin.php?page=wp-internals&wpi_view=site_info')); ?>">
                <?php wp_nonce_field('wpi_refresh_site_info','wpi_info_nonce',false); ?><input type="hidden" name="wpi_info_action" value="refresh">
                <button class="primary" type="submit"><?php esc_html_e($sections?'Refresh information':($requested?'Try again':'Load information'),'wp-internals'); ?></button>
            </form><?php endif; ?>
        </section>
        <p><a href="<?php echo esc_url(admin_url('admin.php?page=wp-internals&wpi_view=components')); ?>"><?php esc_html_e('Open Themes & Plugins diagnostics','wp-internals'); ?></a></p>
        <?php if ($groups): ?>
            <fieldset class="wpi-info-workspace">
                <legend class="wpi-info-visually-hidden"><?php esc_html_e('Select an information category','wp-internals'); ?></legend>
                <?php foreach ($groups as $i=>$group): ?><input class="wpi-info-choice" type="radio" name="wpi_info_category" id="wpi-info-select-<?php echo esc_html($group['id']); ?>" aria-controls="wpi-info-pane-<?php echo esc_html($group['id']); ?>"<?php if ($i===0) echo ' checked'; ?>><?php endforeach; ?>
                <div class="wpi-info-layout">
                    <div class="wpi-info-categories">
                        <?php foreach ($groups as $group): ?><label class="wpi-info-category" for="wpi-info-select-<?php echo esc_html($group['id']); ?>"><?php self::icon($group['id']); ?><span><strong><?php echo esc_html($group['title']); ?></strong><small><?php echo esc_html($group['summary']); ?></small></span><span class="wpi-info-chevron" aria-hidden="true"></span></label><?php endforeach; ?>
                    </div>
                    <div class="wpi-info-panes">
                        <?php foreach ($groups as $group): ?>
                            <section class="wpi-info-pane" id="wpi-info-pane-<?php echo esc_html($group['id']); ?>" data-info-pane="<?php echo esc_html($group['id']); ?>" aria-labelledby="wpi-info-title-<?php echo esc_html($group['id']); ?>">
                                <header class="panel wpi-info-pane-heading">
                                    <div class="wpi-info-heading-copy"><?php self::icon($group['id']); ?><div><h3 id="wpi-info-title-<?php echo esc_html($group['id']); ?>"><?php echo esc_html($group['title']); ?></h3><p class="wpi-muted"><?php echo esc_html($group['description']); ?></p></div></div>
                                    <dl class="wpi-info-heading-fact"><dt><?php echo esc_html($group['heading_fact'][0]); ?></dt><dd><?php echo esc_html($group['heading_fact'][1]); ?></dd></dl>
                                </header>
                                <?php if (!$group['sections']): ?><p class="wpi-muted"><?php esc_html_e('No information was reported for this category.','wp-internals'); ?></p><?php endif; ?>
                                <?php foreach ($group['sections'] as $section): ?><details class="panel wpi-info-card" data-info-section="<?php echo esc_html($section['key']); ?>"><?php self::cardHeader($section,$group['id']); ?><div class="wpi-info-subsection wpi-info-card-content">
                                    <?php if ($section['key']==='wp-db-global'): ?><p class="wpi-muted"><?php esc_html_e('Read-only server-wide defaults. The current connection and account can have different limits.','wp-internals'); ?> <a href="<?php echo esc_url(InformationReference::MYSQL_DOC); ?>" target="_blank" rel="noopener noreferrer">MySQL</a> · <a href="<?php echo esc_url(InformationReference::MARIA_DOC); ?>" target="_blank" rel="noopener noreferrer">MariaDB</a></p><?php elseif ($section['key']==='wp-php-extensions'): ?><p class="wpi-muted"><?php esc_html_e('Loaded in this PHP runtime; this does not establish that WordPress uses an extension or that a security or caching feature is active.','wp-internals'); ?></p><?php endif; ?>
                                    <dl class="wpi-info-rows">
                                    <?php foreach ($section['rows'] as $row): $reference=InformationReference::describe($section['key'],$row); ?><div><dt><span class="wpi-info-label"><?php echo esc_html($row[0]); ?></span><?php if (in_array($section['key'],array('wp-php-limits','wp-php-opcache','wp-php-errors','wp-php-security','wp-php-session','wp-db-global'),true)): ?><small class="wpi-info-directive"><?php echo esc_html($row[2]); ?></small><?php endif; ?><small class="wpi-info-explanation"><?php echo esc_html($reference[0]); ?></small><?php if ($reference[1]): ?><a class="wpi-info-reference" href="<?php echo esc_url($reference[1]); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_html(sprintf(__('%1$s: %2$s','wp-internals'),$reference[2],$row[0])); ?>"><?php echo esc_html($reference[2]); ?> <span aria-hidden="true">&#8599;</span></a><?php endif; ?></dt><dd<?php if (($row[3]??'')==='path') echo ' class="wpi-info-path"'; ?>><?php if (($row[3]??'')==='url'): ?><a href="<?php echo esc_url($row[1]); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($row[1]); ?></a><?php else: echo esc_html($row[1]); endif; ?></dd></div><?php endforeach; ?>
                                </dl><?php if ($section['limited']): ?><p class="wpi-muted"><?php esc_html_e('This list is capped; additional entries may exist.','wp-internals'); ?></p><?php endif; ?></div></details><?php endforeach; ?>
                            </section>
                        <?php endforeach; ?>
                    </div>
                </div>
            </fieldset>
        <?php else: ?><section class="panel wpi-info-empty"><h3><?php esc_html_e(!$allowed?'Site information access is restricted':($requested?'Information unavailable':'No snapshot loaded'),'wp-internals'); ?></h3><p><?php esc_html_e(!$allowed?'The WordPress Site Health capability is required.':($requested?'WordPress did not return usable information. Try again or consult your host.':'Load a snapshot to explore your website and server configuration.'),'wp-internals'); ?></p></section><?php endif; ?>
        <?php if ($allowed): ?><footer class="wpi-info-footer"><span><?php esc_html_e('On-demand snapshot · WordPress and PHP runtime · Not stored','wp-internals'); ?></span><details class="wpi-info-about"><summary><?php esc_html_e('About this snapshot','wp-internals'); ?></summary><p><?php esc_html_e('Only reviewed fields are displayed. Site URLs and permitted installation paths are visible to authorized administrators; passwords, salts, tokens, database identities and arbitrary environment or INI values are excluded. Shared host paths require super-admin access on multisite. The native collector can invoke installed-extension callbacks. Database defaults are read-only and may be restricted by your host. Component descriptions and links use local metadata and cached directory information, not live verification. WP Internals does not persist or export this snapshot or request directory-size scans.','wp-internals'); ?></p></details></footer><?php endif; ?>
        <?php
    }
}
