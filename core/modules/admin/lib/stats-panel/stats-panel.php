<?php

load_library('stats');
load_library('set');

/**
 * Visit statistics for a date range. The range is in the viewer's local days;
 * PHP passes the UTC days around it (hourly counts, sources per hour, and the
 * per-day dimensions) and the stats_panel Alpine component regroups them.
 */
function stats_panel_sc($params)
{
    $today = gmdate('Y-m-d');
    // The viewer's local day can be a day ahead of UTC.
    $to = min(stats_panel_date((string)($_GET['to'] ?? ''), $today), stats_panel_shift($today, 1));
    $from = min(stats_panel_date((string)($_GET['from'] ?? ''), stats_panel_shift($to, -6)), $to);
    $from = max($from, stats_panel_shift($to, -400));
    $days = stats_range_days(stats_panel_shift($from, -1), min(stats_panel_shift($to, 1), $today));
    set_variable('_sp.json', json_encode(
        ['from' => $from, 'to' => $to] + stats_panel_data($days),
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    ));
    $tables = '';
    foreach (['shared' => 'Shared in', 'pages' => 'Pages', 'device' => 'Devices', 'language' => 'Languages'] as $table => $title) {
        set_variable('_sp.table', $table, true);
        set_variable('_sp.title', $title, true);
        $tables .= run_buffered(dirname(__FILE__) . '/table.tpl');
    }
    set_variable('_sp.tables', $tables);
    return run_buffered(dirname(__FILE__) . '/panel.tpl');
}

function stats_panel_date(string $value, string $default): string
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value ? $value : $default;
}

function stats_panel_shift(string $date, int $days): string
{
    return gmdate('Y-m-d', strtotime($date . 'T12:00:00Z ' . sprintf('%+d', $days) . ' days'));
}

/** Hourly counts and sources keyed "YYYY-MM-DDTHH" (UTC), the other dimensions per UTC day. */
function stats_panel_data(array $days): array
{
    $data = ['hours' => stats_hours_by_key($days), 'sources' => [], 'days' => []];
    foreach (array_filter($days) as $date => $day) {
        foreach ((array)($day['hour_sources'] ?? []) as $hour => $sources) {
            $data['sources'][$date . 'T' . str_pad((string)$hour, 2, '0', STR_PAD_LEFT)] = $sources;
        }
        $data['days'][$date] = [
            'pages' => array_filter(array_map(fn($counts) => (int)($counts['views'] ?? 0), (array)($day['paths'] ?? []))),
            'shared' => array_intersect_key((array)($day['bots'] ?? []), array_flip(stats_panel_preview_agents())),
            'device' => (array)($day['device'] ?? []),
            'language' => (array)($day['language'] ?? []),
        ];
    }
    return $data;
}

/** Bots that fetch a link preview when someone pastes a link in a chat or post. */
function stats_panel_preview_agents(): array
{
    return ['WhatsApp', 'Facebook', 'LinkedIn', 'Twitter/X', 'Slack', 'Discord', 'Telegram'];
}
