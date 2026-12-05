<?php
/** Credentials must never be rendered, including server-managed keys. */
define('ABSPATH', __DIR__);
require dirname(__DIR__).'/includes/admin-ui.php';
$class = class_exists('Tenoweb_Mobile_Admin_UI') ? 'Tenoweb_Mobile_Admin_UI' : 'Tenoweb_Order_Admin_UI';
function render_key_card($class, $key) { ob_start();$class::connection(array('api_key'=>$key));return ob_get_clean(); }
$secret='not-for-browser-secret';
$saved=render_key_card($class,$secret);
if(strpos($saved,$secret)!==false || !preg_match('/<details class="tw-key-editor"\s*>/',$saved) || strpos($saved,'clear_api_key')===false) throw new RuntimeException('Saved key must be hidden behind change action, with explicit removal');
$empty=render_key_card($class,'');
if(strpos($empty,'class="tw-key-editor" open')===false || strpos($empty,'clear_api_key')!==false) throw new RuntimeException('Missing key must show setup without a delete action');
define('TENOWEB_SMS_API_KEY',$secret);
$managed=render_key_card($class,$secret);
if(strpos($managed,$secret)!==false || strpos($managed,'data-api-input')!==false || strpos($managed,'clear_api_key')!==false || strpos($managed,'data-check-connection')===false) throw new RuntimeException('Managed key must only offer connection check');
echo "Saved, missing and server-managed key UI states preserve credential privacy.\n";
