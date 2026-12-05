<?php
define('ABSPATH',__DIR__);
$actions=array();$allowed=true;$valid_nonce=true;$key='secret-api-key';$cache=array();$calls=0;$response=array('code'=>200,'body'=>'{"status":1,"data":2500}');
function add_action($name,$callback){$GLOBALS['actions'][$name]=$callback;}
function current_user_can($cap){return $cap==='manage_woocommerce' && $GLOBALS['allowed'];}
function check_ajax_referer($action,$field){if(!$GLOBALS['valid_nonce'])throw new RuntimeException('nonce');}
class JsonResult extends RuntimeException { public $success;public $data;public $status;public function __construct($success,$data,$status){$this->success=$success;$this->data=$data;$this->status=$status;} }
function wp_send_json_error($data,$status=200){throw new JsonResult(false,$data,$status);}
function wp_send_json_success($data){throw new JsonResult(true,$data,200);}
function get_transient($key){return $GLOBALS['cache'][$key]??false;}
function set_transient($key,$data,$ttl){$GLOBALS['cache'][$key]=$data;}
function wp_remote_get($url,$args){$GLOBALS['calls']++;if($url!=='https://api.sms.ir/v1/credit'||$args['headers']['X-API-KEY']!==$GLOBALS['key']||$args['redirection']!==0)throw new RuntimeException('Unsafe HTTP request');return $GLOBALS['response'];}
function is_wp_error($value){return $value instanceof stdClass;}
function wp_remote_retrieve_body($r){return $r['body'];}
function wp_remote_retrieve_response_code($r){return $r['code'];}
function number_format_i18n($n,$decimals=0){return number_format($n,$decimals);}
function current_time($format){return '2026-12-05 12:00:00';}
require dirname(__DIR__).'/includes/admin-ui.php';
Tenoweb_Order_Admin_UI::register(function(){return $GLOBALS['key'];});
$callback=reset($actions);
function request($success,$status){global $callback;try{$callback();}catch(JsonResult $r){if($r->success!==$success||$r->status!==$status||strpos(json_encode($r->data),'secret-api-key')!==false)throw new RuntimeException('Unexpected JSON result');return $r;}throw new RuntimeException('No response');}
$allowed=false;request(false,403);if($calls)throw new RuntimeException('Unauthorized HTTP');
$allowed=true;$valid_nonce=false;try{$callback();throw new RuntimeException('Nonce bypass');}catch(RuntimeException $e){if($e->getMessage()!=='nonce')throw $e;}
$valid_nonce=true;$key='';request(false,400);if($calls)throw new RuntimeException('Missing key HTTP');
$key='secret-api-key';$r=request(true,200);if($r->data['credit']!=='2,500')throw new RuntimeException('Credit formatting');request(true,200);if($calls!==1)throw new RuntimeException('Cache miss');
foreach(array(array('code'=>401,'body'=>'{"status":1,"data":2500}'),array('code'=>200,'body'=>'{"status":1,"data":{}}'),array('code'=>200,'body'=>'not json'),new stdClass()) as $invalid){$cache=array();$response=$invalid;request(false,502);}
echo "Connection endpoint permissions, nonce, saved key, HTTP safety, cache and error handling passed.\n";
