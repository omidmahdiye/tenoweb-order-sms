<?php
/**
 * Plugin Name: Teno Orders SMS
 * Description: Independent SMS.ir order status notifications for WooCommerce.
 * Version: 1.5.0
 * Requires at least: 6.5
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Update URI: https://github.com/omidmahdiye/tenoweb-order-sms
 * Plugin URI: https://tenoweb.com
 * Author: Tenoweb Author
 * Author URI: https://tenoweb.com
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Text Domain: tenoweb-order-sms
 */
defined('ABSPATH') || exit;
require_once __DIR__.'/includes/updater.php';
new Tenoweb_Order_SMS_Updater(__FILE__);
require_once __DIR__.'/includes/variables.php';
require_once __DIR__.'/includes/admin-ui.php';
require_once __DIR__.'/includes/settings-tools.php';
require_once __DIR__.'/includes/admin.php';

final class Tenoweb_Order_SMS {
    const OPTION='tenoweb_order_sms_settings';
    public function settings() {
        $settings=wp_parse_args(get_option(self::OPTION,array()),array('api_key'=>'','admins'=>'','logging'=>1,'rules'=>array()));
        $settings['api_key']=$this->api_key();
        return $settings;
    }
    public function api_key() {
        if(defined('TENOWEB_SMS_API_KEY')) return (string)TENOWEB_SMS_API_KEY;
        $shared=get_option('tenoweb_sms_api_key',false);
        if($shared!==false) return (string)$shared;
        $order=get_option(self::OPTION,array());
        if(!empty($order['api_key'])) return (string)$order['api_key'];
        $mobile=get_option('tenoweb_mobile_settings',array());
        return (string)($mobile['api_key']??'');
    }
    public function __construct() {
        add_action('plugins_loaded',array($this,'boot'),30);
        add_action('before_woocommerce_init',function() {
            if(class_exists('Automattic\\WooCommerce\\Utilities\\FeaturesUtil')) \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables',__FILE__,true);
            if(class_exists('Automattic\\WooCommerce\\Utilities\\FeaturesUtil')) \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks',__FILE__,true);
        });
    }
    public function boot() {
        if(!class_exists('WooCommerce')) {
            add_action('admin_notices',function() { if(current_user_can('activate_plugins')) echo '<div class="notice notice-error"><p>Tenoweb Order SMS requires WooCommerce.</p></div>'; }); return;
        }
        new Tenoweb_Order_SMS_Admin($this);
        add_action('woocommerce_order_status_changed',array($this,'changed'),20,4);
        // The status-specific hook also fires on initial order status assignment.
        add_action('init',function() { foreach(wc_get_order_statuses() as $status=>$label) add_action('woocommerce_order_status_'.substr($status,3),array($this,'initial'),20,3); },PHP_INT_MAX);
        add_action('tenoweb_order_sms_deliver',array($this,'deliver'));
        add_action('tenoweb_order_sms_cleanup',array($this,'cleanup'));
        if(!wp_next_scheduled('tenoweb_order_sms_cleanup')) wp_schedule_event(time()+3600,'daily','tenoweb_order_sms_cleanup');
    }
    public function initial($id,$order,$transition=array()) {
        if(!empty($transition['from'])) return;
        $this->changed($id,'',$transition['to']??$order->get_status(),$order);
    }
    public function changed($id,$from,$to,$order) {
        if(!$order instanceof WC_Order || $from===$to) return;
        if(!isset(wc_get_order_statuses()['wc-'.$to])) return;
        $s=$this->settings(); $rules=$s['rules']['wc-'.$to]??array();
        if(empty($rules['customer']['enabled']) && empty($rules['admin']['enabled'])) return;
        $context=Tenoweb_Order_SMS_Variables::context($order,$from,$to);
        foreach(array('customer','admin') as $audience) {
            $rule=$rules[$audience]??array();
            if(empty($rule['enabled']) || empty($rule['template'])) continue;
            $phones=$audience==='customer' ? array($order->get_billing_phone()) : self::phones($s['admins']);
            $phones=apply_filters('tenoweb_order_sms_recipients',$phones,$audience,$order,$to);
            $parameters=Tenoweb_Order_SMS_Variables::parameters($rule['parameters']??array(),$context,$order);
            $details=array('order'=>$id,'status'=>$to,'audience'=>$audience,'template'=>(int)$rule['template'],'parameters'=>is_wp_error($parameters) ? array() : $parameters);
            if(is_wp_error($parameters)) { $this->note($details,'ارسال انجام نشد','اطلاعات قالب نامعتبر است: '.$parameters->get_error_message()); $this->log($id,$to,$audience,'invalid_parameters: '.$parameters->get_error_message()); continue; }
            if(!is_array($phones) || !$phones || !array_filter($phones)) { $this->note($details,'ارسال انجام نشد','شماره دریافت‌کننده وارد نشده است.'); $this->log($id,$to,$audience,'missing_recipient'); continue; }
            if(!is_array($phones)) continue;
            $seen=array();
            foreach($phones as $raw) {
                $phone=self::normalize($raw);
                if(!$phone) { $this->note($details,'ارسال انجام نشد','شماره موبایل دریافت‌کننده معتبر نیست.'); $this->log($id,$to,$audience,'invalid_phone'); continue; }
                if(isset($seen[$phone])) continue;
                $seen[$phone]=true;
                $job=wp_generate_uuid4();
                $payload=array('order'=>(int)$id,'status'=>$to,'audience'=>$audience,'phone'=>$phone,'template'=>(int)$rule['template'],'parameters'=>$parameters,'created'=>time());
                if(!add_option('tenoweb_os_job_'.$job,$payload,'','no')) { $this->note($payload,'ارسال ناموفق','ذخیره درخواست در صف ارسال ناموفق بود.'); $this->log($id,$to,$audience,'queue_storage_failed',$phone); continue; }
                if(function_exists('as_enqueue_async_action')) $scheduled=as_enqueue_async_action('tenoweb_order_sms_deliver',array($job),'tenoweb-order-sms');
                else $scheduled=wp_schedule_single_event(time()+1,'tenoweb_order_sms_deliver',array($job),true);
                if(!$scheduled || is_wp_error($scheduled)) { delete_option('tenoweb_os_job_'.$job); $this->note($payload,'ارسال ناموفق','زمان‌بندی ارسال ناموفق بود.'); $this->log($id,$to,$audience,'queue_failed',$phone); }
                else $this->log($id,$to,$audience,'queued',$phone);
            }
        }
    }
    public static function phones($value) {
        $result=array();
        foreach(preg_split('/[,;\r\n،]+/u',(string)$value) as $phone) { $phone=self::normalize(trim($phone)); if($phone) $result[]=$phone; }
        return array_values(array_unique($result));
    }
    public static function normalize($phone) {
        if(!is_scalar($phone)) return '';
        if(strlen((string)$phone)>100) return '';
        $digits=preg_split('//u','۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩',-1,PREG_SPLIT_NO_EMPTY);
        $phone=strtr((string)$phone,array_combine($digits,str_split('01234567890123456789')));
        $phone=preg_replace('/[\s\-()]+/u','',$phone);
        $phone=preg_replace('/^(?:\+98|0098|98)(9\d{9})$/','0$1',$phone);
        return preg_match('/^09[0-9]{9}$/D',$phone) ? $phone : '';
    }
    public function deliver($job) {
        if(!preg_match('/^[a-f0-9-]{36}$/D',(string)$job)) return;
        $key='tenoweb_os_job_'.$job; $data=get_option($key);
        if(!is_array($data) || !isset($data['order'],$data['status'],$data['audience'],$data['phone'],$data['template'],$data['parameters'],$data['created']) || !add_option('tenoweb_os_claim_'.$job,time(),'','no')) return;
        // Claim before network I/O: never retry ambiguous timeouts and risk duplicate charges.
        try {
            if((int)$data['created']<time()-7*DAY_IN_SECONDS) { $this->log($data['order'],$data['status'],$data['audience'],'expired'); return; }
            $s=$this->settings();
            if(empty($s['rules']['wc-'.$data['status']][$data['audience']]['enabled'])) { $this->note($data,'ارسال لغو شد','قانون پیامک پیش از ارسال غیرفعال شد.'); $this->log($data['order'],$data['status'],$data['audience'],'cancelled'); return; }
            if(!wc_get_order($data['order'])) return;
            $s=$this->settings();
            if(empty($s['api_key'])) { $this->note($data,'ارسال ناموفق','کلید API پیامک تنظیم نشده است.'); $this->log($data['order'],$data['status'],$data['audience'],'missing_api_key'); return; }
            $r=wp_remote_post('https://api.sms.ir/v1/send/verify',array('timeout'=>15,'redirection'=>0,'limit_response_size'=>65536,'headers'=>array('X-API-KEY'=>$s['api_key'],'Content-Type'=>'application/json','Accept'=>'application/json'),'body'=>wp_json_encode(array('mobile'=>$data['phone'],'templateId'=>$data['template'],'parameters'=>$data['parameters']))));
            if(is_wp_error($r)) { $result='transport_error_unknown_delivery'; $this->note($data,'نتیجه ارسال نامشخص','اختلال در ارتباط با پنل پیامکی'); }
            else {
                $body=json_decode(wp_remote_retrieve_body($r),true);
                $http=wp_remote_retrieve_response_code($r); $status=is_array($body) ? (int)($body['status']??0) : 0;
                $result=($http===200 && $status===1) ? 'accepted' : 'failed_http_'.$http.'_api_'.$status;
                if($result==='accepted') {
                    $this->note($data,'ارسال پذیرفته شد','');
                } else {
                    $reasons=array(10=>'نامعتبر بودن کلید API',11=>'غیرفعال بودن کلید API',12=>'مجاز نبودن IP سرور',13=>'غیرفعال بودن حساب پیامکی',14=>'تعلیق حساب پیامکی',20=>'تعداد درخواست بیش از حد مجاز',102=>'اعتبار ناکافی پنل پیامکی',104=>'نامعتبر بودن شماره موبایل',113=>'پیدا نشدن قالب پیامک',114=>'بیش از 25 کاراکتر بودن مقدار فیلد پیامک',116=>'خالی بودن نام فیلد پیامک',117=>'تایید نشدن متن پیامک',119=>'پشتیبانی نکردن پلن پنل از قالب سفارشی');
                    $reason=$reasons[$status]??($http===429 ? 'تعداد درخواست بیش از حد مجاز' : 'رد درخواست توسط سرویس پیامکی');
                    if(!is_array($body)) $reason='پاسخ نامعتبر سرویس پیامکی';
                    $this->note($data,'ارسال ناموفق',$reason);
                }
            }
            $this->log($data['order'],$data['status'],$data['audience'],$result,$data['phone']);
        } catch (\Throwable $error) {
            $this->note($data,'نتیجه ارسال نامشخص','خطای داخلی هنگام ارسال');
            $this->log($data['order'],$data['status'],$data['audience'],'internal_error_unknown_delivery',$data['phone']);
        } finally { delete_option($key); }
    }
    private function safe_text($value) {
        if(!is_scalar($value)) return '';
        $text=wp_strip_all_tags(Tenoweb_Order_SMS_Variables::clean($value));
        $api_key=$this->settings()['api_key'];
        if($api_key!=='') $text=str_replace($api_key,'[REDACTED]',$text);
        return function_exists('mb_substr') ? mb_substr($text,0,1000) : substr($text,0,1000);
    }
    private function note($data,$outcome,$reason) {
        $order=wc_get_order((int)$data['order']);
        if(!$order) return;
        $status=$this->safe_text(wc_get_order_status_name($data['status']));
        $phone=!empty($data['phone']) ? ' به شماره '.$this->safe_text($data['phone']) : '';
        $phrases=array('شماره دریافت‌کننده وارد نشده است.'=>'وارد نشدن شماره دریافت‌کننده','شماره موبایل دریافت‌کننده معتبر نیست.'=>'نامعتبر بودن شماره دریافت‌کننده','ذخیره درخواست در صف ارسال ناموفق بود.'=>'خطا در ایجاد صف ارسال','زمان‌بندی ارسال ناموفق بود.'=>'خطا در زمان‌بندی ارسال','قانون پیامک پیش از ارسال غیرفعال شد.'=>'غیرفعال شدن قانون پیامک','کلید API پیامک تنظیم نشده است.'=>'تنظیم نشدن کلید API پنل پیامکی','درخواست بیش از هفت روز در صف باقی ماند و پاک‌سازی شد. نتیجه ارسال تایید نشده است.'=>'باقی ماندن درخواست بیش از هفت روز در صف');
        $reason=$phrases[$reason]??$reason;
        if(strpos($reason,'اطلاعات قالب نامعتبر است:')===0) $reason='نامعتبر بودن اطلاعات قالب پیامک';
        $reason=$this->safe_text($reason);
        if($outcome==='ارسال پذیرفته شد') $text='پیامک وضعیت '.$status.' سفارش با موفقیت'.$phone.' ارسال شد.';
        elseif($outcome==='نتیجه ارسال نامشخص') $text='نتیجه ارسال پیامک وضعیت '.$status.' سفارش'.$phone.' به‌دلیل '.$reason.' نامشخص است.';
        else $text='ارسال پیامک وضعیت '.$status.' سفارش به‌دلیل '.$reason.' '.($outcome==='ارسال لغو شد' ? 'لغو شد' : ($outcome==='ارسال متوقف شد' ? 'متوقف شد' : 'ناموفق بود')).'.';
        // Private order note: never a customer note/email. Independent of optional file logging.
        $order->add_order_note($text,false,false);
    }
    public function log($order,$status,$audience,$result,$phone='') {
        if(!$this->settings()['logging']) return;
        $logs=get_option('tenoweb_order_sms_logs',array());
        if(!is_array($logs)) $logs=array();
        $logs[]=array(
            'time'=>current_time('mysql'),
            'order'=>absint($order),
            'status'=>sanitize_key($status),
            'audience'=>in_array($audience,array('customer','admin'),true) ? $audience : '',
            'result'=>substr(sanitize_text_field($result),0,160),
            'phone'=>$phone ? substr($phone,0,4).'***'.substr($phone,-2) : '',
        );
        update_option('tenoweb_order_sms_logs',array_slice($logs,-200),false);
    }
    public function cleanup() {
        global $wpdb;
        $names=$wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'tenoweb\\_os\\_claim\\_%' OR option_name LIKE 'tenoweb\\_os\\_job\\_%'");
        foreach($names as $name) {
            $value=get_option($name); $created=is_array($value) ? ($value['created']??time()) : (int)$value;
            if($created<time()-7*DAY_IN_SECONDS) {
                if(is_array($value) && isset($value['order'],$value['status'],$value['audience'],$value['template'])) $this->note($value,'ارسال متوقف شد','درخواست بیش از هفت روز در صف باقی ماند و پاک‌سازی شد. نتیجه ارسال تایید نشده است.');
                delete_option($name);
            }
        }
    }
}
new Tenoweb_Order_SMS();
register_deactivation_hook(__FILE__,function() { wp_clear_scheduled_hook('tenoweb_order_sms_cleanup'); wp_clear_scheduled_hook('tenoweb_order_sms_deliver'); if(function_exists('as_unschedule_all_actions')) as_unschedule_all_actions('tenoweb_order_sms_deliver',null,'tenoweb-order-sms'); });

register_activation_hook(__FILE__,array('Teno_Order_Tools','activate'));
