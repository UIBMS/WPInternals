<?php
namespace UIBMS\WPInternals\Admin;
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/Menu.php';

/** Native authenticated screen fragments and existing action completion.
 * No general AJAX router, new diagnostic action or frontend bootstrap. */
final class Navigation
{
    const MAX_HTML=8388608;
    const VIEWS=array('overview','core','database','runtime','components','health','site_info','infrastructure','findings','settings','automation');
    public static function requested(): bool
    {return ($_SERVER['HTTP_X_WPI_NAVIGATION']??'')==='1';}
    public static function view(array $query): ?string
    {
        if(($query['page']??null)!=='wp-internals')return null;
        foreach($query as $key=>$value){
            if($key!=='page'&&(!is_string($key)||!preg_match('/\Awpi_[a-z0-9_]{1,60}\z/D',$key)))return null;
        }
        $view=$query['wpi_view']??'overview';
        return is_string($view)&&in_array($view,self::VIEWS,true)?$view:null;
    }
    public static function directPost(string $view,array $post): bool
    {
        // Only existing same-screen native forms. Their own capability and
        // operation-specific nonce checks remain inside the original renderer.
        if($view==='site_info')return ($post['wpi_info_action']??null)==='refresh';
        if($view==='infrastructure')return in_array($post['wpi_infra_action']??null,array('refresh','storage'),true);
        if($view==='settings')return in_array($post['wpi_settings_action']??null,array('save','restore','save_cache','test_redis','test_memcached','save_php_passive'),true);
        return false;
    }
    public static function serve(callable $render): void
    {
        if(!self::requested())return;
        nocache_headers();
        if(!current_user_can('manage_options')){wp_send_json_error(array('code'=>'restricted'),403);return;}
        $nonce=$_SERVER['HTTP_X_WPI_NAV_NONCE']??'';
        if(!is_string($nonce)||!wp_verify_nonce($nonce,'wpi_navigation')){wp_send_json_error(array('code'=>'nonce'),403);return;}
        $method=$_SERVER['REQUEST_METHOD']??'';$view=self::view($_GET);
        if($view===null||($method!=='GET'&&($method!=='POST'||!self::directPost($view,$_POST)))){
            wp_send_json_error(array('code'=>'route'),400);return;
        }
        // Render the same scoped dashboard, without loading wp-admin header,
        // unrelated plugin chrome, or duplicating the presentation templates.
        $level=ob_get_level();ob_start();
        try{$render();$html=ob_get_clean();}
        catch(\Throwable $error){
            while(ob_get_level()>$level)ob_end_clean();
            wp_send_json_error(array('code'=>'render'),500);return;
        }
        if(!is_string($html)||strlen($html)>self::MAX_HTML||$html===''){
            wp_send_json_error(array('code'=>'size'),413);return;
        }
        wp_send_json_success(array('html'=>$html,'version'=>Menu::VERSION));
    }
    /** Called only after original native handlers check method/capability/nonce
     * and execute the single explicitly requested action. The destination is
     * built by the handler, never supplied by a browser field. */
    public static function complete(string $url): void
    {
        if(self::requested()){
            nocache_headers();
            wp_send_json_success(array('location'=>$url,'version'=>Menu::VERSION));
            return;
        }
        wp_safe_redirect($url,303);exit;
    }
}
