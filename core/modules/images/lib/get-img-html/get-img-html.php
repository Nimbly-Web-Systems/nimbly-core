<?php

load_library('data');
load_library('base-url');

function get_img_html_sc($params)
{
    $uuid = current($params);
    set_variable('img-uuid', $uuid);
    $img_meta = data_read('.files_meta', $uuid);
    if (empty($img_meta)) {
        $img_meta = [
            'width' => 1,
            'height' => 1,
        ];
        $uuid = '(empty)';
    }

    /* legacy code to get image width and height */
    if (!isset($img_meta['width'])) {
        $img_file_path = sprintf("%s/.files/%s", $GLOBALS['SYSTEM']['data_base'], $uuid);
        $size_info = getimagesize($img_file_path);
        if ($size_info !== false && count($size_info) > 2) {
            $img_meta['width'] = $size_info[0];
            $img_meta['height'] = $size_info[1];
            data_update('.files_meta', $uuid, ['width' => $size_info[0], 'height' => $size_info[1]]);
        }
    }
    
    $w = intval($img_meta['width'] ?? '');
    set_variable('img-height', $img_meta['height'] ?? '');
    set_variable('img-width', $img_meta['width'] ?? '');
    $size_options = [];
    static $tw_breakpoints = [
        "sm" => 640,
        "md"  => 768,
        "lg"  => 1024,
        "xl"  => 1280,
        "xxl" => 1536
    ];
    static $sizes = [120, 180, 240, 320, 480, 640, 800, 960, 1120, 1280, 1440, 1600, 1760, 1920];
    $img_mode = get_param_value($params, 'mode', 'w');
    set_variable('img-mode', $img_mode);
    $img_url = base_url_sc() . '/img/';
    foreach ($sizes as $i => $size) {
        if ($i > 0 && $size > $w) {
            break;
        }
        $size_options[] = $img_url . $uuid . '/' . $size . $img_mode . ' ' . $size . 'w';
    }
    set_variable('img-srcset', join(', ', $size_options));

    $resp_sizes = explode(',', (string)get_param_value($params, 'sizes', ''));
    $resp_size_list = ['100vw'];
    $auto = false;
    foreach ($resp_sizes as $resp_size) {
        $resp_size = strtolower(trim($resp_size));
        // auto: the browser takes the width the lazy image really gets on the page; the list is the fallback
        if ($resp_size === 'auto') {
            $auto = true;
            continue;
        }
        $set = explode('-', $resp_size);
        if (count($set) !== 2) {
            continue;
        }
        $bp = trim($set[0]);
        $vw = trim($set[1]);
        // xs: the smallest screens, below sm
        if ($bp === 'xs') {
            $resp_size_list[count($resp_size_list) - 1] = $vw . 'vw';
            continue;
        }
        if (!isset($tw_breakpoints[$bp])) {
            continue;
        }
        array_unshift($resp_size_list, sprintf('(min-width: %dpx) %svw', $tw_breakpoints[$bp], $vw));
    }
    $lazy = get_param_value($params, 'lazy', 1);
    if ($auto && !empty($lazy)) {
        array_unshift($resp_size_list, 'auto');
    }
    $class = get_param_value($params, 'class', 'w-full');
    set_variable('img-class', $class);
    set_variable('img-sizes', join(', ', $resp_size_list));
    set_variable('lazy-loading', empty($lazy)? '' : ' loading="lazy" ');
    // Without alt a screen reader announces the file URL; empty marks the image decorative.
    set_variable('img-alt', htmlspecialchars((string)get_param_value($params, 'alt', ''), ENT_QUOTES, 'UTF-8'));
    return run_buffered(dirname(__FILE__) . '/image.tpl');
}
