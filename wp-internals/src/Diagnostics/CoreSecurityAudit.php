<?php
namespace UIBMS\WPInternals\Diagnostics;

if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/Engine.php';
require_once __DIR__.'/CoreAudit.php';

/** Read-only, aggregate, current-site observations. Never inspect credentials,
 * cookie contents, session payloads, password hashes, IPs or account names. */
final class CoreSecurityAudit
{
    const FORMAT=1;
    const MAX_MEMBERS=128;
    const MAX_ROLES=128;
    const MAX_CAPS=512;
    const MAX_CAP_BYTES=16384;
    const MAX_MS=500;
    const ELEVATED=array('manage_options','promote_users','edit_users','create_users','delete_users','remove_users','install_plugins','activate_plugins','update_plugins','delete_plugins','edit_plugins','install_themes','switch_themes','edit_themes','update_core','manage_network');
    const CAPABILITIES=array('manage_options','promote_users','edit_users','create_users','delete_users','remove_users','install_plugins','activate_plugins','update_plugins','delete_plugins','edit_plugins','install_themes','switch_themes','edit_themes','update_core','manage_network','unfiltered_html');

    public static function allowed(): bool
    { return current_user_can('manage_options')&&current_user_can('list_users')&&CoreAudit::networkAccess(); }

    private static function flag(string $name): bool { return defined($name)&&(bool)constant($name); }

    /** Normalize only reviewed primitive names. Invalid values never become grants. */
    private static function map($data): ?array
    {
        if(!is_array($data)||count($data)>self::MAX_CAPS)return null;
        $out=array();
        foreach($data as $key=>$value){
            if(!is_string($key)||$key===''||strlen($key)>128||strpos($key,"\0")!==false||!in_array($value,array(true,false,0,1,'0','1'),true))return null;
            $out[$key]=(bool)$value;
        }
        return $out;
    }

    /** WP_User::get_role_caps merges assigned roles in stored key order, then
     * overlays individual caps (including false). Role keys are memberships
     * even if their stored flag is false. Do not execute arbitrary runtime
     * capability filters for another user or pretend to evaluate meta caps. */
    public static function grants(array $roles,$caps): ?array
    {
        $caps=self::map($caps);if($caps===null)return null;
        $inherited=array();$members=array();
        foreach($caps as $key=>$flag){
            if(!array_key_exists($key,$roles))continue;
            $map=$roles[$key];if(!is_array($map))return null;
            $members[]=$key;
            foreach(self::CAPABILITIES as $cap)if(array_key_exists($cap,$map))$inherited[$cap]=$map[$cap];
        }
        $effective=$inherited;$directGrant=false;$directDeny=false;$overrides=false;
        foreach(self::CAPABILITIES as $cap){
            if(!array_key_exists($cap,$caps))continue;
            $effective[$cap]=$caps[$cap];
            if($caps[$cap]!==($inherited[$cap]??false)){
                $overrides=true;if($caps[$cap])$directGrant=true;else $directDeny=true;
            }
        }
        $positive=array();foreach(self::CAPABILITIES as $cap)if(!empty($effective[$cap]))$positive[]=$cap;
        return array('grants'=>$positive,'administrator'=>in_array('administrator',$members,true),'role_count'=>count($members),'override'=>$overrides,'direct_grant'=>$directGrant,'direct_deny'=>$directDeny);
    }
    private static function elevated(array $caps): bool
    { foreach(self::ELEVATED as $cap)if(!empty($caps[$cap]))return true;return false; }

    /** Only the capabilities field is fetched, with a byte cap in SQL. Session
     * and application-password rows are presence indicators, NOT active counts.
     * EXISTS never selects their contents. A single limited query; no SQL text
     * or identifiers persisted. SQL budgets are cooperative, not hard limits. */
    private static function rows($db): ?array
    {
        foreach(array($db->users,$db->usermeta) as $table)if(!is_string($table)||strlen($table)>64||!preg_match('/\A[A-Za-z0-9_]+\z/D',$table))return null;
        $key=$db->get_blog_prefix(get_current_blog_id()).'capabilities';
        if(!is_string($key)||strlen($key)>191||!preg_match('/\A[A-Za-z0-9_]+\z/D',$key))return null;
        $u="\x60".$db->users."\x60";$m="\x60".$db->usermeta."\x60";
        $sql=$db->prepare("SELECT m.user_id AS member_id,
            CASE WHEN OCTET_LENGTH(m.meta_value)<=%d THEN m.meta_value ELSE NULL END AS caps,
            EXISTS(SELECT 1 FROM $m d WHERE d.user_id=m.user_id AND d.meta_key=%s AND BINARY d.meta_key=BINARY m.meta_key AND d.umeta_id<>m.umeta_id) AS duplicate_row,
            EXISTS(SELECT 1 FROM $m s WHERE s.user_id=m.user_id AND s.meta_key='session_tokens' AND BINARY s.meta_key='session_tokens') AS session_meta,
            EXISTS(SELECT 1 FROM $m a WHERE a.user_id=m.user_id AND a.meta_key='_application_passwords' AND BINARY a.meta_key='_application_passwords') AS app_meta
            FROM $m m INNER JOIN $u u ON u.ID=m.user_id WHERE m.meta_key=%s AND BINARY m.meta_key=%s ORDER BY m.umeta_id ASC LIMIT %d",
            self::MAX_CAP_BYTES,$key,$key,$key,self::MAX_MEMBERS+1);
        $old=$db->suppress_errors(true);
        try{
            $rows=$db->get_results($sql,ARRAY_A);
            return is_array($rows)&&$db->last_error===''&&count($rows)<=self::MAX_MEMBERS+1?$rows:null;
        }catch(\Throwable $e){return null;}finally{$db->suppress_errors($old);}
    }
    public static function decode($raw): ?array
    {
        if(!is_string($raw)||strlen($raw)>self::MAX_CAP_BYTES||strpos($raw,'a:')!==0)return null;
        try{$value=@unserialize($raw,array('allowed_classes'=>false,'max_depth'=>4));}
        catch(\Throwable $e){return null;}
        // Reject noncanonical, trailing or duplicate serialized entries. A valid
        // WordPress capability map contains only primitive booleans or 0/1.
        $normalized=self::map($value);
        if($normalized===null||serialize($value)!==$raw)return null;
        return $normalized;
    }
    /** Public pure evaluator for deterministic tests; input IDs/role names
     * exist only transiently. Output contains fixed aggregate names and counts. */
    public static function evaluate($roleDefinitions,?array $rows,string $default,int $started=0): array
    {
        if($started===0)$started=hrtime(true);
        $roles=array();$rolesComplete=is_array($roleDefinitions)&&count($roleDefinitions)<=self::MAX_ROLES;
        $roleCount=0;$privileged=0;$custom=0;
        foreach(is_array($roleDefinitions)?$roleDefinitions:array() as $name=>$definition){
            if($roleCount>=self::MAX_ROLES||(hrtime(true)-$started)/1000000>=self::MAX_MS){$rolesComplete=false;break;}
            ++$roleCount;
            if(!is_string($name)||$name===''||strlen($name)>128||!is_array($definition)){$rolesComplete=false;continue;}
            $caps=self::map($definition['capabilities']??null);
            if($caps===null){$rolesComplete=false;continue;}
            $roles[$name]=$caps;
            if(self::elevated($caps)){++$privileged;if($name!=='administrator')++$custom;}
        }
        $roleMetrics=array('security_roles_complete'=>$rolesComplete);
        if(is_array($roleDefinitions))$roleMetrics+=array('security_roles_examined'=>$roleCount,'security_privileged_roles'=>$privileged,'security_nonadmin_roles'=>$custom);
        if($rolesComplete||isset($roles[$default]))$roleMetrics['security_default_role_known']=isset($roles[$default]);
        if(isset($roles[$default]))$roleMetrics['security_default_role_elevated']=self::elevated($roles[$default]);
        $counts=array('security_members_examined'=>0,'security_members_evaluated'=>0,'security_members_unverified'=>0,'security_admin_members'=>0,'security_elevated_members'=>0,'security_nonadmin_elevated'=>0,'security_direct_grants'=>0,'security_direct_denials'=>0,'security_override_members'=>0,'security_multiple_roles'=>0,'security_no_role'=>0,'security_session_meta'=>0,'security_app_meta'=>0);
        $caps=array_fill_keys(self::CAPABILITIES,0);
        $complete=$rolesComplete&&$rows!==null&&count($rows)<=self::MAX_MEMBERS;
        if($rows!==null&&$rolesComplete){
            $seen=array();
            foreach(array_slice($rows,0,self::MAX_MEMBERS) as $row){
                if((hrtime(true)-$started)/1000000>=self::MAX_MS){$complete=false;break;}
                ++$counts['security_members_examined'];
                $id=$row['member_id']??null;
                if((!is_string($id)&&!is_int($id))||!preg_match('/\A[1-9]\d{0,19}\z/D',(string)$id)||isset($seen[(string)$id])||($row['duplicate_row']??null)!=='0'&&($row['duplicate_row']??null)!==0){
                    ++$counts['security_members_unverified'];$complete=false;continue;
                }
                $seen[(string)$id]=true;
                $individual=self::decode($row['caps']??null);
                $grant=$individual===null?null:self::grants($roles,$individual);
                if($grant===null){++$counts['security_members_unverified'];$complete=false;continue;}
                if(!in_array($row['session_meta']??null,array(0,1,'0','1'),true)||!in_array($row['app_meta']??null,array(0,1,'0','1'),true)){++$counts['security_members_unverified'];$complete=false;continue;}
                ++$counts['security_members_evaluated'];
                $positive=array_fill_keys($grant['grants'],true);
                $elevated=self::elevated($positive);
                $counts['security_admin_members']+=(int)$grant['administrator'];
                $counts['security_elevated_members']+=(int)$elevated;
                $counts['security_nonadmin_elevated']+=(int)($elevated&&!$grant['administrator']);
                $counts['security_direct_grants']+=(int)$grant['direct_grant'];
                $counts['security_direct_denials']+=(int)$grant['direct_deny'];
                $counts['security_override_members']+=(int)$grant['override'];
                $counts['security_multiple_roles']+=(int)($grant['role_count']>1);
                $counts['security_no_role']+=(int)($grant['role_count']===0);
                $counts['security_session_meta']+=(int)(bool)$row['session_meta'];$counts['security_app_meta']+=(int)(bool)$row['app_meta'];
                foreach($grant['grants'] as $cap)++$caps[$cap];
            }
        }
        $counts['security_members_complete']=$complete;
        // A missing query or unusable role definitions is unavailable, not zero
        // accounts or grants. Retain the coverage flag, omit numerical counts.
        if($rows===null||!$rolesComplete){$counts=array('security_members_complete'=>false);$caps=array();}
        return array('roles'=>$roleMetrics,'members'=>$counts,'capabilities'=>$caps,'complete'=>$complete);
    }

    private static function https($url): ?bool
    {
        if(!is_string($url)||strlen($url)>2048)return null;
        $p=wp_parse_url($url);
        if(!is_array($p)||empty($p['host'])||!isset($p['scheme'])||!in_array(strtolower($p['scheme']),array('http','https'),true)||isset($p['user'])||isset($p['pass']))return null;
        return strtolower($p['scheme'])==='https';
    }
    private static function policies(): array
    {
        $e=array('force_ssl_admin'=>(bool)force_ssl_admin(),'security_request_https'=>(bool)is_ssl(),'file_editor_disabled'=>self::flag('DISALLOW_FILE_EDIT')||self::flag('DISALLOW_FILE_MODS'),'file_modifications_disabled'=>self::flag('DISALLOW_FILE_MODS'),'registration_enabled'=>(bool)get_option('users_can_register'),'security_debug_display'=>wp_get_environment_type()==='production'&&self::flag('WP_DEBUG')&&self::flag('WP_DEBUG_DISPLAY'),'security_auth_filter'=>has_filter('wp_authenticate_user')!==false,'security_password_reset_filter'=>has_action('validate_password_reset')!==false,'security_registration_filter'=>has_filter('registration_errors')!==false,'security_cookie_filter'=>has_filter('auth_cookie_expiration')!==false,'security_cap_filter'=>has_filter('user_has_cap')!==false,'security_meta_cap_filter'=>has_filter('map_meta_cap')!==false,'xmlrpc_filter_present'=>has_filter('xmlrpc_enabled')!==false,'rest_auth_filter_present'=>has_filter('rest_authentication_errors')!==false,'security_app_filter'=>has_filter('wp_is_application_passwords_available')!==false,'security_app_user_filter'=>has_filter('wp_is_application_passwords_available_for_user')!==false,'security_multisite'=>(bool)is_multisite());
        $home=self::https(home_url('/'));$site=self::https(site_url('/'));
        if($home!==null&&$site!==null)$e['both_urls_https']=$home&&$site;
        if(function_exists('wp_is_application_passwords_supported'))$e['application_password_support']=(bool)wp_is_application_passwords_supported();
        $present=0;$placeholder=0;$unique=array();$short=0;
        foreach(array('AUTH_KEY','SECURE_AUTH_KEY','LOGGED_IN_KEY','NONCE_KEY','AUTH_SALT','SECURE_AUTH_SALT','LOGGED_IN_SALT','NONCE_SALT') as $name){
            if(!defined($name)||!is_string(constant($name))||constant($name)==='')continue;
            $value=constant($name);++$present;
            if($value==='put your unique phrase here')++$placeholder;
            if(strlen($value)<32)++$short;
            $unique[hash('sha256',$value)]=true;unset($value);
        }
        $e['auth_constants_present']=$present;$e['auth_placeholder_constants']=$placeholder;$e['auth_duplicate_constants']=$present-count($unique);$e['security_short_constants']=$short;unset($unique);
        // Fixed metadata only; never open wp-config.php or follow symlinks.
        $e['security_config_observed']=false;$e['security_config_symlink']=false;
        foreach(array(ABSPATH.'wp-config.php',dirname(rtrim(ABSPATH,'/\\')).'/wp-config.php') as $path){
            clearstatcache(true,$path);$st=@lstat($path);if(!is_array($st))continue;
            $type=$st['mode']&0170000;
            if($type===0120000){$e['security_config_symlink']=true;break;}
            if($type!==0100000)break;
            $e['security_config_observed']=true;$e['security_config_other_read']=(bool)($st['mode']&0004);$e['security_config_other_write']=(bool)($st['mode']&0002);$e['security_config_group_write']=(bool)($st['mode']&0020);break;
        }
        if(is_multisite()){
            $e['network_registration_enabled']=in_array(get_site_option('registration','none'),array('user','blog','all'),true);
            $admins=get_super_admins();if(is_array($admins))$e['super_administrator_count']=count($admins);
        }
        return $e;
    }
    public static function inspect($db): ?array
    {
        if(!self::allowed())return null;
        $started=hrtime(true);$policy=self::policies();$roles=wp_roles()->roles;
        $default=get_option('default_role','');$default=is_string($default)?$default:'';
        $rows=(hrtime(true)-$started)/1000000<self::MAX_MS?self::rows($db):null;
        $result=self::evaluate($roles,$rows,$default,$started);
        $result['policies']=$policy;
        $result['policy_complete']=$policy['security_config_observed']&&isset($policy['both_urls_https'],$result['roles']['security_default_role_known'])&&(!empty($result['roles']['security_default_role_known'])?isset($result['roles']['security_default_role_elevated']):!empty($result['roles']['security_roles_complete']));
        $result['policy_attention']=(isset($result['roles']['security_default_role_known'])&&!$result['roles']['security_default_role_known'])||(!empty($policy['registration_enabled'])||!empty($policy['network_registration_enabled']))&&!empty($result['roles']['security_default_role_elevated'])||!empty($policy['auth_placeholder_constants'])||!empty($policy['auth_duplicate_constants'])||!empty($policy['security_short_constants'])||!empty($policy['security_debug_display'])||!empty($policy['security_config_other_write'])||!empty($policy['security_config_other_read']);
        $result['complete']=$result['complete']&&$result['policy_complete'];
        $result['format']=self::FORMAT;$result['checked_at']=gmdate('Y-m-d H:i:s');
        return $result;
    }
    public static function findings(array $r): array
    {
        $p=$r['policies'];$roles=$r['roles'];$m=$r['members'];
        $security=array_intersect_key($p,array_flip(array('force_ssl_admin','security_request_https','both_urls_https','file_editor_disabled','file_modifications_disabled','registration_enabled','security_debug_display','auth_constants_present','auth_placeholder_constants','auth_duplicate_constants','security_short_constants','security_config_observed','security_config_other_read','security_config_other_write','application_password_support')));
        $security['security_policy_complete']=$r['policy_complete'];
        $access=array_merge($roles,array_intersect_key($m,array_flip(array('security_members_examined','security_members_evaluated','security_members_unverified','security_admin_members','security_elevated_members','security_nonadmin_elevated','security_direct_grants','security_direct_denials','security_members_complete'))));
        $attention=!empty($m['security_nonadmin_elevated'])||!empty($m['security_direct_grants'])||!empty($roles['security_nonadmin_roles']);
        $s=$r['policy_attention']?'warning':($r['policy_complete']?'information':'not_verified');
        $a=$attention?'warning':(!empty($m['security_members_complete'])?'information':'not_verified');
        return array(new Finding('core.audit_security',$s,$s==='warning'?'core_security_policy_attention':($s==='information'?'core_security_policy_observed':'core_security_policy_partial'),'core_security_audit','site','limited',$security,$r['checked_at']),
            new Finding('core.audit_roles',$a,$a==='warning'?'core_security_access_attention':($a==='information'?'core_security_access_observed':'core_security_access_partial'),'core_security_audit','site','limited',$access,$r['checked_at']));
    }
}
