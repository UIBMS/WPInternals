<?php
namespace UIBMS\WPInternals\Admin;
if(!defined('ABSPATH'))exit;
// Loaded only after the site-administration bootstrap guard.
add_action('admin_post_wpi_database_maintenance',static function(){
    require_once __DIR__.'/DatabaseMaintenanceView.php';
    DatabaseMaintenanceView::handle();
});
