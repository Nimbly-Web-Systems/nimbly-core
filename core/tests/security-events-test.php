<?php

// A new or removed account, changed roles and a changed API access switch are
// security events in the system log, with the change and without an address.

$fixture = sys_get_temp_dir() . '/nimbly-security-events-' . bin2hex(random_bytes(6));
$GLOBALS['SYSTEM'] = ['file_base' => $fixture . '/', 'env_paths' => ['ext', 'core'], 'variables' => [], 'request_time' => time()];

function load_library($library)
{
    if (in_array($library, ['data', 'util', 'event', 'history', 'log', 'stats', 'env'], true)) {
        require_once dirname(__DIR__) . '/lib/' . $library . '.php';
    }
}
function username_get() { return 'tester'; }

require_once dirname(__DIR__) . '/lib/data.php';

function security_test_assert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

mkdir($fixture . '/ext/data', 0750, true);
file_put_contents($fixture . '/.env', "APP_ENV=dev\n");
$log = $fixture . '/system.log';
ini_set('error_log', $log);
$events = function () use ($log) {
    $lines = is_file($log) ? file($log, FILE_IGNORE_NEW_LINES) : [];
    file_put_contents($log, '');
    return array_values(array_filter(array_map(fn($line) => str_contains($line, 'event=') ? substr($line, strpos($line, 'event=')) : null, $lines)));
};

data_create('users', '.meta', ['fields' => []]);
data_create('users', 'u1', ['email' => 'ann@example.com', 'roles' => 'member']);
$created = $events();
security_test_assert(count($created) === 1 && str_starts_with($created[0], 'event=account.created ') && str_contains($created[0], '"to":"member"'), 'new account logged with its roles');

data_update('users', 'u1', ['name' => 'Ann']);
security_test_assert($events() === [], 'other changes are not security events');

data_update('users', 'u1', ['roles' => ['member', 'editor']]);
$changed = $events();
security_test_assert(count($changed) === 1 && str_contains($changed[0], 'event=account.roles_changed')
    && str_contains($changed[0], '"from":"member"') && str_contains($changed[0], '"to":"editor,member"'), 'role change logged from and to');

data_update('users', 'u1', ['roles' => 'editor, member']);
security_test_assert($events() === [], 'same roles in another form are no change');

data_update('users', 'u1', ['api' => ['access' => true]]);
$api = $events();
security_test_assert(count($api) === 1 && str_contains($api[0], 'event=account.api_access_changed') && str_contains($api[0], '"to":"on"'), 'api access switch logged');

data_delete('users', 'u1');
$deleted = $events();
security_test_assert(count($deleted) === 1 && str_contains($deleted[0], 'event=account.deleted') && str_contains($deleted[0], '"from":"editor,member"'), 'removed account logged');
security_test_assert(!str_contains(implode("\n", array_merge($created, $changed, $api, $deleted)), '"ip"'), 'no address in the system log');

exec('rm -rf ' . escapeshellarg($fixture));
echo "security events tests passed\n";
