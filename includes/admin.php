<?php
defined('ABSPATH') || exit;
final class Tenoweb_Order_SMS_Admin {
    private $plugin;
    public function __construct($plugin) {
        $this->plugin=$plugin;
        add_action('admin_menu',function() { add_submenu_page('woocommerce','پیامک سفارش‌ها','پیامک سفارش‌ها','manage_woocommerce','tenoweb-order-sms',array($this,'page')); });
        add_action('admin_init',function() {
            register_setting('tenoweb_order_sms',Tenoweb_Order_SMS::OPTION,array('sanitize_callback'=>array($this,'sanitize')));
            add_filter('option_page_capability_tenoweb_order_sms',function() { return 'manage_woocommerce'; });
        });
        add_action('admin_post_tenoweb_order_sms_clear_logs',array($this,'clear_logs'));
        add_action('admin_enqueue_scripts',function($hook) {
            if(strpos($hook,'tenoweb-order-sms')===false) return;
            wp_enqueue_script('tenoweb-order-sms-admin',plugins_url('../assets/admin.js',__FILE__),array(),(string)filemtime(__DIR__.'/../assets/admin.js'),true);
            wp_enqueue_style('tenoweb-order-sms-admin',plugins_url('../assets/admin.css',__FILE__),array(),(string)filemtime(__DIR__.'/../assets/admin.css'));
            wp_enqueue_style('tenoweb-order-sms-enhancements',plugins_url('../assets/admin-enhancements.css',__FILE__),array('tenoweb-order-sms-admin'),(string)filemtime(__DIR__.'/../assets/admin-enhancements.css'));
            wp_localize_script('tenoweb-order-sms-admin','tenowebOrderSMS',array('url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('tenoweb_order_sms_preview')));
        });
        add_action('wp_ajax_tenoweb_order_sms_preview',array($this,'preview'));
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
                $out['rules'][$status][$audience]=$rule;
            }
        }
        if(!empty($input['clear_api_key'])) update_option('tenoweb_sms_api_key','',false);
        elseif(isset($input['api_key']) && trim((string)$input['api_key'])!=='') update_option('tenoweb_sms_api_key',sanitize_text_field(trim((string)$input['api_key'])),false);
        elseif($this->plugin->api_key()!=='') update_option('tenoweb_sms_api_key',$this->plugin->api_key(),false);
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
        if(!current_user_can('manage_woocommerce')) return;
        $s=$this->plugin->settings();
        $logs=($_GET['tab']??'')==='logs';
        if($logs) { $this->logs(); return; }
        $stored_logs=get_option('tenoweb_order_sms_logs',array());
        $log_count=is_array($stored_logs) ? count($stored_logs) : 0;
        $active_rules=0;
        foreach($s['rules'] as $status_rules) foreach(array('customer','admin') as $audience) if(!empty($status_rules[$audience]['enabled'])) $active_rules++;
        echo '<div class="wrap tenoweb-os" dir="rtl"><header class="tenoweb-os-header"><div><span class="tenoweb-os-eyebrow">TENOWEB · WOOCOMMERCE</span><h1>پیامک سفارش‌ها</h1><p>مدیریت پیامک‌های وضعیت سفارش برای مشتری و تیم فروش.</p></div><span class="tenoweb-os-provider">Tenoweb | SMS.ir</span></header>';
        echo '<nav class="tenoweb-os-tabs" aria-label="بخش‌های Tenoweb">'.(class_exists('Tenoweb_Mobile_Login') ? '<a href="'.esc_url(admin_url('admin.php?page=tenoweb-mobile')).'">ورود با موبایل</a>' : '').'<a class="is-active" aria-current="page" href="'.esc_url(admin_url('admin.php?page=tenoweb-order-sms')).'">تنظیمات پیامک سفارش</a><a href="'.esc_url(admin_url('admin.php?page=tenoweb-order-sms&tab=logs')).'">گزارش ارسال</a></nav>';
        settings_errors();
        if(empty($s['api_key'])) echo '<div class="notice notice-warning inline"><p>برای ارسال پیامک، کلید مشترک SMS.ir را در همین صفحه یا تنظیمات ورود با موبایل وارد کنید.</p></div>';
        echo '<div class="tenoweb-os-overview"><div class="tenoweb-os-overview-card"><span>وضعیت اتصال SMS.ir</span><strong class="'.(!empty($s['api_key']) ? 'is-ready' : 'is-incomplete').'">'.(!empty($s['api_key']) ? 'کلید آماده است' : 'نیاز به تنظیم کلید').'</strong><p>'.(!empty($s['api_key']) ? 'کلید مشترک برای افزونه‌های Tenoweb قابل استفاده است.' : 'کلید را در همین صفحه یا افزونه ورود با موبایل وارد کنید.').'</p><a href="#tenoweb-os-general">تنظیم اتصال</a></div><div class="tenoweb-os-overview-card"><span>قوانین فعال ارسال</span><strong>'.number_format_i18n($active_rules).'</strong><p>قوانین مشتری و مدیر در وضعیت‌های مختلف سفارش.</p><a href="#tenoweb-os-rules">مدیریت قوانین</a></div><div class="tenoweb-os-overview-card"><span>گزارش داخلی ارسال</span><strong>'.($s['logging'] ? 'فعال' : 'غیرفعال').'</strong><p>'.number_format_i18n($log_count).' گزارش ذخیره‌شده؛ حداکثر ۲۰۰ مورد.</p><a href="'.esc_url(admin_url('admin.php?page=tenoweb-order-sms&tab=logs')).'">مشاهده گزارش داخلی</a></div></div>';
        echo '<ol class="tenoweb-os-guide"><li><strong>قالب پیامک</strong><span>شناسه قالب تاییدشده را وارد کنید.</span></li><li><strong>نگاشت اطلاعات</strong><span>مقادیر متغیر قالب را انتخاب کنید.</span></li><li><strong>پیش‌نمایش و فعال‌سازی</strong><span>با یک سفارش بررسی و سپس ذخیره کنید.</span></li></ol>';
        // Validate enabled rules explicitly; collapsed, inactive inputs must not block submit.
        echo '<form method="post" action="options.php" id="tenoweb-os-settings" novalidate>'; settings_fields('tenoweb_order_sms');
        echo '<input type="hidden" id="tenoweb-os-json" name="'.Tenoweb_Order_SMS::OPTION.'[rules_json]" value="'.esc_attr(wp_json_encode($s['rules'])).'">';
        echo '<section class="tenoweb-os-general" id="tenoweb-os-general"><div><h2>اتصال به SMS.ir</h2><label for="tenoweb-os-api-key">کلید API مشترک</label><div class="tenoweb-os-api-field"><input id="tenoweb-os-api-key" name="'.Tenoweb_Order_SMS::OPTION.'[api_key]" type="password" dir="ltr" value="" autocomplete="new-password" placeholder="'.(!empty($s['api_key']) ? 'کلید مشترک ذخیره شده است؛ برای حفظ آن خالی بگذارید' : 'کلید API پنل SMS.ir').'"><button type="button" class="button tenoweb-os-reveal" aria-controls="tenoweb-os-api-key" aria-pressed="false">نمایش</button></div><label class="tenoweb-os-check"><input type="checkbox" name="'.Tenoweb_Order_SMS::OPTION.'[clear_api_key]" value="1"> پاک کردن کلید مشترک SMS.ir</label><p class="description">این کلید برای هر دو افزونه Tenoweb قابل استفاده است؛ تنظیم آن در هرکدام کافی است.</p></div><div><h2>دریافت‌کنندگان مدیر</h2><label for="tenoweb-os-admins">شماره‌های تیم فروش</label><textarea id="tenoweb-os-admins" dir="ltr" rows="3" placeholder="09123456789" name="'.Tenoweb_Order_SMS::OPTION.'[admins]">'.esc_textarea($s['admins']).'</textarea><p class="description">هر شماره در یک خط. این شماره‌ها فقط پیامک‌های بخش «مدیر» را دریافت می‌کنند.</p></div>';
        echo '<div><h2>گزارش داخلی</h2><label class="tenoweb-os-check"><input type="checkbox" name="'.Tenoweb_Order_SMS::OPTION.'[logging]" value="1" '.checked($s['logging'],1,false).'> ثبت نتیجه ارسال پیامک‌ها</label><p class="description">تا ۲۰۰ رویداد در پایگاه‌داده همین افزونه ذخیره می‌شود؛ متن پیامک و مقادیر پارامترها ثبت نمی‌شوند.</p><a class="button" href="'.esc_url(admin_url('admin.php?page=tenoweb-order-sms&tab=logs')).'">مشاهده گزارش داخلی ('.number_format_i18n($log_count).')</a></div></section>';
        echo '<div class="tenoweb-os-section-heading" id="tenoweb-os-rules"><div><h2>پیامک‌ها بر اساس وضعیت سفارش</h2><p>وضعیت موردنظر را باز کنید و ارسال مشتری یا مدیر را فعال کنید.</p></div></div><div class="tenoweb-os-toolbar"><input type="search" id="tenoweb-os-search" aria-label="جستجوی وضعیت" placeholder="جستجوی وضعیت سفارش…"><label><input type="checkbox" id="tenoweb-os-active-only"> فقط وضعیت‌های فعال</label><span id="tenoweb-os-count" role="status"></span></div><p class="tenoweb-os-empty" hidden>وضعیتی با این فیلتر پیدا نشد.</p>';
        foreach(wc_get_order_statuses() as $status=>$label) {
            $enabled=0; foreach(array('customer','admin') as $a) if(!empty($s['rules'][$status][$a]['enabled'])) $enabled++;
            echo '<details class="tenoweb-os-status" data-label="'.esc_attr($label).'"><summary><span>'.esc_html($label).'</span><span class="tenoweb-os-badge '.($enabled ? 'is-active' : '').'">'.($enabled ? 'فعال' : 'غیرفعال').'</span></summary>';
            foreach(array('customer'=>'مشتری','admin'=>'مدیر') as $audience=>$title) {
                $r=wp_parse_args($s['rules'][$status][$audience]??array(),array('enabled'=>0,'template'=>'','text'=>'','parameters'=>array()));
                $fields_id='tenoweb-os-fields-'.sanitize_key($status).'-'.$audience;
                echo '<section class="tenoweb-os-rule '.($r['enabled'] ? 'is-active' : 'is-disabled').'" data-status="'.esc_attr($status).'" data-audience="'.$audience.'"><div class="tenoweb-os-rule-heading"><div><h3>پیامک '.$title.'</h3><p class="description">'.($audience==='customer' ? 'ارسال به موبایل صورتحساب سفارش' : 'ارسال به شماره‌های تیم فروش').'</p></div><label class="tenoweb-os-check tenoweb-os-rule-toggle"><input type="checkbox" data-field="enabled" aria-controls="'.esc_attr($fields_id).'" aria-expanded="'.($r['enabled'] ? 'true' : 'false').'" '.checked($r['enabled'],1,false).'> فعال‌سازی</label></div>';
                echo '<div class="tenoweb-os-rule-fields" id="'.esc_attr($fields_id).'" '.(!$r['enabled'] ? 'hidden' : '').'>';
                echo '<div class="tenoweb-os-template-grid"><div><label>شناسه قالب SMS.ir<input type="number" min="1" data-field="template" placeholder="مثلاً 123456" value="'.esc_attr($r['template']).'"></label><p class="description">از بخش قالب‌های پنل پیامکی کپی کنید.</p></div><div><label>متن قالب پیامک <span class="tenoweb-os-optional">اختیاری، برای ساخت فیلدها و پیش‌نمایش</span><textarea class="large-text" data-field="text" rows="4" placeholder="#NAME# عزیز، سفارش شماره #ORDERID# ثبت شد.">'.esc_textarea($r['text']).'</textarea></label><button type="button" class="button tenoweb-os-extract">ساخت فیلدها از متن</button> <span class="tenoweb-os-extract-status" role="status"></span></div></div>';
                echo '<h4>اطلاعات داخل پیامک</h4><p class="description">برای هر بخش قالب، اطلاعات موردنظر را از فهرست انتخاب کنید. هر مقدار باید حداکثر ۲۵ کاراکتر باشد.</p>';
                echo '<table class="widefat"><thead><tr><th>بخش متغیر در قالب پیامک</th><th>چه اطلاعاتی جایگزین شود؟</th><th></th></tr></thead><tbody class="tenoweb-os-rows">';
                foreach($r['parameters'] as $row) $this->row($row);
                echo '</tbody></table><p><button type="button" class="button tenoweb-os-add">افزودن پارامتر</button></p>';
                echo '<div class="tenoweb-os-preview-area"><div><label>شناسه یک سفارش موجود <input type="number" min="1" class="tenoweb-os-order" placeholder="مثلاً 439193"></label> <button type="button" class="button tenoweb-os-preview">پیش‌نمایش پیامک</button><span class="description">پیش‌نمایش ارسال واقعی ندارد.</span></div><pre class="tenoweb-os-result" role="status" aria-live="polite">برای بررسی، یک سفارش را انتخاب کنید.</pre></div></div></section>';
            }
            echo '</details>';
        }
        echo '<noscript><p>برای ویرایش تنظیمات، جاوااسکریپت مرورگر باید فعال باشد.</p></noscript>';
        echo '<details class="tenoweb-os-advanced"><summary>راهنمای پیشرفته و اطلاعات سفارشی</summary><p>در فهرست فیلدها، گزینه «پیشرفته» را انتخاب کنید تا عبارت یا کلید سفارشی وارد کنید. نمونه:</p><p dir="ltr">{order_meta:tracking_code} · {user_meta:company_name}</p><p>فقط مقادیر ساده پشتیبانی می‌شوند. تاریخ‌ها مطابق منطقه زمانی وردپرس و تقویم میلادی هستند. متن ارسالی همان قالب تاییدشده در پنل SMS.ir است؛ ویرایش متن این صفحه قالب پنل را تغییر نمی‌دهد.</p></details><div class="tenoweb-os-save"><span class="tenoweb-os-save-message" role="status">پس از تغییر تنظیمات، ذخیره کنید.</span>';
        submit_button('ذخیره تغییرات','primary','submit',false,array('disabled'=>'disabled')); echo '</div>';
        echo '</form><template id="tenoweb-os-row">'; $this->row(array('name'=>'','value'=>'')); echo '</template></div>';
    }
    private function logs() {
        $stored_logs=get_option('tenoweb_order_sms_logs',array());
        $rows=array_reverse(is_array($stored_logs) ? $stored_logs : array());
        $logging=$this->plugin->settings()['logging'];
        $events=array(
            'queued'=>'در صف ارسال',
            'accepted'=>'پذیرفته‌شده توسط SMS.ir',
            'cancelled'=>'لغو شده',
            'missing_api_key'=>'کلید API تنظیم نشده',
            'missing_recipient'=>'شماره دریافت‌کننده ثبت نشده',
            'invalid_phone'=>'شماره موبایل نامعتبر',
            'invalid_parameters'=>'اطلاعات قالب نامعتبر',
            'queue_storage_failed'=>'ذخیره در صف ناموفق',
            'queue_failed'=>'زمان‌بندی ارسال ناموفق',
            'transport_error_unknown_delivery'=>'اختلال ارتباط؛ نتیجه ارسال نامشخص',
            'internal_error_unknown_delivery'=>'خطای داخلی؛ نتیجه ارسال نامشخص',
        );
        echo '<div class="wrap tenoweb-os tenoweb-os-logs" dir="rtl"><header class="tenoweb-os-header"><div><span class="tenoweb-os-eyebrow">TENOWEB · WOOCOMMERCE</span><h1>گزارش داخلی پیامک سفارش</h1><p>آخرین ۲۰۰ رویداد ارسال؛ شماره‌ها ماسک شده و متن پیامک یا مقادیر پارامترها ذخیره نمی‌شوند.</p></div><span class="tenoweb-os-provider">Tenoweb | SMS.ir</span></header>';
        echo '<nav class="tenoweb-os-tabs" aria-label="بخش‌های Tenoweb">'.(class_exists('Tenoweb_Mobile_Login') ? '<a href="'.esc_url(admin_url('admin.php?page=tenoweb-mobile')).'">ورود با موبایل</a>' : '').'<a href="'.esc_url(admin_url('admin.php?page=tenoweb-order-sms')).'">تنظیمات پیامک سفارش</a><a class="is-active" aria-current="page" href="'.esc_url(admin_url('admin.php?page=tenoweb-order-sms&tab=logs')).'">گزارش ارسال</a></nav>';
        if(isset($_GET['cleared']) && $_GET['cleared']==='1') echo '<div class="notice notice-success is-dismissible"><p>گزارش‌های ارسال پاک شدند.</p></div>';
        if(!$logging) echo '<div class="notice notice-info inline"><p>ثبت گزارش غیرفعال است؛ رویدادهای جدید ذخیره نمی‌شوند. گزارش‌های قبلی تا زمان پاک‌کردن دستی باقی می‌مانند.</p></div>';
        echo '<div class="tenoweb-os-log-toolbar"><label for="tenoweb-os-log-search">جستجو</label><input type="search" id="tenoweb-os-log-search" placeholder="شماره ماسک‌شده، سفارش یا نتیجه"><label for="tenoweb-os-log-audience">گیرنده</label><select id="tenoweb-os-log-audience"><option value="">همه گیرندگان</option><option value="customer">مشتری</option><option value="admin">مدیر</option></select><span id="tenoweb-os-log-count" role="status">'.number_format_i18n(count($rows)).' رویداد</span></div>';
        echo '<div class="tenoweb-os-log-table-wrap"><table class="widefat tenoweb-os-logs"><thead><tr><th>زمان</th><th>سفارش</th><th>وضعیت سفارش</th><th>گیرنده</th><th>شماره ماسک‌شده</th><th>نتیجه</th></tr></thead><tbody>';
        foreach($rows as $row) {
            if(!is_array($row)) continue;
            $audience=$row['audience']??'';
            $result=(string)($row['result']??'');
            $label=$events[$result]??'';
            if($label==='' && preg_match('/^failed_http_(\d+)_api_(\d+)$/',$result,$match)) $label='ارسال ناموفق (HTTP '.$match[1].'، کد SMS.ir '.$match[2].')';
            elseif($label==='' && strpos($result,'invalid_parameters:')===0) $label=$events['invalid_parameters'];
            elseif($label==='' && strpos($result,'transport_error')===0) $label=$events['transport_error_unknown_delivery'];
            elseif($label==='' && strpos($result,'internal_error')===0) $label=$events['internal_error_unknown_delivery'];
            elseif($label==='') $label='ناموفق: '.$result;
            $order_id=absint($row['order']??0);
            $order_url='';
            if($order_id) {
                $order_object=wc_get_order($order_id);
                $order_url=$order_object && method_exists($order_object,'get_edit_order_url') ? $order_object->get_edit_order_url() : admin_url('post.php?post='.$order_id.'&action=edit');
            }
            echo '<tr data-audience="'.esc_attr($audience).'"><td dir="ltr">'.esc_html($row['time']??'').'</td><td>'.($order_id ? '<a href="'.esc_url($order_url).'">#'.esc_html($order_id).'</a>' : '—').'</td><td>'.esc_html(wc_get_order_status_name($row['status']??'')).'</td><td>'.esc_html($audience==='customer' ? 'مشتری' : ($audience==='admin' ? 'مدیر' : '—')).'</td><td dir="ltr">'.esc_html($row['phone']??'—').'</td><td>'.esc_html($label).'</td></tr>';
        }
        echo '</tbody></table><p class="tenoweb-os-log-empty" '.($rows ? 'hidden' : '').'>هنوز گزارشی ثبت نشده است.</p></div><div class="tenoweb-os-log-pagination" hidden><button type="button" class="button" id="tenoweb-os-log-prev">قبلی</button><span id="tenoweb-os-log-page" role="status"></span><button type="button" class="button" id="tenoweb-os-log-next">بعدی</button></div>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="tenoweb-os-clear-logs"><input type="hidden" name="action" value="tenoweb_order_sms_clear_logs">'; wp_nonce_field('tenoweb_order_sms_clear_logs'); submit_button('پاک کردن گزارش‌ها','delete','submit',false); echo '</form></div>';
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
        echo '<option value="__literal" '.selected($mode,'__literal',false).'>متن ثابت</option><option value="__custom" '.selected($mode,'__custom',false).'>پیشرفته: عبارت یا اطلاعات سفارشی</option></select><input aria-label="متن ثابت یا عبارت سفارشی" placeholder="متن ثابت یا عبارت سفارشی" class="tenoweb-os-value large-text" value="'.esc_attr($value).'" '.(in_array($mode,array('__literal','__custom'),true) ? '' : 'hidden').'></td><td><button type="button" class="button tenoweb-os-remove">حذف</button></td></tr>';
    }
}
