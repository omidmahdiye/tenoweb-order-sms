<?php
defined('ABSPATH') || exit;
final class Tenoweb_Order_SMS_Admin {
    private $plugin;
    private $tools;
    public function __construct($plugin) {
        $this->plugin=$plugin;
        $this->tools=new Teno_Order_Tools($plugin,array($this,'sanitize'));
        Tenoweb_Order_Admin_UI::register(array($plugin,'api_key'));
        add_action('admin_menu',function() { add_menu_page('پیامک سفارشات تنو','پیامک سفارشات تنو','manage_woocommerce','tenoweb-order-sms',array($this,'page'),'dashicons-email-alt',57); });
        add_action('admin_bar_menu',array($this,'toolbar'),91);
        add_action('wp_dashboard_setup',function(){if(current_user_can('manage_woocommerce')) wp_add_dashboard_widget('tenoweb_order_credit','پیامک سفارشات تنو — SMS.ir',array($this,'credit_widget'));});
        add_action('admin_enqueue_scripts',function(){wp_enqueue_style('teno-orders-menu',plugins_url('../assets/menu.css',__FILE__),array(),'1.6.0');});
        add_action('admin_init',function() {
            register_setting('tenoweb_order_sms',Tenoweb_Order_SMS::OPTION,array('sanitize_callback'=>array($this,'sanitize')));
            add_filter('option_page_capability_tenoweb_order_sms',function() { return 'manage_woocommerce'; });
        });
        add_action('admin_post_tenoweb_order_sms_clear_logs',array($this,'clear_logs'));
        add_action('admin_enqueue_scripts',function($hook) {
            if(strpos($hook,'tenoweb-order-sms')===false) return;
            wp_enqueue_style('tenoweb-order-admin-ui',plugins_url('../assets/admin-ui.css',__FILE__),array(),(string)filemtime(__DIR__.'/../assets/admin-ui.css'));
            wp_enqueue_script('tenoweb-order-admin-controls',plugins_url('../assets/admin-controls.js',__FILE__),array(),(string)filemtime(__DIR__.'/../assets/admin-controls.js'),true);
            wp_enqueue_script('tenoweb-order-admin-ui',plugins_url('../assets/admin-ui.js',__FILE__),array('tenoweb-order-admin-controls'),(string)filemtime(__DIR__.'/../assets/admin-ui.js'),true);
            wp_localize_script('tenoweb-order-admin-ui','tenowebAdminUI',array('url'=>admin_url('admin-ajax.php'),'action'=>'tenoweb_order_admin_connection','nonce'=>wp_create_nonce('tenoweb_order_admin_connection')));
            wp_enqueue_script('tenoweb-order-sms-admin',plugins_url('../assets/admin.js',__FILE__),array('tenoweb-order-admin-ui'),(string)filemtime(__DIR__.'/../assets/admin.js'),true);
            wp_localize_script('tenoweb-order-sms-admin','tenowebOrderSMS',array('url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('tenoweb_order_sms_preview')));
        });
        add_action('wp_ajax_tenoweb_order_sms_preview',array($this,'preview'));
    }
    private function credit_label() {
        if(!$this->plugin->api_key()) return 'تنظیم نشده';
        $cached=get_transient('tenoweb_sms_credit');
        if($cached===false) {
            $response=wp_remote_get('https://api.sms.ir/v1/credit',array('timeout'=>10,'redirection'=>0,'limit_response_size'=>65536,'headers'=>array('X-API-KEY'=>$this->plugin->api_key(),'Accept'=>'application/json')));
            $body=is_wp_error($response) ? array() : json_decode(wp_remote_retrieve_body($response),true);
            $cached=!is_wp_error($response) && wp_remote_retrieve_response_code($response)===200 && (int)($body['status']??0)===1 && is_numeric($body['data']??null) ? array('value'=>$body['data']) : array('error'=>true);
            set_transient('tenoweb_sms_credit',$cached,isset($cached['error']) ? 60 : 300);
        }
        return isset($cached['value']) && is_numeric($cached['value']) ? sprintf('%.0f',floor((float)$cached['value'])) : 'نامشخص';
    }
    public function toolbar($bar) {
        if(!current_user_can('manage_woocommerce')) return;
        $bar->add_node(array('id'=>'tenoweb-orders-credit','parent'=>'top-secondary','title'=>esc_html('شارژ پیامک سفارشات: '.$this->credit_label()),'href'=>admin_url('admin.php?page=tenoweb-order-sms')));
    }
    public function credit_widget() {
        if(!current_user_can('manage_woocommerce')) return;
        echo '<p>'.esc_html('شارژ پنل: '.$this->credit_label()).'</p><a href="'.esc_url(admin_url('admin.php?page=tenoweb-order-sms')).'">پیامک سفارشات تنو</a>';
    }
    private function invalid($message) { add_settings_error(Tenoweb_Order_SMS::OPTION,'invalid',$message); return get_option(Tenoweb_Order_SMS::OPTION,array()); }
    public function sanitize($input) {
        if(!is_array($input)) return $this->invalid('تنظیمات نامعتبر است.');
        foreach(array('api_key','admins','logging','clear_api_key') as $field) if(isset($input[$field]) && !is_scalar($input[$field])) return $this->invalid('Invalid settings.');
        // update_option() can call add_option() on first save, sanitizing our output again.
        // Accept the form transport and the normalized result; validate both identically.
        if(array_key_exists('rules_json',$input)) {
            $rules=is_string($input['rules_json']) ? json_decode($input['rules_json'],true) : null;
        } else {
            $rules=$input['rules']??null;
        }
        if(!is_array($rules)) return $this->invalid('اطلاعات تنظیمات دریافت نشد یا معتبر نیست. صفحه را تازه‌سازی کنید و دوباره ذخیره کنید. تنظیمات قبلی حفظ شد.');
        $admins=Tenoweb_Order_SMS::phones($input['admins']??'');
        foreach(preg_split('/[,;\r\n،]+/u',(string)($input['admins']??'')) as $phone) if(trim($phone)!=='' && !Tenoweb_Order_SMS::normalize(trim($phone))) return $this->invalid('شماره مدیر نامعتبر است: '.sanitize_text_field($phone));
        // Preserve temporarily unregistered custom status rules, but only registered statuses run.
        $out=$this->plugin->settings();
        $out['api_key']='';
        $out['admins']=implode("\n",$admins); $out['logging']=empty($input['logging']) ? 0 : 1;
        foreach(wc_get_order_statuses() as $status=>$label) {
            foreach(array('customer','admin') as $audience) {
                $where='وضعیت «'.$label.'»، پیامک '.($audience==='customer' ? 'مشتری' : 'مدیر').': ';
                $raw=$rules[$status][$audience]??array();
                if(!is_array($raw) || !is_array($raw['parameters']??array())) return $this->invalid('ساختار پارامترها نامعتبر است.');
                foreach(array('template','text','enabled') as $field) if(isset($raw[$field]) && !is_scalar($raw[$field])) return $this->invalid('Invalid rule.');
                $rule=array('enabled'=>empty($raw['enabled']) ? 0 : 1,'template'=>absint($raw['template']??0),'text'=>sanitize_textarea_field($raw['text']??''),'parameters'=>array());
                if($rule['enabled'] && !$rule['template']) return $this->invalid($where.'شناسه قالب را وارد کنید.');
                if($rule['enabled'] && $audience==='admin' && !$admins) return $this->invalid($where.'حداقل یک شماره تیم فروش وارد کنید.');
                $seen=array();
                foreach($raw['parameters']??array() as $row) {
                    if(!is_array($row)) return $this->invalid('پارامتر نامعتبر است.');
                    if((isset($row['name']) && !is_string($row['name'])) || (isset($row['value']) && !is_string($row['value']))) return $this->invalid('Invalid parameter.');
                    $name=trim((string)($row['name']??'')); $value=Tenoweb_Order_SMS_Variables::expression(sanitize_textarea_field($row['value']??''));
                    if($name==='' && $value==='') continue;
                    if(!preg_match('/^[a-zA-Z0-9_]+$/D',$name) || isset($seen[strtolower($name)])) return $this->invalid('نام پارامتر باید یکتا و شامل حروف انگلیسی، عدد یا زیرخط باشد.');
                    $seen[strtolower($name)]=true;
                    if($value==='') return $this->invalid($where.'برای بخش «'.$name.'» اطلاعات موردنظر را انتخاب کنید.');
                    $rule['parameters'][]=array('name'=>$name,'value'=>$value);
                }
                if(count($rule['parameters'])>10) return $this->invalid($where.'حداکثر 10 پارامتر مجاز است.');
                $out['rules'][$status][$audience]=$rule;
            }
        }
        if(!defined('TENOWEB_SMS_API_KEY')) {
            if(!empty($input['clear_api_key'])) update_option('tenoweb_sms_api_key','',false);
            elseif(isset($input['api_key']) && trim((string)$input['api_key'])!=='') update_option('tenoweb_sms_api_key',sanitize_text_field(trim((string)$input['api_key'])),false);
            elseif($this->plugin->api_key()!=='') update_option('tenoweb_sms_api_key',$this->plugin->api_key(),false);
        }
        delete_transient('tenoweb_sms_credit');
        if(!$out['logging']) delete_option('tenoweb_order_sms_logs');
        return $out;
    }
    public function preview() {
        if(!current_user_can('manage_woocommerce')) wp_send_json_error(array('message'=>'دسترسی غیرمجاز'),403);
        check_ajax_referer('tenoweb_order_sms_preview','nonce');
        foreach(array('order','status','parameters','text') as $field) if(isset($_POST[$field]) && !is_string($_POST[$field])) wp_send_json_error(array('message'=>'پارامتر نامعتبر است.'),400);
        $order=wc_get_order(absint($_POST['order']??0));
        if(!$order instanceof WC_Order) wp_send_json_error(array('message'=>'سفارش پیدا نشد.'));
        $status=sanitize_key($_POST['status']??'');
        if(!isset(wc_get_order_statuses()['wc-'.$status])) wp_send_json_error(array('message'=>'وضعیت نامعتبر است.'));
        $rows=json_decode(wp_unslash($_POST['parameters']??'[]'),true);
        if(!is_array($rows)) wp_send_json_error(array('message'=>'پارامتر نامعتبر است.'));
        foreach($rows as $row) if(!is_array($row)) wp_send_json_error(array('message'=>'پارامتر نامعتبر است.'));
        $context=Tenoweb_Order_SMS_Variables::context($order,$order->get_status(),$status);
        $parameters=Tenoweb_Order_SMS_Variables::parameters($rows,$context,$order);
        if(is_wp_error($parameters)) wp_send_json_error(array('message'=>$parameters->get_error_message()));
        $text=Tenoweb_Order_SMS_Variables::sample(sanitize_textarea_field(wp_unslash($_POST['text']??'')),$parameters,$context,$order);
        if(is_wp_error($text)) wp_send_json_error(array('message'=>$text->get_error_message()));
        wp_send_json_success(array('parameters'=>$parameters,'text'=>$text));
    }
    public function clear_logs() {
        if(!current_user_can('manage_woocommerce')) wp_die('دسترسی غیرمجاز است.');
        check_admin_referer('tenoweb_order_sms_clear_logs');
        delete_option('tenoweb_order_sms_logs');
        wp_safe_redirect(add_query_arg(array('page'=>'tenoweb-order-sms','tab'=>'logs','cleared'=>'1'),admin_url('admin.php')));
        exit;
    }
    public function page() {
        if(current_user_can('manage_woocommerce') && isset($_GET['tools'])) {$this->tools->render();return;}
        if(!current_user_can('manage_woocommerce')) return;
        if(($_GET['tab']??'')==='logs') { $this->logs(); return; }
        $s=$this->plugin->settings();$active=0;
        foreach(wc_get_order_statuses() as $status=>$label) foreach(array('customer','admin') as $audience) if(!empty($s['rules'][$status][$audience]['enabled'])) $active++;
        Tenoweb_Order_Admin_UI::open(false,array(array('قوانین فعال',$active.' قانون',''),array('دریافت‌کنندگان مدیر',count(Tenoweb_Order_SMS::phones($s['admins'])).' شماره',''),array('اتصال پیامکی',!empty($s['api_key']) ? 'کلید ذخیره شده' : 'نیاز به تنظیم','')));
        echo '<form method="post" action="options.php" id="tenoweb-os-settings" class="tw-settings-form" novalidate>';
        settings_fields('tenoweb_order_sms');
        echo '<input type="hidden" id="tenoweb-os-json" name="'.Tenoweb_Order_SMS::OPTION.'[rules_json]" value="'.esc_attr(wp_json_encode($s['rules'])).'">';
        Tenoweb_Order_Admin_UI::panel('rules','پیامک‌ها بر اساس وضعیت سفارش','هر وضعیت را باز کنید؛ پیامک مشتری و تیم فروش را جداگانه تنظیم کنید.');
        if(empty($s['api_key'])) echo '<div class="tw-note tw-note--warning">برای ارسال، ابتدا <a href="#connection" data-panel-link="connection">اتصال پیامکی</a> را تنظیم کنید. می‌توانید قوانین را از همین حالا آماده کنید.</div>';
        echo '<div class="tw-rule-toolbar"><div class="tw-field"><label for="tenoweb-os-search">جستجوی وضعیت</label><input type="search" id="tenoweb-os-search" placeholder="نام وضعیت سفارش…"></div><label class="tw-filter-toggle"><span>فقط فعال‌ها</span><span class="tw-switch"><input type="checkbox" id="tenoweb-os-active-only"><span aria-hidden="true"></span></span></label><span id="tenoweb-os-count" class="tw-help" role="status"></span><button class="tw-button tw-button--quiet" type="button" data-expand-rules>باز کردن همه</button></div><p class="tw-empty tenoweb-os-empty" hidden>وضعیتی با این فیلتر پیدا نشد.</p>';
        foreach(wc_get_order_statuses() as $status=>$label) {
            $enabled=0;foreach(array('customer','admin') as $a) if(!empty($s['rules'][$status][$a]['enabled'])) $enabled++;
            echo '<details class="tenoweb-os-status" data-label="'.esc_attr($label).'"><summary><span class="tw-status-title">'.Tenoweb_Order_Admin_UI::icon('rules').'<span>'.esc_html($label).'<small>'.esc_html($status).'</small></span></span><span class="tw-status-tail"><span class="tw-pill tenoweb-os-badge '.($enabled ? 'is-active' : '').'">'.($enabled ? 'فعال' : 'غیرفعال').'</span>'.Tenoweb_Order_Admin_UI::icon('arrow').'</span></summary><div class="tw-status-body">';
            foreach(array('customer'=>'مشتری','admin'=>'تیم فروش') as $audience=>$title) {
                $r=wp_parse_args($s['rules'][$status][$audience]??array(),array('enabled'=>0,'template'=>'','text'=>'','parameters'=>array()));
                $fields_id='tenoweb-os-fields-'.sanitize_key($status).'-'.$audience;
                echo '<section class="tenoweb-os-rule '.($r['enabled'] ? 'is-active' : 'is-disabled').'" data-status="'.esc_attr($status).'" data-audience="'.$audience.'"><div class="tw-rule-heading"><div><h3>پیامک '.$title.'</h3><p class="tw-help">'.($audience==='customer' ? 'به شماره موبایل صورتحساب همین سفارش' : 'به شماره‌های ثبت‌شده در بخش اتصال').'</p></div><label class="tw-switch"><input type="checkbox" data-field="enabled" aria-label="فعال‌سازی پیامک '.$title.' برای '.esc_attr($label).'" aria-controls="'.esc_attr($fields_id).'" aria-expanded="'.($r['enabled'] ? 'true' : 'false').'" '.checked($r['enabled'],1,false).'><span aria-hidden="true"></span></label></div>';
                echo '<div class="tenoweb-os-rule-fields" id="'.esc_attr($fields_id).'" '.(!$r['enabled'] ? 'hidden' : '').'><div class="tw-rule-config"><div class="tw-rule-editor"><div class="tw-field"><label>شناسه قالب SMS.ir<input type="number" lang="en" dir="ltr" min="1" data-field="template" placeholder="مثلاً 123456" value="'.esc_attr($r['template']).'"></label><p class="tw-help">شناسه قالب تاییدشده در پنل پیامکی.</p></div><div class="tw-field"><label>متن قالب <span class="tw-optional">اختیاری</span><textarea data-field="text" rows="3" placeholder="#NAME# عزیز، سفارش #ORDERID# ثبت شد.">'.esc_textarea($r['text']).'</textarea></label><p class="tw-help">متن باید با قالب پنل SMS.ir یکسان باشد.</p><div class="tw-actions"><button type="button" class="tw-button tw-button--secondary tenoweb-os-extract">استخراج متغیرها</button>'.($audience==='admin' ? '<button type="button" class="tw-button tw-button--quiet tenoweb-os-copy">کپی تنظیمات مشتری</button>' : '').'</div><span class="tw-inline-message tenoweb-os-extract-status" role="status"></span></div></div>';
                echo '<div class="tw-mapping-heading"><h4>متغیرهای پیامک</h4><span class="tw-help">تا 10 متغیر · هر مقدار 1 تا 25 کاراکتر</span></div><div class="tw-table-scroll"><table class="tw-table tw-mapping-table"><thead><tr><th scope="col">نام در قالب</th><th scope="col">اطلاعات جایگزین</th><th scope="col"><span class="tw-sr-only">عملیات</span></th></tr></thead><tbody class="tenoweb-os-rows">';
                foreach($r['parameters'] as $row) $this->row($row);
                echo '</tbody></table></div><button type="button" class="tw-button tw-button--quiet tenoweb-os-add">افزودن متغیر</button></div><div class="tw-message-preview"><h4>پیش‌نمایش پیامک</h4><div class="tw-preview-controls"><div class="tw-field"><label>شماره سفارش<input type="number" lang="en" min="1" class="tenoweb-os-order" dir="ltr" placeholder="مثلاً 123"></label></div><button type="button" class="tw-button tw-button--secondary tenoweb-os-preview">پیش‌نمایش پیامک</button><span class="tw-help">پیامکی ارسال نمی‌شود.</span></div><pre class="tenoweb-os-result" role="status" aria-live="polite">یک سفارش انتخاب کنید.</pre></div></div></section>';
            }
            echo '</div></details>';
        }
        echo '<noscript><div class="tw-note tw-note--warning">برای ویرایش و ذخیره قوانین، جاوااسکریپت مرورگر را فعال کنید.</div></noscript></section>';
        Tenoweb_Order_Admin_UI::panel('connection','اتصال و دریافت‌کنندگان','اتصال پیامکی و شماره‌های تیم فروش را مدیریت کنید.');
        Tenoweb_Order_Admin_UI::connection($s);
        echo '<div class="tw-surface"><div class="tw-subheading"><h3>شماره‌های تیم فروش</h3></div><div class="tw-field"><label for="tenoweb-os-admins">شماره موبایل</label><textarea id="tenoweb-os-admins" data-phone-list dir="ltr" rows="4" placeholder="09123456789" name="'.Tenoweb_Order_SMS::OPTION.'[admins]">'.esc_textarea($s['admins']).'</textarea><p class="tw-help">گیرندگان پیامک تیم فروش؛ پیامک مشتری به شماره سفارش ارسال می‌شود.</p></div></div></section>';
        Tenoweb_Order_Admin_UI::panel('preferences','تنظیمات گزارش','میزان نگهداری رویدادها و مسیر بررسی نتیجه ارسال.');
        echo '<div class="tw-surface"><label class="tw-toggle-row"><span><strong>ثبت گزارش ارسال</strong><span class="tw-help">تا 200 رویداد با شماره ماسک‌شده نگهداری می‌شود. با غیرفعال کردن، گزارش‌های قبلی پاک می‌شوند.</span></span><span class="tw-switch"><input type="checkbox" name="'.Tenoweb_Order_SMS::OPTION.'[logging]" value="1" '.checked($s['logging'],1,false).'><span aria-hidden="true"></span></span></label><div class="tw-note">یادداشت خصوصی نتیجه ارسال در سفارش مستقل از این گزینه ثبت می‌شود. متن پیامک و مقادیر قالب در گزارش این پنل ذخیره نمی‌شوند.</div><a class="tw-button tw-button--secondary" href="'.esc_url(Tenoweb_Order_Admin_UI::page_url(true)).'">مشاهده گزارش فعالیت</a></div></section>';
        Tenoweb_Order_Admin_UI::panel('guide','راهنمای ارسال پیامک','قالب، پیش‌نمایش و بررسی صف ارسال.');
        echo '<div class="tw-surface tw-guide"><details open><summary>ساخت قانون ارسال</summary><p>وضعیت سفارش و گیرنده را انتخاب کنید. شناسه قالب SMS.ir و متغیرها را وارد کنید، پیش‌نمایش بگیرید و ذخیره کنید.</p></details><details><summary>مقادیر سفارشی در قالب</summary><p>در فهرست اطلاعات، متن ثابت یا گزینه پیشرفته را انتخاب کنید. نمونه:</p><code dir="ltr">{order_meta:tracking_code}</code><p>فقط مقادیر ساده پشتیبانی می‌شوند. فیلدهای احراز هویت و اطلاعات محرمانه قابل استفاده نیستند. تاریخ‌ها براساس منطقه زمانی وردپرس و تقویم میلادی هستند.</p></details><details><summary>پیامک در صف مانده است</summary><p>برنامه‌های زمان‌بندی‌شده ووکامرس و اجرای Cron سایت را بررسی کنید. اگر نتیجه ارتباط نامشخص باشد، برای جلوگیری از ارسال و هزینه تکراری، پیامک خودکار دوباره ارسال نمی‌شود.</p><a href="'.esc_url(admin_url('admin.php?page=wc-status&tab=action-scheduler')).'">بررسی برنامه‌های زمان‌بندی‌شده ووکامرس</a></details><details><summary>«پذیرفته‌شده» یعنی پیامک تحویل شده است؟</summary><p>خیر. این وضعیت یعنی SMS.ir درخواست را پذیرفته است. برای تایید تحویل نهایی، گزارش پنل پیامکی را بررسی کنید.</p></details><details><summary>استفاده همراه با ورود با موبایل</summary><p>هر افزونه مستقل کار می‌کند. در صورت فعال بودن هر دو، کلید SMS.ir مشترک است؛ تنظیمات و گزارش‌ها جدا هستند.</p></details></div></section>';
        Tenoweb_Order_Admin_UI::save_bar('tenoweb-os-save');
        echo '</form><template id="tenoweb-os-row">';$this->row(array('name'=>'','value'=>''));echo '</template>';
        Tenoweb_Order_Admin_UI::close();
    }

    private function logs() {
        $s=$this->plugin->settings();$stored=get_option('tenoweb_order_sms_logs',array());$rows=array_reverse(is_array($stored) ? array_values(array_filter($stored,'is_array')) : array());
        $accepted=count(array_filter($rows,function($r){return ($r['result']??'')==='accepted';}));
        Tenoweb_Order_Admin_UI::open(true,array(array('رویدادهای ذخیره‌شده',count($rows).' / 200',''),array('پذیرفته‌شده در این گزارش',$accepted,'tw-text-success'),array('ثبت گزارش',$s['logging'] ? 'فعال' : 'غیرفعال','')));
        $events=array('queued'=>'در صف ارسال','accepted'=>'پذیرفته‌شده توسط SMS.ir','cancelled'=>'لغو شده','expired'=>'منقضی‌شده در صف','missing_api_key'=>'کلید API تنظیم نشده','missing_recipient'=>'شماره دریافت‌کننده ثبت نشده','invalid_phone'=>'شماره موبایل نامعتبر','invalid_parameters'=>'اطلاعات قالب نامعتبر','queue_storage_failed'=>'ذخیره در صف ناموفق','queue_failed'=>'زمان‌بندی ارسال ناموفق','transport_error_unknown_delivery'=>'اختلال ارتباط؛ نتیجه نامشخص','internal_error_unknown_delivery'=>'خطای داخلی؛ نتیجه نامشخص');
        if(!$s['logging']) echo '<div class="tw-note tw-note--warning">ثبت گزارش غیرفعال است. برای رویدادهای بعدی آن را در <a href="'.esc_url(Tenoweb_Order_Admin_UI::page_url().'#preferences').'">تنظیمات گزارش</a> فعال کنید.</div>';
        echo '<section class="tw-surface tw-log-surface"><div class="tw-subheading"><div><h2>گزارش داخلی پیامک سفارش</h2><p class="tw-help">آخرین 200 رویداد؛ نتیجه پذیرش درخواست، نه تایید تحویل نهایی.</p></div><button class="tw-button tw-button--secondary" type="button" data-export-table="tenoweb-order-log-table">دانلود گزارش‌ها (CSV)</button></div><div class="tw-log-filters"><div class="tw-field"><label for="tenoweb-os-log-search">جستجو</label><input type="search" id="tenoweb-os-log-search" placeholder="شماره سفارش یا موبایل ماسک‌شده…"></div><div class="tw-field"><label for="tenoweb-os-log-audience">گیرنده</label><select id="tenoweb-os-log-audience"><option value="">همه گیرندگان</option><option value="customer">مشتری</option><option value="admin">تیم فروش</option></select></div><div class="tw-field"><label for="tenoweb-os-log-result">نتیجه</label><select id="tenoweb-os-log-result"><option value="">همه نتایج</option><option value="accepted">پذیرفته‌شده</option><option value="queued">در صف</option><option value="issue">نیاز به بررسی</option></select></div><div class="tw-field"><label for="tenoweb-os-log-date">تاریخ رویداد</label><input type="date" lang="en" id="tenoweb-os-log-date" dir="ltr"></div><button type="button" class="tw-button tw-button--quiet" data-reset-log-filters>پاک کردن فیلترها</button></div><div class="tw-table-meta"><span id="tenoweb-os-log-count" role="status">'.number_format(count($rows),0,'.',',').' رویداد</span><span>شماره‌های ماسک‌شده</span></div><div class="tw-table-scroll"><table class="tw-table tenoweb-os-logs" id="tenoweb-order-log-table"><thead><tr><th scope="col">زمان</th><th scope="col">سفارش</th><th scope="col">وضعیت سفارش</th><th scope="col">گیرنده</th><th scope="col">شماره موبایل</th><th scope="col">نتیجه</th></tr></thead><tbody>';
        foreach($rows as $row) {
            $audience=$row['audience']??'';$result=(string)($row['result']??'');$label=$events[$result]??'';
            if($label==='' && preg_match('/^failed_http_(\d+)_api_(\d+)$/',$result,$match)) $label='ارسال ناموفق (HTTP '.$match[1].'، کد SMS.ir '.$match[2].')';
            elseif($label==='' && strpos($result,'invalid_parameters:')===0) $label=$events['invalid_parameters'];
            elseif($label==='') $label='نیاز به بررسی: '.$result;
            $id=absint($row['order']??0);$object=$id ? wc_get_order($id) : false;
            $url=$object && method_exists($object,'get_edit_order_url') ? $object->get_edit_order_url() : '';
            $category=in_array($result,array('accepted','queued'),true) ? $result : 'issue';
            echo '<tr data-audience="'.esc_attr($audience).'" data-result="'.$category.'" data-date="'.esc_attr(substr($row['time']??'',0,10)).'"><td dir="ltr">'.esc_html($row['time']??'').'</td><td>'.($url ? '<a href="'.esc_url($url).'">#'.esc_html($id).'</a>' : '#'.esc_html($id)).'</td><td>'.esc_html(wc_get_order_status_name($row['status']??'')).'</td><td>'.esc_html($audience==='customer' ? 'مشتری' : 'تیم فروش').'</td><td dir="ltr">'.esc_html($row['phone']??'—').'</td><td><span class="tw-pill '.($category==='accepted' ? 'tw-pill--success' : ($category==='issue' ? 'tw-pill--warning' : '')).'">'.esc_html($label).'</span></td></tr>';
        }
        echo '</tbody></table></div><p class="tw-empty tenoweb-os-log-empty" '.($rows ? 'hidden' : '').'>هنوز گزارشی ثبت نشده است.</p><div class="tw-pagination tenoweb-os-log-pagination" hidden><button type="button" class="tw-button tw-button--quiet" id="tenoweb-os-log-prev">قبلی</button><span id="tenoweb-os-log-page" role="status"></span><button type="button" class="tw-button tw-button--quiet" id="tenoweb-os-log-next">بعدی</button></div></section><form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="tw-log-delete tenoweb-os-clear-logs" data-confirm="همه گزارش‌های ذخیره‌شده پاک شوند؟ این کار قابل بازگشت نیست."><input type="hidden" name="action" value="tenoweb_order_sms_clear_logs">';
        wp_nonce_field('tenoweb_order_sms_clear_logs');
        echo '<span class="tw-help">سفارش‌ها و یادداشت‌های خصوصی آن‌ها حذف نمی‌شوند.</span><button class="tw-button tw-button--danger-quiet" type="submit" name="submit">پاک کردن گزارش‌ها</button></form>';
        Tenoweb_Order_Admin_UI::close();
    }

    private function row($row) {
        $value=Tenoweb_Order_SMS_Variables::expression($row['value']);
        $known=in_array(trim($value,'{}'),Tenoweb_Order_SMS_Variables::catalog(),true) && $value==='{'.trim($value,'{}').'}';
        $mode=$known ? $value : ($value==='' ? '' : (strpos($value,'{')===false ? '__literal' : '__custom'));
        echo '<tr><td><input aria-label="نام بخش در قالب پیامک" placeholder="NAME" dir="ltr" class="tenoweb-os-name" value="'.esc_attr($row['name']).'"></td><td><select class="tenoweb-os-source" aria-label="انتخاب اطلاعات"><option value="">انتخاب کنید…</option>';
        foreach(Tenoweb_Order_SMS_Variables::labels() as $group=>$fields) {
            echo '<optgroup label="'.esc_attr($group).'">';
            foreach($fields as $key=>$label) echo '<option value="{'.esc_attr($key).'}" '.selected($mode,'{'.$key.'}',false).'>'.esc_html($label).'</option>';
            echo '</optgroup>';
        }
        echo '<option value="__literal" '.selected($mode,'__literal',false).'>متن ثابت</option><option value="__custom" '.selected($mode,'__custom',false).'>پیشرفته: عبارت یا اطلاعات سفارشی</option></select><input aria-label="متن ثابت یا عبارت سفارشی" placeholder="متن ثابت یا عبارت سفارشی" class="tenoweb-os-value" value="'.esc_attr($value).'" '.(in_array($mode,array('__literal','__custom'),true) ? '' : 'hidden').'></td><td><button type="button" class="tw-button tw-button--danger-quiet tenoweb-os-remove">حذف</button></td></tr>';
    }
}

