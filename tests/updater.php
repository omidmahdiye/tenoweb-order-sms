<?php
define('ABSPATH',__DIR__);
define('MINUTE_IN_SECONDS',60); define('HOUR_IN_SECONDS',3600);
$cache=array();$requests=array();$responses=array();$allowed=true;
$actions=array();
function add_action($name,$callback,$priority=10,$args=1) {global $actions;$actions[$name][]=array('callback'=>$callback,'priority'=>$priority);}
function add_filter(...$a) {}
function plugin_basename($file) {return basename(dirname($file)).'/'.basename($file);}
function get_site_transient($key) {global $cache;return $cache[$key]??false;}
function set_site_transient($key,$value,$ttl=0) {global $cache;$cache[$key]=$value;}
function delete_site_transient($key) {global $cache;unset($cache[$key]);}
function current_user_can($cap) {global $allowed;return $allowed;}
function wp_safe_remote_get($url,$args) {global $requests,$responses;$requests[]=array($url,$args);return $responses[$url]??array('code'=>503,'body'=>'');}
function is_wp_error($r) {return false;}
function wp_remote_retrieve_response_code($r) {return $r['code'];}
function wp_remote_retrieve_body($r) {return $r['body'];}
function network_admin_url($path) {return 'https://example.test/wp-admin/'.$path;}
function plugins_url($path,$file) {return 'https://example.test/wp-content/plugins/'.basename(dirname($file)).'/'.$path;}
function esc_url($s) {return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
function esc_attr($s) {return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
function get_file_data($file,$headers) {return array('version'=>'1.0.0','requires'=>'6.5','requires_php'=>'7.4');}
function esc_html($s) {return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
function check($ok,$message) {if(!$ok) throw new RuntimeException($message);}
require dirname(__DIR__).'/includes/updater.php';
$slug='tenoweb-order-sms';$file=dirname(__DIR__).'/'.$slug.'.php';$basename=plugin_basename($file);
$updater=new Tenoweb_Order_SMS_Updater($file);
$repo='https://github.com/omidmahdiye/'.$slug;
$api='https://api.github.com/repos/omidmahdiye/'.$slug.'/releases/latest';
$base=$repo.'/releases/download/v1.3.0/';
$manifest=$base.$slug.'-update.json';$package=$base.$slug.'-1.3.0.zip';
$release=array('tag_name'=>'v1.3.0','draft'=>false,'prerelease'=>false,'body'=>'<script>alert(1)</script>','assets'=>array(
    array('name'=>$slug.'-1.3.0.zip','state'=>'uploaded','browser_download_url'=>$package),
    array('name'=>$slug.'-update.json','state'=>'uploaded','browser_download_url'=>$manifest),
));
$metadata=array('slug'=>$slug,'version'=>'1.3.0','requires'=>'6.5','requires_php'=>'7.4');
$reset=function($r,$m) use($updater,$api,$manifest) {global $responses;$updater->clear_cache();$responses=array($api=>array('code'=>200,'body'=>json_encode($r)),$manifest=>array('code'=>200,'body'=>json_encode($m)));};
$reset($release,$metadata);
check($updater->update('unchanged',array(),'other/other.php',array())==='unchanged' && count($requests)===0,'Other plugins untouched and no network');
$update=$updater->update(false,array('Version'=>'1.2.0'),$basename,array());
check($update['version']==='1.3.0' && $update['package']===$package && $update['requires_php']==='7.4','Valid native update response');
check(!array_key_exists('autoupdate',$update),'Administrator controls automatic updates');
$updater->update(false,array(),$basename,array());check(count($requests)===2,'Metadata cached across requests');
$info=$updater->information(false,'plugin_information',(object)array('slug'=>$slug));
check($info->download_link===$package && strpos($info->sections['changelog'],'<script>')===false,'Details escape remote HTML');
check($updater->information('unchanged','query_plugins',(object)array('slug'=>$slug))==='unchanged','Plugin search not intercepted');
$bad=$release;$bad['prerelease']=true;$reset($bad,$metadata);check(false===$updater->update(false,array(),$basename,array()),'Prerelease ignored');
$bad=$release;$bad['draft']=true;$reset($bad,$metadata);check(false===$updater->update(false,array(),$basename,array()),'Draft ignored');
$bad=$release;$bad['assets'][0]['browser_download_url']='https://evil.example/plugin.zip';$reset($bad,$metadata);check(false===$updater->update(false,array(),$basename,array()),'Foreign package rejected');
$bad=$release;$bad['assets']=array();$reset($bad,$metadata);check(false===$updater->update(false,array(),$basename,array()),'Source archive not used as fallback');
$bad=$metadata;$bad['version']='1.2.0';$reset($release,$bad);check(false===$updater->update(false,array(),$basename,array()),'Mismatched manifest ignored');
$bad=$metadata;$bad['requires_php']=array('bad');$reset($release,$bad);check(false===$updater->update(false,array(),$basename,array()),'Malformed requirements ignored');
$reset($release,$metadata);$responses[$api]=array('code'=>403,'body'=>'{}');$before=count($requests);
check(false===$updater->update(false,array(),$basename,array()),'API rate limit handled');
$updater->update(false,array(),$basename,array());check(count($requests)===$before+1,'Failures negatively cached');
$_GET['force-check']='1';$allowed=false;$updater->manual_check();$updater->update(false,array(),$basename,array());check(count($requests)===$before+1,'Manual check requires capability');
$allowed=true;$updater->manual_check();$responses[$api]=array('code'=>200,'body'=>json_encode($release));
check(is_array($updater->update(false,array(),$basename,array())),'Check again refreshes cache');
foreach($requests as $request) check(!isset($request[1]['headers']['Authorization']) && !isset($request[1]['headers']['X-API-KEY']),'No private credentials sent');
echo "Native updater metadata, cache, release validation, details and failure handling passed.\n";

// Reproduce a force-check with core's recent-check throttle still populated.
$reset($release,$metadata);
$cached_update=(object)array('last_checked'=>time(),'response'=>array('other/plugin.php'=>(object)array('new_version'=>'9.0.0')));
$cache['update_plugins']=$cached_update;
$cache_key='tenoweb_order_sms_release';
$cache[$cache_key]=array('version'=>'1.2.1');
$before=count($requests);
$seen=false;
$core=function() use(&$seen,$updater,$basename) {
    global $cache;
    if(time()-$cache['update_plugins']->last_checked<60) return;
    $result=$updater->update(false,array('Version'=>'1.2.1'),$basename,array());
    $seen=is_array($result) && $result['version']==='1.3.0';
};
$hook=$actions['load-update-core.php'];
check($hook[0]['priority']<10,'Manual invalidation runs before the core update check');
$hook[]=array('callback'=>$core,'priority'=>10);
usort($hook,function($a,$b){return $a['priority']<=>$b['priority'];});
foreach($hook as $entry)call_user_func($entry['callback']);
check($seen && count($requests)===$before+2,'One Check again request refreshes stale release metadata despite a recent WP check');
check(isset($cache['update_plugins']->response['other/plugin.php']),'Unrelated plugin update results preserved');
$cache['update_plugins']->last_checked=12345;
$allowed=false;$updater->manual_check();
check($cache['update_plugins']->last_checked===12345,'Unauthorized request cannot reset core throttle');
$allowed=true;unset($_GET['force-check']);$updater->manual_check();
check($cache['update_plugins']->last_checked===12345,'Ordinary Updates page load does not reset core throttle');
echo "Force-check hook order, core throttle, permissions and preserved updates passed.\n";

$details=$updater->information(false,'plugin_information',(object)array('slug'=>$slug));
check(strpos($details->banners['high'],'https://example.test/')===0,'Banners served from installed plugin');
check(strpos($details->sections['screenshots'],'screenshot-1.png')!==false,'Screenshots available');
$updater->clear_cache();$responses=array();
$offline=$updater->information(false,'plugin_information',(object)array('slug'=>$slug));
check($offline->version==='1.0.0' && $offline->download_link==='' && isset($offline->banners['low']), 'Local details available during release outage without unsafe download fallback');
echo "Local banners, screenshots and offline details passed.\n";

foreach(array('banner-772x250.png'=>array(772,250),'banner-1544x500.png'=>array(1544,500),'icon-128x128.png'=>array(128,128),'icon-256x256.png'=>array(256,256)) as $asset=>$size) {
    $actual=getimagesize(dirname(__DIR__).'/assets/media/'.$asset);
    check($actual && $actual[0]===$size[0] && $actual[1]===$size[1], 'Valid packaged image dimensions: '.$asset);
}

$allowed=true;
$links=$updater->details_link(array(),$basename);
check(count($links)===1 && strpos($links[0],'plugin-information')!==false,'Details accessible without update results');
check($updater->details_link($links,$basename)===$links,'No duplicate core details link');
$allowed=false;check($updater->details_link(array(),$basename)===array(),'Details link respects permissions');
