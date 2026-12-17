<?php

$GLOBALS['SYSTEM']['file_base'] = sys_get_temp_dir() . '/';
function error_log_test_fail(string $message): void { fwrite(STDERR, "FAIL: $message\n"); exit(1); }
require __DIR__ . '/../lib/log.php';

$dir = sys_get_temp_dir() . '/nimbly-log-rotate-test-' . bin2hex(random_bytes(6));
mkdir($dir, 0700, true);
$file = $dir . '/system.log';

file_put_contents($file, "first\n");
log_rotate($file, 2) || error_log_test_fail('rotate moves the log aside');
!is_file($file) && file_get_contents($file . '.1') === "first\n" || error_log_test_fail('old lines kept as system.log.1');
file_put_contents($file, "second\n");
log_rotate($file, 2);
file_put_contents($file, "third\n");
log_rotate($file, 2);
file_get_contents($file . '.1') === "third\n" && file_get_contents($file . '.2') === "second\n" && !is_file($file . '.3')
    || error_log_test_fail('older logs shift up and only the newest ones are kept');
file_put_contents($file, "small\n");
!log_rotate_if_large($file, 100) && is_file($file) || error_log_test_fail('a small log stays');
log_rotate_if_large($file, 3) && !is_file($file) || error_log_test_fail('a large log rotates');

array_map('unlink', glob($dir . '/*'));
rmdir($dir);
echo "log rotate tests passed\n";
