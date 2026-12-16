<?php

load_library('get');
load_library('base-url');
load_library('fmt');
load_library('text');
load_library('util');
load_library('data');

function view_resource_record_sc($params)
{
    $resource = get_param_value($params, 'resource', current($params)) ?? get_variable('data.resource');
    $uuid = get_param_value($params, 'uuid', end($params)) ?? get_variable('data.uuid');
    $record = get_variable('record') ?? [];
    $fields = get_variable('data.fields') ?? [];
    $languages = get_variable('data.translation_languages') ?? [];
    $i18n_fields = get_variable('data.i18n_fields') ?? [];

    if (empty($resource) || empty($uuid) || !is_array($record) || !is_array($fields)) {
        return '';
    }

    $meta = data_meta($resource, $uuid) ?: [];
    $encrypted_fields = view_resource_record_encrypted_fields($meta);

    $translation_languages = is_array($languages) && count($languages) > 1
        ? array_values(array_filter($languages, 'is_string'))
        : [];
    $default_language = $translation_languages[0] ?? '';
    load_library('field-groups');
    $sections = '';
    foreach (field_groups_layout($fields, $meta['groups'] ?? []) as $section) {
        $rows = '';
        foreach ($section['fields'] as $field_id => $field) {
            if (!is_array($field)) {
                continue;
            }
            if (view_resource_record_field_is_i18n((string)$field_id, $field, $i18n_fields)) {
                $field['i18n'] = true;
            }
            if (in_array((string)$field_id, $encrypted_fields, true)) {
                $field['encrypted'] = true;
            }
            $rows .= view_resource_record_row(
                (string)$field_id,
                $field,
                $record[$field_id] ?? null,
                $translation_languages
            );
        }
        $sections .= $section['key'] === null
            ? view_resource_record_list($rows)
            : view_resource_record_section($section['name'], $rows, !$section['collapsed'], field_groups_summary($section, $record, $meta['groups'] ?? []));
    }

    $modified = $record['_modified'] ?? null;
    $sections .= view_resource_record_section(
        'Record',
        view_resource_record_system_rows($uuid, $record),
        false,
        is_numeric($modified) ? t('Modified') . ': ' . date('Y-m-d', (int)$modified) : ''
    );

    $tabs = view_resource_record_translation_tabs($translation_languages, $default_language);
    if ($tabs !== '') {
        set_variable('record-view-translation-tabs', '1');
    }

    $details = '<div class="rounded-md bg-neutral-50 p-3 shadow-md sm:p-4 md:p-6 lg:p-8 xl:p-10">'
        . $tabs
        . '<div class="max-w-3xl space-y-4 pr-12">' . $sections . '</div>'
        . '</div>';
    if ($tabs === '') {
        return $details;
    }

    $alpine = $tabs === '' ? '' : ' x-data="{ lang: \''
        . htmlspecialchars($default_language, ENT_QUOTES, 'UTF-8')
        . '\' }" x-init="$store.form_language.current = lang"';

    return '<div' . $alpine . '>'
        . $details
        . '</div>';
}

function view_resource_record_list(string $rows): string
{
    return '<dl class="divide-y divide-neutral-200">' . $rows . '</dl>';
}

function view_resource_record_section(string $name, string $rows, bool $open, string $summary = ''): string
{
    $summary = $summary === '' ? '' : '<span class="font-normal text-neutral-500"> · ' . htmlspecialchars($summary, ENT_QUOTES, 'UTF-8') . '</span>';
    return '<details class="collapse collapse-arrow overflow-visible rounded-md border border-neutral-200 bg-white"' . ($open ? ' open' : '') . '>'
        . '<summary class="collapse-title text-sm font-semibold text-neutral-700">' . view_resource_record_text($name) . $summary . '</summary>'
        . '<div class="collapse-content">' . view_resource_record_list($rows) . '</div>'
        . '</details>';
}

/** Core writes these on every record: shown in the collapsed Record section. */
function view_resource_record_system_rows(string $uuid, array $record): string
{
    $rows = view_resource_record_row('uuid', ['name' => 'UUID', 'type' => 'text'], $uuid);
    foreach (['_created' => 'Created', '_modified' => 'Modified'] as $key => $name) {
        $time = $record[$key] ?? null;
        $value = is_numeric($time) ? date('Y-m-d H:i', (int)$time) : null;
        $rows .= view_resource_record_row($key, ['name' => $name, 'type' => 'text'], $value);
    }
    foreach (['_created_by' => 'Created by', '_modified_by' => 'Modified by'] as $key => $name) {
        $rows .= view_resource_record_row($key, ['name' => $name, 'type' => 'text'], view_resource_record_user($record[$key] ?? null));
    }
    return $rows;
}

function view_resource_record_field_is_i18n(string $field_id, array $field, $i18n_fields): bool
{
    return !empty($field['i18n'])
        || (is_array($i18n_fields) && in_array($field_id, $i18n_fields, true));
}

function view_resource_record_encrypted_fields(array $meta): array
{
    $fields = [];
    foreach (['encrypt', 'encrypt2way'] as $key) {
        if (empty($meta[$key])) {
            continue;
        }
        foreach (explode(',', (string)$meta[$key]) as $field_id) {
            $field_id = trim($field_id);
            if ($field_id !== '') {
                $fields[] = $field_id;
            }
        }
    }
    return $fields;
}

function view_resource_record_row(string $field_id, array $field, $value, array $languages = []): string
{
    $label = htmlspecialchars((string)($field['name'] ?? ucfirst(str_replace(['-', '_'], ' ', $field_id))), ENT_QUOTES, 'UTF-8');
    $type = (string)($field['type'] ?? 'text');
    $body = !empty($field['i18n']) && !empty($languages)
        ? view_resource_record_localized_value($type, $value, $languages, $field)
        : view_resource_record_value($type, $value, $field);

    return '<div class="grid gap-2 px-4 py-4 sm:grid-cols-[14rem_minmax(0,1fr)] sm:gap-6">'
        . '<dt class="text-sm font-semibold text-neutral-700">' . $label . '</dt>'
        . '<dd class="min-w-0 text-sm text-neutral-900">' . $body . '</dd>'
        . '</div>';
}

function view_resource_record_translation_tabs(array $languages, string $default_language): string
{
    if (count($languages) < 2 || $default_language === '') {
        return '';
    }

    $html = '<div class="mb-10 flex flex-wrap items-center justify-between gap-3"><ul class="flex flex-row" role="tablist">';
    foreach ($languages as $language) {
        $escaped = htmlspecialchars($language, ENT_QUOTES, 'UTF-8');
        $html .= '<li><button type="button" role="tab" class="cursor-pointer border-b-2 px-4 py-2 text-xs uppercase text-gray-600 hover:font-bold hover:text-black"'
            . ' :class="lang==\'' . $escaped . '\'? \'border-b-primary\' : \'border-b-transparent\'"'
            . ' :aria-selected="lang==\'' . $escaped . '\'"'
            . ' @click="lang=\'' . $escaped . '\'; $store.form_language.current=lang">'
            . view_resource_record_text($language)
            . '</button></li>';
    }
    return $html . '</ul></div>';
}

function view_resource_record_localized_value(string $type, $value, array $languages, array $field = []): string
{
    $translations = is_array($value) ? $value : [];
    $html = '';
    foreach ($languages as $language) {
        $escaped = htmlspecialchars($language, ENT_QUOTES, 'UTF-8');
        $html .= '<div x-cloak x-show="lang==\'' . $escaped . '\'">'
            . view_resource_record_value($type, $translations[$language] ?? null, $field)
            . '</div>';
    }
    return $html;
}

/**
 * A select that points at another resource: each chosen record by its label, linked to
 * its own view page for users who may view that resource. Empty when there is nothing to link.
 */
function view_resource_record_select_links($value, array $field): string
{
    $resource = (string)$field['resource'];
    $uuids = array_values(array_filter(is_array($value) ? $value : [$value], fn($uuid) => is_string($uuid) && $uuid !== '' && $uuid !== '(empty)'));
    if ($uuids === [] || !preg_match('/^[a-z0-9_-]+$/', $resource)) {
        return '';
    }
    load_libraries(['access', 'base-url', 'get-resource-records']);
    if (!access_by_feature('view-' . $resource)) {
        return '';
    }
    $labels = _build_resource_maps([$field])[$resource] ?? [];
    $links = [];
    foreach ($uuids as $uuid) {
        $label = htmlspecialchars((string)($labels[$uuid] ?? $uuid), ENT_QUOTES, 'UTF-8');
        $links[] = isset($labels[$uuid])
            ? '<a class="text-cnormal underline-offset-2 hover:underline" href="' . base_url_sc() . '/nb-admin/' . $resource . '/' . rawurlencode($uuid) . '?view=1">' . $label . '</a>'
            : $label;
    }
    return implode(', ', $links);
}

function view_resource_record_value(string $type, $value, array $field = []): string
{
    if (view_resource_record_empty($value)) {
        return '<span class="text-neutral-400">' . view_resource_record_text('Empty') . '</span>';
    }

    if (!empty($field['encrypted'])) {
        return '<span class="text-neutral-400 tracking-widest" aria-label="' . view_resource_record_text('Encrypted') . '">&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;</span>';
    }

    if ($type === 'select' && !empty($field['resource']) && empty($field['i18n'])) {
        $linked = view_resource_record_select_links($value, $field);
        if ($linked !== '') {
            return $linked;
        }
    }

    if ($type === 'select') {
        load_library('get-resource-records');
        $field['max_length'] = 0;
        $fields = ['value' => $field];
        $formatted = _prep_record(['value' => $value], $fields, _build_resource_maps($fields));
        return (string)$formatted['value']; // escaped by _prep_record()
    }

    if (is_array($value)) {
        if (view_resource_record_is_list($value)) {
            if ($type === 'gallery') {
                return view_resource_record_gallery($value);
            }
            if ($type === 'group') {
                return view_resource_record_group($value, $field['fields'] ?? []);
            }
            return view_resource_record_json($value);
        }
        return view_resource_record_map($value, $type);
    }

    $string = (string)$value;
    switch ($type) {
        case 'boolean':
            return fmt_sc([
                'val' => $value,
                'type' => 'boolean',
                'boolean' => t('Yes') . '|' . t('No'),
                'style' => 'badge',
            ]);
        case 'html':
            return '<div class="prose max-w-none">' . normalize_link_base_url(normalize_media_base_url($string)) . '</div>';
        case 'textarea':
            return '<div class="whitespace-pre-wrap">' . htmlspecialchars($string, ENT_QUOTES, 'UTF-8') . '</div>';
        case 'url':
            $url = htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
            return '<a class="text-cnormal underline-offset-2 hover:underline" href="' . $url . '" target="_blank" rel="noopener noreferrer">' . $url . '</a>';
        case 'email':
            $email = htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
            return '<a class="text-cnormal underline-offset-2 hover:underline" href="mailto:' . $email . '">' . $email . '</a>';
        case 'image':
            return view_resource_record_image($string);
        case 'file':
        case 'upload':
            return view_resource_record_file($string);
        case 'date':
            $time = is_numeric($string) ? (int)$string : strtotime($string);
            if ($time !== false) {
                return htmlspecialchars(date('Y-m-d', $time), ENT_QUOTES, 'UTF-8');
            }
            return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
        default:
            return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
    }
}

function view_resource_record_group(array $items, array $fields): string
{
    if (empty($fields)) {
        return view_resource_record_json($items);
    }

    $html = '<div class="space-y-3">';
    foreach ($items as $index => $item) {
        if (!is_array($item)) {
            $html .= view_resource_record_json([$item]);
            continue;
        }

        $html .= '<section class="overflow-hidden rounded-lg border border-neutral-200 bg-white">'
            . '<div class="border-b border-neutral-200 bg-neutral-100 px-4 py-2 text-xs font-bold text-neutral-500">'
            . htmlspecialchars((string)($index + 1), ENT_QUOTES, 'UTF-8')
            . '</div><dl class="grid gap-x-6 gap-y-4 p-4 sm:grid-cols-2">';
        foreach ($fields as $field_id => $field) {
            if (!is_array($field)) {
                continue;
            }
            $label = (string)($field['name'] ?? ucfirst(str_replace(['-', '_'], ' ', (string)$field_id)));
            $child_type = (string)($field['type'] ?? 'text');
            $wide = in_array($child_type, ['textarea', 'html', 'group', 'gallery'], true)
                ? ' sm:col-span-2'
                : '';
            $html .= '<div class="min-w-0' . $wide . '">'
                . '<dt class="mb-1 text-xs font-semibold text-neutral-500">'
                . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
                . '</dt><dd class="text-sm text-neutral-900">'
                . view_resource_record_value($child_type, $item[$field_id] ?? null, $field)
                . '</dd></div>';
        }
        $html .= '</dl></section>';
    }

    return $html . '</div>';
}

function view_resource_record_empty($value): bool
{
    return $value === null || $value === '' || $value === [];
}

function view_resource_record_is_list(array $value): bool
{
    return array_keys($value) === range(0, count($value) - 1);
}

function view_resource_record_map(array $value, string $type): string
{
    $html = '<div class="space-y-3">';
    foreach ($value as $key => $entry) {
        $html .= '<div class="rounded border border-neutral-200 bg-neutral-50 p-3">'
            . '<div class="mb-1 font-mono text-xs font-semibold uppercase tracking-wide text-neutral-500">'
            . htmlspecialchars((string)$key, ENT_QUOTES, 'UTF-8')
            . '</div>'
            . '<div>' . view_resource_record_value($type, $entry) . '</div>'
            . '</div>';
    }
    return $html . '</div>';
}

function view_resource_record_json(array $value): string
{
    return '<pre class="overflow-x-auto rounded bg-neutral-100 p-3 text-xs text-neutral-800">'
        . htmlspecialchars(json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8')
        . '</pre>';
}

function view_resource_record_image(string $uuid): string
{
    $uuid = htmlspecialchars($uuid, ENT_QUOTES, 'UTF-8');
    return '<a href="' . view_resource_record_base_url() . '/img/' . $uuid . '" target="_blank" rel="noopener noreferrer" class="inline-block">'
        . '<img src="' . view_resource_record_base_url() . '/img/' . $uuid . '/240x240f" alt="" class="h-32 w-32 rounded border border-neutral-200 bg-neutral-100 object-cover">'
        . '</a>';
}

function view_resource_record_gallery(array $uuids): string
{
    $html = '<div class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4">';
    foreach ($uuids as $uuid) {
        if (!is_scalar($uuid) || (string)$uuid === '') {
            continue;
        }
        $html .= view_resource_record_image((string)$uuid);
    }
    return $html . '</div>';
}

function view_resource_record_file(string $uuid): string
{
    $uuid = htmlspecialchars($uuid, ENT_QUOTES, 'UTF-8');
    return '<a class="text-cnormal underline-offset-2 hover:underline" href="' . view_resource_record_base_url() . '/download/' . $uuid . '" target="_blank" rel="noopener noreferrer">' . view_resource_record_text('Download file') . '</a>';
}

function view_resource_record_base_url(): string
{
    return htmlspecialchars(base_url_sc(), ENT_QUOTES, 'UTF-8');
}

function view_resource_record_text(string $key): string
{
    return htmlspecialchars(t($key), ENT_QUOTES, 'UTF-8');
}

/** _created_by/_modified_by hold md5 of the username, the users record key; writes by no one logged in (jobs, command line, sign-ups) show as System. */
function view_resource_record_user($hash): ?string
{
    if (!is_string($hash) || $hash === '') {
        return null;
    }
    if ($hash === md5('') || $hash === md5('anonymous')) {
        return t('System');
    }
    $user = data_exists('users', $hash) ? data_read('users', $hash) : null;
    return is_array($user) && !empty($user['email']) ? (string)$user['email'] : $hash;
}
