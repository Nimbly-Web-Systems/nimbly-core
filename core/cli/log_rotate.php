<?php

/**
 * Moves the system log aside once it is larger than 5 MB, keeping the last ten.
 *
 * Usage: php core/cli/nimbly.php log:rotate [--force]
 *
 * --force  Rotate whatever the size.
 */

require_once __DIR__ . '/cli_bootstrap.inc';
load_library('log');
$rotated = in_array('--force', $argv, true) ? log_rotate() : log_rotate_if_large();
echo json_encode(['rotated' => $rotated], JSON_THROW_ON_ERROR) . "\n";
exit(0);
