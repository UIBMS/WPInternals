<?php
// Isolated administration contract. Actual WordPress HTTP integration is separate.
function expect($condition, $message) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: " . $message . PHP_EOL);
        exit(1);
    }
}
$context = isset($argv[1]) ? $argv[1] : 'site';
expect(in_array($context, array('site', 'ajax', 'network', 'user'), true), 'Known admin test context');
$actions = array();
$styles = array();
$scripts = array();
$menu = null;
$allowed = false;
function is_admin() { return true; }
function wp_doing_ajax() { global $context; return $context === 'ajax'; }
function is_network_admin() { global $context; return $context === 'network'; }
function is_user_admin() { global $context; return $context === 'user'; }
function current_user_can($capability) { global $allowed; return $allowed && $capability === 'manage_options'; }
function add_action($name, $callback) { global $actions; $actions[$name][] = $callback; }
function add_menu_page($title, $label, $capability, $slug, $callback, $icon) {
    global $menu;
    $menu = array('title' => $title, 'capability' => $capability, 'slug' => $slug, 'callback' => $callback);
    return 'toplevel_page_wp-internals';
}
function plugins_url($path, $pluginFile) {
    expect(basename($pluginFile) === 'wp-internals.php', 'Asset URL relative to plugin entrypoint');
    return 'http://example.invalid/wp-content/plugins/wp-internals/' . $path;
}
function wp_enqueue_script($handle,$url,$deps,$version,$footer){global $scripts;$scripts[$handle]=array($url,$deps,$version,$footer);}
function wp_create_nonce($action){expect($action==='wpi_navigation','Fragment nonce');return 'navigation-fixture';}
function wp_enqueue_style($handle, $url, $deps, $version) {
    global $styles;
    $styles[$handle] = array($url, $deps, $version);
}
function __($message, $domain) { expect($domain === 'wp-internals', 'Text domain'); return $message; }
function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function esc_html__($message, $domain) { return esc_html(__($message, $domain)); }
function esc_html_e($message, $domain) { echo esc_html__($message, $domain); }
function get_bloginfo($key) { expect($key === 'version', 'Only runtime version is requested'); return '<script>unsafe</script>'; }
function wp_die($message, $title, $args) { throw new RuntimeException($message, $args['response']); }

function admin_url($path) { return 'http://example.invalid/wp-admin/' . $path; }
function esc_url($value) { return esc_html($value); }
function wp_nonce_field($action, $name, $referer) {
    expect($action === 'wpi_run_diagnostics' && $name === 'wpi_nonce' && $referer === false, 'Diagnostic nonce field');
    echo '<input type="hidden" name="wpi_nonce" value="mock-nonce">';
}
function check_admin_referer($action, $name) {
    expect($action === 'wpi_run_diagnostics' && $name === 'wpi_nonce', 'POST nonce check');
    throw new RuntimeException('Invalid nonce', 403);
}
function get_option($key, $default) { expect($key === 'uibms_wpi_schema_version', 'Schema version only'); return $default; }
define('DB_NAME', 'wpi_ci');
$wpdb = new class {
    public $prefix = 'wpi_ci_';
    public function suppress_errors($value) { return false; }
};

define('ABSPATH', dirname(__DIR__) . '/');
$plugin = dirname(__DIR__) . '/wp-internals/wp-internals.php';
$menuClass = 'UIBMS\\WPInternals\\Admin\\Menu';
$dashboardClass = 'UIBMS\\WPInternals\\Admin\\Dashboard';
ob_start();
require $plugin;
expect(ob_get_clean() === '', 'No bootstrap output');
expect(!class_exists($menuClass, false) && !class_exists($dashboardClass, false), 'Admin classes not loaded at bootstrap');
if ($context !== 'site') {
    expect($actions === array(), 'No hooks in ' . $context . ' context');
    printf("PASS: %s context excluded.\n", $context);
    exit(0);
}
expect(array_keys($actions) === array('admin_menu', 'admin_post_wpi_run_diagnostics', 'admin_post_wpi_infra_sample','admin_post_wpi_automation','admin_post_wpi_component_work','admin_post_wpi_database_maintenance'), 'Only site admin hooks registered');
$_SERVER['REQUEST_METHOD'] = 'POST';
try {
    $actions['admin_post_wpi_run_diagnostics'][0]();
    expect(false, 'Unauthorized diagnostic action must fail');
} catch (RuntimeException $error) {
    expect($error->getCode() === 403, 'Unauthorized action returns 403');
}
// Menu was loaded by the denied route; reset only the class-loading assertion,
 // not the permission or asset behavior. Diagnostics must remain unloaded.
expect(!class_exists('UIBMS\\WPInternals\\Diagnostics\\Service', false), 'Denied action loads no diagnostic service');
$allowed = true;
$_SERVER['REQUEST_METHOD'] = 'GET';
try {
    $actions['admin_post_wpi_run_diagnostics'][0]();
    expect(false, 'GET diagnostic action must fail');
} catch (RuntimeException $error) {
    expect($error->getCode() === 405, 'GET action returns 405');
}
$_SERVER['REQUEST_METHOD'] = 'POST';
try {
    $actions['admin_post_wpi_run_diagnostics'][0]();
    expect(false, 'Invalid nonce must fail');
} catch (RuntimeException $error) {
    expect($error->getCode() === 403, 'Invalid nonce returns 403');
}
expect(!class_exists('UIBMS\\WPInternals\\Diagnostics\\Service', false), 'Denied method and nonce load no service');
$allowed = false;
$actions['admin_menu'][0]();
expect($menu === null && $styles === array(), 'Unauthorized users register no menu or assets');
$allowed = true;
$actions['admin_menu'][0]();
expect($menu['slug'] === 'wp-internals' && $menu['capability'] === 'manage_options', 'Native admin menu uses capability');
expect(class_exists($menuClass, false) && !class_exists($dashboardClass, false), 'Dashboard class remains lazy');
$enqueue = $actions['admin_enqueue_scripts'][0];
$enqueue('index.php');
expect($styles === array(), 'No assets on unrelated admin screens');
$allowed = false;
$enqueue('toplevel_page_wp-internals');
expect($styles === array(), 'No assets without capability');
try {
    call_user_func($menu['callback']);
    expect(false, 'Unauthorized render must fail');
} catch (RuntimeException $error) {
    expect($error->getCode() === 403, 'Unauthorized render returns 403');
}
expect(!class_exists($dashboardClass, false), 'Denied render loads no dashboard');
$allowed = true;
$enqueue('toplevel_page_wp-internals');
expect(array_keys($scripts)===array('wp-internals-navigation') && $scripts['wp-internals-navigation'][2]===$menuClass::VERSION,'One screen-only navigation script');
expect(isset($actions['load-toplevel_page_wp-internals']),'Native fragment screen hook');
expect(array_keys($styles) === array('wp-internals-uibms', 'wp-internals-custom', 'wp-internals-admin'), 'Only three local styles on the plugin screen');
expect($styles['wp-internals-custom'][1] === array('wp-internals-uibms'), 'Custom configuration follows pinned framework');
expect($styles['wp-internals-admin'][1] === array('wp-internals-custom'), 'WP bridge follows custom configuration');
expect(basename($styles['wp-internals-custom'][0]) === 'uibms-custom.css', 'Local custom CSS file');
expect($styles['wp-internals-uibms'][2] === '05aafa60b114', 'Framework version pin');
expect($styles['wp-internals-admin'][2] === $menuClass::VERSION
    && $styles['wp-internals-custom'][2] === $menuClass::VERSION, 'Plugin asset versions match metadata');
ob_start();
call_user_func($menu['callback']);
$html = ob_get_clean();
expect(class_exists($dashboardClass, false), 'Dashboard loaded only when rendered');
expect(strpos($html, 'id="wpi-dashboard"') !== false && strpos($html, 'data-uibms') !== false, 'Scoped dashboard root');
foreach (array('theme="light"', 'palette="custom"', 'density="compact"', 'shape="sharp"', 'border="subtle"',
    'shadow="default"', 'typography="default"', 'effects="minimal"', 'material="default"') as $attribute) {
    expect(strpos($html, 'data-' . $attribute) !== false, 'Custom dashboard appearance: ' . $attribute);
}
expect(strpos($html, 'Not yet analyzed') !== false && strpos($html, 'Automatic diagnostics are optional; no automatic repairs or setting changes.') !== false, 'Honest empty state');
expect(strpos($html, 'Not available in this build') === false, 'No obsolete placeholder modules');
expect(strpos($html, '<details>') !== false && strpos($html, '<summary>') !== false, 'Native disclosure');
expect(strpos($html, '&lt;script&gt;unsafe&lt;/script&gt;') !== false && strpos($html, '<script>') === false, 'Escaped runtime fact');
expect(substr_count($html, '<form') === 1 && strpos($html, 'method="post"') !== false
    && strpos($html, 'value="wpi_run_diagnostics"') !== false && strpos($html, 'name="wpi_nonce"') !== false,
    'Only authorized diagnostic POST form with nonce');
expect(strpos($html, 'value="core_audit_quick"') !== false && strpos($html, 'wpi_view=core') !== false
    && strpos($html, 'wpi_view=runtime') !== false && strpos($html, 'wpi_view=database') !== false,
    'Explicit quick check and dedicated module routes');
expect(strpos(file_get_contents($plugin), 'Version: ' . $menuClass::VERSION) !== false, 'Version metadata agrees');
$allowed = false;
try {
    $dashboardClass::render();
    expect(false, 'Direct dashboard invocation must be denied');
} catch (RuntimeException $error) {
    expect($error->getCode() === 403, 'Dashboard defense-in-depth');
}
echo "PASS: conditional admin bootstrap, capability, screen-only assets, localization, escaped and honest dashboard.\n";
