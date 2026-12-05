<?php
// Self-contained behavior tests; no network and no WordPress installation required.
define('ABSPATH',__DIR__); define('DAY_IN_SECONDS',86400);
$options=array('tenoweb_order_sms_settings'=>array('api_key'=>'test-key','admins'=>'09351234567','logging'=>0,'rules'=>array())); $queue=array(); $calls=array(); $errors=array(); $notes=array(); $next_response=null;
class WP_Error { private $message; public function __construct($code,$message) {$this->message=$message;} public function get_error_message() {return $this->message;} }
function is_wp_error($value) {return $value instanceof WP_Error;}
function add_action(...$args) {}
function add_filter(...$args) {}
function register_activation_hook(...$args) {}
function register_deactivation_hook(...$args) {}
function wp_parse_args($value,$defaults) {return array_merge($defaults,$value);}
function get_option($key,$default=false) {global $options; return $options[$key]??$default;}
function update_option($key,$value,...$args) {global $options; $options[$key]=$value; return true;}
function add_option($key,$value,...$args) {global $options; if(isset($options[$key])) return false; $options[$key]=$value; return true;}
function delete_transient($key) {}
function delete_option($key) {global $options; unset($options[$key]);}
function apply_filters($hook,$value,...$args) {global $recipient_override; return $hook==='tenoweb_order_sms_recipients' && $recipient_override!==null ? $recipient_override : $value;}
function wp_strip_all_tags($value) {return strip_tags($value);}
function get_user_meta($id,$key,$single) {return $key==='company_name' ? 'Acme' : '';}
function get_bloginfo($key) {return $key==='name' ? 'Test Shop' : 'Description';}
function home_url($path) {return 'https://shop.example'.$path;}
function wp_date($format,$time=null) {return gmdate($format,$time??1700000000);}
function current_time($type) {return '2026-12-01 12:00:00';}
function wc_get_order_statuses() {return array('wc-pending'=>'Pending','wc-processing'=>'Processing','wc-delivered'=>'Delivered');}
function wc_get_order_status_name($status) {return wc_get_order_statuses()['wc-'.$status]??$status;}
function wp_generate_uuid4() {static $i=0; return '00000000-0000-4000-8000-'.str_pad((string)++$i,12,'0',STR_PAD_LEFT);}
function wp_json_encode($value) {return json_encode($value);}
function as_enqueue_async_action($hook,$args,$group) {global $queue; $queue[]=$args[0]; return count($queue);}
function wc_get_order($id) {return $id===42 ? new WC_Order() : false;}
function wp_remote_post($url,$args) {global $calls,$next_response; $calls[]=array($url,$args); return $next_response??array('code'=>200,'body'=>'{"status":1,"data":{"messageId":1}}');}
function wp_remote_retrieve_body($r) {return $r['body'];}
function wp_remote_retrieve_response_code($r) {return $r['code'];}
function sanitize_text_field($s) {return strip_tags($s);}
function sanitize_textarea_field($s) {return strip_tags($s);}
function absint($v) {return abs((int)$v);}
function sanitize_key($value) {return preg_replace('/[^a-z0-9_\-]/','',strtolower($value));}
function number_format_i18n($number) {return (string)$number;}
function add_settings_error($option,$code,$message) {global $errors; $errors[]=$message;}
class WC_Order {
    public function add_order_note($text,$customer=false,$added_by_user=false) {global $notes; $notes[]=array('text'=>$text,'customer'=>$customer); return count($notes);}
    public function get_user() {return (object)array('user_login'=>'09123456789','display_name'=>'Customer','user_email'=>'customer@example.com');}
    public function get_id() {return 42;}
    public function get_customer_id() {return 7;}
    public function get_status() {return 'processing';}
    public function get_billing_phone() {return '+98 912 345 6789';}
    public function get_billing_first_name() {return 'علی';}
    public function get_billing_last_name() {return 'احمدی';}
    public function get_order_number() {return 'INV-42';}
    public function get_address($type) {return array('city'=>'تهران','phone'=>$this->get_billing_phone());}
    public function get_items() {return array();}
    public function get_meta($key,$single) {return $key==='tracking_code' ? 'TRACK123' : ($key==='array' ? array(1) : '');}
    public function __call($method,$args) {return strpos($method,'get_date_')===0 ? null : '100';}
}
require dirname(__DIR__).'/tenoweb-order-sms.php';
function check($condition,$message) {if(!$condition) throw new RuntimeException($message);}
check(!class_exists('Tenoweb_Mobile_Login'),'Order SMS has no Tenoweb Mobile Login dependency');
check(Tenoweb_Order_SMS::normalize('09123456789')==='09123456789','Local phone normalization');
$plugin=new Tenoweb_Order_SMS();
check($plugin->api_key()==='test-key','Legacy order API key fallback');
$options['tenoweb_sms_api_key']='shared-key';
check($plugin->api_key()==='shared-key','Shared API key takes precedence');
unset($options['tenoweb_sms_api_key']);
$order=new WC_Order(); $context=Tenoweb_Order_SMS_Variables::context($order,'pending','delivered');
check($context['order_status']==='Delivered','Custom status label');
check($context['customer_name']==='علی احمدی','Customer data');
check(Tenoweb_Order_SMS_Variables::expression('billing_firstname')==='{billing_first_name}','Legacy misspelled key migration');
check(Tenoweb_Order_SMS_Variables::expression('billing_first_name')==='{billing_first_name}','Bare field migration');
check(Tenoweb_Order_SMS_Variables::expression('متن ثابت')==='متن ثابت','Literal preservation');
$labels=array(); foreach(Tenoweb_Order_SMS_Variables::labels() as $group) $labels=array_merge($labels,$group);
check(!array_diff(Tenoweb_Order_SMS_Variables::catalog(),array_keys($labels)),'All built-in variables have Persian dropdown labels');
check(Tenoweb_Order_SMS_Variables::sample('#NAME# عزیز، سفارش #ORDERID#',array(array('name'=>'NAME','value'=>'علی'),array('name'=>'ORDERID','value'=>'INV-42')),$context,$order)==='علی عزیز، سفارش INV-42','SMS.ir sample placeholders rendered');
check(is_wp_error(Tenoweb_Order_SMS_Variables::sample('#UNKNOWN#',array(),$context,$order)),'Unmapped sample placeholder rejected');
check(Tenoweb_Order_SMS_Variables::render('{order_number}: {order_meta:tracking_code} {user_meta:company_name}',$context,$order)==='INV-42: TRACK123 Acme','Custom metadata');
foreach(array('{missing}','{user_meta:session_tokens}','{order_meta:array}') as $value) check(is_wp_error(Tenoweb_Order_SMS_Variables::render($value,$context,$order)),'Reject invalid variable '.$value);
$parameter=function($value,$name='ORDER') {return array('name'=>$name,'value'=>$value);};
check(!is_wp_error(Tenoweb_Order_SMS_Variables::parameters(array($parameter(str_repeat('آ',25))),$context,$order)),'Unicode 25-character boundary');
check(is_wp_error(Tenoweb_Order_SMS_Variables::parameters(array($parameter(str_repeat('آ',26))),$context,$order)),'Reject 26 characters');
check(is_wp_error(Tenoweb_Order_SMS_Variables::parameters(array($parameter('a'),$parameter('b','order')),$context,$order)),'Duplicate names');
check(is_wp_error(Tenoweb_Order_SMS_Variables::parameters(array($parameter('{paid_date}')),$context,$order)),'Empty date rejected');
check(Tenoweb_Order_SMS::phones("+989123456789\n۰۹۱۲۳۴۵۶۷۸۹;09351234567")===array('09123456789','09351234567'),'Phone normalization and deduplication');
$rule=array('enabled'=>1,'template'=>123,'text'=>'','parameters'=>array($parameter('{order_number}')));
$options['tenoweb_order_sms_settings']=array('admins'=>"09351234567\n09361234567",'logging'=>1,'rules'=>array('wc-delivered'=>array('customer'=>$rule,'admin'=>$rule)));
$options['tenoweb_order_sms_settings']['api_key']='test-key';
$plugin=new Tenoweb_Order_SMS();
$plugin->changed(42,'processing','delivered',$order);
check(count($queue)===3,'Customer and two admins queued');
foreach($queue as $job) { $plugin->deliver($job); $plugin->deliver($job); }
check(count($calls)===3,'Duplicate worker does not resend');
check(count($options['tenoweb_order_sms_logs'])===6,'Internal logging records queued and accepted events');
check($options['tenoweb_order_sms_logs'][0]['result']==='queued' && $options['tenoweb_order_sms_logs'][3]['result']==='accepted','Internal log event outcomes');
check($options['tenoweb_order_sms_logs'][3]['phone']==='0912***89' && strpos(json_encode($options['tenoweb_order_sms_logs']),'09123456789')===false,'Internal logs mask phone numbers');
check(strpos(json_encode($options['tenoweb_order_sms_logs']),'INV-42')===false && strpos(json_encode($options['tenoweb_order_sms_logs']),'test-key')===false,'Internal logs omit message values and credentials');
for($i=0;$i<205;$i++) $plugin->log(42,'delivered','customer','accepted','09123456789');
check(count($options['tenoweb_order_sms_logs'])===200,'Internal log retains only latest 200 events');
$options['tenoweb_order_sms_settings']['logging']=0;$before_logs=$options['tenoweb_order_sms_logs'];$plugin->log(42,'delivered','customer','accepted','09123456789');
check($options['tenoweb_order_sms_logs']===$before_logs,'Disabled internal logging does not append entries');
$options['tenoweb_order_sms_settings']['logging']=1;
check(count($notes)===3 && !$notes[0]['customer'],'Exactly one private outcome note per recipient, even with file logging disabled');
check($notes[0]['text']==='پیامک وضعیت Delivered سفارش با موفقیت به شماره 09123456789 ارسال شد.','Concise success note with status and phone');
check(strpos($notes[0]['text'],'ORDER:')===false && strpos($notes[0]['text'],'شناسه قالب')===false,'No technical fields in order notes');
$body=json_decode($calls[0][1]['body'],true);
check($body['parameters'][0]['value']==='INV-42' && $body['mobile']==='09123456789' && $body['templateId']===123,'SMS.ir payload');
check($calls[0][1]['headers']['X-API-KEY']==='test-key','Uses the order plugin own API key');
$plugin->changed(42,'delivered','delivered',$order); check(count($queue)===3,'No unchanged status sends');
$plugin->changed(42,'delivered','pending',$order); check(count($queue)===3,'Disabled status sends nothing');
$plugin->changed(42,'pending','delivered',$order); check(count($queue)===6,'Re-entering status sends new notification');
$options['tenoweb_order_sms_settings']['rules']['wc-delivered']['customer']['enabled']=0;
$plugin->deliver($queue[3]); check(count($calls)===3,'Disabling rule cancels queued send');
$plugin->initial(42,$order,array('from'=>'processing','to'=>'delivered')); check(count($queue)===6,'Initial hook skips real transitions');
check(count($notes)===4 && strpos($notes[3]['text'],'لغو شد')!==false,'Cancelled queued rule noted');
$options['tenoweb_order_sms_settings']['rules']['wc-delivered']['customer']['enabled']=1;
$delivery_data=array('order'=>42,'status'=>'delivered','audience'=>'customer','phone'=>'09123456789','template'=>123,'parameters'=>array(array('name'=>'ORDER','value'=>'INV-42')),'created'=>time());
$failure_cases=array(
 array(array('code'=>400,'body'=>'{"status":102,"message":"Insufficient credit"}'),'ارسال پیامک وضعیت Delivered سفارش به‌دلیل اعتبار ناکافی پنل پیامکی ناموفق بود.'),
 array(new WP_Error('timeout','Timeout test-key <b>request</b>'),'نامشخص است'),
 array(array('code'=>502,'body'=>'<html>Bad gateway</html>'),'پاسخ نامعتبر سرویس پیامکی')
);
foreach($failure_cases as $case) {
    $next_response=$case[0];$job=wp_generate_uuid4();add_option('tenoweb_os_job_'.$job,$delivery_data);$before=count($notes);
    $plugin->deliver($job);$plugin->deliver($job);
    check(count($notes)===$before+1 && strpos(end($notes)['text'],$case[1])!==false,'Failure reason noted once');
    check(strpos(end($notes)['text'],'test-key')===false && strpos(end($notes)['text'],'<b>')===false,'Private note redacts credentials and HTML');
}
$next_response=null;
unset($options['tenoweb_order_sms_settings']['api_key']);$job=wp_generate_uuid4();add_option('tenoweb_os_job_'.$job,$delivery_data);$plugin->deliver($job);
check(strpos(end($notes)['text'],'تنظیم نشدن کلید API')!==false,'Missing API key noted');
$options['tenoweb_order_sms_settings']['api_key']='test-key';
class OrderWithoutPhone extends WC_Order {public function get_billing_phone(){return '';}}
$plugin->changed(42,'processing','delivered',new OrderWithoutPhone());
check(strpos(end($notes)['text'],'وارد نشدن شماره دریافت‌کننده')!==false,'Missing customer phone noted');
$admin=new Tenoweb_Order_SMS_Admin($plugin);
$saved=$admin->sanitize(array('admins'=>'+989351234567','logging'=>1,'rules_json'=>json_encode(array('wc-delivered'=>array('admin'=>$rule)))));
check($saved['admins']==='09351234567' && $saved['rules']['wc-delivered']['admin']['enabled']===1,'Settings save');
check($saved['api_key']==='' && $options['tenoweb_sms_api_key']==='test-key','Blank API key field preserves and migrates saved credential');
$changed_key=$admin->sanitize(array('api_key'=>'new-key','admins'=>'','rules_json'=>'{}'));
check($changed_key['api_key']==='' && $options['tenoweb_sms_api_key']==='new-key','API key can be configured in shared storage');
$cleared_key=$admin->sanitize(array('clear_api_key'=>1,'admins'=>'','rules_json'=>'{}'));
check($cleared_key['api_key']==='' && $options['tenoweb_sms_api_key']==='' && $plugin->api_key()==='','Shared API key can be cleared');
$single=$admin->sanitize(array('admins'=>'','rules_json'=>json_encode(array('wc-processing'=>array('customer'=>$rule,'admin'=>array('enabled'=>0,'template'=>0,'parameters'=>array())),'wc-pending'=>array('customer'=>array('enabled'=>0,'template'=>0,'parameters'=>array()))))));
check($single['rules']['wc-processing']['customer']['enabled']===1 && $single['rules']['wc-processing']['admin']['template']===0 && count($errors)===0,'Save single customer rule with inactive zero templates and no admins');
check($admin->sanitize($single)===$single && count($errors)===0,'First-save second sanitization preserves rules without incomplete-data error');
$admin->sanitize(array('admins'=>'invalid','rules_json'=>'{}')); check(count($errors)===1,'Reject invalid admin number');
// Security and delivery regression coverage.
$options['tenoweb_sms_api_key']='preserve-key';
$before_settings=$options['tenoweb_order_sms_settings'];
$invalid=$admin->sanitize(array('api_key'=>'must-not-save','admins'=>'','rules'=>array('wc-processing'=>array('customer'=>array('enabled'=>1,'template'=>0)))));
check($options['tenoweb_sms_api_key']==='preserve-key','Invalid settings cannot mutate shared credentials');
check($invalid===$before_settings,'Invalid settings preserve exact stored settings');
check(is_wp_error(Tenoweb_Order_SMS_Variables::parameters(array(array('name'=>array('bad'),'value'=>'x')),$context,$order)),'Nested parameter input rejected');
check(Tenoweb_Order_SMS::normalize(array('09123456789'))==='','Array phone rejected');
$options['tenoweb_order_sms_settings']['rules']=array('wc-delivered'=>array('customer'=>$rule));
$recipient_override=array('09123456789','+989123456789','۰۹۱۲۳۴۵۶۷۸۹');
$before=count($queue);$plugin->changed(42,'processing','delivered',$order);
check(count($queue)===$before+1,'Recipients deduplicated after normalization');
$recipient_override=null;
$job=wp_generate_uuid4();$delivery_data['created']=time()-8*DAY_IN_SECONDS;add_option('tenoweb_os_job_'.$job,$delivery_data);
$before=count($calls);$plugin->deliver($job);
check(count($calls)===$before && !isset($options['tenoweb_os_job_'.$job]),'Expired jobs never send');
if(($argv[1]??'')==='render') {
    function current_user_can($cap) {return true;}
    function settings_errors() {}
    function settings_fields($name) {}
    function add_query_arg($args,$url){return $url.'?'.http_build_query($args);}
function plugins_url($path,$file=''){return $path;}
function admin_url($path) {return '/'.$path;}
    function wp_nonce_field($action) {echo '<input type="hidden" name="_wpnonce" value="test-nonce">';}
    function esc_attr($value) {return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
    function esc_html($value) {return esc_attr($value);}
    function esc_textarea($value) {return esc_attr($value);}
    function esc_url($value) {return esc_attr($value);}
    function checked($a,$b,$echo=true) {$result=$a==$b?'checked':'';if($echo)echo $result;return $result;}
    function selected($a,$b,$echo=true) {$result=$a==$b?'selected':'';if($echo)echo $result;return $result;}
    function submit_button($text,$type,$name,$wrap,$attrs=array()) {echo '<button class="button button-primary" type="submit" disabled>'.esc_html($text).'</button>';}
    ob_start();$admin->page();$html=ob_get_clean();
    check(strpos($html,'id="tenoweb-os-settings" class="tw-settings-form" novalidate')!==false,'Native validation disabled for collapsed inactive rules');
    check(strpos($html,'tenoweb-os-api-key')!==false && strpos($html,'api_key')!==false,'Own API key configuration shown');
    check(strpos($html,'page=tenoweb-mobile')===false,'Settings do not link to mobile login');
    check(strpos($html,'tw-summary')!==false && strpos($html,'tw-product-name')!==false,'Settings overview and plugin navigation are rendered');
    check(strpos($html,'tenoweb-os-rule-fields')!==false && strpos($html,'aria-expanded="false"')!==false,'Inactive rule fields are progressively disclosed');
    $styles='<style>body{font:14px Tahoma,Arial;background:#f0f0f1;margin:24px}input,select,textarea,button{box-sizing:border-box;font:inherit;border:1px solid #8c8f94;border-radius:3px;padding:8px}button{cursor:pointer;background:#f6f7f7;color:#2271b1}table{width:100%;border-collapse:collapse;border:1px solid #ddd}th{text-align:right;padding:10px}h1,h2,h3{line-height:1.5}.button-primary{background:#2271b1;color:white}textarea{resize:vertical}.large-text{width:100%}</style><link rel="stylesheet" href="../assets/admin-ui.css">';
    file_put_contents(__DIR__.'/admin-preview.html','<!doctype html><html lang="fa" dir="rtl"><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'.$styles.$html.'<script>window.tenowebOrderSMS={url:"/ajax",nonce:"test"};</script><script src="../assets/admin-ui.js"></script><script src="../assets/admin.js"></script></html>');
    $options['tenoweb_order_sms_logs']=array(array('time'=>'2026-12-01 12:00:00','order'=>42,'status'=>'delivered','audience'=>'customer','result'=>'accepted','phone'=>'0912***89'));
    $_GET['tab']='logs';ob_start();$admin->page();$log_html=ob_get_clean();
    check(strpos($log_html,'0912***89')!==false && strpos($log_html,'09123456789')===false,'Built-in logs display masked recipient');
    check(strpos($log_html,'wc-status')===false && strpos($log_html,'گزارش داخلی پیامک سفارش')!==false,'Log page does not depend on WooCommerce logs');
    check(strpos($log_html,'name="action" value="tenoweb_order_sms_clear_logs"')!==false && strpos($log_html,'_wpnonce')!==false,'Log clearing uses protected admin-post action');
    file_put_contents(__DIR__.'/admin-logs.html','<!doctype html><html lang="fa" dir="rtl"><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'.$styles.$log_html.'<script src="../assets/admin-ui.js"></script><script src="../assets/admin.js"></script></html>');
}
echo "All order SMS behavior tests passed.\n";
