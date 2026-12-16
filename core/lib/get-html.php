<?php

load_library('data');
load_library('util');
load_library('base-url');
load_library('html-sanitize');

function get_html_sc($params)
{
    $var = $base_var = current($params);

    $html = null;
    $lang = null;

    /**
     * 1) VARIABLE RESOLUTION
     */

    // 1a. exact match
    if (isset($GLOBALS['SYSTEM']['variables'][$var])) {
        $html = $GLOBALS['SYSTEM']['variables'][$var];
    } else {

        // 1b. strip .xx language suffix
        $parts = explode('.', $var);

        if (count($parts) > 1 && strlen(end($parts)) === 2) {
            $lang = array_pop($parts);
            $base_var = implode('.', $parts);

            if (isset($GLOBALS['SYSTEM']['variables'][$base_var])) {
                $html = $GLOBALS['SYSTEM']['variables'][$base_var];
            }
        }
    }

    /**
     * 2) FALLBACK TO LOOKUP
     */

    if ($html === null) {

        $resource_set = dot2rs($base_var ?? $var);
        if (!$resource_set) {
            return;
        }

        [$resource, $uuid, $field] = $resource_set;

        if (!data_exists($resource)) {
            data_create_resource($resource, ['fields' => false]);
        }

        if (!data_exists($resource, $uuid)) {
            data_create($resource, $uuid, []);
            echo get_param_value($params, 'default', '');
            return;
        }

        $html = data_lookup($resource, $uuid, $field, get_param_value($params, 'default', ''));
        $definition = data_meta($resource)['fields'][$field] ?? [];
        $field_tags = ($definition['type'] ?? '') === 'html' ? (string)($definition['allow_tags'] ?? '') : '';
    }

    /**
     * 3) LANGUAGE RESOLUTION
     */

    if (is_array($html)) {
        $lang = $lang ?? 'auto';
        load_library('util');
        $html = resolve_i18n($html, $lang);
    }

    $html = normalize_media_base_url($html);
    $html = normalize_link_base_url($html);

    // replace legacy lazy loading images
    $legacy_img_sizes = get_param_value($params, 'legacy-img-sizes');
    if (!empty($legacy_img_sizes)) {
        load_library('get-img-html');
        $html = preg_replace_callback(
            '/<img src="data:image\/gif;base64,R0lGODl[^=]+==" data-img-uuid="([0-9a-f]+)"[^>]+>/i',
            function ($matches) use ($legacy_img_sizes) {
                return get_img_html_sc([
                    'uuid' => $matches[1],
                    'sizes' => $legacy_img_sizes,
                    'class' => 'w-full bg-neutral-100'
                ]);
            },
            $html
        );
    }

    if (get_single_param_value($params, 'plain', true) === true) {
        $result = strip_tags($html);
    } else {
        // A field's allow_tags in .meta, or allow_tags="article,span" for a variable, adds tags.
        $result = strip_tags($html, html_allowed_tags(trim(($field_tags ?? '') . ',' . get_param_value($params, 'allow_tags', ''), ',')));
    }
    if (get_single_param_value($params, 'plain', true) !== true) {
        require_once __DIR__ . '/embed.php';
        $preview = get_single_param_value($params, 'embed-preview', true) === true;
        $result = embed_normalize_html($result, !$preview, $preview);
    }
    echo $result;
}
