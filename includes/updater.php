<?php
/** Native WordPress update metadata for this plugin's public GitHub releases. */
defined('ABSPATH') || exit;

final class Tenoweb_Order_SMS_Updater {
    private $file;
    private $slug = 'tenoweb-order-sms';
    private $repository = 'https://github.com/omidmahdiye/tenoweb-order-sms';
    private $cache_key = 'tenoweb_order_sms_release';

    public function __construct($file) {
        $this->file = $file;
        add_filter('update_plugins_github.com', array($this, 'update'), 10, 4);
        add_filter('plugins_api', array($this, 'information'), 10, 3);
        add_filter('plugin_row_meta', array($this, 'details_link'), 10, 2);
        // Core checks plugins at priority 10; invalidate both caches before it runs.
        add_action('load-update-core.php', array($this, 'manual_check'), 1);
        add_action('upgrader_process_complete', array($this, 'clear_cache'), 10, 0);
    }

    public function clear_cache() {
        delete_site_transient($this->cache_key);
    }

    public function manual_check() {
        if(empty($_GET['force-check']) || !current_user_can('update_plugins')) return;
        $this->clear_cache();
        // Clearing only our release cache leaves core's recent-check throttle intact.
        // Preserve other plugins' results while allowing core to refresh this request.
        $updates = get_site_transient('update_plugins');
        if(is_object($updates)) {
            $updates->last_checked = 0;
            set_site_transient('update_plugins', $updates);
        }
    }

    private function json($url) {
        $response = wp_safe_remote_get($url, array(
            'timeout' => 10,
            'redirection' => 3,
            'limit_response_size' => 262144,
            'headers' => array('Accept' => 'application/json'),
            'user-agent' => 'Tenoweb-Plugin-Updater',
        ));
        if(is_wp_error($response) || 200 !== wp_remote_retrieve_response_code($response)) return false;
        $data = json_decode(wp_remote_retrieve_body($response), true);
        return is_array($data) ? $data : false;
    }

    private function release() {
        $cached = get_site_transient($this->cache_key);
        if(false !== $cached) return is_array($cached) && isset($cached['version']) ? $cached : false;
        // Negative caching avoids repeated requests during outages and rate limiting.
        set_site_transient($this->cache_key, array(), 15 * MINUTE_IN_SECONDS);
        $release = $this->json('https://api.github.com/repos/omidmahdiye/'.$this->slug.'/releases/latest');
        if(!$release || !empty($release['draft']) || !empty($release['prerelease']) ||
            !isset($release['tag_name']) || !is_string($release['tag_name']) ||
            !preg_match('/^v?([0-9]+\.[0-9]+\.[0-9]+)$/D', $release['tag_name'], $match)) return false;
        $version = $match[1];
        $base = $this->repository.'/releases/download/'.$release['tag_name'].'/';
        $wanted = array($this->slug.'-'.$version.'.zip' => '', $this->slug.'-update.json' => '');
        if(!isset($release['assets']) || !is_array($release['assets'])) return false;
        foreach($release['assets'] as $asset) {
            if(!is_array($asset) || !isset($asset['name']) || !is_string($asset['name']) || !array_key_exists($asset['name'], $wanted)) continue;
            // Only exact release asset paths in this repository can become packages.
            if(($asset['state'] ?? '') === 'uploaded' && ($asset['browser_download_url'] ?? '') === $base.$asset['name']) {
                $wanted[$asset['name']] = $asset['browser_download_url'];
            }
        }
        if(in_array('', $wanted, true)) return false;
        $metadata = $this->json($wanted[$this->slug.'-update.json']);
        if(!$metadata || ($metadata['version'] ?? '') !== $version || ($metadata['slug'] ?? '') !== $this->slug) return false;
        foreach(array('requires', 'requires_php') as $field) {
            if(!isset($metadata[$field]) || !is_string($metadata[$field]) || !preg_match('/^[0-9]+\.[0-9]+(?:\.[0-9]+)?$/D', $metadata[$field])) return false;
        }
        $data = array(
            'id' => $this->repository,
            'slug' => $this->slug,
            'version' => $version,
            'url' => 'https://tenoweb.com/',
            'package' => $wanted[$this->slug.'-'.$version.'.zip'],
            'requires' => $metadata['requires'],
            'requires_php' => $metadata['requires_php'],
            'notes' => isset($release['body']) && is_string($release['body']) ? $release['body'] : '',
        );
        if(isset($metadata['tested']) && is_string($metadata['tested']) && preg_match('/^[0-9]+\.[0-9]+(?:\.[0-9]+)?$/D', $metadata['tested'])) $data['tested'] = $metadata['tested'];
        set_site_transient($this->cache_key, $data, 6 * HOUR_IN_SECONDS);
        return $data;
    }

    public function details_link($links, $file) {
        if($file !== plugin_basename($this->file) || !current_user_can('install_plugins')) return $links;
        foreach($links as $link) if(strpos($link, 'plugin-information') !== false && strpos($link, $this->slug) !== false) return $links;
        $url = network_admin_url('plugin-install.php?tab=plugin-information&plugin='.$this->slug.'&TB_iframe=true&width=600&height=550');
        $links[] = '<a class="thickbox open-plugin-details-modal" href="'.esc_url($url).'">نمایش جزئیات</a>';
        return $links;
    }

    private function media() {
        $base = plugins_url('assets/media/', $this->file);
        return array(
            'icons' => array('1x' => $base.'icon-128x128.png', '2x' => $base.'icon-256x256.png'),
            'banners' => array('low' => $base.'banner-772x250.png', 'high' => $base.'banner-1544x500.png'),
        );
    }

    private function screenshots() {
        $captions = array('قوانین پیامک سفارش‌ها','راه‌اندازی اتصال پیامکی','پنل در حالت تیره');
        $html = '<ol>';
        foreach($captions as $index => $caption) {
            $url = plugins_url('assets/media/screenshot-'.($index + 1).'.png', $this->file);
            $html .= '<li><a href="'.esc_url($url).'" target="_blank"><img src="'.esc_url($url).'" alt="'.esc_attr($caption).'"></a><p>'.esc_html($caption).'</p></li>';
        }
        return $html.'</ol>';
    }

    public function update($update, $plugin_data, $plugin_file, $locales) {
        if($plugin_file !== plugin_basename($this->file)) return $update;
        $release = $this->release();
        if(!$release) return $update;
        unset($release['notes']);
        $release = array_merge($release, $this->media());
        // Core compares the installed version, renders the notice, and installs the ZIP.
        return $release;
    }

    public function information($result, $action, $args) {
        if($action !== 'plugin_information' || !is_object($args) || ($args->slug ?? '') !== $this->slug) return $result;
        $release = $this->release();
        if(!$release) {
            $headers = get_file_data($this->file, array('version'=>'Version','requires'=>'Requires at least','requires_php'=>'Requires PHP'));
            $release = array_merge($headers, array('package'=>'','notes'=>''));
        }
        $media = $this->media();
        $info = array(
            'name' => 'پیامک سفارشات تنو',
            'slug' => $this->slug,
            'version' => $release['version'],
            'author' => '<a href="https://tenoweb.com/">Tenoweb</a>',
            'homepage' => 'https://tenoweb.com/',
            'requires' => $release['requires'],
            'requires_php' => $release['requires_php'],
            'download_link' => $release['package'],
            'banners' => $media['banners'],
            'icons' => $media['icons'],
            'external' => true,
            'sections' => array(
                'description' => '<p>'.esc_html('ارسال پیامک وضعیت سفارش به مشتری و مدیر فروشگاه. برای ووکامرس و SMS.ir.').'</p>',
                'installation' => '<ol><li>ووکامرس و افزونه را فعال کنید.</li><li>کلید SMS.ir و شماره مدیر را ذخیره کنید.</li><li>قالب و گیرندگان هر وضعیت سفارش را مشخص کنید.</li><li>پیش‌نمایش را بررسی و قوانین موردنظر را فعال کنید.</li></ol>',
                'faq' => '<h3>ووکامرس لازم است؟</h3><p>بله. این افزونه پیامک وضعیت سفارش‌های ووکامرس را ارسال می‌کند.</p><h3>افزونه ورود پیامکی لازم است؟</h3><p>خیر. هر افزونه مستقل است؛ در صورت استفاده همزمان، کلید SMS.ir مشترک است.</p><h3>پیش‌نمایش پیامک ارسال می‌کند؟</h3><p>خیر. پیش‌نمایش فقط برای بررسی متن و پارامترهاست.</p>',
                'screenshots' => $this->screenshots(),
                'changelog' => '<pre style="white-space:pre-wrap">'.esc_html($release['notes']).'</pre>',
            ),
        );
        if(isset($release['tested'])) $info['tested'] = $release['tested'];
        return (object) $info;
    }
}
