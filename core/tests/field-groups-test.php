<?php

// Fields join a group with "group"; a group sits where its first field is,
// gathers its fields there and can start collapsed. Ungrouped fields keep
// their place.

require_once dirname(__DIR__) . '/lib/field-groups.php';

function t($text)
{
    return $text;
}

function field_groups_assert($ok, $label)
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $label\n");
        exit(1);
    }
}

$fields = [
    'name' => ['type' => 'text'],
    'sent_a' => ['type' => 'boolean', 'group' => 'reminders'],
    'email' => ['type' => 'email'],
    'sent_b' => ['type' => 'boolean', 'group' => 'reminders'],
    'note' => ['type' => 'text', 'group' => 'other_notes'],
];
$sections = field_groups_layout($fields, ['reminders' => ['name' => 'Reminders', 'collapsed' => true]]);

field_groups_assert(array_column($sections, 'key') === [null, 'reminders', null, 'other_notes'], 'group takes the place of its first field');
field_groups_assert(array_keys($sections[1]['fields']) === ['sent_a', 'sent_b'], 'group gathers its fields');
field_groups_assert($sections[1]['name'] === 'Reminders' && $sections[1]['collapsed'], 'group name and collapsed from groups map');
field_groups_assert($sections[3]['name'] === 'Other notes' && !$sections[3]['collapsed'], 'unnamed group gets a readable name and is open');
field_groups_assert(count(array_merge(...array_column($sections, 'fields'))) === count($fields), 'no field lost or added');
field_groups_assert(field_groups_layout($fields)[0]['key'] === null, 'works without groups map');
field_groups_assert(!field_groups_starts_open($sections[1]), 'collapsed group starts closed');
$sections[1]['fields']['sent_b']['required'] = true;
field_groups_assert(field_groups_starts_open($sections[1]), 'collapsed group with a required field starts open');

$deceased = field_groups_layout([
    'deceased' => ['type' => 'boolean', 'name' => 'Deceased', 'group' => 'd'],
    'deceased_on' => ['type' => 'date', 'name' => 'Deceased on', 'group' => 'd'],
    'note' => ['type' => 'textarea', 'name' => 'Note', 'group' => 'd'],
])[0];
$groups = ['d' => ['summary' => ['deceased_on', 'deceased']]];
field_groups_assert(field_groups_summary($deceased, ['deceased' => '0', 'deceased_on' => '', 'note' => ' '], $groups) === 'Empty', 'switch off and blank text count as empty');
field_groups_assert(field_groups_summary($deceased, ['deceased' => true, 'deceased_on' => '2024-03-11'], $groups) === 'Deceased on: 2024-03-11', 'first filled summary field with its name');
field_groups_assert(field_groups_summary($deceased, ['deceased' => true], $groups) === 'Deceased', 'switch that is on shows its name');
field_groups_assert(field_groups_summary($deceased, ['note' => 'x'], $groups) === '', 'filled but no summary field filled says nothing');
field_groups_assert(field_groups_summary($deceased, ['note' => 'x']) === '', 'no summary configured says nothing when filled');

echo "field groups ok\n";
