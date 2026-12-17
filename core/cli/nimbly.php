#!/usr/bin/env php
<?php

/**
 * Nimbly CLI
 *
 * Usage: php core/cli/nimbly.php <command>
 *        php core/cli/nimbly.php <command> --help
 */

if (php_sapi_name() !== 'cli') {
    die("nimbly.php must be run from the command line.\n");
}

define('BASE_DIR', realpath(__DIR__ . '/../..') . '/');
require_once BASE_DIR . 'core/cli/helpers/output.php';

$command = $argv[1] ?? null;

$commands = [
    'help'              => ['file' => '',                           'desc' => 'Show command help', 'public' => true],
    'system:setup'     => ['file' => 'core/cli/setup/setup.php',    'desc' => 'Set up local system files, resources, roles, routes, and first user', 'public' => true],
    'system:repair'    => ['file' => 'core/cli/repair.php',        'desc' => 'Bring generated files level with the current core (--yes to apply)', 'public' => true],
    'core:update'      => ['file' => 'core/cli/update.php',        'desc' => 'Fast-forward Core master from its configured upstream', 'public' => true],
    'ext:update'       => ['file' => 'core/cli/update.php',        'desc' => 'Fast-forward the application branch from its configured upstream', 'public' => true],
    'user:create'      => ['file' => 'core/cli/create_user.php',    'desc' => 'Create a new user account', 'public' => true],
    'user:email-index:rebuild' => ['file' => 'core/cli/users_email_index.php', 'desc' => 'Add and rebuild users email lookup index', 'public' => true],
    'module:install'   => ['file' => 'core/cli/install_module.php', 'desc' => 'Install a module (runs its .install.inc)', 'public' => true],
    'jobs:run'         => ['file' => 'core/cli/jobs.php',           'desc' => 'Run queued background jobs', 'public' => false],
    'password-wall:set' => ['file' => 'core/cli/password_wall_set.php', 'desc' => 'Set the password and features of a password wall', 'public' => true],
    'sessions:prune' => ['file' => 'core/cli/sessions_prune.php', 'desc' => 'Remove expired session files (--dry-run)', 'public' => true],
    'schedule:status' => ['file' => 'core/cli/schedule_status.php', 'desc' => 'Check mandatory maintenance completion', 'public' => true],
    'stats:rollup'     => ['file' => 'core/cli/stats_rollup.php',   'desc' => 'Archive finished days of request stats and refresh summaries (--rebuild)', 'public' => true],
    'stats:import-apache' => ['file' => 'core/cli/stats_import_apache.php', 'desc' => 'Import Apache access log lines from stdin (--mode=enrich|full --before= --base= --host=)', 'public' => true],
    'stats:raw'        => ['file' => 'core/cli/stats_raw.php',      'desc' => 'Print the decrypted raw request log of one day (YYYY-MM-DD [--apache|--auth])', 'public' => true],
    'jobs:prune'       => ['file' => 'core/cli/jobs_prune.php',     'desc' => 'Delete completed and terminally failed jobs older than N days (--days=30)', 'public' => false],
    'history:prune'    => ['file' => 'core/cli/history_prune.php',  'desc' => 'Delete record history older than N days (--days=90)', 'public' => false],
    'log:rotate'       => ['file' => 'core/cli/log_rotate.php',     'desc' => 'Move the system log aside once it passes 5 MB, keeping ten (--force)', 'public' => false],
    'agent:enqueue'     => ['file' => 'core/cli/agent.php',          'desc' => 'Enqueue an idempotent agent run', 'public' => false],
    'agent:run'         => ['file' => 'core/cli/agent.php',          'desc' => 'Run or resume an agent run', 'public' => false],
    'agent:retry'       => ['file' => 'core/cli/agent.php',          'desc' => 'Retry a failed scheduled agent run', 'public' => false],
    'agent:recover'     => ['file' => 'core/cli/agent.php',          'desc' => 'Recover expired agent run leases', 'public' => false],
    'agent:prune'       => ['file' => 'core/cli/agent.php',          'desc' => 'Delete finished agent runs older than N days with their events, steps and actions (--days=30, --dry-run)', 'public' => false],
    'agent:chat'        => ['file' => 'core/cli/agent.php',          'desc' => 'Start the chat worker if it is not running (run every minute)', 'public' => false],
    'agent:follow-up'   => ['file' => 'core/cli/agent.php',          'desc' => 'Queue an operator follow-up in an existing conversation', 'public' => false],
    'agent:evidence'    => ['file' => 'core/cli/agent.php',          'desc' => 'Print a past run\'s stored evidence and instructions for manual prompt testing', 'public' => false],
    'schedule:run'     => ['file' => 'core/cli/schedule.php',       'desc' => 'Run due scheduled commands', 'public' => false],
    'schedule:init'    => ['file' => 'core/cli/schedule_publish.php', 'desc' => 'Create project schedule files in ext/cli', 'public' => true],
    'scheduler:install' => ['file' => 'core/cli/scheduler_orchestrator.php', 'desc' => 'Install the server scheduler wrapper', 'public' => true],
    'scheduler:project:add' => ['file' => 'core/cli/scheduler_orchestrator.php', 'desc' => 'Register a project with the server scheduler', 'public' => true],
    'scheduler:project:remove' => ['file' => 'core/cli/scheduler_orchestrator.php', 'desc' => 'Remove a project from the server scheduler', 'public' => true],
    'scheduler:project:list' => ['file' => 'core/cli/scheduler_orchestrator.php', 'desc' => 'List server scheduler projects', 'public' => true],
    'scheduler:run' => ['file' => 'core/cli/scheduler_orchestrator.php', 'desc' => 'Dispatch registered project schedulers', 'public' => true],
    'scheduler:worker' => ['file' => 'core/cli/scheduler_orchestrator.php', 'desc' => 'Run a project scheduler worker', 'public' => false],
    'scheduler:cron:install' => ['file' => 'core/cli/scheduler_orchestrator.php', 'desc' => 'Install the server scheduler cron file', 'public' => true],
    'scheduler:cron:remove' => ['file' => 'core/cli/scheduler_orchestrator.php', 'desc' => 'Remove the server scheduler cron file', 'public' => true],
    'scheduler:cron:status' => ['file' => 'core/cli/scheduler_orchestrator.php', 'desc' => 'Show server scheduler cron status', 'public' => true],
    'host:audit'         => ['file' => 'core/cli/host_audit.php',    'desc' => 'Audit host and registered Nimbly project health', 'public' => true],
    'host:audit:install' => ['file' => 'core/cli/host_audit.php',    'desc' => 'Install the server host-audit wrapper', 'public' => true],
    'host:sites'         => ['file' => 'core/cli/host_audit.php',    'desc' => 'Ask every Nimbly site on this server for its pages, from the server itself', 'public' => true],
    'host:proxy-conf'    => ['file' => 'core/cli/host_proxy_conf.php', 'desc' => 'Print the Apache lines that go with TRUSTED_PROXIES', 'public' => true],
    'routes:sync'     => ['file' => 'core/cli/routes_add.php',   'desc' => 'Scan route.inc files and create missing dynamic route records', 'public' => true],
    'pages:check'     => ['file' => 'core/cli/managed_pages_check.php', 'desc' => 'Check managed page declarations and address collisions', 'public' => true],
    'data:cache:clear' => ['file' => 'core/cli/data_cache_clear.php', 'desc' => 'Throw away cached query results, after a record was edited by hand', 'public' => true],
    'index:rebuild'    => ['file' => 'core/cli/reindex.php',        'desc' => 'Rebuild index entries for a resource', 'public' => true],
    'docker:init'       => ['file' => 'core/cli/docker_init.php',   'desc' => 'Generate Dockerfile and CI workflow in ext/ for Docker image builds', 'public' => true],
    'test:architecture'  => ['file' => 'core/cli/architecture_check.php', 'desc' => 'Warn about project architecture anti-patterns', 'public' => true],
    'docs:list'        => ['file' => 'core/cli/docs.php',          'desc' => 'List the Nimbly reference heading hierarchy', 'public' => true],
    'docs:section'     => ['file' => 'core/cli/docs.php',          'desc' => 'Show one section from the Nimbly reference', 'public' => true],
    'docs:search'      => ['file' => 'core/cli/docs.php',          'desc' => 'Search the Nimbly reference with line-numbered excerpts', 'public' => true],
    'ext:sync'          => ['file' => 'core/cli/ext_sync.php',      'desc' => 'Commit and push ext/ changes to the remote repository', 'public' => false],
    'test:setup'        => ['file' => 'core/cli/test_setup.php',     'desc' => 'Create test role, user, and resource for automated tests', 'public' => true],
    'test:teardown'     => ['file' => 'core/cli/test_teardown.php',  'desc' => 'Remove test role, user, and resource created by test:setup', 'public' => true],
    'create-user'      => ['file' => 'core/cli/create_user.php',    'desc' => 'Alias of user:create', 'public' => false],
    'install-module'   => ['file' => 'core/cli/install_module.php', 'desc' => 'Alias of module:install', 'public' => false],
    'reindex'          => ['file' => 'core/cli/reindex.php',        'desc' => 'Alias of index:rebuild', 'public' => false],
    'architecture:check' => ['file' => 'core/cli/architecture_check.php', 'desc' => 'Alias of test:architecture', 'public' => false],
    'schedule:publish' => ['file' => 'core/cli/schedule_publish.php', 'desc' => 'Alias of schedule:init', 'public' => false],
    'scheduler:orchestrator:install' => ['file' => 'core/cli/scheduler_orchestrator.php', 'desc' => 'Alias of scheduler:install', 'public' => false],
    'scheduler:add-project' => ['file' => 'core/cli/scheduler_orchestrator.php', 'desc' => 'Alias of scheduler:project:add', 'public' => false],
    'scheduler:remove-project' => ['file' => 'core/cli/scheduler_orchestrator.php', 'desc' => 'Alias of scheduler:project:remove', 'public' => false],
    'scheduler:list-projects' => ['file' => 'core/cli/scheduler_orchestrator.php', 'desc' => 'Alias of scheduler:project:list', 'public' => false],
    'scheduler:orchestrator:add' => ['file' => 'core/cli/scheduler_orchestrator.php', 'desc' => 'Alias of scheduler:project:add', 'public' => false],
    'scheduler:orchestrator:remove' => ['file' => 'core/cli/scheduler_orchestrator.php', 'desc' => 'Alias of scheduler:project:remove', 'public' => false],
    'scheduler:orchestrator:list' => ['file' => 'core/cli/scheduler_orchestrator.php', 'desc' => 'Alias of scheduler:project:list', 'public' => false],
    'scheduler:orchestrator:run' => ['file' => 'core/cli/scheduler_orchestrator.php', 'desc' => 'Alias of scheduler:run', 'public' => false],
    'scheduler:orchestrator:cron:install' => ['file' => 'core/cli/scheduler_orchestrator.php', 'desc' => 'Alias of scheduler:cron:install', 'public' => false],
    'scheduler:orchestrator:cron:remove' => ['file' => 'core/cli/scheduler_orchestrator.php', 'desc' => 'Alias of scheduler:cron:remove', 'public' => false],
    'scheduler:orchestrator:cron:status' => ['file' => 'core/cli/scheduler_orchestrator.php', 'desc' => 'Alias of scheduler:cron:status', 'public' => false],
    'routes:add'      => ['file' => 'core/cli/routes_add.php',   'desc' => 'Alias of routes:sync', 'public' => false],
    'users:email-index' => ['file' => 'core/cli/users_email_index.php', 'desc' => 'Alias of user:email-index:rebuild', 'public' => false],
];

$main_commands = ['init', 'build', 'watch', 'up'];

$ext_commands_file = BASE_DIR . 'ext/cli/commands.php';
if (file_exists($ext_commands_file)) {
    $ext_commands = require $ext_commands_file;
    if (is_array($ext_commands)) {
        $commands = array_merge($commands, $ext_commands);
    }
}

if (in_array($command, ['--help', '-h'], true)) {
    $command = 'help';
}

if (!$command || $command === 'help' || !isset($commands[$command])) {
    if ($command && $command !== 'help') {
        echo "Unknown command: {$command}\n\n";
    }
    cli_section('Commands');
    $last_scope = null;
    foreach ($commands as $name => $meta) {
        $is_public = $meta['public'] ?? true;
        if (!$is_public || in_array($name, $main_commands, true)) {
            continue;
        }
        $scope = explode(':', $name, 2)[0];
        if ($last_scope !== null && $scope !== $last_scope) {
            echo "\n";
        }
        printf("  %-38s %s\n", $name, $meta['desc']);
        $last_scope = $scope;
    }
    echo "\n  Add --help to a command to read what it does and takes.\n\n";
    exit($command && $command !== 'help' ? 1 : 0);
}

if (array_intersect(['--help', '-h'], array_slice($argv, 2))) {
    echo cli_command_help($command, $commands[$command], BASE_DIR);
    exit(0);
}

if (str_starts_with($command, 'docs:')) {
    define('NIMBLY_CLI_DISPATCH', true);
}

require BASE_DIR . $commands[$command]['file'];
