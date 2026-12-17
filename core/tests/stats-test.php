<?php

$stats_test_root = sys_get_temp_dir() . '/nimbly-stats-test-' . bin2hex(random_bytes(6));
mkdir($stats_test_root, 0700, true);
$GLOBALS['SYSTEM']['file_base'] = $stats_test_root . '/';

function load_library($name): void {}
function env($name, $default = '') { return $GLOBALS['stats_test_env'][$name] ?? $default; }

require __DIR__ . '/../lib/stats.php';

function stats_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function stats_test_entry(array $overrides = []): array
{
    return array_replace([
        't' => '2026-09-23T10:00:00+02:00', 'm' => 'GET', 'h' => 'example.test', 'p' => '/', 's' => 200,
        'ct' => 'text/html', 'ms' => 20, 'ip' => '203.0.113.1',
        'ua' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0.0.0 Safari/537.36',
        'ref' => '', 'al' => 'nl', 'u' => 0, 'src' => 'app',
    ], $overrides);
}

function stats_test_remove(string $path): void
{
    foreach (glob($path . '/{,.}*[!.]*', GLOB_BRACE) ?: [] as $item) {
        is_dir($item) ? stats_test_remove($item) : unlink($item);
    }
    rmdir($path);
}

// Enabling follows the environment unless explicitly overridden.
$GLOBALS['stats_test_env'] = ['APP_ENV' => 'prod'];
stats_assert(stats_enabled(), 'enabled on prod');
$GLOBALS['stats_test_env'] = ['APP_ENV' => 'dev'];
stats_assert(!stats_enabled(), 'disabled on dev by default');
$GLOBALS['stats_test_env'] = ['APP_ENV' => 'dev', 'STATS_ENABLED' => '1'];
stats_assert(stats_enabled(), 'override enables dev');
$GLOBALS['stats_test_env'] = ['APP_ENV' => 'prod'];

// Request entries keep what the request provides.
$entry = stats_request_entry([
    'REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'Example.test', 'REQUEST_URI' => '/news?page=2',
    'REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => 'Agent', 'HTTP_ACCEPT_LANGUAGE' => 'nl-NL,nl;q=0.9,en;q=0.8',
    'REQUEST_TIME_FLOAT' => 1000.0,
], ['Content-Type: application/json; charset=utf-8'], 404, 1000.25, 1, 'acc0unt');
stats_assert($entry['p'] === '/news?page=2' && $entry['s'] === 404 && $entry['ms'] === 250, 'path, status and duration recorded');
stats_assert($entry['ct'] === 'application/json' && $entry['al'] === 'nl-nl' && $entry['h'] === 'example.test', 'content type, language and host normalised');
stats_assert($entry['u'] === 1 && $entry['uid'] === 'acc0unt' && $entry['ip'] === '203.0.113.9', 'user flag, account and ip recorded');
stats_assert($entry['t'] === gmdate('Y-m-d\\TH:i:s\\Z', 1000) && str_ends_with($entry['t'], 'Z'), 'time stored in UTC');
stats_assert(stats_site_path('/nimbly-site/api/x?y=1', '/nimbly-site/') === '/api/x?y=1', 'path relative to base url');
stats_assert(stats_site_path('/news', '/') === '/news' && stats_site_path('/other/x', '/nimbly-site/') === '/other/x', 'root and foreign paths unchanged');

// Classification.
stats_assert(stats_classify(stats_test_entry())['group'] === 'human', 'browser with language is human');
stats_assert(stats_source(stats_test_entry(['p' => '/en?utm_source=WhatsApp'])) === 'whatsapp', 'utm_source tag');
stats_assert(stats_source(stats_test_entry(['p' => '/en']), 'mail') === 'mail' && stats_source(stats_test_entry(['p' => '/?via=x'])) === 'x', 'tag from the redirect, via tag');
stats_assert(stats_source(stats_test_entry(['ref' => 'android-app://com.whatsapp/'])) === 'whatsapp', 'android app referrer');
stats_assert(stats_source(stats_test_entry(['ref' => 'https://l.facebook.com/x'])) === 'facebook' && stats_source(stats_test_entry(['ref' => 'https://www.nlbr.eu/'])) === 'nlbr.eu', 'referring site');
stats_assert(stats_source(stats_test_entry(['ref' => 'https://example.test/en'])) === 'direct' && stats_source(stats_test_entry()) === 'direct', 'own site and no referrer are direct');
$tagged = [];
stats_observe_behaviour($tagged, stats_test_entry(['p' => '/?via=newsletter', 's' => 303]));
stats_assert(($tagged['203.0.113.1']['tags'][stats_test_entry()['ua']] ?? '') === 'newsletter', 'tag of a redirected request remembered per browser');
stats_assert(stats_classify(stats_test_entry(['ua' => 'Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)', 'al' => '']))['name'] === 'Bingbot', 'named bot');
stats_assert(stats_classify(stats_test_entry(['ua' => 'curl/8.7.1', 'al' => '']))['name'] === 'curl', 'tool');
stats_assert(stats_classify(stats_test_entry(['ua' => 'curl/8.7.1', 'p' => '/v1/.env']))['group'] === 'scanner', 'probing tool is scanner');
stats_assert(stats_classify(stats_test_entry(['p' => '/.aws/.env']))['group'] === 'scanner', 'probe path with browser agent is scanner');
stats_assert(stats_classify(stats_test_entry(), ['probes' => 5])['group'] === 'scanner', 'every request of a probing ip is scanner');
$at = strtotime('2026-09-23T10:00:00+02:00');
stats_assert(stats_classify(stats_test_entry(), [], $at)['name'] === 'page only', 'browser that loads no styling or scripts is a bot');
stats_assert(stats_classify(stats_test_entry(), ['assets' => [stats_test_entry()['ua'] => true]], $at)['group'] === 'human', 'browser that loads styling is human');
stats_assert(stats_classify(stats_test_entry(), [], $at - 1)['group'] === 'human' && stats_classify(stats_test_entry())['group'] === 'human', 'not judged after the last imported apache line or without apache lines');
stats_assert(stats_classify(stats_test_entry(['al' => '']))['group'] === 'suspect', 'browser agent without language is suspect');
stats_assert(stats_classify(stats_test_entry(['al' => '', 'src' => 'apache']))['group'] === 'human', 'apache lines not judged on language');
stats_assert(stats_classify(stats_test_entry(), ['minutes' => ['x' => 500]])['group'] === 'suspect', 'burst rate is suspect');
stats_assert(stats_classify(stats_test_entry(['src' => 'apache', 'al' => '']), ['not_found' => 12])['group'] === 'scanner', 'ip with many 404s is scanner');
stats_assert(stats_classify(stats_test_entry(['ua' => 'Nimbly infrastructure latency monitor', 'm' => 'HEAD']))['name'] === 'Nimbly monitor', 'own monitor');
stats_assert(stats_classify(stats_test_entry(['u' => 1, 'p' => '/.env']))['group'] === 'editor', 'editors counted separately');
stats_assert(stats_classify(stats_test_entry(['ua' => 'Mozilla/5.0+(compatible; UptimeRobot/2.0)']))['group'] === 'monitor', 'monitor');
stats_assert(stats_device('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148 Safari/604.1') === 'mobile', 'iphone mobile');
stats_assert(stats_device('Mozilla/5.0 (Linux; Android 14; SM-X710) Chrome/128.0 Safari/537.36') === 'tablet', 'android without Mobile is tablet');
stats_assert(stats_browser('Mozilla/5.0 (Windows NT 10.0) Chrome/128.0 Safari/537.36 Edg/128.0') === 'edge', 'edge before chrome');
stats_assert(stats_route_type('/api/news', 'application/json', 200) === 'api', 'api route');
stats_assert(stats_route_type('/nb-admin/pages', 'text/html', 200) === 'admin', 'admin route');
stats_assert(stats_route_type('/files/report.pdf', 'application/pdf', 200) === 'file', 'file route');

// Recording, overflow and rollup.
$tmp = $stats_test_root . '/tmp';
$out = $stats_test_root . '/stats/prod';
$lines = [
    stats_test_entry(),
    stats_test_entry(['p' => '/news?page=2', 'ref' => 'https://www.google.com/search']),
    stats_test_entry(['ip' => '203.0.113.2', 'ua' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148 Safari/604.1', 'p' => '/news']),
    stats_test_entry(['ip' => '198.51.100.7', 'ua' => 'curl/8.7.1', 'al' => '', 'p' => '/v1/.env', 's' => 404]),
    stats_test_entry(['ip' => '66.249.66.1', 'ua' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', 'al' => '', 'p' => '/news']),
    stats_test_entry(['p' => '/api/news', 'ct' => 'application/json']),
    stats_test_entry(['u' => 1, 'p' => '/nb-admin']),
];
stats_assert(stats_record($lines[0], $tmp, 1000000) === true, 'first line starts a new day');
foreach (array_slice($lines, 1) as $line) {
    stats_assert(stats_record($line, $tmp, 1000000) === false, 'later lines do not');
}
stats_record(stats_test_entry(['t' => '2026-09-24T09:00:00+02:00']), $tmp, 1000000);
stats_record(stats_test_entry(['t' => '2026-09-22T10:00:00+02:00']), $tmp, 10);
stats_record(stats_test_entry(['t' => '2026-09-22T10:00:01+02:00']), $tmp, 10);
stats_record(stats_test_entry(['t' => '2026-09-22T10:00:02+02:00']), $tmp, 10);
stats_assert(filesize($tmp . '/overflow-2026-09-22.log') === 2, 'requests beyond the cap only counted');
file_put_contents($tmp . '/apache-2026-09-23.log', json_encode(stats_test_entry(['p' => '/app.css', 'ct' => 'text/css', 'al' => '', 'src' => 'apache'])) . "\n"
    . json_encode(stats_test_entry(['ip' => '203.0.113.2', 'ua' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148 Safari/604.1', 'p' => '/app.js', 'ct' => 'text/javascript', 'al' => '', 'src' => 'apache'])) . "\n");

stats_auth_record('login.success', ['user_uuid' => 'acc0unt', 'method' => 'password', 'ip' => 'ignored'],
    ['REMOTE_ADDR' => '203.0.113.7', 'HTTP_USER_AGENT' => 'Agent'], $tmp, (float)strtotime('2026-09-23T12:00:00Z'));

$key = random_bytes(32);
$archived = stats_rollup('2026-09-24', false, $tmp, $out, $key);
stats_assert($archived === ['2026-09-22', '2026-09-23'], 'finished days archived, today kept running');
stats_assert(is_file($tmp . '/running-2026-09-24.log') && !is_file($tmp . '/running-2026-09-23.log'), 'running logs moved');
$raw = $out . '/raw/2026/2026-09-23.log.gz.enc';
stats_assert(count(iterator_to_array(stats_read_lines($raw, $key), false)) === count($lines), 'raw archive holds every line');
stats_assert(str_starts_with(file_get_contents($raw), 'NBS1') && @gzdecode(file_get_contents($raw)) === false, 'raw archive is encrypted');
try {
    iterator_to_array(stats_read_lines($raw, random_bytes(32)));
    stats_assert(false, 'wrong key rejected');
} catch (RuntimeException $e) {
}
stats_assert(is_file($out . '/raw/2026/2026-09-23.apache.log.gz.enc'), 'apache enrichment archived separately');
$auth = iterator_to_array(stats_read_lines(stats_raw_path($out, '2026-09-23', 'auth'), $key), false);
stats_assert(count($auth) === 1 && $auth[0]['event'] === 'login.success' && $auth[0]['user_uuid'] === 'acc0unt'
    && $auth[0]['ip'] === '203.0.113.7' && !is_file($tmp . '/auth-2026-09-23.log'), 'sign-in archived encrypted with account and address');
foreach (glob($out . '/{months,years}/*.json', GLOB_BRACE) as $json) {
    stats_assert(!str_contains(file_get_contents($json), '203.0.113'), 'no ip addresses outside the encrypted archive');
}

$month = json_decode(file_get_contents($out . '/months/2026-09.json'), true);
$day = $month['days']['2026-09-23'];
stats_assert($day['requests'] === 9 && $day['enriched'] === true, 'app and apache requests counted');
stats_assert($day['pageviews'] === 3 && $day['visitors'] === 2, 'human pageviews and visitors');
stats_assert($day['paths']['/news']['views'] === 2 && $day['paths']['/news']['hits'] === 3, 'per-path views and hits without query');
stats_assert(($day['bots']['Googlebot'] ?? 0) === 1 && ($day['class']['scanner'] ?? 0) === 1, 'bots and scanners');
stats_assert(($day['class']['editor'] ?? 0) === 1 && ($day['route']['api'] ?? 0) === 1, 'editors and api');
stats_assert(!isset($day['paths']['/v1/.env']) && ($day['referrers']['www.google.com'] ?? 0) === 1, 'probe paths not listed, referrer host kept');
stats_assert($day['paths']['/news']['status'] === ['200' => 3] && !isset($day['ips']), 'status per path, no ip ranking');
stats_assert($day['device'] === ['desktop' => 2, 'mobile' => 1], 'devices of human pageviews');
stats_assert($month['days']['2026-09-22']['overflow'] === 2, 'overflow survives in the raw archive');
stats_assert($day['sources'] === ['direct' => 2] && array_sum($day['hour_sources']['08']) === 2, 'one source per visitor, per hour');
// Fixture times are 10:00+02:00, which is 08 UTC.
stats_assert($day['hours'] === ['08' => ['bots' => 1, 'pageviews' => 3, 'requests' => 9, 'scanners' => 1, 'visitors' => 2]], 'hourly counts in UTC');

$year = json_decode(file_get_contents($out . '/years/2026.json'), true);
$september = $year['months']['2026-09'];
stats_assert($september['days'] === 2 && $september['requests'] === 10 && $september['visits'] === 3, 'month counts summed from days');
stats_assert($september['paths']['/news'] === ['hits' => 3, 'ms' => 60, 'status' => ['200' => 3], 'views' => 2], 'complete path counts per month');
stats_assert($september['bots']['Googlebot'] === 1 && $september['enriched_days'] === 1, 'bots and enriched days per month');
stats_assert($year['total']['requests'] === 10 && !is_file($out . '/summary.json'), 'year total, no summary file');

$recent = stats_recent_days(4, '2026-09-24', $tmp, $out);
stats_assert(array_keys($recent) === ['2026-09-21', '2026-09-22', '2026-09-23', '2026-09-24'], 'recent days oldest first');
stats_assert($recent['2026-09-21'] === null && $recent['2026-09-23']['requests'] === 9, 'archived days from month file');
stats_assert($recent['2026-09-24']['requests'] === 1 && is_file($tmp . '/cache-2026-09-24.json'), 'today counted from running log and cached');

// Idempotence: a rebuild from raw produces the same files, and late lines are appended.
$before = file_get_contents($out . '/months/2026-09.json');
stats_assert(stats_rollup('2026-09-24', true, $tmp, $out, $key) === [], 'nothing left to archive');
stats_assert(file_get_contents($out . '/months/2026-09.json') === $before, 'rebuild is idempotent');
stats_record(stats_test_entry(['t' => '2026-09-23T23:59:59+02:00', 'p' => '/late']), $tmp, 1000000);
stats_rollup('2026-09-24', false, $tmp, $out, $key);
$month = json_decode(file_get_contents($out . '/months/2026-09.json'), true);
stats_assert($month['days']['2026-09-23']['requests'] === 10, 'late line appended to existing archive');
$year = json_decode(file_get_contents($out . '/years/2026.json'), true);
stats_assert($year['months']['2026-09']['requests'] === 11, 'year file follows late lines');

// A second rollup while one holds the lock does nothing.
$lock = fopen($tmp . '/rollup.lock', 'c');
flock($lock, LOCK_EX);
stats_assert(stats_rollup('2026-09-25', false, $tmp, $out, $key) === null, 'concurrent rollup skipped');
flock($lock, LOCK_UN);
stats_assert(stats_rollup('2026-09-24', false, $tmp, $out) === [], 'no key needed when nothing is due');
$GLOBALS['stats_test_env']['STATS_KEY'] = 'short';
try {
    stats_rollup('2026-09-25', false, $tmp, $out);
    stats_assert(false, 'missing key stops archiving');
} catch (RuntimeException $e) {
    stats_assert(is_file($tmp . '/running-2026-09-24.log'), 'running log kept while key is missing');
}
flock($lock, LOCK_EX);
flock($lock, LOCK_UN);
fclose($lock);

// Apache import.
$line = '203.0.113.5 - - [24/Sep/2026:23:30:00 +0200] "GET /nimbly-site/news?x=1 HTTP/2.0" 200 5772 "https://www.google.com/" "Mozilla/5.0 \"quoted\" Chrome/128"';
$parsed = stats_parse_apache_line($line, '/nimbly-site/', 'example.test');
stats_assert($parsed['t'] === '2026-09-24T21:30:00Z' && $parsed['p'] === '/news?x=1' && $parsed['s'] === 200, 'apache line parsed to UTC and base-relative path');
stats_assert($parsed['ua'] === 'Mozilla/5.0 "quoted" Chrome/128' && $parsed['ref'] === 'https://www.google.com/' && $parsed['src'] === 'apache', 'escaped agent and referrer');
stats_assert($parsed['ct'] === 'text/html' && $parsed['h'] === 'example.test', 'page content type guessed, host set');
stats_assert(stats_parse_apache_line($line, '/other/') === null && stats_parse_apache_line('garbage') === null, 'foreign and broken lines skipped');
stats_assert(stats_parse_apache_line('example.test:443 ' . $line)['ip'] === '203.0.113.5', 'vhost_combined format');
stats_assert(stats_guess_content_type('/api/v1/x') === 'application/json' && stats_guess_content_type('/app.css?v=1') === 'text/css', 'content types guessed');

$site = $stats_test_root . '/site/';
mkdir($site . 'ext/static', 0777, true);
file_put_contents($site . 'ext/static/app.css', '');
$import_tmp = $stats_test_root . '/import';
$apache_line = fn($time, $request, $status) => '198.51.100.1 - - [' . $time . ' +0000] "GET ' . $request . ' HTTP/1.1" ' . $status . ' 10 "-" "Mozilla/5.0 Chrome/128"';
$log = [
    $apache_line('20/Sep/2026:10:00:00', '/news', 200),
    $apache_line('20/Sep/2026:10:00:01', '/app.css', 200),
    $apache_line('20/Sep/2026:10:00:02', '/img/photo.jpg', 200),
    $apache_line('20/Sep/2026:10:00:03', '/wp-login.php', 403),
    $apache_line('21/Sep/2026:10:00:00', '/news', 200),
];
$options = ['tmp_dir' => $import_tmp, 'file_base' => $site, 'host' => 'example.test'];
$result = stats_import_apache($log, 'full', strtotime('2026-09-21T00:00:00Z'), $options);
stats_assert($result['imported'] === 4 && $result['dates'] === ['2026-09-20'], 'full import stops at the cut-off');
stats_assert(stats_import_apache($log, 'full', strtotime('2026-09-21T00:00:00Z'), $options)['imported'] === 0, 'watermark makes reruns safe');
$enrich = stats_import_apache(array_merge($log, [
    $apache_line('22/Sep/2026:10:00:00', '/news', 200),
    $apache_line('22/Sep/2026:10:00:01', '/app.css', 200),
    $apache_line('22/Sep/2026:10:00:02', '/img/photo.jpg', 200),
    $apache_line('22/Sep/2026:10:00:03', '/wp-login.php', 403),
    $apache_line('22/Sep/2026:10:00:04', '/missing.css', 404),
]), 'enrich', null, $options);
stats_assert($enrich['imported'] === 3 && $enrich['dates'] === ['2026-09-22'], 'enrich takes only static files, thumbnails and blocked probes');

$import_out = $stats_test_root . '/import-stats';
$recent = stats_recent_days(1, '2026-09-22', $import_tmp, $import_out);
stats_assert($recent['2026-09-22']['requests'] === 3 && $recent['2026-09-22']['enriched'] === true, 'unarchived apache day counted');
stats_rollup('2026-09-23', false, $import_tmp, $import_out, $key);
$september = json_decode(file_get_contents($import_out . '/months/2026-09.json'), true);
$backfilled = $september['days']['2026-09-20'];
stats_assert($backfilled['requests'] === 4 && $backfilled['pageviews'] === 1 && $backfilled['enriched'] === true, 'apache-only day archived and counted');
stats_assert(($backfilled['class']['scanner'] ?? 0) === 1 && ($backfilled['route']['file'] ?? 0) === 2, 'backfilled probes and files classified');
stats_assert(is_file($import_out . '/raw/2026/2026-09-20.apache.log.gz.enc') && !is_file($import_tmp . '/apache-2026-09-20.log'), 'apache log archived encrypted');

stats_test_remove($stats_test_root);
echo "stats tests passed\n";
