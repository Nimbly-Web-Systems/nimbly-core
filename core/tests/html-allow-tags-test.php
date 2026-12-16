<?php

// An html field's allow_tags keeps those tags on input; other fields and script-type tags stay stripped.

function load_library($_name) {}

require_once __DIR__ . '/../lib/html-sanitize.php';
require_once __DIR__ . '/../modules/api/lib/json.php';

function check(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$card = '<article class="nb-card"><h3><span class="nb-num">1</span>Title</h3><p>Text<script>x()</script></p></article>';

check(json_strip_tags($card) === '<h3>1Title</h3><p>Textx()</p>', 'without allow_tags the card markup is stripped');
check(json_strip_tags($card, 'article,span') === '<article class="nb-card"><h3><span class="nb-num">1</span>Title</h3><p>Textx()</p></article>', 'allow_tags keeps article and span');
check(json_strip_tags(['en' => $card], 'article') === ['en' => '<article class="nb-card"><h3>1Title</h3><p>Textx()</p></article>'], 'translations follow the field');
check(!str_contains(html_allowed_tags('script, style,TEMPLATE,object,embed'), 'script'), 'script-type tags are never allowed');
check(str_contains(html_allowed_tags('TABLE'), '<table>'), 'tag names are lowercased');
check(!str_contains(html_allowed_tags('a"><x'), '<a">'), 'only plain tag names are added');

echo "html allow_tags: ok\n";
