<?php

/**
 * Field groups: a field joins a group with "group": "<key>", and the root
 * "groups" map of a .meta names the group and can start it collapsed:
 *
 *   "groups": {"reminders": {"name": "Membership reminders", "collapsed": true}}
 *
 * field_groups_layout() splits the fields into ordered sections. Ungrouped
 * fields keep their place; a group takes the place of its first field and
 * gathers all its fields there. Only the admin view and forms use this; the
 * fields themselves stay ordinary fields everywhere else.
 */
function field_groups_layout(array $fields, $groups = []): array
{
    $groups = is_array($groups) ? $groups : [];
    $sections = [];
    $group_index = [];
    foreach ($fields as $field_id => $field) {
        $key = is_array($field) && isset($field['group']) && is_string($field['group']) && $field['group'] !== ''
            ? $field['group']
            : null;
        if ($key === null) {
            $last = array_key_last($sections);
            if ($last === null || $sections[$last]['key'] !== null) {
                $sections[] = ['key' => null, 'name' => '', 'collapsed' => false, 'fields' => []];
                $last = array_key_last($sections);
            }
            $sections[$last]['fields'][$field_id] = $field;
            continue;
        }
        if (!isset($group_index[$key])) {
            $group = is_array($groups[$key] ?? null) ? $groups[$key] : [];
            $sections[] = [
                'key' => $key,
                'name' => (string)($group['name'] ?? ucfirst(str_replace(['-', '_'], ' ', $key))),
                'collapsed' => !empty($group['collapsed']),
                'fields' => [],
            ];
            $group_index[$key] = array_key_last($sections);
        }
        $sections[$group_index[$key]]['fields'][$field_id] = $field;
    }
    return $sections;
}

/** A collapsed group still opens when one of its fields is required. */
function field_groups_starts_open(array $section): bool
{
    if (!$section['collapsed']) {
        return true;
    }
    foreach ($section['fields'] as $field) {
        if (is_array($field) && !empty($field['required'])) {
            return true;
        }
    }
    return false;
}
