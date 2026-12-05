<?php
require __DIR__.'/run.php';
define('TENOWEB_SMS_API_KEY','server-secret');
$options['tenoweb_sms_api_key']='database-key';
foreach(array(array(),array('api_key'=>'browser-key'),array('clear_api_key'=>1)) as $input) {
    $admin->sanitize(array_merge(array('admins'=>'','rules_json'=>'{}'),$input));
    check($options['tenoweb_sms_api_key']==='database-key' && $plugin->api_key()==='server-secret','Managed key changed or copied');
}
echo "Server-managed API key stays out of settings writes.\n";
