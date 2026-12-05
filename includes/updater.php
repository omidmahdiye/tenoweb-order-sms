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
            'url' => $this->repository.'/releases/tag/'.$release['tag_name'],
            'package' => $wanted[$this->slug.'-'.$version.'.zip'],
            'requires' => $metadata['requires'],
            'requires_php' => $metadata['requires_php'],
            'notes' => isset($release['body']) && is_string($release['body']) ? $release['body'] : '',
        );
        if(isset($metadata['tested']) && is_string($metadata['tested']) && preg_match('/^[0-9]+\.[0-9]+(?:\.[0-9]+)?$/D', $metadata['tested'])) $data['tested'] = $metadata['tested'];
        set_site_transient($this->cache_key, $data, 6 * HOUR_IN_SECONDS);
        return $data;
    }

    public function update($update, $plugin_data, $plugin_file, $locales) {
        if($plugin_file !== plugin_basename($this->file)) return $update;
        $release = $this->release();
        if(!$release) return $update;
        unset($release['notes']);
        // Core compares the installed version, renders the notice, and installs the ZIP.
        return $release;
    }

    public function information($result, $action, $args) {
        if($action !== 'plugin_information' || !is_object($args) || ($args->slug ?? '') !== $this->slug) return $result;
        $release = $this->release();
        if(!$release) return $result;
        $info = array(
            'name' => 'Tenoweb Order SMS for WooCommerce',
            'slug' => $this->slug,
            'version' => $release['version'],
            'author' => 'Tenoweb',
            'homepage' => $this->repository,
            'requires' => $release['requires'],
            'requires_php' => $release['requires_php'],
            'download_link' => $release['package'],
            'sections' => array(
                'description' => '<p>'.esc_html('Tenoweb Order SMS for WooCommerce — releases and documentation on GitHub.').'</p>',
                'changelog' => '<pre style="white-space:pre-wrap">'.esc_html($release['notes']).'</pre>',
            ),
        );
        if(isset($release['tested'])) $info['tested'] = $release['tested'];
        return (object) $info;
    }
}
