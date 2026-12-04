<?php
namespace UIBMS\WPInternals\Diagnostics;

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/Engine.php';
require_once __DIR__ . '/Storage.php';

final class Service
{
    public static function read(): array
    {
        if (!current_user_can('manage_options')) {
            return array('storage' => 'restricted', 'findings' => array());
        }
        try {
            global $wpdb;
            $result=(new Storage($wpdb))->recent();
            // Advanced account observations require list_users and, on multisite,
            // super-admin authority; do not leak them through generic summaries.
            if(!current_user_can('list_users')||(is_multisite()&&!is_super_admin())) {
                $result['findings']=array_values(array_filter($result['findings'],static function($row){return ($row['source']??'')!=='core_security_audit';}));
            }
            return $result;
        } catch (\Throwable $error) {
            return array('storage' => 'restricted', 'findings' => array());
        }
    }

    public static function run(string $group = 'runtime',string $choice='',string $scanId=''): string
    {
        if (strpos($group,'core_audit_')===0) {
            require_once __DIR__.'/CoreWorkflow.php';
            return CoreWorkflow::run($group,$choice,$scanId);
        }
        if (!current_user_can('manage_options') || !in_array($group, array('runtime', 'core', 'integrity', 'database', 'php', 'health_local', 'health_rest', 'health_loopback', 'health_dotorg'), true)) {
            return 'restricted';
        }
        if (strpos($group, 'health_') === 0 && !current_user_can('view_site_health_checks')) { return 'restricted'; }
        try {
            global $wpdb;
            $storage = new Storage($wpdb);
            return $storage->record(static function () use ($wpdb, $group) {
                $registry = new Registry();
                if ($group === 'runtime') {
                    $registry->add(new RuntimeCheck());
                    $ids = array(RuntimeCheck::ID);
                } elseif ($group === 'php') {
                    $registry->add(new RuntimeCheck());
                    require_once __DIR__ . '/Runtime.php';
                    $ids = array_merge(array(RuntimeCheck::ID), RuntimeDiagnostics::IDS);
                    foreach (RuntimeDiagnostics::IDS as $id) {
                        $registry->add(new RuntimeDiagnostics($id, $wpdb));
                    }
                } elseif (strpos($group, 'health_') === 0) {
                    require_once __DIR__ . '/SiteHealth.php';
                    $ids = SiteHealthCheck::GROUPS[$group];
                    foreach ($ids as $id) { $registry->add(new SiteHealthCheck($id)); }
                } elseif ($group === 'database') {
                    require_once __DIR__ . '/Database.php';
                    $ids = DatabaseCheck::IDS;
                    foreach ($ids as $id) {
                        $registry->add(new DatabaseCheck($wpdb, $id));
                    }
                } else {
                    require_once __DIR__ . '/Core.php';
                    if ($group === 'core') {
                        $ids = CoreCheck::IDS;
                        foreach ($ids as $id) {
                            $registry->add(new CoreCheck($id));
                        }
                    } else {
                        $registry->add(new CoreIntegrityCheck());
                        $ids = array(CoreIntegrityCheck::ID);
                    }
                }
                return Runner::execute($registry, $ids, static function () use ($wpdb) {
                    return $wpdb->num_queries;
                }, $group === 'integrity', in_array($group, array('health_rest','health_loopback','health_dotorg'), true));
            });
        } catch (\Throwable $error) {
            return 'restricted';
        }
    }
}
