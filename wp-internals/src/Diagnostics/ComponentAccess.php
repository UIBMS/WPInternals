<?php
namespace UIBMS\WPInternals\Diagnostics;
if(!defined('ABSPATH'))exit;

/** Full component inventory is installation-wide. Fail closed for shared-host site admins. */
final class ComponentAccess
{
    const IDS=array('components.plugins','components.special','components.themes','components.requirements','components.dependencies','components.updates','components.files','components.ownership');
    public static function allowed(string $id): bool
    {
        if(!in_array($id,self::IDS,true)||!current_user_can('manage_options')||
            (is_multisite()&&(!is_super_admin()||!current_user_can('manage_network'))))return false;
        if($id==='components.themes')return current_user_can('switch_themes');
        if(in_array($id,array('components.plugins','components.special','components.dependencies'),true))return current_user_can('activate_plugins');
        if($id==='components.updates')return current_user_can('update_plugins')&&current_user_can('update_themes');
        return current_user_can('activate_plugins')&&current_user_can('switch_themes');
    }
    public static function any(): bool
    {foreach(self::IDS as $id)if(self::allowed($id))return true;return false;}
}
