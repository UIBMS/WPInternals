<?php
/** Disposable integration harness only; never distributed or installed on the demo. */
if (!defined('ABSPATH')) { exit; }
if(!defined('WPI_AUTOMATION_FIXTURE')||!WPI_AUTOMATION_FIXTURE)return;
add_filter('pre_http_request',static function($pre){
    return new WP_Error('wpi_ci_fixture_offline');
},10,3);
add_filter('pre_schedule_event',static function($pre,$event){
    $allowed=array('uibms_wpi_automation_dispatch','uibms_wpi_automation_digest','wpi_ci_unrelated_future');
    return is_object($event)&&in_array($event->hook,$allowed,true)?$pre:false;
},10,3);
add_filter('pre_wp_mail',static function($pre,$atts){
    if(($atts['subject']??'')==='WP Internals: diagnostic notifications'){
        $count=(int)get_option('wpi_ci_auto_mail_count',0);
        update_option('wpi_ci_auto_mail_count',$count+1,false);
        $valid=is_string($atts['to'])&&substr($atts['to'],-16)==='@example.invalid'
            &&is_string($atts['message'])&&strpos($atts['message'],'wpi_view=settings&wpi_settings_category=automation&wpi_tab=notifications')!==false
            &&strpos($atts['message'],'core_update_reported')===false
            &&strpos($atts['message'],'PRIVATE')===false;
        update_option('wpi_ci_auto_mail_valid',$valid,false);
        return $valid&&get_option('wpi_ci_auto_mail_mode','accepted')==='accepted';
    }
    return true; // intercept every native mail submission in this disposable fixture.
},10,2);
add_action('uibms_wpi_automation_dispatch',static function(){
    global $wpdb;
    $GLOBALS['wpi_ci_auto_start']=array(hrtime(true),$wpdb->num_queries,memory_get_usage());
},1);
add_action('uibms_wpi_automation_dispatch',static function(){
    global $wpdb;
    $start=$GLOBALS['wpi_ci_auto_start'];
    update_option('wpi_ci_auto_metrics',array('ms'=>(hrtime(true)-$start[0])/1000000,
        'queries'=>$wpdb->num_queries-$start[1],'bytes'=>max(0,memory_get_usage()-$start[2])),false);
},PHP_INT_MAX);
add_action('wpi_ci_unrelated_future',static function(){update_option('wpi_ci_unrelated_ran',1,false);});
