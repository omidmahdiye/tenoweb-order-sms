<?php
/** Self-contained Tenoweb admin components; no WordPress presentation classes. */
defined('ABSPATH') || exit;

final class Tenoweb_Order_Admin_UI {
    const KIND = 'order';
    const SLUG = 'tenoweb_order_admin';
    const OPTION = 'tenoweb_order_sms_settings';

    public static function register($key_callback) {
        static $registered=false;
        if($registered) return;
        $registered=true;
        add_action('wp_ajax_'.self::SLUG.'_connection',function() use($key_callback) {
            if(!current_user_can('manage_woocommerce')) wp_send_json_error(array('message'=>'اجازه بررسی اتصال را ندارید.'),403);
            check_ajax_referer(self::SLUG.'_connection','nonce');
            $key=call_user_func($key_callback);
            if(!$key) wp_send_json_error(array('message'=>'ابتدا کلید API را وارد و ذخیره کنید.'),400);
            $cache_key='tenoweb_connection_'.substr(hash('sha256',$key),0,16);
            $cached=get_transient($cache_key);
            if(is_array($cached)) wp_send_json_success($cached);
            $response=wp_remote_get('https://api.sms.ir/v1/credit',array('timeout'=>10,'redirection'=>0,'limit_response_size'=>65536,'headers'=>array('X-API-KEY'=>$key,'Accept'=>'application/json')));
            if(is_wp_error($response)) wp_send_json_error(array('message'=>'ارتباط با SMS.ir برقرار نشد. اتصال اینترنت سرور را بررسی و دوباره تلاش کنید.'),502);
            $body=json_decode(wp_remote_retrieve_body($response),true);
            if(wp_remote_retrieve_response_code($response)!==200 || !is_array($body) || (int)($body['status']??0)!==1 || !is_numeric($body['data']??null)) {
                wp_send_json_error(array('message'=>'کلید یا دسترسی پنل تایید نشد. کلید ذخیره‌شده و محدودیت IP را در SMS.ir بررسی کنید.'),502);
            }
            $data=array('message'=>'اتصال تایید شد.','credit'=>number_format((float)$body['data'],0,'.',','),'checked_at'=>current_time('mysql'));
            set_transient($cache_key,$data,30);
            set_transient('tenoweb_sms_credit',array('value'=>$body['data']),300);
            wp_send_json_success($data);
        });
    }

    public static function icon($name) {
        $paths=array(
            'connection'=>'<path d="M8 3v5m8-5v5M6 8h12v3a6 6 0 0 1-6 6v4m-6-10a6 6 0 0 0 6 6"/>',
            'login'=>'<rect x="6" y="2" width="12" height="20" rx="3"/><path d="M10 5h4m-3 14h2M3 12h10m-3-3 3 3-3 3"/>',
            'rules'=>'<path d="M4 5h10M4 12h16M4 19h10"/><circle cx="18" cy="5" r="2"/><circle cx="18" cy="19" r="2"/>',
            'security'=>'<path d="m12 2 8 4v6c0 5-8 10-8 10S4 17 4 12V6l8-4Z"/><path d="m8 12 3 3 5-6"/>',
            'preferences'=>'<path d="M3 6h18M3 12h18M3 18h18"/><circle cx="8" cy="6" r="2"/><circle cx="16" cy="12" r="2"/><circle cx="9" cy="18" r="2"/>',
            'logs'=>'<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 7h8M8 12h8M8 17h4"/>',
            'guide'=>'<circle cx="12" cy="12" r="9"/><path d="M9 9a3 3 0 0 1 6 0c0 2-3 2-3 5m0 3h.01"/>',
            'arrow'=>'<path d="m14 7-5 5 5 5"/>',
        );
        return '<svg class="tw-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.($paths[$name]??$paths['preferences']).'</svg>';
    }

    public static function together() { return class_exists(self::KIND==='mobile' ? 'Tenoweb_Order_SMS' : 'Tenoweb_Mobile_Login'); }
    public static function page_url($logs=false) { return admin_url('admin.php?page='.(self::KIND==='mobile' ? 'tenoweb-mobile' : 'tenoweb-order-sms').($logs ? '&tab=logs' : '')); }
    public static function title() { return self::KIND==='mobile' ? 'ورود با موبایل' : 'پیامک سفارش‌ها'; }
    public static function navigation() {
        return self::KIND==='mobile' ? array('connection'=>'اتصال پیامکی','login'=>'تجربه ورود','security'=>'امنیت و محدودیت‌ها','preferences'=>'تنظیمات تکمیلی','guide'=>'راهنما') : array('rules'=>'قوانین ارسال','connection'=>'اتصال و دریافت‌کنندگان','preferences'=>'تنظیمات گزارش','guide'=>'راهنما');
    }

    public static function open($logs,$stats) {
        $first=self::KIND==='mobile' ? 'connection' : 'rules';
        echo '<div class="tw-app '.(self::KIND==='mobile' ? 'tenoweb-otp' : 'tenoweb-os').'" dir="rtl" data-default-panel="'.$first.'" data-product="'.self::KIND.'">';
        echo '<header class="tw-masthead"><a class="tw-brand" href="'.esc_url(self::page_url()).'"><span class="tw-brand-mark" aria-hidden="true"><i></i><i></i><i></i></span><span>tenoweb<span class="tw-brand-caption">مدیریت ارتباط با مشتری</span></span></a><span class="tw-provider">Tenoweb | SMS.ir</span></header>';
        echo '<div class="tw-product-bar"><nav aria-label="افزونه‌های Tenoweb"><a class="is-current" aria-current="page" href="'.esc_url(self::page_url()).'">'.self::icon(self::KIND==='mobile' ? 'login' : 'rules').esc_html(self::title()).'</a>';
        if(self::together()) echo '<a href="'.esc_url(admin_url('admin.php?page='.(self::KIND==='mobile' ? 'tenoweb-order-sms' : 'tenoweb-mobile'))).'">'.self::icon(self::KIND==='mobile' ? 'rules' : 'login').(self::KIND==='mobile' ? 'پیامک سفارش‌ها' : 'ورود با موبایل').'</a>';
        echo '</nav><span class="tw-mode">'.(self::together() ? 'دو افزونه، یک اتصال پیامکی' : 'پنل مستقل').'</span></div>';
        echo '<div class="tw-workspace"><aside class="tw-rail"><span class="tw-rail-label">مدیریت افزونه</span><nav aria-label="بخش‌های پنل">';
        foreach(self::navigation() as $id=>$label) echo '<a href="'.esc_url(self::page_url().'#'.$id).'" '.(!$logs ? 'data-panel-link="'.$id.'"' : '').' class="tw-rail-link '.(!$logs && $id===$first ? 'is-current' : '').'">'.self::icon($id).'<span>'.esc_html($label).'</span></a>';
        echo '<a class="tw-rail-link '.($logs ? 'is-current' : '').'" '.($logs ? 'aria-current="page"' : '').' href="'.esc_url(self::page_url(true)).'">'.self::icon('logs').'<span>گزارش فعالیت</span></a></nav><div class="tw-rail-note">'.self::icon('security').'<strong>اطلاعات شما، در سایت شما</strong><p>شماره‌ها در گزارش ماسک می‌شوند. کد ورود و کلید API در خروجی گزارش نیستند.</p></div></aside>';
        echo '<div class="tw-main"><div class="tw-page-heading"><div><p class="tw-breadcrumb">'.esc_html(self::title()).' / مدیریت</p><h1>'.($logs ? 'گزارش فعالیت' : (self::KIND==='mobile' ? 'ورودی ساده‌تر برای مشتریان' : 'هر سفارش، یک ارتباط به‌موقع')).'</h1><p>'.($logs ? 'رویدادها را بررسی کنید، نتیجه را پیدا کنید و خروجی بگیرید.' : (self::KIND==='mobile' ? 'از اتصال پیامکی تا تجربه ورود، همه‌چیز را اینجا تنظیم کنید.' : 'مشخص کنید در هر مرحله از سفارش، چه کسی پیامک دریافت کند.')).'</p></div><a class="tw-button tw-button--quiet" href="'.esc_url(self::page_url(!$logs)).'">'.self::icon($logs ? 'preferences' : 'logs').($logs ? 'بازگشت به تنظیمات' : 'مشاهده گزارش').'</a></div>';
        self::notices();
        echo '<div class="tw-summary" aria-label="خلاصه وضعیت">';
        foreach($stats as $stat) echo '<div><span>'.esc_html($stat[0]).'</span><strong class="'.esc_attr($stat[2]??'').'">'.esc_html($stat[1]).'</strong></div>';
        echo '</div>';
    }

    public static function notices() {
        $errors=function_exists('get_settings_errors') ? get_settings_errors(self::OPTION) : array();
        foreach($errors as $error) echo '<div class="tw-notice tw-notice--error" role="alert">'.esc_html($error['message']).'</div>';
        if(!$errors && !empty($_GET['settings-updated'])) echo '<div class="tw-notice tw-notice--success" role="status">تنظیمات ذخیره شد.</div>';
        if(!empty($_GET['cleared']) || isset($_POST['tenoweb_clear'])) echo '<div class="tw-notice tw-notice--success" role="status">گزارش‌ها پاک شدند.</div>';
    }

    public static function panel($id,$title,$description) {
        echo '<section class="tw-panel" data-panel="'.esc_attr($id).'" id="tw-panel-'.esc_attr($id).'"><div class="tw-section-heading"><span class="tw-section-icon">'.self::icon($id).'</span><div><h2>'.esc_html($title).'</h2><p>'.esc_html($description).'</p></div></div>';
    }

    public static function connection($s) {
        $mobile=self::KIND==='mobile';$id=$mobile ? 'tenoweb-api_key' : 'tenoweb-os-api-key';
        $managed=defined('TENOWEB_SMS_API_KEY');
        echo '<div class="tw-connection"><div class="tw-connection-brand"><span class="tw-service-mark">sms<span>.ir</span></span><span class="tw-pill '.(!empty($s['api_key']) ? 'tw-pill--success' : 'tw-pill--warning').'">'.($managed ? 'مدیریت‌شده در سرور' : (!empty($s['api_key']) ? 'کلید ذخیره شده' : 'نیاز به راه‌اندازی')).'</span></div><p class="tw-help">'.(self::together() ? 'کلید مشترک برای هر دو افزونه استفاده می‌شود. تغییر آن روی هر دو اثر دارد.' : 'کلید API پنل SMS.ir را وارد کنید. برای استفاده از این افزونه، افزونه دیگری نیاز نیست.').'</p>';
        echo '<div class="tw-field"><label for="'.$id.'">کلید API'.(self::together() ? ' مشترک' : '').'</label><div class="tw-input-action"><input id="'.$id.'" data-api-input name="'.self::OPTION.'[api_key]" type="password" dir="ltr" value="" autocomplete="new-password" '.($managed ? 'disabled' : '').' placeholder="'.(!empty($s['api_key']) ? 'برای حفظ کلید ذخیره‌شده، خالی بگذارید' : 'کلید API خود را وارد کنید').'" aria-describedby="tw-key-help"><button type="button" class="tw-button tw-button--quiet '.($mobile ? 'tenoweb-otp-reveal' : 'tenoweb-os-reveal').'" aria-controls="'.$id.'" aria-pressed="false" '.($managed ? 'disabled' : '').'>نمایش</button></div><p class="tw-help" id="tw-key-help">'.($managed ? 'کلید از تنظیمات سرور خوانده می‌شود و در این صفحه قابل تغییر نیست.' : 'کلید ذخیره‌شده نمایش داده نمی‌شود. تنها کلیدی که تایپ می‌کنید قابل مشاهده است.').'</p></div>';
        echo '<div class="tw-connection-actions"><button class="tw-button tw-button--secondary" type="button" data-check-connection '.(empty($s['api_key']) ? 'disabled' : '').'>'.self::icon('connection').'بررسی اتصال</button><span class="tw-help">از کلید ذخیره‌شده استفاده می‌کند؛ پیامکی ارسال نمی‌شود.</span></div><div class="tw-connection-result" data-connection-result role="status" aria-live="polite"></div>';
        echo '<details class="tw-danger-details"><summary>حذف کلید ذخیره‌شده</summary><label class="tw-check '.($mobile ? 'tenoweb-otp-clear-key' : '').'"><input type="checkbox" name="'.self::OPTION.'[clear_api_key]" value="1" '.($managed ? 'disabled' : '').'><span>با ذخیره تنظیمات، کلید پیامکی حذف شود.</span></label><p class="tw-help">'.(self::together() ? 'ارسال پیامک در هر دو افزونه متوقف خواهد شد.' : 'تا ورود کلید جدید، ارسال پیامک متوقف خواهد شد.').'</p></details></div>';
    }

    public static function save_bar($class,$status_id='') {
        echo '<div class="tw-savebar '.esc_attr($class).'"><div><span class="tw-save-dot" aria-hidden="true"></span><span '.($status_id ? 'id="'.esc_attr($status_id).'"' : 'class="tenoweb-os-save-message"').' role="status" data-save-message>تنظیمات فعلی ذخیره شده است.</span></div><div class="tw-actions"><button class="tw-button tw-button--quiet" type="button" data-discard>لغو تغییرات</button><button class="tw-button tw-button--primary" type="submit" name="submit" '.(self::KIND==='order' ? 'disabled' : '').'>ذخیره تغییرات</button></div></div>';
    }

    public static function close() {
        echo '</div></div><footer class="tw-footer"><span>Tenoweb · مدیریت ارتباط با مشتری</span><span>ساخته‌شده برای ووکامرس</span></footer><dialog class="tw-dialog" aria-labelledby="tw-dialog-title"><form method="dialog"><span class="tw-dialog-symbol">!</span><h2 id="tw-dialog-title">تایید تغییر</h2><p data-dialog-message></p><div class="tw-actions"><button class="tw-button tw-button--quiet" value="cancel" autofocus>انصراف</button><button class="tw-button tw-button--danger" value="confirm">تایید و ادامه</button></div></form></dialog></div>';
    }
}
