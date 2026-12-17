<?php

/**
 * Prints the decrypted raw request log of one day, one JSON line per request.
 *
 * Usage: php core/cli/nimbly.php stats:raw YYYY-MM-DD [--apache|--auth]
 *
 * --apache  The lines imported from the Apache log instead of the site's own.
 * --auth    The security events of that day: sign-ins, exports, imports, account changes.
 */

require_once __DIR__ . '/cli_bootstrap.inc';
load_library('stats');
$date = (string)($argv[2] ?? '');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    fwrite(STDERR, "Usage: stats:raw YYYY-MM-DD [--apache|--auth]\n");
    exit(2);
}
try {
    $source = in_array('--auth', $argv, true) ? 'auth' : (in_array('--apache', $argv, true) ? 'apache' : 'app');
    $file = stats_raw_path(stats_dir(), $date, $source);
    foreach (stats_read_lines($file, stats_key()) as $entry) {
        echo json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'stats:raw: ' . $e->getMessage() . "\n");
    exit(1);
}
