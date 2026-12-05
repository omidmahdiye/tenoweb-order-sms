<?php
define('WP_UNINSTALL_PLUGIN',true);
$blog=1;
$sites=array(1=>array('tenoweb_order_sms_settings'=>array(),'tenoweb_mobile_settings'=>array(),'tenoweb_sms_api_key'=>'shared'),2=>array('tenoweb_order_sms_settings'=>array(),'tenoweb_sms_api_key'=>'orphan'));
function delete_site_transient($key) {}
function is_multisite() { return true; }
function get_sites($args) { return array_slice(array(1,2),$args['offset'],$args['number']); }
function switch_to_blog($id) { global $blog; $blog=$id; }
function restore_current_blog() { global $blog; $blog=1; }
function get_option($key,$default=false) { global $blog,$sites; return $sites[$blog][$key]??$default; }
function delete_option($key) { global $blog,$sites; unset($sites[$blog][$key]); }
function delete_transient($key) {} function wp_clear_scheduled_hook($hook) {}
$wpdb=new class { public $options='wp_options'; public function get_col($query) { return array(); } };
require dirname(__DIR__).'/uninstall.php';
if(isset($sites[1]['tenoweb_order_sms_settings']) || isset($sites[2]['tenoweb_order_sms_settings']) || !isset($sites[1]['tenoweb_sms_api_key']) || isset($sites[2]['tenoweb_sms_api_key']) || $blog!==1) throw new RuntimeException('Network cleanup or shared credential ownership failed');
echo "Network uninstall preserves companion key and removes orphan credentials.\n";
