<?php
defined('ABSPATH') || exit;
final class Tenoweb_Order_SMS_Variables {
    public static function labels() {
        $groups=array(
            'سفارش'=>array('order_number'=>'شماره سفارش','order_id'=>'شناسه داخلی سفارش','order_status'=>'نام وضعیت سفارش','order_status_slug'=>'کد وضعیت سفارش','previous_status'=>'وضعیت قبلی','order_total'=>'مبلغ کل سفارش','order_subtotal'=>'جمع مبلغ کالاها','order_discount'=>'مبلغ تخفیف','order_shipping'=>'هزینه ارسال','order_tax'=>'مالیات','order_currency'=>'واحد پول','payment_method'=>'کد روش پرداخت','payment_title'=>'نام روش پرداخت','shipping_method'=>'روش ارسال','customer_note'=>'یادداشت مشتری','items'=>'نام کالاها و تعداد','item_count'=>'تعداد کالاها'),
            'مشتری'=>array('customer_first_name'=>'نام مشتری','customer_last_name'=>'نام خانوادگی مشتری','customer_name'=>'نام کامل مشتری','customer_phone'=>'موبایل مشتری','customer_email'=>'ایمیل مشتری','customer_id'=>'شناسه مشتری','user_login'=>'نام کاربری','user_display_name'=>'نام نمایشی حساب','user_email'=>'ایمیل حساب کاربری'),
            'تاریخ و ساعت'=>array('order_date'=>'تاریخ سفارش','order_time'=>'ساعت سفارش','order_datetime'=>'تاریخ و ساعت سفارش','paid_date'=>'تاریخ و ساعت پرداخت','completed_date'=>'تاریخ و ساعت تکمیل سفارش','date'=>'تاریخ امروز','time'=>'ساعت فعلی','datetime'=>'تاریخ و ساعت فعلی','timestamp'=>'زمان یونیکس'),
            'سایت'=>array('site_name'=>'نام سایت','site_url'=>'آدرس سایت','site_description'=>'توضیحات سایت')
        );
        $address=array('first_name'=>'نام','last_name'=>'نام خانوادگی','company'=>'شرکت','address_1'=>'آدرس','address_2'=>'ادامه آدرس','city'=>'شهر','state'=>'استان','postcode'=>'کد پستی','country'=>'کشور');
        foreach(array('billing'=>'صورتحساب','shipping'=>'گیرنده') as $prefix=>$title) {
            foreach($address as $key=>$label) $groups['نشانی '.$title][$prefix.'_'.$key]=$label.' '.$title;
        }
        $groups['نشانی صورتحساب']['billing_email']='ایمیل صورتحساب';
        $groups['نشانی صورتحساب']['billing_phone']='موبایل صورتحساب';
        return $groups;
    }
    public static function expression($value) {
        $value=trim($value);
        $aliases=array('billing_firstname'=>'billing_first_name','billing_lastname'=>'billing_last_name','orderid'=>'order_number');
        $key=trim($value,'{}');
        if(isset($aliases[strtolower($key)])) return '{'.$aliases[strtolower($key)].'}';
        if(in_array($value,self::catalog(),true)) return '{'.$value.'}';
        return $value;
    }
    public static function sample($text,$parameters,$context,$order) {
        $values=array(); foreach($parameters as $parameter) $values[strtolower($parameter['name'])]=$parameter['value'];
        $error=false;
        $text=preg_replace_callback('/#([a-zA-Z0-9_]+)#/',function($m) use($values,&$error) {
            if(!array_key_exists(strtolower($m[1]),$values)) { $error=true; return $m[0]; }
            return $values[strtolower($m[1])];
        },$text);
        if($error) return new WP_Error('sample','برای همه بخش‌های متغیر متن، یک فیلد انتخاب کنید.');
        return self::render($text,$context,$order);
    }
    public static function clean($value) { return trim(html_entity_decode(wp_strip_all_tags((string)$value),ENT_QUOTES,'UTF-8')); }
    public static function catalog() {
        return array('order_id','order_number','order_status','order_status_slug','previous_status','order_total','order_subtotal','order_discount','order_shipping','order_tax','order_currency','payment_method','payment_title','shipping_method','customer_note','items','item_count','order_date','order_time','order_datetime','paid_date','completed_date','customer_id','customer_name','customer_first_name','customer_last_name','customer_email','customer_phone','user_login','user_display_name','user_email','site_name','site_url','site_description','date','time','datetime','timestamp','billing_first_name','billing_last_name','billing_company','billing_address_1','billing_address_2','billing_city','billing_state','billing_postcode','billing_country','billing_email','billing_phone','shipping_first_name','shipping_last_name','shipping_company','shipping_address_1','shipping_address_2','shipping_city','shipping_state','shipping_postcode','shipping_country');
    }
    public static function context($order,$from,$to) {
        $user=$order->get_user(); $created=$order->get_date_created();
        $data=array('order_id'=>$order->get_id(),'order_number'=>$order->get_order_number(),'order_status'=>wc_get_order_status_name($to),'order_status_slug'=>$to,'previous_status'=>$from,'order_total'=>$order->get_total(),'order_subtotal'=>$order->get_subtotal(),'order_discount'=>$order->get_discount_total(),'order_shipping'=>$order->get_shipping_total(),'order_tax'=>$order->get_total_tax(),'order_currency'=>$order->get_currency(),'payment_method'=>$order->get_payment_method(),'payment_title'=>$order->get_payment_method_title(),'shipping_method'=>$order->get_shipping_method(),'customer_note'=>$order->get_customer_note(),'item_count'=>$order->get_item_count(),'customer_id'=>$order->get_customer_id(),'customer_name'=>trim($order->get_billing_first_name().' '.$order->get_billing_last_name()),'customer_first_name'=>$order->get_billing_first_name(),'customer_last_name'=>$order->get_billing_last_name(),'customer_email'=>$order->get_billing_email(),'customer_phone'=>$order->get_billing_phone(),'user_login'=>$user ? $user->user_login : '', 'user_display_name'=>$user ? $user->display_name : '', 'user_email'=>$user ? $user->user_email : '', 'site_name'=>get_bloginfo('name'),'site_description'=>get_bloginfo('description'),'site_url'=>home_url('/'),'date'=>wp_date('Y-m-d'),'time'=>wp_date('H:i:s'),'datetime'=>wp_date('Y-m-d H:i:s'),'timestamp'=>time());
        foreach(array('order_date'=>'Y-m-d','order_time'=>'H:i:s','order_datetime'=>'Y-m-d H:i:s') as $key=>$format) $data[$key]=$created ? wp_date($format,$created->getTimestamp()) : '';
        foreach(array('paid_date'=>$order->get_date_paid(),'completed_date'=>$order->get_date_completed()) as $key=>$date) $data[$key]=$date ? wp_date('Y-m-d H:i:s',$date->getTimestamp()) : '';
        foreach(array('billing','shipping') as $type) foreach($order->get_address($type) as $key=>$value) if(is_scalar($value)) $data[$type.'_'.$key]=$value;
        $items=array(); foreach($order->get_items() as $item) $items[]=$item->get_name().' × '.$item->get_quantity();
        $data['items']=implode('، ',$items);
        return apply_filters('tenoweb_order_sms_variables',$data,$order,$from,$to);
    }
    public static function render($text,$context,$order) {
        $error='';
        $value=preg_replace_callback('/\{([^{}]+)\}/u',function($match) use($context,$order,&$error) {
            $token=$match[1];
            if(array_key_exists($token,$context)) return self::clean($context[$token]);
            if(preg_match('/^(order_meta|user_meta):([a-zA-Z0-9_\-]+)$/D',$token,$m)) {
                // Explicitly configured metadata only; block common authentication/secret fields.
                if(preg_match('/pass|secret|token|session|capabilit|user_level|api.?key|order_key|application_password/i',$m[2])) { $error='Protected metadata: '.$m[2]; return ''; }
                $value=$m[1]==='order_meta' ? $order->get_meta($m[2],true) : ($order->get_customer_id() ? get_user_meta($order->get_customer_id(),$m[2],true) : '');
                if(!is_scalar($value) && $value!==null) { $error='Metadata must be a scalar: '.$m[2]; return ''; }
                return self::clean($value);
            }
            $error='Unknown variable: '.$token; return '';
        },$text);
        return $error ? new WP_Error('variable',$error) : self::clean($value);
    }
    public static function parameters($rows,$context,$order) {
        $result=array(); $seen=array();
        if(!is_array($rows) || count($rows)>10) return new WP_Error('parameter','At most 10 parameters are supported.');
        foreach($rows as $row) {
            if(!is_array($row) || (isset($row['name']) && !is_string($row['name'])) || (isset($row['value']) && !is_string($row['value']))) return new WP_Error('parameter','Invalid parameter.');
            $name=trim($row['name']??'');
            if(!preg_match('/^[a-zA-Z0-9_]+$/D',$name) || isset($seen[strtolower($name)])) return new WP_Error('parameter','نام بخش‌های متغیر باید یکتا و مطابق قالب SMS.ir باشد.');
            $seen[strtolower($name)]=true;
            $value=self::render(self::expression($row['value']??''),$context,$order);
            if(is_wp_error($value)) return $value;
            $count=preg_match_all('/./us',$value,$unused);
            if($count===false || $count>25 || $value==='') return new WP_Error('length','مقدار بخش '.$name.' باید بین ۱ تا ۲۵ کاراکتر باشد. اطلاعات کوتاه‌تری انتخاب کنید و دوباره پیش‌نمایش بگیرید.');
            $result[]=array('name'=>$name,'value'=>$value);
        }
        return $result;
    }
}
