<?php

load_library('env');

/*
 * Request statistics without cookies or JavaScript.
 *
 * Every request that reaches index.php appends one JSON line to a running log
 * in ext/data/.tmp/stats/. Once a day the running log is archived unchanged,
 * gzipped and encrypted with STATS_KEY, as
 * ext/data/.stats/<env>/raw/YYYY/YYYY-MM-DD.log.gz.enc and counted into
 * months/YYYY-MM.json (per day) and years/YYYY.json (per month). Those files
 * hold complete counts only;
 * rankings are for the interface. IP addresses exist only in the encrypted raw
 * archive. Counts can always be rebuilt from raw/, so classification rules may
 * improve without losing history.
 */

const STATS_DEFAULT_MAX_DAY_BYTES = 200000000;
const STATS_BURST_PER_MINUTE = 120;
const STATS_SCANNER_PROBES = 3;
const STATS_SCANNER_NOT_FOUND = 10;
const STATS_ARCHIVE_MAGIC = 'NBS1';

function stats_register(): void
{
    if (PHP_SAPI === 'cli' || !stats_enabled()) {
        return;
    }
    register_shutdown_function('stats_shutdown');
}

function stats_enabled(): bool
{
    $override = strtolower((string)env('STATS_ENABLED', ''));
    if ($override !== '') {
        return in_array($override, ['1', 'true', 'yes', 'on'], true);
    }
    return in_array(stats_environment(), ['prod', 'stage'], true);
}

function stats_environment(): string
{
    $environment = preg_replace('/[^a-z0-9_-]/', '', strtolower((string)env('APP_ENV', 'dev')));
    return $environment !== '' ? $environment : 'dev';
}

function stats_tmp_dir(): string
{
    return $GLOBALS['SYSTEM']['file_base'] . 'ext/data/.tmp/stats';
}

/** 32-byte key from the hex STATS_KEY; archiving waits while it is missing. */
function stats_key(): string
{
    if (!stats_has_key()) {
        throw new RuntimeException('STATS_KEY must be 64 hexadecimal characters');
    }
    return hex2bin(trim((string)env('STATS_KEY', '')));
}

/** Without a valid key nothing can be archived, so there is no history to show. */
function stats_has_key(): bool
{
    $hex = trim((string)env('STATS_KEY', ''));
    return strlen($hex) === 64 && ctype_xdigit($hex);
}

function stats_dir(): string
{
    return $GLOBALS['SYSTEM']['file_base'] . 'ext/data/.stats/' . stats_environment();
}

/** Statistics must never break or noticeably delay a response. */
function stats_shutdown(): void
{
    try {
        $status = http_response_code();
        $entry = stats_request_entry($_SERVER, headers_list(), is_int($status) ? $status : 200,
            microtime(true), stats_request_user(), stats_request_user_uuid());
        // The visitor has the response before the log line is written.
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        stats_record($entry);
    } catch (Throwable $e) {
    }
}

function stats_request_user(): int
{
    $roles = $_SESSION['roles'] ?? null;
    return is_array($roles) && $roles !== [] && empty($roles['anonymous']) ? 1 : 0;
}

/** The signed-in account, so an archived request can be traced to it. */
function stats_request_user_uuid(): string
{
    return stats_request_user() === 1 ? (string)($_SESSION['user_uuid'] ?? '') : '';
}

function stats_request_entry(array $server, array $headers, int $status, float $now, int $user, string $user_uuid = ''): array
{
    $content_type = (string)ini_get('default_mimetype');
    foreach ($headers as $header) {
        if (stripos($header, 'content-type:') === 0) {
            $content_type = trim(substr($header, 13));
        }
    }
    $start = (float)($GLOBALS['SYSTEM']['request_time'] ?? $server['REQUEST_TIME_FLOAT'] ?? $now);
    preg_match('/^\s*([a-zA-Z]{1,8}(?:-[a-zA-Z0-9]{1,8})?)/', (string)($server['HTTP_ACCEPT_LANGUAGE'] ?? ''), $language);
    return [
        't' => gmdate('Y-m-d\\TH:i:s\\Z', (int)$now),
        'm' => substr((string)($server['REQUEST_METHOD'] ?? 'GET'), 0, 10),
        'h' => substr(strtolower((string)($server['HTTP_HOST'] ?? '')), 0, 255),
        'p' => substr(stats_site_path((string)($server['REQUEST_URI'] ?? '/'), (string)($GLOBALS['SYSTEM']['uri_base'] ?? '/')), 0, 2000),
        's' => $status,
        'ct' => strtolower(trim(explode(';', $content_type)[0])),
        'ms' => max(0, (int)round(($now - $start) * 1000)),
        'ip' => substr((string)($server['REMOTE_ADDR'] ?? ''), 0, 45),
        'ua' => substr((string)($server['HTTP_USER_AGENT'] ?? ''), 0, 500),
        'ref' => substr((string)($server['HTTP_REFERER'] ?? ''), 0, 500),
        'al' => strtolower($language[1] ?? ''),
        'u' => $user,
        'uid' => $user_uuid,
        'src' => 'app',
    ];
}

/** Path relative to the site's base url, so subdirectory installs count like root installs. */
function stats_site_path(string $request_uri, string $uri_base): string
{
    if ($uri_base !== '/' && $uri_base !== '' && str_starts_with($request_uri, $uri_base)) {
        return '/' . substr($request_uri, strlen($uri_base));
    }
    return $request_uri;
}

/**
 * Appends one line. Returns true when this request started a new day. Finished
 * days are rolled up by the scheduler (stats:rollup), never in a web request.
 */
/**
 * Security events (sign-ins, failed sign-ins, sign-outs, exports, imports,
 * account changes) go to their own daily log, archived and encrypted with the
 * requests as raw/YYYY/YYYY-MM-DD.auth.log.gz.enc. Nothing counts them; the
 * archive is the record of who came in and what they took or changed.
 */
function stats_auth_record(string $event, array $context, array $server, ?string $dir = null, ?float $now = null): void
{
    $dir ??= stats_tmp_dir();
    $entry = ['t' => gmdate('Y-m-d\\TH:i:s\\Z', (int)($now ?? time())), 'event' => $event];
    foreach (['user_uuid', 'by_user_uuid', 'method', 'reason', 'resource', 'record_uuid', 'format', 'count', 'from', 'to'] as $key) {
        if (isset($context[$key]) && is_scalar($context[$key]) && (string)$context[$key] !== '') {
            $entry[$key] = (string)$context[$key];
        }
    }
    $entry += [
        'ip' => substr((string)($server['REMOTE_ADDR'] ?? ''), 0, 45),
        'ua' => substr((string)($server['HTTP_USER_AGENT'] ?? ''), 0, 500),
        'src' => 'auth',
    ];
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $line = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    @file_put_contents($dir . '/auth-' . substr($entry['t'], 0, 10) . '.log', $line . "\n", FILE_APPEND | LOCK_EX);
}

function stats_record(array $entry, ?string $dir = null, ?int $max_bytes = null): bool
{
    $dir ??= stats_tmp_dir();
    $date = substr($entry['t'], 0, 10);
    $path = $dir . '/running-' . $date . '.log';
    $new_day = !is_file($path);
    if ($new_day && !is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $max_bytes ??= (int)env('STATS_MAX_DAY_BYTES', STATS_DEFAULT_MAX_DAY_BYTES);
    if (!$new_day && filesize($path) >= $max_bytes) {
        // One byte per skipped request keeps the overflow count an O(1) append.
        @file_put_contents($dir . '/overflow-' . $date . '.log', '.', FILE_APPEND | LOCK_EX);
        return false;
    }
    $line = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    @file_put_contents($path, $line . "\n", FILE_APPEND | LOCK_EX);
    return $new_day;
}

/**
 * Archives every finished day and refreshes the summaries of affected months.
 * Returns the processed dates, or null when another rollup holds the lock.
 */
function stats_rollup(?string $today = null, bool $rebuild = false, ?string $tmp_dir = null, ?string $stats_dir = null, ?string $key = null): ?array
{
    $tmp_dir ??= stats_tmp_dir();
    $stats_dir ??= stats_dir();
    $today ??= gmdate('Y-m-d');
    @mkdir($tmp_dir, 0775, true);
    $lock = fopen($tmp_dir . '/rollup.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
        return null;
    }
    try {
        $dates = [];
        foreach (glob($tmp_dir . '/*-*.log*') ?: [] as $file) {
            if (preg_match('#/(running|overflow|apache|auth)-(\d{4}-\d{2}-\d{2})\.log(\.\d+\.pending)?$#', $file, $match)
                && $match[2] < $today) {
                $dates[$match[2]] = true;
            }
        }
        $dates = array_keys($dates);
        sort($dates);
        if ($dates === [] && !$rebuild) {
            return [];
        }
        $key ??= stats_key();
        foreach ($dates as $date) {
            stats_archive_day($date, $tmp_dir, $stats_dir, $key);
        }
        $months = $rebuild ? stats_raw_months($stats_dir) : array_unique(array_map(fn($date) => substr($date, 0, 7), $dates));
        foreach ($months as $month) {
            stats_write_month($month, $stats_dir, $key, $rebuild ? null : array_values(array_filter(
                $dates, fn($date) => str_starts_with($date, $month))), stats_apache_watermark($tmp_dir));
        }
        foreach (array_unique(array_map(fn($month) => substr($month, 0, 4), $months)) as $year) {
            stats_write_year($year, $stats_dir);
        }
        return $dates;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function stats_raw_path(string $stats_dir, string $date, string $source): string
{
    $suffix = match ($source) {
        'apache' => '.apache.log.gz.enc',
        'auth' => '.auth.log.gz.enc',
        default => '.log.gz.enc',
    };
    return $stats_dir . '/raw/' . substr($date, 0, 4) . '/' . $date . $suffix;
}

function stats_archive_day(string $date, string $tmp_dir, string $stats_dir, string $key): void
{
    $overflow = $tmp_dir . '/overflow-' . $date . '.log';
    $running = $tmp_dir . '/running-' . $date . '.log';
    if (is_file($overflow)) {
        // Keep the overflow in the raw archive so rebuilt summaries retain it.
        $count = (int)filesize($overflow);
        file_put_contents($running, json_encode(['t' => $date . 'T23:59:59Z', 'overflow' => $count]) . "\n", FILE_APPEND | LOCK_EX);
        unlink($overflow);
    }
    stats_append_archive($running, stats_raw_path($stats_dir, $date, 'app'), $key);
    @unlink($tmp_dir . '/cache-' . $date . '.json');
    stats_append_archive($tmp_dir . '/apache-' . $date . '.log', stats_raw_path($stats_dir, $date, 'apache'), $key);
    stats_append_archive($tmp_dir . '/auth-' . $date . '.log', stats_raw_path($stats_dir, $date, 'auth'), $key);
}

/**
 * Appends a finished log to its encrypted archive and removes the log. Late
 * lines become an extra gzip member, which readers see as one stream.
 */
function stats_append_archive(string $source, string $target, string $key): void
{
    if (is_file($source)) {
        rename($source, $source . '.' . getmypid() . '.pending');
    }
    // A pending file left by an interrupted rollup is picked up again here.
    $pending = glob($source . '.*.pending') ?: [];
    if ($pending === []) {
        return;
    }
    $member = $pending[0] . '.gz';
    $out = gzopen($member, 'wb9');
    foreach ($pending as $input) {
        $in = fopen($input, 'rb');
        while (!feof($in)) {
            gzwrite($out, (string)fread($in, 1048576));
        }
        fclose($in);
    }
    gzclose($out);
    $gzip = (is_file($target) ? stats_decrypt((string)file_get_contents($target), $key) : '')
        . file_get_contents($member);
    @mkdir(dirname($target), 0775, true);
    file_put_contents($target . '.tmp', stats_encrypt($gzip, $key));
    rename($target . '.tmp', $target);
    unlink($member);
    array_map('unlink', $pending);
}

function stats_encrypt(string $plain, string $key): string
{
    $iv = random_bytes(12);
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) {
        throw new RuntimeException('Stats archive could not be encrypted');
    }
    return STATS_ARCHIVE_MAGIC . $iv . $tag . $cipher;
}

function stats_decrypt(string $data, string $key): string
{
    $plain = str_starts_with($data, STATS_ARCHIVE_MAGIC) ? openssl_decrypt(
        substr($data, 32), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($data, 4, 12), substr($data, 16, 16)
    ) : false;
    if ($plain === false) {
        throw new RuntimeException('Stats archive could not be decrypted with this STATS_KEY');
    }
    return $plain;
}

/** @return iterable<array> */
function stats_read_lines(string $file, string $key): iterable
{
    if (!is_file($file)) {
        return;
    }
    $gzip = tempnam(sys_get_temp_dir(), 'nimbly-stats-');
    try {
        file_put_contents($gzip, stats_decrypt((string)file_get_contents($file), $key));
        $in = gzopen($gzip, 'rb');
        while (($line = gzgets($in)) !== false) {
            $entry = json_decode($line, true);
            if (is_array($entry)) {
                yield $entry;
            }
        }
        gzclose($in);
    } finally {
        @unlink($gzip);
    }
}

/** @return iterable<array> */
function stats_read_running_lines(string $file): iterable
{
    $in = @fopen($file, 'rb');
    if ($in === false) {
        return;
    }
    while (($line = fgets($in)) !== false) {
        $entry = json_decode($line, true);
        if (is_array($entry)) {
            yield $entry;
        }
    }
    fclose($in);
}

/**
 * Day counts for the last $count days up to today, oldest first; null for a
 * day without data. Days not yet archived are counted from their running log.
 */
function stats_recent_days(int $count, ?string $today = null, ?string $tmp_dir = null, ?string $stats_dir = null): array
{
    $today ??= gmdate('Y-m-d');
    return stats_range_days(gmdate('Y-m-d', strtotime($today . 'T12:00:00Z -' . ($count - 1) . ' days')), $today, $tmp_dir, $stats_dir);
}

/** Counts per UTC day from $from to $to (Y-m-d, inclusive); null for a day without data. */
function stats_range_days(string $from, string $to, ?string $tmp_dir = null, ?string $stats_dir = null): array
{
    $tmp_dir ??= stats_tmp_dir();
    $stats_dir ??= stats_dir();
    $months = [];
    $days = [];
    for ($time = strtotime($from . 'T12:00:00Z'); $time <= strtotime($to . 'T12:00:00Z'); $time += 86400) {
        $date = gmdate('Y-m-d', $time);
        $running = $tmp_dir . '/running-' . $date . '.log';
        $apache = $tmp_dir . '/apache-' . $date . '.log';
        if (is_file($running) || is_file($apache)) {
            $days[$date] = stats_running_day($running, $apache, $tmp_dir . '/cache-' . $date . '.json');
            continue;
        }
        $month = substr($date, 0, 7);
        if (!isset($months[$month])) {
            $file = $stats_dir . '/months/' . $month . '.json';
            $months[$month] = is_file($file) ? (array)(json_decode((string)file_get_contents($file), true)['days'] ?? []) : [];
        }
        $days[$date] = $months[$month][$date] ?? null;
    }
    return $days;
}

/** Hourly counts keyed "YYYY-MM-DDTHH" (UTC) for every day with data; a day without hours counts at noon. */
function stats_hours_by_key(array $days): array
{
    $hours = [];
    foreach (array_filter($days) as $date => $day) {
        $by_hour = (array)($day['hours'] ?? []);
        if ($by_hour === []) {
            $class = (array)($day['class'] ?? []);
            $by_hour = ['12' => [
                'requests' => (int)($day['requests'] ?? 0),
                'pageviews' => (int)($day['pageviews'] ?? 0),
                'visitors' => (int)($day['visitors'] ?? 0),
                'bots' => (int)($class['bot'] ?? 0) + (int)($class['tool'] ?? 0),
                'scanners' => (int)($class['scanner'] ?? 0) + (int)($class['suspect'] ?? 0),
            ]];
        }
        foreach ($by_hour as $hour => $counts) {
            $hours[$date . 'T' . str_pad((string)$hour, 2, '0', STR_PAD_LEFT)] = $counts;
        }
    }
    return $hours;
}

/** Counts of a day not yet archived, cached for a few minutes because it keeps growing. */
function stats_running_day(string $running, string $apache, string $cache): array
{
    if (is_file($cache) && filemtime($cache) > time() - 300) {
        $day = json_decode((string)file_get_contents($cache), true);
        if (is_array($day)) {
            return $day;
        }
    }
    $day = stats_summarize_day(
        [fn() => stats_read_running_lines($running), fn() => stats_read_running_lines($apache)],
        is_file($apache),
        stats_apache_watermark(dirname($cache))
    );
    @file_put_contents($cache, json_encode($day));
    return $day;
}

function stats_raw_months(string $stats_dir): array
{
    $months = [];
    foreach (glob($stats_dir . '/raw/*/*.log.gz.enc') ?: [] as $file) {
        if (preg_match('/(\d{4}-\d{2})-\d{2}(\.apache)?\.log\.gz\.enc$/', $file, $match)) {
            $months[$match[1]] = true;
        }
    }
    $months = array_keys($months);
    sort($months);
    return $months;
}

/** Refreshes the given days (all days of the month when null) in the month file. */
function stats_write_month(string $month, string $stats_dir, string $key, ?array $dates, int $assets_until = PHP_INT_MAX): void
{
    $path = $stats_dir . '/months/' . $month . '.json';
    $existing = is_file($path) ? json_decode((string)file_get_contents($path), true) : null;
    $days = $dates === null ? [] : (array)($existing['days'] ?? []);
    if ($dates === null) {
        $dates = [];
        foreach (glob($stats_dir . '/raw/' . substr($month, 0, 4) . '/' . $month . '-*.log.gz.enc') ?: [] as $file) {
            $dates[substr(basename($file), 0, 10)] = true;
        }
        $dates = array_keys($dates);
    }
    foreach ($dates as $date) {
        $app = stats_raw_path($stats_dir, $date, 'app');
        $apache = stats_raw_path($stats_dir, $date, 'apache');
        $days[$date] = stats_summarize_day(
            [fn() => stats_read_lines($app, $key), fn() => stats_read_lines($apache, $key)],
            is_file($apache),
            $assets_until
        );
    }
    ksort($days);
    stats_write_json($path, ['month' => $month, 'environment' => basename($stats_dir), 'days' => $days]);
}

function stats_write_json(string $path, array $data): void
{
    @mkdir(dirname($path), 0775, true);
    $tmp = $path . '.tmp';
    file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
    rename($tmp, $path);
}

/** Time of the last imported Apache line: styling and scripts requested after it are not known yet. */
function stats_apache_watermark(string $tmp_dir): int
{
    $file = $tmp_dir . '/apache.watermark';
    return is_file($file) ? (int)file_get_contents($file) : PHP_INT_MAX;
}

/**
 * Two streaming passes: first per-IP behaviour, then classified totals.
 * Page views up to $assets_until are judged on whether the browser loaded styling or scripts.
 * @param callable[] $readers each returns an iterable of entries
 */
function stats_summarize_day(array $readers, bool $enriched, int $assets_until = PHP_INT_MAX): array
{
    $behaviour = [];
    foreach ($readers as $reader) {
        foreach ($reader() as $entry) {
            if (isset($entry['ip'], $entry['t'])) {
                stats_observe_behaviour($behaviour, $entry);
            }
        }
    }
    $day = [
        'requests' => 0, 'pageviews' => 0, 'visitors' => 0, 'enriched' => $enriched, 'overflow' => 0,
        'status' => [], 'route' => [], 'class' => [], 'device' => [], 'browser' => [], 'language' => [],
        'bots' => [], 'referrers' => [], 'sources' => [], 'paths' => [], 'hours' => [], 'hour_sources' => [],
    ];
    $visitors = [];
    foreach ($readers as $reader) {
        foreach ($reader() as $entry) {
            if (isset($entry['overflow'])) {
                $day['overflow'] += (int)$entry['overflow'];
                continue;
            }
            $seen = $behaviour[$entry['ip'] ?? ''] ?? [];
            stats_count_entry($day, $visitors, $entry, stats_classify($entry, $seen, $enriched ? $assets_until : 0), (string)($seen['tags'][(string)($entry['ua'] ?? '')] ?? ''));
        }
    }
    $day['visitors'] = count($visitors);
    foreach (['status', 'route', 'class', 'device', 'browser', 'language', 'bots', 'referrers', 'sources', 'paths', 'hours', 'hour_sources'] as $dimension) {
        ksort($day[$dimension]);
    }
    foreach (['hours', 'hour_sources'] as $dimension) {
        foreach ($day[$dimension] as &$hour) {
            ksort($hour);
        }
        unset($hour);
    }
    return $day;
}

function stats_observe_behaviour(array &$behaviour, array $entry): void
{
    $ip = (string)$entry['ip'];
    $minute = substr((string)$entry['t'], 0, 16);
    $behaviour[$ip]['minutes'][$minute] = ($behaviour[$ip]['minutes'][$minute] ?? 0) + 1;
    // A link tag on a redirected request (/?via=x to /en) still names the source of the page that follows.
    if (preg_match('#\.(css|js)$#', (string)parse_url((string)($entry['p'] ?? ''), PHP_URL_PATH))) {
        $behaviour[$ip]['assets'][(string)($entry['ua'] ?? '')] = true;
    }
    $tag = stats_link_tag((string)($entry['p'] ?? ''));
    if ($tag !== '') {
        $behaviour[$ip]['tags'][(string)($entry['ua'] ?? '')] ??= $tag;
    }
    if (stats_is_probe_path((string)($entry['p'] ?? ''))) {
        $behaviour[$ip]['probes'] = ($behaviour[$ip]['probes'] ?? 0) + 1;
    }
    if ((int)($entry['s'] ?? 0) === 404) {
        $behaviour[$ip]['not_found'] = ($behaviour[$ip]['not_found'] ?? 0) + 1;
    }
}

function stats_count_entry(array &$day, array &$visitors, array $entry, array $class, string $tag = ''): void
{
    $status = (int)($entry['s'] ?? 0);
    $path = strtok((string)($entry['p'] ?? '/'), '?') ?: '/';
    $route = stats_route_type($path, (string)($entry['ct'] ?? ''), $status);
    $name = $class['name'];
    $group = $class['group'];
    $hour = gmdate('H', strtotime((string)($entry['t'] ?? '')) ?: 0);
    $day['requests']++;
    stats_increment_hour($day['hours'], $hour, 'requests');
    if (in_array($group, ['bot', 'tool'], true)) {
        stats_increment_hour($day['hours'], $hour, 'bots');
    } elseif (in_array($group, ['scanner', 'suspect'], true)) {
        stats_increment_hour($day['hours'], $hour, 'scanners');
    }
    stats_increment($day['status'], (string)$status);
    stats_increment($day['route'], $route);
    stats_increment($day['class'], $group);
    if ($group === 'bot') {
        stats_increment($day['bots'], $name);
    }
    // Probe paths are noise per path; they stay complete in the raw archive.
    if (in_array($group, ['scanner', 'suspect'], true)) {
        return;
    }
    $human_page = $group === 'human' && $route === 'page' && $status < 300 && ($entry['m'] ?? 'GET') === 'GET';
    $day['paths'][$path]['hits'] = ($day['paths'][$path]['hits'] ?? 0) + 1;
    $day['paths'][$path]['ms'] = ($day['paths'][$path]['ms'] ?? 0) + (int)($entry['ms'] ?? 0);
    $day['paths'][$path]['status'][(string)$status] = ($day['paths'][$path]['status'][(string)$status] ?? 0) + 1;
    if (!$human_page) {
        return;
    }
    $ua = (string)($entry['ua'] ?? '');
    $day['pageviews']++;
    stats_increment_hour($day['hours'], $hour, 'pageviews');
    $day['paths'][$path]['views'] = ($day['paths'][$path]['views'] ?? 0) + 1;
    $visitor = ($entry['ip'] ?? '') . '|' . $ua;
    if (!isset($visitors[$visitor])) {
        // A visitor counts in the UTC hour of their first pageview of the day.
        $visitors[$visitor] = true;
        stats_increment_hour($day['hours'], $hour, 'visitors');
        $source = stats_source($entry, $tag);
        stats_increment($day['sources'], $source);
        stats_increment_hour($day['hour_sources'], $hour, $source);
    }
    stats_increment($day['device'], stats_device($ua));
    stats_increment($day['browser'], stats_browser($ua));
    stats_increment($day['language'], (string)($entry['al'] ?? '') ?: 'unknown');
    $referrer = strtolower((string)parse_url((string)($entry['ref'] ?? ''), PHP_URL_HOST));
    if ($referrer !== '' && $referrer !== ($entry['h'] ?? '')) {
        stats_increment($day['referrers'], $referrer);
    }
}

/** The link tag of a path: ?utm_source= or ?via=, lowercased. */
function stats_link_tag(string $path): string
{
    parse_str((string)parse_url($path, PHP_URL_QUERY), $query);
    $tag = $query['utm_source'] ?? $query['via'] ?? '';
    return is_string($tag) ? substr((string)preg_replace('/[^a-z0-9._-]+/', '-', strtolower(trim($tag))), 0, 40) : '';
}

/**
 * Where a visit came from: the link tag (own, or from the redirect before it),
 * else the app whose built-in browser opened it, else the referring site,
 * else "direct" (typed, bookmarked, or an app that sends no referrer).
 */
function stats_source(array $entry, string $tag = ''): string
{
    $tag = stats_link_tag((string)($entry['p'] ?? '')) ?: $tag;
    if ($tag !== '') {
        return $tag;
    }
    if (($app = stats_match_agent((string)($entry['ua'] ?? ''), stats_app_browsers())) !== null) {
        return $app;
    }
    $referrer = strtolower((string)($entry['ref'] ?? ''));
    $host = (string)parse_url($referrer, PHP_URL_HOST);
    if (str_starts_with($referrer, 'android-app://')) {
        return stats_referrer_names()[$host] ?? ($host ?: 'direct');
    }
    $host = (string)preg_replace('/^(www|m|l|lm)\./', '', $host);
    if ($host === '' || $host === preg_replace('/^www\./', '', (string)($entry['h'] ?? ''))) {
        return 'direct';
    }
    return stats_referrer_names()[$host] ?? $host;
}

/** Apps that open links in their own browser, recognisable in its user agent. */
function stats_app_browsers(): array
{
    return [
        'FBAN' => 'facebook', 'FB_IAB' => 'facebook', 'Instagram' => 'instagram', 'LinkedInApp' => 'linkedin',
        'WhatsApp' => 'whatsapp', 'Line/' => 'line', 'Snapchat' => 'snapchat', 'TikTok' => 'tiktok',
    ];
}

/** One name per platform for referring sites and Android apps (android-app:// referrers). */
function stats_referrer_names(): array
{
    return [
        'facebook.com' => 'facebook', 'com.facebook.katana' => 'facebook', 'instagram.com' => 'instagram',
        'com.instagram.android' => 'instagram', 'linkedin.com' => 'linkedin', 'lnkd.in' => 'linkedin',
        'com.linkedin.android' => 'linkedin', 't.co' => 'x', 'x.com' => 'x', 'twitter.com' => 'x',
        'web.whatsapp.com' => 'whatsapp', 'wa.me' => 'whatsapp', 'com.whatsapp' => 'whatsapp',
        't.me' => 'telegram', 'web.telegram.org' => 'telegram', 'org.telegram.messenger' => 'telegram',
        'com.google.android.gm' => 'gmail',
    ];
}

function stats_increment_hour(array &$hours, string $hour, string $key): void
{
    $hours[$hour][$key] = ($hours[$hour][$key] ?? 0) + 1;
}

function stats_increment(array &$counts, string $key): void
{
    $counts[$key] = ($counts[$key] ?? 0) + 1;
}

/** @return array{group: string, name: string} */
function stats_classify(array $entry, array $behaviour = [], int $assets_until = 0): array
{
    if (!empty($entry['u'])) {
        return ['group' => 'editor', 'name' => 'editor'];
    }
    $ua = (string)($entry['ua'] ?? '');
    foreach (['monitor' => stats_monitor_agents(), 'bot' => stats_bot_agents()] as $group => $agents) {
        if (($name = stats_match_agent($ua, $agents)) !== null) {
            return ['group' => $group, 'name' => $name];
        }
    }
    if (($behaviour['probes'] ?? 0) >= STATS_SCANNER_PROBES || ($behaviour['not_found'] ?? 0) >= STATS_SCANNER_NOT_FOUND
        || stats_is_probe_path((string)($entry['p'] ?? ''))) {
        return ['group' => 'scanner', 'name' => 'scanner'];
    }
    if (($name = stats_match_agent($ua, stats_tool_agents())) !== null) {
        return ['group' => 'tool', 'name' => $name];
    }
    if (preg_match('/bot\b|crawl|spider|slurp|fetcher|preview/i', $ua)) {
        return ['group' => 'bot', 'name' => 'other'];
    }
    if ($ua === '') {
        return ['group' => 'tool', 'name' => 'empty'];
    }
    // Apache lines carry no Accept-Language, so only the app source can use it.
    $no_language = ($entry['src'] ?? 'app') === 'app' && ($entry['al'] ?? '') === '';
    if ($no_language || max($behaviour['minutes'] ?? [0]) > STATS_BURST_PER_MINUTE) {
        return ['group' => 'suspect', 'name' => 'suspect'];
    }
    // A real browser loads the page's styling or scripts; Apache logs those, so only judge what it has imported.
    if (empty($behaviour['assets'][$ua]) && (strtotime((string)($entry['t'] ?? '')) ?: PHP_INT_MAX) <= $assets_until) {
        return ['group' => 'bot', 'name' => 'page only'];
    }
    return ['group' => 'human', 'name' => 'human'];
}

function stats_match_agent(string $ua, array $agents): ?string
{
    foreach ($agents as $pattern => $name) {
        if (stripos($ua, $pattern) !== false) {
            return $name;
        }
    }
    return null;
}

function stats_monitor_agents(): array
{
    return [
        'UptimeRobot' => 'UptimeRobot', 'Pingdom' => 'Pingdom', 'StatusCake' => 'StatusCake',
        'Better Uptime' => 'Better Stack', 'BetterStack' => 'Better Stack', 'Site24x7' => 'Site24x7',
        'Uptime-Kuma' => 'Uptime Kuma', 'nimbly-host-audit' => 'Nimbly audit',
        'Nimbly infrastructure' => 'Nimbly monitor',
    ];
}

function stats_bot_agents(): array
{
    return [
        'Googlebot' => 'Googlebot', 'Google-InspectionTool' => 'Googlebot', 'GoogleOther' => 'GoogleOther',
        'AdsBot-Google' => 'Google Ads', 'Storebot-Google' => 'Googlebot', 'bingbot' => 'Bingbot',
        'Applebot' => 'Applebot', 'DuckDuckBot' => 'DuckDuckBot', 'YandexBot' => 'YandexBot',
        'Baiduspider' => 'Baiduspider', 'GPTBot' => 'GPTBot', 'ChatGPT-User' => 'ChatGPT',
        'OAI-SearchBot' => 'OpenAI search', 'ClaudeBot' => 'ClaudeBot', 'Claude-User' => 'Claude',
        'Claude-SearchBot' => 'Claude search', 'PerplexityBot' => 'PerplexityBot', 'Perplexity-User' => 'Perplexity',
        'Bytespider' => 'Bytespider', 'CCBot' => 'CCBot', 'Amazonbot' => 'Amazonbot',
        'meta-externalagent' => 'Meta AI', 'facebookexternalhit' => 'Facebook', 'AhrefsBot' => 'AhrefsBot',
        'SemrushBot' => 'SemrushBot', 'MJ12bot' => 'MJ12bot', 'DotBot' => 'DotBot', 'PetalBot' => 'PetalBot',
        'Twitterbot' => 'Twitter/X', 'LinkedInBot' => 'LinkedIn', 'Slackbot' => 'Slack',
        'WhatsApp' => 'WhatsApp', 'Discordbot' => 'Discord', 'TelegramBot' => 'Telegram',
    ];
}

/** Bots that fetch a link preview when someone pastes a link in a chat or post. */
function stats_preview_agents(): array
{
    return ['WhatsApp', 'Facebook', 'LinkedIn', 'Twitter/X', 'Slack', 'Discord', 'Telegram'];
}

function stats_tool_agents(): array
{
    return [
        'curl/' => 'curl', 'Wget' => 'wget', 'python-requests' => 'python', 'python-urllib' => 'python',
        'aiohttp' => 'python', 'httpx' => 'python', 'Scrapy' => 'scrapy', 'Go-http-client' => 'go',
        'okhttp' => 'java', 'Java/' => 'java', 'Apache-HttpClient' => 'java', 'libwww-perl' => 'perl',
        'PostmanRuntime' => 'postman', 'axios' => 'node', 'node-fetch' => 'node', 'undici' => 'node',
        'HeadlessChrome' => 'headless', 'PhantomJS' => 'headless', 'zgrab' => 'scanner', 'masscan' => 'scanner',
    ];
}

function stats_is_probe_path(string $path): bool
{
    return (bool)preg_match(
        '#(^|/)\.(env|git|aws|ssh|svn|hg|DS_Store|htpasswd|vscode)|wp-(login|admin|content|includes|config)'
        . '|xmlrpc|phpmyadmin|pma/|\.php\d?($|[?/])|cgi-bin|/vendor/|actuator|/\.well-known/[^a]|\.(bak|sql|old)($|\?)#i',
        $path
    );
}

function stats_route_type(string $path, string $content_type, int $status): string
{
    if (preg_match('#^/(nb-admin)(/|$)#', $path)) {
        return 'admin';
    }
    if (preg_match('#^/api(/|$)#', $path)) {
        return 'api';
    }
    if ($content_type === 'text/html') {
        return 'page';
    }
    return $status < 400 && $content_type !== '' ? 'file' : 'other';
}

function stats_device(string $ua): string
{
    if (preg_match('/iPad|Tablet|Kindle|Silk|Android(?!.*Mobile)/i', $ua)) {
        return 'tablet';
    }
    return preg_match('/Mobi|iPhone|iPod|Android/i', $ua) ? 'mobile' : 'desktop';
}

function stats_browser(string $ua): string
{
    foreach (['Edg' => 'edge', 'OPR/' => 'opera', 'SamsungBrowser' => 'samsung', 'Firefox' => 'firefox',
        'FxiOS' => 'firefox', 'CriOS' => 'chrome', 'Chrome' => 'chrome', 'Safari' => 'safari'] as $needle => $name) {
        if (str_contains($ua, $needle)) {
            return $name;
        }
    }
    return 'other';
}

/** Complete counts per month of a year, summed from the month files. */
function stats_write_year(string $year, string $stats_dir): void
{
    $months = [];
    $total = [];
    foreach (glob($stats_dir . '/months/' . $year . '-*.json') ?: [] as $file) {
        $month = json_decode((string)file_get_contents($file), true);
        $counts = [];
        foreach ((array)($month['days'] ?? []) as $day) {
            stats_add_counts($counts, stats_day_counts((array)$day));
        }
        $months[basename($file, '.json')] = $counts;
        stats_add_counts($total, $counts);
    }
    ksort($months);
    stats_write_json($stats_dir . '/years/' . $year . '.json',
        ['year' => $year, 'environment' => basename($stats_dir), 'months' => $months, 'total' => $total]);
}

/**
 * Day counts as they sum above day level: daily unique visitors add up to
 * visits, and enriched days are counted.
 */
function stats_day_counts(array $day): array
{
    $day['days'] = 1;
    $day['visits'] = (int)($day['visitors'] ?? 0);
    $day['enriched_days'] = empty($day['enriched']) ? 0 : 1;
    unset($day['visitors'], $day['enriched']);
    return $day;
}

function stats_add_counts(array &$total, array $counts): void
{
    foreach ($counts as $key => $value) {
        if (is_array($value)) {
            $total[$key] ??= [];
            stats_add_counts($total[$key], $value);
        } else {
            $total[$key] = ($total[$key] ?? 0) + (int)$value;
        }
    }
    ksort($total);
}

/**
 * Imports Apache access log lines as request entries (src "apache").
 * Mode "full" takes every line before $before (backfill for days the app did
 * not record); mode "enrich" only takes what never reaches PHP: static files,
 * cached thumbnails and blocked .php probes. A watermark makes reruns safe.
 */
function stats_import_apache(iterable $lines, string $mode, ?int $before = null, array $options = []): array
{
    $tmp_dir = $options['tmp_dir'] ?? stats_tmp_dir();
    $file_base = $options['file_base'] ?? $GLOBALS['SYSTEM']['file_base'];
    $base = $options['base'] ?? '/';
    $host = $options['host'] ?? strtolower((string)parse_url((string)env('SITE_URL', ''), PHP_URL_HOST));
    @mkdir($tmp_dir, 0775, true);
    $watermark_file = $tmp_dir . '/apache.watermark';
    $watermark = is_file($watermark_file) ? (int)file_get_contents($watermark_file) : 0;
    $result = ['imported' => 0, 'skipped' => 0, 'dates' => []];
    $latest = $watermark;
    $buffers = [];
    foreach ($lines as $line) {
        $entry = stats_parse_apache_line((string)$line, $base, $host);
        $time = $entry === null ? 0 : strtotime($entry['t']);
        if ($entry === null || $time <= $watermark || ($before !== null && $time >= $before)
            || ($mode === 'enrich' && !stats_apache_unseen_by_app($entry, $file_base))) {
            $result['skipped']++;
            continue;
        }
        $date = substr($entry['t'], 0, 10);
        $buffers[$date][] = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        $result['imported']++;
        $latest = max($latest, $time);
        if (count($buffers[$date]) >= 1000) {
            file_put_contents($tmp_dir . '/apache-' . $date . '.log', implode("\n", $buffers[$date]) . "\n", FILE_APPEND | LOCK_EX);
            $buffers[$date] = [];
        }
    }
    foreach ($buffers as $date => $buffer) {
        if ($buffer !== []) {
            file_put_contents($tmp_dir . '/apache-' . $date . '.log', implode("\n", $buffer) . "\n", FILE_APPEND | LOCK_EX);
        }
        $result['dates'][] = $date;
    }
    file_put_contents($watermark_file, (string)$latest);
    sort($result['dates']);
    return $result;
}

/** Parses the Apache "combined" or "vhost_combined" format; null for foreign or broken lines. */
function stats_parse_apache_line(string $line, string $base = '/', string $host = ''): ?array
{
    if (!preg_match('#^(?:\S+:\d+ )?(\S+) \S+ \S+ \[([^\]]+)\] "(\S+) (\S+)[^"]*" (\d{3}) \S+(?: "((?:[^"\\\\]|\\\\.)*)" "((?:[^"\\\\]|\\\\.)*)")?#', $line, $match)) {
        return null;
    }
    $time = DateTime::createFromFormat('d/M/Y:H:i:s O', $match[2]);
    $path = $match[4];
    if ($time === false || ($base !== '/' && !str_starts_with($path, $base))) {
        return null;
    }
    $path = substr(stats_site_path($path, $base), 0, 2000);
    $referrer = ($match[6] ?? '-') === '-' ? '' : $match[6];
    return [
        't' => gmdate('Y-m-d\\TH:i:s\\Z', $time->getTimestamp()),
        'm' => substr($match[3], 0, 10),
        'h' => $host,
        'p' => $path,
        's' => (int)$match[5],
        'ct' => stats_guess_content_type($path),
        'ms' => 0,
        'ip' => substr($match[1], 0, 45),
        'ua' => substr(stripcslashes($match[7] ?? ''), 0, 500),
        'ref' => substr(stripcslashes($referrer), 0, 500),
        'al' => '',
        'u' => 0,
        'src' => 'apache',
    ];
}

/** Apache logs carry no content type; derive it from the path like the router would serve it. */
function stats_guess_content_type(string $path): string
{
    $path = strtok($path, '?') ?: '/';
    if (preg_match('#^/api(/|$)#', $path)) {
        return 'application/json';
    }
    $types = [
        'css' => 'text/css', 'js' => 'application/javascript', 'json' => 'application/json', 'xml' => 'application/xml',
        'txt' => 'text/plain', 'pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'svg' => 'image/svg+xml', 'webp' => 'image/webp',
        'avif' => 'image/avif', 'ico' => 'image/x-icon', 'woff' => 'font/woff', 'woff2' => 'font/woff2',
        'ttf' => 'font/ttf', 'mp4' => 'video/mp4', 'webm' => 'video/webm', 'zip' => 'application/zip',
    ];
    $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if (str_starts_with($path, '/img/')) {
        return 'image/webp';
    }
    return $extension === '' || $extension === 'html' ? 'text/html' : ($types[$extension] ?? 'application/octet-stream');
}

/** True for requests .htaccess answers without PHP, so the app never recorded them. */
function stats_apache_unseen_by_app(array $entry, string $file_base): bool
{
    $path = rawurldecode(strtok($entry['p'], '?') ?: '/');
    if ($entry['s'] === 403 && preg_match('#\.php\d?($|/)#i', $path)) {
        return true;
    }
    if (str_starts_with($path, '/img/')) {
        return true;
    }
    if (str_contains($path, '..') || $path === '/') {
        return false;
    }
    foreach (['ext/static', 'core/static'] as $static) {
        if (is_file($file_base . $static . $path)) {
            return true;
        }
    }
    return false;
}
