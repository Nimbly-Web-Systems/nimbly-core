<?php

load_library('http-header');
load_library('html-sanitize');

function json_sc($params) {
    $code = get_param_value($params, 'code', current($params));
    json_result($params, $code);
}

function json_result($result, $code = 200, $modified = 0) {
    // the jobs a save queued, see job_queued_summary()
    if (!empty($GLOBALS['SYSTEM']['queued_jobs']) && !isset($result['jobs'])) {
        $result['jobs'] = job_queued_summary();
    }
    $result['code'] = $code;
    $result['success'] = $code < 400;
    $result['status'] = $code < 400? 'ok' : 'error';
    $result['memory_usage'] = sprintf("%01.0fKb", memory_get_peak_usage() / 1024);
    $result['execution_time'] = sprintf("%01.3fs", microtime(true) - $GLOBALS['SYSTEM']['request_time']);
    if (empty($code)) {
        return $result;
    }
    // Data can change at any moment: the browser asks again each time, and a list that did not change answers 304.
    http_header_sent('json');
    header('Cache-Control: private, no-cache');
    if ($modified > 0) {
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $modified) . ' GMT');
    }
    http_response_code($code);
    exit(json_encode($result, JSON_UNESCAPED_UNICODE));
}

/**
 * The request body as an array, every text value stripped to the rich-text tags.
 * A field named in $field_tags keeps its extra tags as well (an html field's
 * allow_tags in .meta, see api_field_tags()).
 */
function json_input($create_uuid = true, array $field_tags = []) {
    $result = json_decode((string)file_get_contents("php://input"), true);
    if (is_array($result)) {
        foreach ($result as $key => $value) {
            $result[$key] = json_strip_tags($value, $field_tags[$key] ?? '');
        }
    } elseif (is_string($result)) {
        $result = json_strip_tags($result);
    }
    if ($create_uuid && empty($result['uuid'])) {
        load_library('util');
        $result['uuid'] = generate_uuid();
    }
    return $result;
}

/**
 * Strips tags from every text in a value, at any depth (translations, groups).
 */
function json_strip_tags($value, string $extra = '')
{
    if (is_string($value)) {
        return strip_tags($value, html_allowed_tags($extra));
    }
    if (is_array($value)) {
        foreach ($value as $key => $item) {
            $value[$key] = json_strip_tags($item, $extra);
        }
    }
    return $value;
}
