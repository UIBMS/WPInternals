<?php
namespace UIBMS\WPInternals\Diagnostics;

if (!defined('ABSPATH')) { exit; }

/** Shared access policy for current and historical Core findings, including legacy rows. */
final class CoreAccess
{
    const NETWORK_CHECKS = array(
        'core.filesystem','core.dropins','core.integrity',
        'core.audit_integrity','core.audit_installation','core.audit_permissions',
        'core.audit_maintenance','core.audit_vulnerabilities'
    );

    public static function network(): bool
    {
        return !is_multisite() || (is_super_admin() && current_user_can('manage_network'));
    }

    public static function visible(array $row): bool
    {
        if (!current_user_can('manage_options')) return false;
        $id = $row['check_id'] ?? '';
        if (is_string($id)&&strpos($id,'components.')===0) {
            require_once __DIR__.'/ComponentAccess.php';
            return ComponentAccess::allowed($id);
        }
        if (($row['source'] ?? '') === 'core_security_audit' &&
            (!current_user_can('list_users') || !self::network())) return false;
        if (self::network()) return true;
        if (in_array($id,self::NETWORK_CHECKS,true)) return ($row['status'] ?? '')==='restricted' && ($row['code'] ?? '')==='core_audit_network_restricted' && json_decode($row['evidence'] ?? '',true)===array();
        // These categories may contain mixed site-local and privileged network
        // observations in legacy records. Reject ambiguous records, not just
        // their numeric fields: the code/status can also disclose a finding.
        if (in_array($id,array('core.audit_security','core.audit_roles','core.audit_multisite'),true)) {
            $e = json_decode($row['evidence'] ?? '',true);
            if (!is_array($e)) return false;
            foreach (array_keys($e) as $key) {
                if (strpos($key,'auth_')===0 || strpos($key,'network_')===0 && $key!=='network_admin_access' ||
                    $key==='super_administrator_count') return false;
            }
        }
        return true;
    }
}
