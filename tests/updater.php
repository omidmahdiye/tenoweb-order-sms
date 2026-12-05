<?php
define('ABSPATH',__DIR__);
define('MINUTE_IN_SECONDS',60); define('HOUR_IN_SECONDS',3600);
$cache=array();$requests=array();$responses=array();$allowed=true;
function add_action(...$a) {} function add_filter(...$a) {}
function plugin_basename($file) {return basename(dirname($file)).'/'.basename($file);}
function get_site_transient($key) {global $cache;return $cache[$key]??false;}
function set_site_transient($key,$value,$ttl) {global $cache;$cache[$key]=$value;}
function delete_site_transient($key) {global $cache;unset($cache[$key]);}
function current_user_can($cap) {global $allowed;return $allowed;}
function wp_safe_remote_get($url,$args) {global $requests,$responses;$requests[]=array($url,$args);return $responses[$url]??array('code'=>503,'body'=>'');}
function is_wp_error($r) {return false;}
function wp_remote_retrieve_response_code($r) {return $r['code'];}
function wp_remote_retrieve_body($r) {return $r['body'];}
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
