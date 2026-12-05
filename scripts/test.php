<?php
// Run each isolated test in a separate process, failing on the first failure.
$tests=array('admin-key-view.php','settings-tools.php','admin-managed-key.php','admin-connection.php','updater.php','uninstall.php','run.php render');
foreach($tests as $test) {
    $args=explode(' ',$test);
    $command=escapeshellarg(PHP_BINARY).' '.escapeshellarg(dirname(__DIR__).'/tests/'.array_shift($args));
    foreach($args as $arg) $command.=' '.escapeshellarg($arg);
    passthru($command,$status);
    if($status!==0) exit($status);
}
foreach(glob(dirname(__DIR__).'/tests/*.mjs') as $test) {
    passthru('node '.escapeshellarg($test),$status);
    if($status!==0) exit($status);
}
echo "All regression suites passed.\n";
