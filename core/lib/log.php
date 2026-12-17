<?php

/**
 * @doc '[log text]' adds text to log file in data/.tmp/logs/system.log
 */
function log_sc($params) {
    log_system(current($params));
}

function log_system($str) {
    if (is_array($str)) {
        $str = print_r($str, true);
    }
    error_log('Nimbly: ' . $str);
}

function log_system_event(string $event, array $context = []) {
    $safe_context = [];
    foreach (['route_pattern', 'reason', 'stage', 'user_uuid', 'by_user_uuid', 'method', 'resource', 'record_uuid', 'format', 'count', 'from', 'to'] as $key) {
        if (isset($context[$key]) && is_scalar($context[$key])) {
            $safe_context[$key] = (string)$context[$key];
        }
    }
    log_system('event=' . $event . ' ' . json_encode($safe_context, JSON_UNESCAPED_SLASHES));
}

/**
 * A security event: a sign-in, an export or import, a changed account. The
 * encrypted request archive gets it with the address and browser; the system
 * log, which admins read and can clear, gets the event without them.
 */
function security_log(string $event, array $context = []): void
{
    load_library('stats');
    if (stats_enabled()) {
        stats_auth_record($event, $context, $_SERVER);
    }
    log_system_event($event, $context);
}

const LOG_ROTATE_MAX_BYTES = 5000000;
const LOG_ROTATE_KEEP = 10;

function log_system_path(): string
{
    return $GLOBALS['SYSTEM']['file_base'] . 'ext/data/.tmp/logs/system.log';
}

/**
 * Moves the system log aside as system.log.1, the older ones up to
 * system.log.10, so clearing or a size limit never throws lines away at once.
 * PHP starts a new system.log with the next line written.
 */
function log_rotate(?string $file = null, int $keep = LOG_ROTATE_KEEP): bool
{
    $file ??= log_system_path();
    if (!is_file($file) || filesize($file) === 0) {
        return false;
    }
    @unlink($file . '.' . $keep);
    for ($i = $keep - 1; $i >= 1; $i--) {
        if (is_file($file . '.' . $i)) {
            rename($file . '.' . $i, $file . '.' . ($i + 1));
        }
    }
    return rename($file, $file . '.1');
}

/** Run by the scheduler: rotates once the system log has grown past the limit. */
function log_rotate_if_large(?string $file = null, int $max_bytes = LOG_ROTATE_MAX_BYTES): bool
{
    $file ??= log_system_path();
    clearstatcache(true, $file);
    return is_file($file) && filesize($file) > $max_bytes && log_rotate($file);
}
