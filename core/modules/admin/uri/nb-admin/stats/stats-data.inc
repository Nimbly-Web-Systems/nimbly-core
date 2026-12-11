<?php

load_library('stats');
load_library('set');

/**
 * Data for the statistics page: the range is in the viewer's local days, so the
 * UTC days around it are passed for index.js to regroup.
 */
function stats_data_sc($params)
{
    $today = gmdate('Y-m-d');
    // The viewer's local day can be a day ahead of UTC.
    $to = min(stats_data_date((string)($_GET['to'] ?? ''), $today), stats_data_shift($today, 1));
    $from = min(stats_data_date((string)($_GET['from'] ?? ''), stats_data_shift($to, -6)), $to);
    $from = max($from, stats_data_shift($to, -400));
    $days = stats_range_days(stats_data_shift($from, -1), min(stats_data_shift($to, 1), $today));
    set_variable('_stats.json', json_encode(
        ['from' => $from, 'to' => $to] + stats_data_build($days, $from, $to),
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    ));
}

function stats_data_date(string $value, string $default): string
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value ? $value : $default;
}

function stats_data_shift(string $date, int $days): string
{
    return gmdate('Y-m-d', strtotime($date . 'T12:00:00Z ' . sprintf('%+d', $days) . ' days'));
}

/**
 * Visits and pageviews ([visitors, pageviews]) and sources per hour, keyed "YYYY-MM-DDTHH" (UTC), for the browser to regroup in its
 * timezone; the tables are summed here over the UTC days of the range.
 */
function stats_data_build(array $days, string $from, string $to): array
{
    $hours = array_map(fn($counts) => [(int)($counts['visitors'] ?? 0), (int)($counts['pageviews'] ?? 0)], stats_hours_by_key($days));
    $data = ['hours' => array_filter($hours, fn($counts) => $counts !== [0, 0]), 'sources' => [], 'tables' => []];
    $sums = ['pages' => [], 'shared' => [], 'device' => [], 'language' => []];
    foreach (array_filter($days) as $date => $day) {
        foreach ((array)($day['hour_sources'] ?? []) as $hour => $sources) {
            $data['sources'][$date . 'T' . str_pad((string)$hour, 2, '0', STR_PAD_LEFT)] = $sources;
        }
        if ($date < $from || $date > $to) {
            continue;
        }
        $counts = [
            'pages' => array_map(fn($path) => (int)($path['views'] ?? 0), (array)($day['paths'] ?? [])),
            'shared' => array_intersect_key((array)($day['bots'] ?? []), array_flip(stats_preview_agents())),
            'device' => (array)($day['device'] ?? []),
            'language' => (array)($day['language'] ?? []),
        ];
        foreach ($counts as $table => $rows) {
            foreach ($rows as $name => $count) {
                $sums[$table][$name] = ($sums[$table][$name] ?? 0) + (int)$count;
            }
        }
    }
    foreach ($sums as $table => $rows) {
        arsort($rows);
        $data['tables'][$table] = [];
        foreach (array_slice(array_filter($rows), 0, $table === 'pages' ? 15 : 10, true) as $name => $count) {
            $data['tables'][$table][] = ['name' => (string)$name, 'count' => $count];
        }
    }
    return $data;
}
