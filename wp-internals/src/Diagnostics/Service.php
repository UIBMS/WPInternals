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
            return (new Storage($wpdb))->recent();
        } catch (\Throwable $error) {
            return array('storage' => 'restricted', 'findings' => array());
        }
    }

    public static function run(): string
    {
        if (!current_user_can('manage_options')) {
            return 'restricted';
        }
        try {
            global $wpdb;
            $storage = new Storage($wpdb);
            return $storage->record(static function () use ($wpdb) {
                $registry = new Registry();
                $registry->add(new RuntimeCheck());
                return Runner::execute($registry, array(RuntimeCheck::ID), static function () use ($wpdb) {
                    return $wpdb->num_queries;
                });
            });
        } catch (\Throwable $error) {
            return 'restricted';
        }
    }
}
