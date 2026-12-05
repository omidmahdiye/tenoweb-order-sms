<?php
defined('WP_UNINSTALL_PLUGIN') || exit;
$cleanup=function() {
global $wpdb;
$names=$wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'tenoweb\\_os\\_job\\_%' OR option_name LIKE 'tenoweb\\_os\\_claim\\_%'");
foreach($names as $name) delete_option($name);
$previews=$wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_teno\\_order\\_%' OR option_name LIKE '\\_transient\\_timeout\\_teno\\_order\\_%'");
foreach($previews as $name) delete_option($name);
delete_option('tenoweb_order_sms_settings');
delete_option('teno_order_setup');
delete_option('tenoweb_order_sms_logs');
wp_clear_scheduled_hook('tenoweb_order_sms_cleanup');
wp_clear_scheduled_hook('tenoweb_order_sms_deliver');
if(function_exists('as_unschedule_all_actions')) as_unschedule_all_actions('tenoweb_order_sms_deliver',null,'tenoweb-order-sms');

if(get_option('tenoweb_mobile_settings',false)===false) delete_option('tenoweb_sms_api_key');
};
if(is_multisite()) {
    $offset=0;
    do {
        $ids=get_sites(array('fields'=>'ids','number'=>100,'offset'=>$offset));
        foreach($ids as $id) { switch_to_blog($id); try { $cleanup(); } finally { restore_current_blog(); } }
        $offset+=count($ids);
    } while(count($ids)===100);
} else { $cleanup(); }

delete_site_transient('tenoweb_order_sms_release');
