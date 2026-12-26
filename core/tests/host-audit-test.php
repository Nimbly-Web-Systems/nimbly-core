<?php

define('NIMBLY_HOST_AUDIT_LIBRARY', true);
require_once __DIR__ . '/../cli/host_audit.php';

function audit_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function audit_remove_fixture(string $path): void
{
    if (!is_dir($path)) {
        return;
    }
    $items = scandir($path) ?: [];
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $item_path = $path . '/' . $item;
        if (is_dir($item_path)) {
            audit_remove_fixture($item_path);
        } else {
            unlink($item_path);
        }
    }
    rmdir($path);
}

audit_assert(host_audit_duration_seconds('24h') === 86400, 'parses hour duration');
audit_assert(host_audit_duration_seconds('2d') === 172800, 'parses day duration');
audit_assert(host_audit_duration_seconds('tomorrow') === null, 'rejects invalid duration');

$mail_project = sys_get_temp_dir() . '/nimbly-mail-config-' . bin2hex(random_bytes(4));
mkdir($mail_project);
file_put_contents($mail_project . '/.env', implode("\n", [
    'MAIL_SERVICE=resend',
    'RESEND_API_KEY=secret-value-that-must-not-escape',
    'SMTP_PASSWORD=another-secret',
]) . "\n");
$mail_configuration = host_audit_project_mail_configuration($mail_project);
audit_remove_fixture($mail_project);
audit_assert(
    $mail_configuration === [
        'env_file' => 'readable',
        'recipient' => 'missing',
        'sender' => 'missing',
        'delivery' => 'configured',
        'service' => 'resend',
        'delivery_path' => 'resend_api',
        'resend_api_key' => 'configured',
        'smtp_configuration' => 'partial',
    ],
    'mail audit exposes provider and credential status without secret values'
);
audit_assert(
    !str_contains(json_encode($mail_configuration), 'secret-value')
        && !str_contains(json_encode($mail_configuration), 'another-secret'),
    'mail audit never returns credential values'
);

$scheduler_log = tempnam(sys_get_temp_dir(), 'nimbly-scheduler-test-');
$scheduler_now = time();
file_put_contents($scheduler_log, implode("\n", [
    gmdate('c', $scheduler_now - 120) . ' project=orchestrator duration=0.000s exit_code=1 message=lock unavailable',
    gmdate('c', $scheduler_now - 60) . ' project=example path=/var/www/example duration=0.100s exit_code=0',
]) . "\n");
$scheduler_findings = [];
$scheduler_check = host_audit_scheduler([
    'now' => $scheduler_now,
    'since' => $scheduler_now - 3600,
    'config' => ['scheduler_log' => $scheduler_log, 'scheduler_max_age_minutes' => 5],
], $scheduler_findings);
unlink($scheduler_log);
audit_assert($scheduler_check['failures'] === 0, 'later scheduler success resolves an orchestrator lock collision');
audit_assert($scheduler_findings === [], 'resolved scheduler collision is omitted from findings');
audit_assert(
    host_audit_project_log_is_informational(
        'Nimbly: Error: password reset requested for unknown email example@example.com'
    ),
    'ignores legacy unknown-email password reset events'
);
$runtime_findings = host_audit_runtime_policy_findings(
    ['version_id' => '24.04', 'name' => 'Ubuntu 24.04.4 LTS', 'release_upgrade' => ['available' => true, 'target' => '26.04 LTS']],
    ['version' => '8.2.32', 'cli_version' => '8.4.24', 'handler' => 'apache-module'],
    ['ubuntu_release' => 'current-lts', 'php_line' => 'ubuntu-default', 'php_handler' => 'php-fpm'],
    'stage.example',
    '8.5'
);
audit_assert(count($runtime_findings) === 4, 'reports every runtime policy mismatch');
audit_assert($runtime_findings[0]['expected'] === '26.04 LTS', 'resolves expected current LTS');
audit_assert($runtime_findings[0]['severity'] === 'notice', 'runtime policy drift is maintenance information');
audit_assert($runtime_findings[0]['observed'] === '24.04', 'includes observed runtime value');
audit_assert($runtime_findings[0]['host'] === 'stage.example', 'includes affected host');
$latest_runtime_findings = host_audit_runtime_policy_findings(
    [
        'version_id' => '22.04', 'name' => 'Ubuntu 22.04.5 LTS',
        'release_upgrade' => ['available' => true, 'target' => '24.04.5 LTS'],
        'upgrade_path' => ['meta_release_lts' => ['entries' => [['version' => '24.04.5 LTS', 'dist' => 'noble'], ['version' => '26.04.1 LTS', 'dist' => 'resolute']]]],
    ],
    ['version' => '8.4', 'cli_version' => '8.2.34', 'handler' => 'php-fpm'],
    ['ubuntu_release' => 'current-lts', 'php_line' => 'ubuntu-default', 'php_handler' => 'php-fpm'],
    'prod.example',
    '8.5'
);
audit_assert($latest_runtime_findings[0]['expected'] === '26.04 LTS', 'the expected Ubuntu is the newest LTS, not the next step offered');
audit_assert(
    $latest_runtime_findings[1]['expected'] === 'PHP 8.5, as Ubuntu 26.04 has it' && $latest_runtime_findings[1]['observed'] === '8.4',
    'the expected PHP is the one the newest LTS carries'
);
audit_assert(
    count(host_audit_runtime_policy_findings(
        ['version_id' => '26.04', 'upgrade_path' => ['meta_release_lts' => ['entries' => [['version' => '26.04.1 LTS']]]]],
        ['version' => '8.4', 'cli_version' => '8.4.26', 'handler' => 'php-fpm'],
        ['ubuntu_release' => 'current-lts', 'php_line' => 'ubuntu-default', 'php_handler' => 'php-fpm'],
        'prod.example',
        'unknown'
    )) === 0,
    'a PHP that could not be asked reports nothing'
);
audit_assert(host_audit_php_package_minor('{"entries":[{"binary_package_version":"2:8.5+99ubuntu1","pocket":"Release"}]}') === '8.5', 'the PHP line is read from the version of Ubuntu\'s php package');
audit_assert(host_audit_php_package_minor('') === 'unknown' && host_audit_ubuntu_default_php_minor('../x') === 'unknown', 'and is unknown without an answer or a release name');
audit_assert(host_audit_web_php_minor('SetHandler "proxy:unix:/run/php/php8.4-fpm.sock|fcgi://localhost/"') === '8.4', 'the web PHP version is read from a socket that names it');
audit_assert(
    host_audit_web_php_minor('SetHandler "proxy:unix:/run/php/php-fpm.sock|fcgi://localhost/"', fn($path) => $path === '/run/php/php-fpm.sock' ? '/run/php/php8.4-fpm.sock' : '') === '8.4',
    'and through the link when the socket names none'
);
audit_assert(host_audit_web_php_minor('SetHandler "proxy:unix:/run/php/php-fpm.sock|fcgi://localhost/"', fn($path) => '') === null, 'or not at all when the link is gone');
$explicit_runtime_findings = host_audit_runtime_policy_findings(
    ['version_id' => '26.04', 'name' => 'Ubuntu 26.04 LTS', 'release_upgrade' => ['available' => false]],
    ['version' => '8.4.24', 'cli_version' => '8.4.24', 'handler' => 'php-fpm'],
    ['ubuntu_release' => 'current-lts', 'php_line' => '8.5', 'php_handler' => 'php-fpm'],
    'stage.example'
);
audit_assert(count($explicit_runtime_findings) === 1, 'supports an explicit PHP infrastructure baseline');
audit_assert($explicit_runtime_findings[0]['expected'] === 'PHP 8.5', 'reports the explicit PHP target');
audit_assert(
    host_audit_project_log_is_informational(
        'Nimbly: Password reset requested for unknown email example@example.com'
    ),
    'ignores informational unknown-email password reset events'
);

$release_upgrade = host_audit_release_upgrade(
    "New release '26.04 LTS' available.\nRun 'do-release-upgrade' to upgrade to it."
);
audit_assert($release_upgrade['available'] === true, 'detects available OS release upgrade');
audit_assert($release_upgrade['target'] === '26.04 LTS', 'extracts OS release target');
audit_assert(
    host_audit_release_upgrade('No new release found.')['available'] === false,
    'records that no OS release upgrade was offered'
);
$no_offer_findings = host_audit_runtime_policy_findings(
    ['version_id' => '24.04', 'name' => 'Ubuntu 24.04 LTS', 'release_upgrade' => ['available' => false, 'target' => null]],
    ['version' => '8.5.1', 'cli_version' => '8.5.1', 'handler' => 'php-fpm'],
    ['ubuntu_release' => 'current-lts', 'php_line' => '8.5', 'php_handler' => 'php-fpm'],
    'stage.example'
);
audit_assert($no_offer_findings === [], 'absence of an offered upgrade does not establish or report Ubuntu currency');
$gated_path_findings = host_audit_runtime_policy_findings(
    [
        'version_id' => '24.04',
        'name' => 'Ubuntu 24.04 LTS',
        'release_upgrade' => ['available' => false, 'target' => null],
        'upgrade_path' => ['meta_release_lts' => ['entries' => [[
            'version' => '26.04 LTS', 'codename' => 'Resolute Raccoon',
            'dist' => 'resolute', 'supported_raw' => '0',
        ]]]],
    ],
    ['version' => '8.5.1', 'cli_version' => '8.5.1', 'handler' => 'php-fpm'],
    ['ubuntu_release' => 'current-lts', 'php_line' => '8.5', 'php_handler' => 'php-fpm'],
    'stage.example'
);
audit_assert(
    count($gated_path_findings) === 1 && $gated_path_findings[0]['expected'] === '26.04 LTS',
    'published LTS drift remains visible when Canonical has not offered the upgrade path'
);
$meta_entries = host_audit_parse_meta_release(
    "Dist: resolute\nName: Resolute Raccoon\nVersion: 26.04 LTS\nSupported: 0\n"
);
audit_assert($meta_entries[0]['supported_raw'] === '0', 'preserves raw Canonical Supported metadata');
audit_assert(
    host_audit_php_handler(' php_module (shared)', '') === 'apache-module',
    'detects Apache PHP module'
);
audit_assert(
    host_audit_php_handler('php8.3.load', '') === 'apache-module',
    'detects enabled Apache PHP module file'
);
audit_assert(
    host_audit_php_handler(
        ' proxy_fcgi_module (shared)',
        'SetHandler "proxy:unix:/run/php/php8.4-fpm.sock|fcgi://localhost"'
    ) === 'php-fpm',
    'detects PHP-FPM handler'
);
audit_assert(
    host_audit_security_updates_from_pro(
        '{"summary":{"num_standard_security_updates":7}}'
    ) === 7,
    'parses Ubuntu Pro security updates'
);

$findings = [
    host_audit_finding(
        'php:warning:test',
        'warning',
        'project',
        'PHP warning',
        'first',
        100,
        'example'
    ),
    host_audit_finding(
        'php:warning:test',
        'warning',
        'project',
        'PHP warning',
        'second',
        200,
        'example'
    ),
];
$grouped = host_audit_group_findings($findings);
audit_assert(count($grouped) === 1, 'groups stable finding ids');
audit_assert($grouped[0]['count'] === 2, 'counts grouped findings');
audit_assert($grouped[0]['first_seen'] === gmdate('c', 100), 'keeps first timestamp');
audit_assert($grouped[0]['last_seen'] === gmdate('c', 200), 'keeps last timestamp');
$reset_404_findings = host_audit_group_findings([
    host_audit_finding('request:validated-reset-404:example', 'warning', 'project', 'Reset 404', 'safe', 100, 'example'),
    host_audit_finding('request:validated-reset-404:example', 'warning', 'project', 'Reset 404', 'safe', 200, 'example'),
]);
audit_assert($reset_404_findings[0]['severity'] === 'critical', 'escalates second validated reset 404');

$jails = host_audit_fail2ban_jails("Status\n`- Jail list:\tsshd, recidive, apache-php-scan\n");
audit_assert($jails === ['apache-php-scan', 'recidive', 'sshd'], 'parses jail list');

$counts = host_audit_fail2ban_counts(
    "Currently failed:\t4\nTotal failed:\t100\nCurrently banned:\t2\nTotal banned:\t50\n"
);
audit_assert($counts['currently_banned'] === 2, 'parses current bans');
audit_assert($counts['total_failed'] === 100, 'parses total failures');

$access = host_audit_parse_access_line(
    'stage.example:443 10.0.0.1 - - [24/Jul/2026:20:30:00 +0000] '
    . '"GET /nimbly-site/api HTTP/1.1" 503 123'
);
audit_assert($access !== null, 'parses vhost access line');
audit_assert($access['status'] === 503, 'parses HTTP status');
audit_assert($access['path'] === '/nimbly-site/api', 'parses request path');
audit_assert($access['vhost'] === 'stage.example', 'parses logged Apache vhost');
audit_assert($access['own_check'] === false, 'a visitor is not our own check');
$own = host_audit_parse_access_line('127.0.0.1 - - [24/Jul/2026:20:30:00 +0000] "GET /zz-unknown-page-x HTTP/2.0" 404 9021');
audit_assert($own !== null && $own['own_check'] === true, 'a request over the loopback address is our own check');
audit_assert(
    host_audit_project_from_path($access['path'], ['nimbly-site']) === 'nimbly-site',
    'attributes request path to project'
);
audit_assert(
    host_audit_project_from_path('/wp-admin/install.php', ['nimbly-site']) === null,
    'does not attribute scanner paths to projects'
);
audit_assert(
    !host_audit_404_creates_finding(['route_type' => 'dynamic', 'count' => 100]),
    'does not turn repeated unverified internet paths into application findings'
);
audit_assert(
    host_audit_404_creates_finding(['route_type' => 'known', 'count' => 1]),
    'reports a missing route when authoritative route knowledge establishes ownership'
);
$reset_route = host_audit_normalize_route_pattern('/password-reset/user-uuid/secret-token');
audit_assert($reset_route['pattern'] === '/password-reset/(uuid)/(key)', 'redacts reset route values');
audit_assert($reset_route['type'] === 'dynamic', 'does not infer route ownership from a URL shape');
$f14_routes = host_audit_known_routes_for_target(
    ['F-14 Association' => ['/', '/members']],
    ['project' => 'F-14 Association', 'label' => 'F-14 Association']
);
audit_assert($f14_routes === ['/', '/members'], 'selects authoritative routes for the attributed application');
audit_assert(
    host_audit_known_routes_for_target(['/'], ['project' => 'F-14 Association']) === [],
    'rejects ambiguous global route assumptions'
);
$dynamic_route = host_audit_normalize_route_pattern('/article/12345');
audit_assert($dynamic_route['pattern'] === '/article/(id)', 'normalizes numeric dynamic route');
audit_assert(
    host_audit_501_is_rejected_method_probe([
        'status' => 501,
        'method' => 'UPWN',
    ]),
    'filters rejected probes using unknown HTTP methods'
);
audit_assert(
    !host_audit_501_is_rejected_method_probe([
        'status' => 501,
        'method' => 'POST',
    ]),
    'keeps genuine 501 application responses'
);
audit_assert(
    host_audit_project_from_path(
        '/harmony-playground-app/api',
        ['harmony-playground-app' => 'HP App']
    ) === 'HP App',
    'maps an Apache alias to its inventory project'
);
audit_assert(
    host_audit_project_from_host(
        'koen.staging.example:443',
        ['koen.staging.example' => 'Koen']
    ) === 'Koen',
    'maps a logged vhost to its project'
);
$host_attribution = host_audit_request_attribution(
    [
        'vhost' => 'koen.staging.example',
        'path' => '/missing-page',
    ],
    [],
    ['koen.staging.example' => 'Koen'],
    ['koen.staging.example' => true]
);
audit_assert($host_attribution['project'] === 'Koen', 'prefers hostname project attribution');
$server_attribution = host_audit_request_attribution(
    [
        'vhost' => 'staging.example',
        'path' => '/robots.txt',
    ],
    [],
    [],
    ['staging.example' => true]
);
audit_assert($server_attribution['type'] === 'server', 'labels a known generic vhost as server traffic');
$implicit_server_attribution = host_audit_request_attribution(
    [
        'vhost' => null,
        'path' => '/robots.txt',
    ],
    [],
    [],
    ['staging.example' => true]
);
audit_assert(
    $implicit_server_attribution['type'] === 'server',
    'labels hostless traffic as server traffic when Apache has one known vhost'
);
$unknown_attribution = host_audit_request_attribution(
    [
        'vhost' => 'scanner.invalid',
        'path' => '/missing-page',
    ],
    [],
    [],
    ['staging.example' => true]
);
audit_assert($unknown_attribution['type'] === 'unknown-host', 'labels unknown vhost traffic explicitly');

$apache_project = host_audit_apache_project(
    'groene-chemie',
    ['groenechemie' => '/var/www/nimbly-groenechemie'],
    [],
    []
);
audit_assert(
    $apache_project['path'] === '/var/www/nimbly-groenechemie',
    'matches compact Apache aliases'
);
$apache_project_override = host_audit_apache_project(
    'hp-app',
    ['harmony-playground-app' => '/var/www/harmony-playground-app'],
    [],
    ['hp-app' => 'harmony-playground-app']
);
audit_assert(
    $apache_project_override['path'] === '/var/www/harmony-playground-app',
    'uses explicit Apache alias overrides'
);
$apache_vhost_project = host_audit_apache_project(
    'f-14association',
    [],
    ['f14tomcatassociation.org' => '/var/www/f-14association'],
    []
);
audit_assert(
    $apache_vhost_project['path'] === '/var/www/f-14association',
    'matches Apache virtual-host document roots'
);
$apache_vhost_override = host_audit_apache_project(
    'oddone',
    [],
    ['oddone.stage.example' => '/var/www/nimbly-oddone'],
    ['oddone' => 'nimbly-oddone']
);
audit_assert(
    $apache_vhost_override['path'] === '/var/www/nimbly-oddone',
    'an override can name a virtual-host folder'
);

$security_activity = host_audit_parse_security_activity(
    "NOTICE [sshd] Ban 192.0.2.1\nNOTICE [recidive] Ban 192.0.2.2\n",
    "Failed password for invalid user test\nInvalid user scan from 192.0.2.3\n"
);
audit_assert($security_activity['new_bans'] === 2, 'counts window bans');
audit_assert($security_activity['ssh_failures'] === 2, 'counts SSH failures');
audit_assert($security_activity['bot_bans'] === [], 'lists only the bans of the Nimbly bot rules');

$bot_activity = host_audit_parse_security_activity(
    "2026-10-10 03:36:36,219 fail2ban.actions        [729]: NOTICE  [nimbly-tripwire] Ban 192.0.2.7\n"
    . "2026-10-10 04:00:00,000 fail2ban.actions        [729]: NOTICE  [nimbly-tripwire] Ban 2001:db8::7\n"
    . "2026-10-10 05:00:00,000 fail2ban.actions        [729]: NOTICE  [nimbly-pace] Ban 192.0.2.7\n"
    . "2026-10-10 06:00:00,000 fail2ban.actions        [729]: NOTICE  [nimbly-pace] Ban 192.0.2.7\n"
    . "2026-10-10 06:00:01,000 fail2ban.actions        [729]: NOTICE  [nimbly-pace] Restore Ban 192.0.2.9\n"
    . "2026-10-10 06:00:02,000 fail2ban.actions        [729]: NOTICE  [sshd] Ban 192.0.2.8\n",
    ''
);
audit_assert($bot_activity['new_bans'] === 5, 'counts bans from the fail2ban log file, without restored ones');
audit_assert(array_keys($bot_activity['bot_bans']) === ['nimbly-pace', 'nimbly-tripwire'], 'groups bot bans by rule');
audit_assert($bot_activity['bot_bans']['nimbly-tripwire']['addresses'] === 2, 'lists IPv4 and IPv6 addresses');
audit_assert($bot_activity['bot_bans']['nimbly-pace']['banned'][0]['bans'] === 2, 'counts repeated bans of one address');
audit_assert(
    $bot_activity['bot_bans']['nimbly-pace']['banned'][0]['last_at'] === gmdate('c', strtotime('2026-10-10 06:00:00')),
    'keeps the time of the last ban'
);
$zoned_activity = host_audit_parse_security_activity(
    "2026-10-10 06:00:00,000 fail2ban.actions [729]: NOTICE  [nimbly-pace] Ban 192.0.2.7\n",
    '',
    new DateTimeZone('Europe/Amsterdam')
);
audit_assert(
    $zoned_activity['bot_bans']['nimbly-pace']['banned'][0]['last_at'] === '2026-10-10T04:00:00+00:00',
    'reads ban times in the server time zone'
);
$banned_addresses = host_audit_banned_addresses($bot_activity['bot_bans']);
audit_assert(array_keys($banned_addresses) === ['192.0.2.7', '2001:db8::7'], 'collects the banned addresses');
$banned_clients = [];
foreach ([
    '192.0.2.7 - - [10/Oct/2026:05:00:00 +0000] "GET /nb-0123456789ab/ HTTP/1.1" 418 12 "-" "ExampleBot/1.0" 1200',
    'example.org:443 192.0.2.7 - - [10/Oct/2026:05:00:01 +0000] "GET /about HTTP/1.1" 200 900 "-" "ExampleBot/1.0"',
    '192.0.2.50 - - [10/Oct/2026:05:00:02 +0000] "GET / HTTP/1.1" 200 900 "-" "Visitor"',
] as $access_line) {
    host_audit_note_banned_client(
        $banned_clients,
        $banned_addresses,
        $access_line,
        host_audit_parse_access_line($access_line),
        'fixture'
    );
}
$described = host_audit_describe_bot_bans($bot_activity['bot_bans'], $banned_clients);
$described_ban = $described['nimbly-pace']['banned'][0];
audit_assert(array_keys($banned_clients) === ['192.0.2.7'], 'reads only the requests of banned addresses');
audit_assert($described_ban['agent'] === 'ExampleBot/1.0', 'adds the agent name of a banned address');
audit_assert($described_ban['requests'] === 2 && $described_ban['statuses'] === [418 => 1, 200 => 1], 'adds its request counts');
audit_assert($described_ban['sites'] === ['fixture', 'example.org'], 'adds the sites it asked');
audit_assert($described_ban['sample'][0] === 'GET /nb-0123456789ab/ 418', 'adds sample requests');
audit_assert($described['nimbly-tripwire']['banned'][1]['requests'] === 0, 'a banned address without requests stays listed');
audit_assert(
    array_slice(host_audit_default_config()['required_fail2ban_jails'], -3) === ['nimbly-pace', 'nimbly-notfound', 'nimbly-tripwire'],
    'requires the three bot rules'
);

$metrics = [];
host_audit_add_project_php_event(
    $metrics,
    '[php:error] PHP Warning in /var/www/nimbly-site/core/lib/test.php on line 10',
    ['nimbly-site']
);
audit_assert($metrics['nimbly-site']['php_errors'] === 1, 'attributes PHP event');
host_audit_add_project_php_event(
    $metrics,
    '[php:error] PHP Warning in /var/www/unknown/core/lib/test.php on line 10',
    ['nimbly-site']
);
audit_assert(!isset($metrics['unknown']), 'ignores PHP events outside registered projects');

$project_checks = [
    'nimbly-site' => ['available' => true],
    'other' => ['available' => true],
];
$merged_metrics = host_audit_merge_project_metrics(
    $project_checks,
    ['nimbly-site' => [
        'requests' => 12,
        'status_counts' => ['2xx' => 9, '3xx' => 1, '4xx' => 1, '5xx' => 1],
        'http_5xx' => 1,
        'php_errors' => 2,
    ]]
);
audit_assert($merged_metrics['nimbly-site']['requests'] === 12, 'merges project traffic');
audit_assert(
    $merged_metrics['nimbly-site']['status_counts']['2xx'] === 9,
    'merges project status distribution'
);
audit_assert($merged_metrics['other']['requests'] === 0, 'defaults missing project traffic');

$message = host_audit_normalize_message(
    'Undefined array key uuid in /var/www/site/data.php on line 127'
);
audit_assert(str_contains($message, 'line {n}'), 'normalizes line numbers');

$redacted = host_audit_redact(
    'token=secret-value password=hunter2 "api_key":"json-secret" Authorization: Bearer abc123'
);
audit_assert(!str_contains($redacted, 'secret-value'), 'redacts token');
audit_assert(!str_contains($redacted, 'hunter2'), 'redacts password');
audit_assert(!str_contains($redacted, 'json-secret'), 'redacts JSON secrets');
audit_assert(!str_contains($redacted, 'abc123'), 'redacts bearer tokens');

audit_assert(host_audit_exit_code('ok') === 0, 'healthy exit code');
audit_assert(host_audit_exit_code('warning') === 1, 'warning exit code');
audit_assert(host_audit_exit_code('critical') === 2, 'critical exit code');
audit_assert(host_audit_exit_code('unknown') === 3, 'unknown exit code');

$fixture = sys_get_temp_dir() . '/nimbly-host-audit-test-' . bin2hex(random_bytes(4));
mkdir($fixture . '/ext/data/.jobs', 0755, true);
mkdir($fixture . '/ext/.git/rebase-merge', 0755, true);
mkdir($fixture . '/apache-sites', 0755, true);
file_put_contents(
    $fixture . '/apache-sites/project.conf',
    "<VirtualHost *:443>\n"
    . "    ServerName koen.staging.example\n"
    . "    ServerAlias www.koen.staging.example\n"
    . "    DocumentRoot /var/www/Koen\n"
    . "    ErrorLog \${APACHE_LOG_DIR}/koen-error.log\n"
    . "    CustomLog \${APACHE_LOG_DIR}/koen-access.log combined\n"
    . "</VirtualHost>\n"
    . "<VirtualHost *:443>\n"
    . "    ServerName old-koen.example\n"
    . "    Redirect permanent / https://koen.staging.example/\n"
    . "</VirtualHost>\n"
);
file_put_contents(
    $fixture . '/ext/data/.jobs/failed-job',
    json_encode(['status' => 'failed', 'last_error' => 'Example failure', '_modified' => time()])
);
file_put_contents(
    $fixture . '/ext/data/.jobs/old-failed-job',
    json_encode(['status' => 'failed', 'last_error' => 'Historical failure', '_modified' => time() - 172800])
);
file_put_contents(
    $fixture . '/ext/data/.jobs/running-job',
    json_encode(['status' => 'running'])
);
touch($fixture . '/ext/data/.jobs/running-job', time() - 7200);
file_put_contents($fixture . '/ext/.git/HEAD', "ref: refs/heads/live\n");
mkdir($fixture . '/ext/.git/refs/heads', 0755, true);
file_put_contents($fixture . '/ext/.git/refs/heads/live', str_repeat('a', 40) . "\n");

$fixture_findings = [];
$fixture_context = [
    'now' => time(),
    'since' => time() - 86400,
    'config' => ['job_running_stale_minutes' => 30],
];
mkdir($fixture . '/ext/data/.state', 0755, true);
file_put_contents($fixture . '/ext/data/.state/fatal-incident-recent', json_encode([
    'signature' => str_repeat('b', 64), 'file' => 'ext/lib/example.php', 'line' => 12, 'overflow' => 3,
    'last_at' => time() - 60, 'events' => array_merge([time() - 3000000], range(time() - 260, time() - 60)),
]));
file_put_contents($fixture . '/ext/data/.state/fatal-incident-old', json_encode([
    'signature' => str_repeat('c', 64), 'last_at' => time() - 3000000, 'events' => [time() - 3000000],
]));
$fatal_incidents = host_audit_project_fatal_incidents($fixture, time());
audit_assert(count($fatal_incidents['incidents']) === 1 && $fatal_incidents['omitted'] === 0, 'lists fatal incidents of the last 30 days');
audit_assert($fatal_incidents['incidents'][0]['event_count'] === 201, 'counts the events of the last 30 days');
audit_assert(count($fatal_incidents['incidents'][0]['events']) === 100, 'keeps the latest 100 event times');
audit_assert(
    $fatal_incidents['incidents'][0]['file'] === 'ext/lib/example.php' && $fatal_incidents['incidents'][0]['overflow'] === 3,
    'keeps where a fatal incident happened and its overflow'
);
audit_assert(host_audit_project_fatal_incidents($fixture . '/missing', time())['incidents'] === [], 'a site without incidents has none');

$job_counts = host_audit_project_jobs(
    'fixture',
    $fixture,
    $fixture_context,
    $fixture_findings
);
audit_assert($job_counts['failed'] === 2, 'counts retained failed jobs');
audit_assert($job_counts['failed_recent'] === 1, 'counts failed jobs inside the audit window');
audit_assert($job_counts['running'] === 1, 'counts running jobs');
audit_assert(
    count(array_filter(
        $fixture_findings,
        fn(array $finding): bool => str_starts_with($finding['id'], 'job:failed:')
    )) === 1,
    'reports only failed jobs inside the audit window'
);
audit_assert(
    count(array_filter(
        $fixture_findings,
        fn(array $finding): bool => str_starts_with($finding['id'], 'job:stale:')
    )) === 1,
    'reports stale running jobs'
);
$git_state = host_audit_git_state($fixture . '/ext');
audit_assert($git_state['branch'] === 'live', 'reads git branch');
audit_assert($git_state['operation'] === 'rebase', 'detects interrupted rebase');
$vhosts = host_audit_apache_vhosts($fixture . '/apache-sites');
audit_assert(
    ($vhosts['koen.staging.example'] ?? '') === '/var/www/Koen',
    'maps Apache ServerName to its document root'
);
audit_assert(
    ($vhosts['www.koen.staging.example'] ?? '') === '/var/www/Koen',
    'maps Apache ServerAlias to its document root'
);
audit_assert(
    ($vhosts['old-koen.example'] ?? '') === '@redirect:koen.staging.example',
    'maps redirect-only Apache hosts to their target host'
);
$apache_logs = host_audit_apache_log_roots(
    $fixture . '/apache-sites',
    '/var/log/apache2'
);
audit_assert(
    ($apache_logs['access']['/var/log/apache2/koen-access.log'] ?? '') === '/var/www/Koen',
    'maps project access logs to their document root'
);
audit_assert(
    ($apache_logs['error']['/var/log/apache2/koen-error.log'] ?? '') === '/var/www/Koen',
    'maps project error logs to their document root'
);
audit_assert(
    host_audit_log_project(
        '/var/log/apache2/koen-access.log.1',
        ['/var/log/apache2/koen-access.log' => 'Koen']
    ) === 'Koen',
    'attributes rotated project logs'
);
$fpm_local = fn(int $ago): string => (new DateTime('@' . (time() - $ago)))
    ->setTimezone(host_audit_local_timezone())
    ->format('d-M-Y H:i:s');
file_put_contents(
    $fixture . '/php8.4-fpm.log',
    '[' . $fpm_local(172800) . "] WARNING: [pool www] server reached pm.max_children setting (5), consider raising it\n"
    . '[' . $fpm_local(3600) . "] WARNING: [pool www] server reached pm.max_children setting (5), consider raising it\n"
    . '[' . $fpm_local(1800) . "] NOTICE: error log file re-opened\n"
);
$fpm_findings = [];
$fpm_limit = host_audit_php_fpm_worker_limit([
    'since' => time() - 86400,
    'config' => ['php_fpm_log_glob' => $fixture . '/php*-fpm.log'],
], $fpm_findings);
audit_assert($fpm_limit['count'] === 1, 'counts PHP-FPM worker limit events inside the audit window');
audit_assert($fpm_limit['pools'] === ['www' => 5], 'reports the PHP-FPM pool and its worker limit');
audit_assert(
    abs(strtotime((string)$fpm_limit['last_seen']) - (time() - 3600)) < 5,
    'reads PHP-FPM log times in the server time zone'
);
audit_assert(
    ($fpm_findings[0]['id'] ?? '') === 'php-fpm:worker-limit:www',
    'reports a reached PHP-FPM worker limit as a finding'
);
$slow_entry = fn(int $ago, string $call): string => "\n[" . $fpm_local($ago) . "]  [pool www] pid 4242\n"
    . "script_filename = /var/www/site/index.php\n"
    . "[0x00007f0000000010] {$call}() /var/www/site/core/lib/http.php:88\n"
    . "[0x00007f0000000020] run() /var/www/site/index.php:12\n";
file_put_contents(
    $fixture . '/php8.4-fpm-slow.log',
    $slow_entry(172800, 'curl_exec') . $slow_entry(7200, 'curl_exec') . $slow_entry(3600, 'curl_exec')
    . $slow_entry(600, 'flock')
);
$slow = host_audit_php_fpm_slow_requests([
    'since' => time() - 86400,
    'config' => ['php_fpm_slow_log_glob' => $fixture . '/php*-fpm-slow.log'],
]);
audit_assert($slow['count'] === 3, 'counts slow PHP requests inside the audit window');
audit_assert(
    count($slow['requests']) === 2
        && $slow['requests'][0]['trace'][0] === 'flock() /var/www/site/core/lib/http.php:88'
        && $slow['requests'][1]['count'] === 2
        && $slow['requests'][1]['script'] === '/var/www/site/index.php',
    'groups slow PHP requests by script and the call they were stuck in'
);
// host:sites finds the Nimbly checkouts Apache serves and judges their answers.
$sites_fixture = sys_get_temp_dir() . '/nimbly-host-sites-' . getmypid();
foreach (['one', 'two', 'plain'] as $name) {
    mkdir($sites_fixture . '/www/' . $name . '/ext', 0755, true);
}
foreach (['one', 'two'] as $name) {
    mkdir($sites_fixture . '/www/' . $name . '/core/lib', 0755, true);
    touch($sites_fixture . '/www/' . $name . '/core/lib/run.php');
}
mkdir($sites_fixture . '/sites-enabled');
file_put_contents($sites_fixture . '/sites-enabled/one.conf', implode("\n", [
    '<VirtualHost *:80>', '  ServerName one.example', '  Redirect permanent / https://one.example/', '</VirtualHost>',
    '<VirtualHost *:443>', '  ServerName www.one.example', '  Redirect permanent / https://one.example/', '</VirtualHost>',
    '<VirtualHost *:443>', '  ServerName One.Example', '  ServerAlias www.one.example', "  DocumentRoot {$sites_fixture}/www/one", '</VirtualHost>',
]));
file_put_contents($sites_fixture . '/sites-enabled/stage.conf', implode("\n", [
    '<VirtualHost *:443>', '  ServerName stage.example', "  DocumentRoot {$sites_fixture}/www/plain",
    "  Alias /plain {$sites_fixture}/www/plain", '</VirtualHost>',
]));
// an alias outside any host is served by the server's own host
file_put_contents($sites_fixture . '/sites-enabled/two.conf', "Alias /two/ \"{$sites_fixture}/www/two/\"\n");
$found = host_sites_discover($sites_fixture . '/sites-enabled');
audit_assert(array_column($found, 'url') === ['https://one.example', 'https://stage.example/two'],
    'finds Nimbly checkouts at a host root and under an alias, and nothing else');
audit_assert($found[1]['path'] === $sites_fixture . '/www/two', 'keeps the checkout path of a site');
audit_assert($found[0]['seen'] === true && $found[1]['seen'] === true, 'a checkout it can read is seen');
if (function_exists('posix_geteuid') && posix_geteuid() !== 0) {
    // a folder this user may not look into stays a candidate
    mkdir($sites_fixture . '/www/closed/core/lib', 0755, true);
    file_put_contents($sites_fixture . '/sites-enabled/closed.conf', "Alias /closed/ \"{$sites_fixture}/www/closed/\"\n");
    foreach (['default.example' => 80, 'site.example' => 443] as $name => $port) {
        mkdir($sites_fixture . '/www/' . $name);
        chmod($sites_fixture . '/www/' . $name, 0000);
        file_put_contents($sites_fixture . '/sites-enabled/' . $name . '.conf', implode("\n", [
            "<VirtualHost *:{$port}>", "  ServerName {$name}", "  DocumentRoot {$sites_fixture}/www/{$name}", '</VirtualHost>',
        ]));
    }
    chmod($sites_fixture . '/www/closed', 0000);
    $urls = array_column(host_sites_discover($sites_fixture . '/sites-enabled'), 'url');
    $closed = array_values(array_filter(host_sites_discover($sites_fixture . '/sites-enabled'), fn ($site) => str_ends_with($site['url'], '/closed')));
    chmod($sites_fixture . '/www/closed', 0755);
    chmod($sites_fixture . '/www/default.example', 0755);
    chmod($sites_fixture . '/www/site.example', 0755);
    audit_assert(in_array('https://site.example', $urls, true) && !in_array('https://default.example', $urls, true),
        'a closed folder is a candidate on an https host, not on the default host without https');
    audit_assert(count($closed) === 1 && $closed[0]['seen'] === false, 'a folder it may not read is a candidate, not seen');
}
audit_remove_fixture($sites_fixture);
audit_assert(host_sites_same_host('one.example', 'WWW.one.example') && !host_sites_same_host('old.example', 'one.example'),
    'a home page on www is the same site, one on another host is not');

$good_answers = [
    '/' => ['status' => 200, 'size' => 900, 'body' => '<link rel="stylesheet" href="/app.css?v=abc123">'],
    '/app.css' => ['status' => 200, 'size' => 50], '/app.js' => ['status' => 200, 'size' => 60],
    '/login' => ['status' => 200, 'size' => 70], '/zz-unknown-page-x' => ['status' => 404, 'size' => 80],
    '/health' => ['status' => 200, 'size' => 3], 'tripwire' => ['status' => 418, 'size' => 47],
];
audit_assert(host_sites_failures($good_answers, 'abc123') === [], 'a site that answers as expected has no failures');
$bad_answers = $good_answers;
$bad_answers['/zz-unknown-page-x']['status'] = 200;
$bad_answers['tripwire']['status'] = 404;
audit_assert(count(host_sites_failures($bad_answers, 'abc123')) === 2, 'an unknown page that answers 200 and a tripwire that does not answer 418 both fail');
audit_assert(host_sites_failures($good_answers, 'other') === ['the home page does not load app.css?v=other'],
    'a home page with an older stylesheet fails');
unset($bad_answers['tripwire']);
$bad_answers['/zz-unknown-page-x']['status'] = 404;
audit_assert(host_sites_failures($bad_answers, 'abc123') === [], 'a site without a tripwire is not failed for it');
audit_assert(host_sites_failures($good_answers, '') === ['no stylesheet version: ext/static/app.version is missing and the home page names none'], 'a site without a version fails');
$down_answers = $good_answers;
foreach (['/', '/login', '/zz-unknown-page-x', '/health'] as $down_path) {
    $down_answers[$down_path]['status'] = 503;
}
audit_assert(
    array_filter(host_sites_failures($down_answers, ''), fn($failure) => str_contains($failure, 'version')) === [],
    'a site that does not answer is not said to miss its version file'
);
$line_answers = $good_answers;
unset($line_answers['/']['body']);
audit_assert(
    host_sites_line(['url' => 'https://one.example', 'answers' => $line_answers, 'failures' => [], 'ok' => true])
        === 'https://one.example | / 200:900 | /app.css 200:50 | /app.js 200:60 | /login 200:70 | /zz-unknown-page-x 404:80 | /health 200:3 | tripwire 418:47 | ok',
    'prints one line per site with every answer'
);

audit_remove_fixture($fixture);

echo "Host audit tests passed\n";
