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
    $to = min(stats_panel_date((string)($_GET['to'] ?? ''), $today), gmdate('Y-m-d', strtotime($today . 'T12:00:00Z +1 day')));
    $from = min(stats_panel_date((string)($_GET['from'] ?? ''), gmdate('Y-m-d', strtotime($to . 'T12:00:00Z -6 days'))), $to);
    $from = max($from, gmdate('Y-m-d', strtotime($to . 'T12:00:00Z -400 days')));
    $days = stats_range_days(
        gmdate('Y-m-d', strtotime($from . 'T12:00:00Z -1 day')),
        min(gmdate('Y-m-d', strtotime($to . 'T12:00:00Z +1 day')), $today)
    );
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

/** Hourly counts and sources keyed "YYYY-MM-DDTHH" (UTC; days without hours count at noon), dimensions per UTC day. */
function stats_panel_data(array $days): array
{
    $data = ['hours' => [], 'sources' => [], 'days' => []];
    foreach (array_filter($days) as $date => $day) {
        $hours = (array)($day['hours'] ?? []) ?: ['12' => [
            'pageviews' => (int)($day['pageviews'] ?? 0), 'visitors' => (int)($day['visitors'] ?? 0),
        ]];
        foreach ($hours as $hour => $counts) {
            $key = $date . 'T' . str_pad((string)$hour, 2, '0', STR_PAD_LEFT);
            $data['hours'][$key] = ['visitors' => (int)($counts['visitors'] ?? 0), 'pageviews' => (int)($counts['pageviews'] ?? 0)];
        }
        foreach ((array)($day['hour_sources'] ?? []) as $hour => $sources) {
            $data['sources'][$date . 'T' . str_pad((string)$hour, 2, '0', STR_PAD_LEFT)] = $sources;
        }
        $views = [];
        foreach ((array)($day['paths'] ?? []) as $path => $counts) {
            if (!empty($counts['views'])) {
                $views[$path] = (int)$counts['views'];
            }
        }
        $data['days'][$date] = [
            'pages' => $views,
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
