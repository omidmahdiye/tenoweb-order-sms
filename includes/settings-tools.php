<?php
/** Settings portability and setup lifecycle; copied per plugin to remain independent. */
defined('ABSPATH') || exit;
final class Teno_Order_Tools {
    const OPTION='tenoweb_order_sms_settings';
    const PAGE='tenoweb-order-sms';
    const SLUG='teno_order';
    const CAP='manage_woocommerce';
    const KIND='order';
    private $plugin;
    private $sanitize;
    public function __construct($plugin,$sanitize) {
        $this->plugin=$plugin;$this->sanitize=$sanitize;
        add_action('admin_post_'.self::SLUG.'_tools',array($this,'handle'));
        add_action('admin_init',array($this,'activation_redirect'));
    }
    public static function activate($network=false) {
        if($network || get_option(self::SLUG.'_setup',false)!==false) return;
        $fresh=get_option(self::OPTION,false)===false;
        update_option(self::SLUG.'_setup',$fresh ? 'pending' : 'existing',false);
        if($fresh) set_transient(self::SLUG.'_activate_'.get_current_user_id(),true,60);
    }
    public function activation_redirect() {
        global $pagenow;
        $flag=self::SLUG.'_activate_'.get_current_user_id();
        if($pagenow!=='plugins.php' || !get_transient($flag)) return;
        delete_transient($flag);
        if(isset($_GET['activate']) && !isset($_GET['activate-multi']) && !is_network_admin() && current_user_can(self::CAP) && get_option(self::SLUG.'_setup')==='pending') {
            update_option(self::SLUG.'_setup','started',false);wp_safe_redirect(self::url(array('wizard'=>'1')));exit;
        }
    }
    public static function url($args=array()) {return add_query_arg(array_merge(array('page'=>self::PAGE),$args),admin_url('admin.php'));}
    public static function wizard() {return !isset($_GET['tools']) && !isset($_GET['tab']) && (($_GET['wizard']??'')==='1' || in_array(get_option(self::SLUG.'_setup'),array('pending','started'),true));}
    public static function portable($settings) {
        unset($settings['api_key'],$settings['clear_api_key'],$settings['login_page'],$settings['logo_id']);
        return $settings;
    }
    public static function validate($document) {
        if(!is_array($document) || ($document['schema']??null)!==1 || ($document['plugin']??'')!==self::PAGE || !isset($document['settings']) || !is_array($document['settings']) || !$document['settings']) throw new InvalidArgumentException('فایل تنظیمات این افزونه با نسخه پشتیبانی‌شده را انتخاب کنید.');
        $s=$document['settings'];
        if(self::KIND==='mobile') {
            $allowed=array_keys(self::portable(Tenoweb_Mobile_Login::defaults()));
            $bounds=array('template_id'=>array(0,PHP_INT_MAX),'digits'=>array(4,8),'resend'=>array(10,3600),'window'=>array(60,86400),'phone_limit'=>array(1,100),'ip_limit'=>array(1,1000),'attempts'=>array(1,20),'form_radius'=>array(0,28),'form_width'=>array(320,560));
            foreach($s as $key=>$value) {
                if(!in_array($key,$allowed,true) || !is_scalar($value)) throw new InvalidArgumentException('فایل دارای تنظیم ناشناخته یا غیرقابل انتقال است.');
                if(isset($bounds[$key]) && (!is_int($value) || $value<$bounds[$key][0] || $value>$bounds[$key][1])) throw new InvalidArgumentException('مقدار عددی خارج از محدوده است: '.$key);
                if(in_array($key,array('logging','remove_email','password_login','password_signup','form_shadow'),true) && !in_array($value,array(0,1),true)) throw new InvalidArgumentException('گزینه روشن/خاموش نامعتبر است.');
                if(strpos($key,'color_')===0 && (!is_string($value) || !preg_match('/^#[a-f0-9]{6}$/iD',$value))) throw new InvalidArgumentException('رنگ نامعتبر است.');
                if($key==='parameter' && (!is_string($value) || !preg_match('/^[a-zA-Z0-9_]{1,64}$/D',$value))) throw new InvalidArgumentException('پارامتر قالب معتبر نیست.');
                if($key==='form_font' && !in_array($value,array('vazirmatn','system'),true)) throw new InvalidArgumentException('قلم معتبر نیست.');
                if($key==='appearance_theme' && !in_array($value,array_merge(array_keys(Teno_Login_Appearance::presets()),array('custom')),true)) throw new InvalidArgumentException('طرح معتبر نیست.');
            }
        } else {
            if(array_diff(array_keys($s),array('admins','logging','rules'))) throw new InvalidArgumentException('فایل دارای تنظیم ناشناخته یا محرمانه است.');
            if(isset($s['logging']) && !in_array($s['logging'],array(0,1),true)) throw new InvalidArgumentException('گزینه گزارش نامعتبر است.');
            if(isset($s['admins'])) {
                if(!is_string($s['admins']) || strlen($s['admins'])>10000) throw new InvalidArgumentException('دریافت‌کنندگان معتبر نیستند.');
                foreach(preg_split('/[,;\r\n،]+/u',$s['admins']) as $phone) if(trim($phone)!=='' && !Tenoweb_Order_SMS::normalize(trim($phone))) throw new InvalidArgumentException('شماره دریافت‌کننده معتبر نیست.');
            }
            if(isset($s['rules'])) {
                if(!is_array($s['rules']) || count($s['rules'])>100) throw new InvalidArgumentException('ساختار قوانین معتبر نیست.');
                $statuses=wc_get_order_statuses();
                foreach($s['rules'] as $status=>$audiences) {
                    if(!isset($statuses[$status])) throw new InvalidArgumentException('وضعیت سفارش در سایت مقصد وجود ندارد؛ افزونه وضعیت سفارشی را ابتدا فعال کنید: '.$status);
                    if(!is_array($audiences) || array_diff(array_keys($audiences),array('customer','admin'))) throw new InvalidArgumentException('گیرنده قانون معتبر نیست.');
                    foreach($audiences as $rule) {
                        if(!is_array($rule) || array_diff(array_keys($rule),array('enabled','template','text','parameters')) || !in_array($rule['enabled']??null,array(0,1),true) || !is_int($rule['template']??null) || $rule['template']<0 || !is_string($rule['text']??null) || strlen($rule['text'])>20000 || !is_array($rule['parameters']??null) || count($rule['parameters'])>10) throw new InvalidArgumentException('ساختار قانون معتبر نیست.');
                        if($rule['enabled'] && !$rule['template']) throw new InvalidArgumentException('قانون فعال به شناسه قالب نیاز دارد.');
                        $seen=array();
                        foreach($rule['parameters'] as $row) {
                            if(!is_array($row) || array_diff(array_keys($row),array('name','value')) || !is_string($row['name']??null) || !preg_match('/^[a-zA-Z0-9_]{1,64}$/D',$row['name']) || !is_string($row['value']??null) || $row['value']==='' || strlen($row['value'])>2000 || isset($seen[strtolower($row['name'])])) throw new InvalidArgumentException('پارامتر قانون معتبر نیست.');
                            $seen[strtolower($row['name'])]=true;
                        }
                    }
                }
            }
        }
        return $s;
    }
    private function fingerprint() {return hash('sha256',wp_json_encode(get_option(self::OPTION,array())));}
    private function notice($message,$error=false) {
        set_transient(self::SLUG.'_notice_'.get_current_user_id(),array('message'=>$message,'error'=>$error),300);
        wp_safe_redirect(self::url(array('tools'=>'1')));exit;
    }
    public function handle() {
        if(!current_user_can(self::CAP)) wp_die('دسترسی غیرمجاز است.', '',array('response'=>403));
        check_admin_referer(self::SLUG.'_tools');
        $task=isset($_POST['task']) && is_string($_POST['task']) ? $_POST['task'] : '';
        if($task==='skip' || $task==='finish') {
            update_option(self::SLUG.'_setup',$task==='skip' ? 'skipped' : 'complete',false);
            wp_safe_redirect(self::url(array('setup'=>$task==='skip' ? 'skipped' : 'complete')));exit;
        }
        if($task==='export') {
            nocache_headers();header('Content-Type: application/json; charset=utf-8');header('Content-Disposition: attachment; filename="'.self::PAGE.'-settings.json"');
            echo wp_json_encode(array('schema'=>1,'plugin'=>self::PAGE,'exported_at'=>gmdate('c'),'settings'=>self::portable($this->plugin->settings())),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);exit;
        }
        if($task==='preview') {
            $file=$_FILES['settings_file']??array();
            if(!is_array($file) || !is_string($file['tmp_name']??null) || ($file['error']??1)!==UPLOAD_ERR_OK || ($file['size']??0)>262144 || !is_uploaded_file($file['tmp_name']??'')) $this->notice('فایل JSON سالم با حجم حداکثر 256 KB انتخاب کنید.',true);
            $raw=file_get_contents($file['tmp_name']);
            if(strlen($raw)>262144) $this->notice('فایل بیش از حد بزرگ است.',true);
            try {$incoming=self::validate(json_decode($raw,true,32));}catch(InvalidArgumentException $error){$this->notice($error->getMessage(),true);}
            $current=$this->plugin->settings();
            if(self::KIND==='mobile' && !array_replace($current,$incoming)['password_login'] && !empty(array_replace($current,$incoming)['password_signup'])) $this->notice('ثبت‌نام ایمیلی به فعال بودن ورود با رمز نیاز دارد.',true);
            if(self::KIND==='order') {
                $effective=array_replace($current,$incoming);
                foreach($effective['rules']??array() as $rules) if(!empty($rules['admin']['enabled']) && !Tenoweb_Order_SMS::phones($effective['admins']??'')) $this->notice('قانون فعال تیم فروش به شماره دریافت‌کننده نیاز دارد.',true);
            }
            $token=bin2hex(random_bytes(16));set_transient(self::SLUG.'_import_'.get_current_user_id(),array('token'=>$token,'settings'=>$incoming,'fingerprint'=>$this->fingerprint()),900);
            wp_safe_redirect(self::url(array('tools'=>'1','preview'=>$token)));exit;
        }
        if($task==='import') {
            $pending=get_transient(self::SLUG.'_import_'.get_current_user_id());$token=$_POST['token']??'';
            if(!is_array($pending) || !is_string($token) || !hash_equals($pending['token'],$token)) $this->notice('پیش‌نمایش منقضی شده است. فایل را دوباره انتخاب کنید.',true);
            if(!hash_equals($pending['fingerprint'],$this->fingerprint())) $this->notice('تنظیمات بعد از پیش‌نمایش تغییر کرده است. فایل را دوباره بررسی کنید.',true);
            $input=array_replace($this->plugin->settings(),$pending['settings']);$input['api_key']='';unset($input['clear_api_key']);
            $clean=call_user_func($this->sanitize,$input);
            if(get_settings_errors(self::OPTION)) $this->notice('تنظیمات قابل اعمال نیست؛ قوانین و وضعیت‌های سفارش را بررسی کنید.',true);
            update_option(self::OPTION,$clean);delete_transient(self::SLUG.'_import_'.get_current_user_id());
            $this->notice('تنظیمات وارد شد. کلید API و ارجاع‌های محلی حفظ شدند.');
        }
        $this->notice('درخواست معتبر نیست.',true);
    }
    private static function fields($task) {
        echo '<input type="hidden" name="action" value="'.self::SLUG.'_tools"><input type="hidden" name="task" value="'.esc_attr($task).'">';wp_nonce_field(self::SLUG.'_tools');
    }
    public static function controls() {
        if(($_GET['setup']??'')==='complete') echo '<p class="tw-notice tw-notice--success" role="status">راه‌اندازی کامل شد و تنظیمات ذخیره شدند.</p>';
        if(($_GET['setup']??'')==='skipped') echo '<p class="tw-notice" role="status">راه‌اندازی رد شد؛ تنظیمات ذخیره‌شده تغییر نکردند. هر زمان می‌توانید دوباره شروع کنید.</p>';
        echo '<div class="tw-tools-links"><a class="tw-button tw-button--secondary" href="'.esc_url(self::url(array('wizard'=>'1'))).'">راه‌اندازی گام‌به‌گام</a><a class="tw-button tw-button--quiet" href="'.esc_url(self::url(array('tools'=>'1'))).'">خروجی / ورود تنظیمات</a></div>';
        if(!self::wizard()) return;
        echo '<div class="tw-wizard" data-wizard data-saved="'.(!empty($_GET['settings-updated']) && !get_settings_errors(self::OPTION) ? 'yes' : 'no').'"><div><h2 tabindex="-1" data-wizard-title>راه‌اندازی افزونه</h2><p>مقادیر فعلی شما نمایش داده می‌شوند. تغییرات فقط در پایان ذخیره می‌شوند.</p></div><div class="tw-wizard-progress" role="status" aria-live="polite"></div><ol class="tw-wizard-steps"></ol><div class="tw-actions"><button type="button" class="tw-button tw-button--quiet" data-wizard-prev>قبلی</button><button type="button" class="tw-button tw-button--primary" data-wizard-next>بعدی</button><button type="button" class="tw-button tw-button--quiet" data-wizard-skip>فعلاً رد کردن</button></div><noscript>برای راه‌اندازی گام‌به‌گام جاوااسکریپت را فعال کنید. فرم عادی تنظیمات همچنان در دسترس است.</noscript></div>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" hidden data-wizard-status>';self::fields('skip');echo '</form>';
    }
    public function render() {
        Tenoweb_Order_Admin_UI::open(false,array());
        $notice=get_transient(self::SLUG.'_notice_'.get_current_user_id());delete_transient(self::SLUG.'_notice_'.get_current_user_id());
        if(is_array($notice)) echo '<p class="tw-notice '.($notice['error'] ? 'tw-notice--error' : 'tw-notice--success').'" role="status">'.esc_html($notice['message']).'</p>';
        echo '<section class="tw-surface"><h2>انتقال تنظیمات</h2><p class="tw-help">کلید API، کاربران، گزارش‌ها، برگه ورود و نشان سایت در فایل خروجی نیستند. ورود فایل، تنظیمات موجود در فایل را جایگزین می‌کند؛ موارد دیگر حفظ می‌شوند. فایل را پیش از اعمال بررسی کنید.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';self::fields('export');echo '<button class="tw-button tw-button--secondary" type="submit">دانلود تنظیمات فعلی JSON</button></form></section>';
        $pending=get_transient(self::SLUG.'_import_'.get_current_user_id());$token=$_GET['preview']??'';
        if(is_array($pending) && is_string($token) && hash_equals($pending['token'],$token)) {
            $current=$this->plugin->settings();$changes=array();foreach($pending['settings'] as $key=>$value) if(!array_key_exists($key,$current) || $current[$key]!==$value)$changes[$key]=$value;
            echo '<section class="tw-surface"><h2>پیش‌نمایش ورود تنظیمات</h2><p>'.count($changes).' بخش تغییر خواهد کرد. فایل برای 15 دقیقه نگهداری می‌شود.</p><div class="tw-table-scroll"><table class="tw-table"><thead><tr><th>تنظیم</th><th>فعلی</th><th>پس از ورود</th></tr></thead><tbody>';
            foreach($changes as $key=>$value) echo '<tr><th scope="row" dir="ltr">'.esc_html($key).'</th><td><pre class="tw-import-value">'.esc_html(wp_json_encode($current[$key]??null,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)).'</pre></td><td><pre class="tw-import-value">'.esc_html(wp_json_encode($value,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)).'</pre></td></tr>';
            echo '</tbody></table></div><p class="tw-note tw-note--warning">اگر ثبت گزارش غیرفعال شود، گزارش‌های قبلی طبق سیاست افزونه پاک می‌شوند. فعال کردن قوانین سفارش، ارسال‌های بعدی را فعال می‌کند. ابتدا نسخه فعلی را دانلود کنید.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';self::fields('import');echo '<input type="hidden" name="token" value="'.esc_attr($token).'"><button type="submit" class="tw-button tw-button--primary">تایید و اعمال تنظیمات</button> <a class="tw-button tw-button--quiet" href="'.esc_url(self::url(array('tools'=>'1'))).'">انصراف</a></form></section>';
        }
        echo '<section class="tw-surface"><h2>ورود فایل تنظیمات</h2><form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'">';self::fields('preview');echo '<div class="tw-field"><label for="tw-import-file">فایل JSON همین افزونه (حداکثر 256 KB)</label><input id="tw-import-file" type="file" name="settings_file" accept=".json,application/json" required></div><button type="submit" class="tw-button tw-button--primary">بررسی و پیش‌نمایش</button></form></section>';Tenoweb_Order_Admin_UI::close();
    }
}
