<?php

load_library("json");
load_library("data");
load_library("access");
load_library("get");

function api_method_switch($func_prefix, $resource = null, $uuid = null) {
    $method = strtolower($_SERVER['REQUEST_METHOD']);
    $perm = $resource ?? $func_prefix;
    $access_feature = _api_access_str($method, $perm, $uuid);
    if (!api_access($access_feature, $perm)) {
        return json_result(array('message' => 'ACCESS_DENIED', 'needs' => $access_feature), 403);
    }
    if ($resource !== null && api_owner_field($resource) !== '') {
        $record = !empty($uuid) && data_exists($resource, $uuid) ? data_read($resource, $uuid) : null;
        $refusal = api_owner_refusal($method, (string)$uuid, api_owner_field($resource), api_owner_uuid(), $record, !empty($_FILES));
        if ($refusal !== null) {
            return json_result(array('message' => $refusal[0]), $refusal[1]);
        }
    }
    $func_name = "{$func_prefix}_{$method}";
    if (function_exists($func_name)) {
        if (empty($uuid)) {
            return call_user_func($func_name, $resource);
        } else {
            return call_user_func($func_name, $resource, $uuid);
        }
    }
    return json_result(array('message' => 'METHOD_NOT_ALLOWED'), 405);
}

function _api_access_str($method, $perm, $uuid) {
    $method = strtolower($method);
    if ($method === 'delete' && empty($uuid)) {
        return sprintf('api_delete_resource_%s', $perm);
    }
    $operation = api_method_operation($method);
    $features = [
        sprintf('api_%1$s_%2$s_%3$s', $method, $perm, $uuid),
        sprintf('api_%1$s_%2$s', $method, $perm),
        sprintf('api_(any)_%1$s', $perm),
        sprintf('api_%1$s_(any)', $method),
        'api_(any)',
    ];
    if ($operation !== null) {
        $features[] = $operation . '-' . $perm;
        $features[] = 'manage-' . $perm;
    }
    return implode(',', $features);
}

/** The field that says whose a record is ("owner_field" in the .meta), or '' for a shared resource. */
function api_owner_field($resource): string {
    return (string)((data_meta($resource) ?: [])['owner_field'] ?? '');
}

/** The uuid of the user making this request, by session or by API token. */
function api_owner_uuid(): string {
    if (!empty($GLOBALS['SYSTEM']['api_user_uuid'])) {
        return (string)$GLOBALS['SYSTEM']['api_user_uuid'];
    }
    load_library('session');
    return session_resume() ? (string)($_SESSION['user_uuid'] ?? '') : '';
}

/**
 * Why this request may not touch an owned resource: [message, status], or null when it may.
 * Rights on the resource do not widen this: an admin too sees only their own records here.
 */
function api_owner_refusal(string $method, string $uuid, string $field, string $owner, ?array $record, bool $import = false): ?array {
    if ($owner === '') {
        return ['ACCESS_DENIED', 403];
    }
    if ($uuid === '') {
        $whole_resource = !in_array($method, ['get', 'post'], true) || $import;
        return $whole_resource ? ['ACCESS_DENIED', 403] : null;
    }
    if ($record !== null && (string)($record[$field] ?? '') !== $owner) {
        return ['RESOURCE_NOT_FOUND', 404];
    }
    return null;
}

/** The list filter of an owned resource: what was asked for, within the requester's own records. */
function api_owner_filter(string $filter, string $field, string $owner): string {
    return trim($field . ':' . $owner . ',' . $filter, ', ');
}

function api_method_operation($method): ?string {
    $map = [
        'get' => 'view',
        'post' => 'create',
        'put' => 'edit',
        'patch' => 'edit',
        'delete' => 'delete',
    ];
    return $map[strtolower($method)] ?? null;
}

function api_access($feature='api', $resource=false) {
    $GLOBALS['SYSTEM']['api_anonymous_form'] = false;
    if (api_user_access($feature, $resource) || api_token_access($feature, $resource)) {
        return true;
    }
    return api_public_access($feature);
}

/** True when this request got in only through a public form key: an anonymous visitor's form. */
function api_anonymous_form(): bool {
    return !empty($GLOBALS['SYSTEM']['api_anonymous_form']);
}

function api_public_access($feature) {
    $key = filter_input(INPUT_GET, 'key', FILTER_SANITIZE_SPECIAL_CHARS);
    if (empty($key)) {
        $key = get_variable('key', null, '(any)');
    }
    if (empty($key)) {
        return false;
    }
    $form_key = $key !== $_SERVER['PEPPER'];
    if ($form_key) {
        load_library('form-key');
        if ($key !== form_key_get()) {
            return false;
        }
    }
    $api_allowed = explode(',', get_variable('api.allow', ''));
    $features = explode(',', $feature);
    $grants = array_intersect($api_allowed, $features);
    if (count($grants) < 1) {
        return false;
    }
    $GLOBALS['SYSTEM']['api_anonymous_form'] = $form_key;
    return true;
}

function api_user_access($feature, $resource = false) {
     if (access_by_feature($feature)) {
        return true;
    }
    return false;
}

function api_token_access($feature, $resource = false) {
    $headers = getallheaders();

    if (empty($headers["Authorization"])) {
        return false;
    }

    list($type, $token) = explode(" ", $headers["Authorization"], 2);

    if (empty($token) || strcasecmp($type, 'Bearer') !== 0) {
        return false;
    }

    $users = data_filter(data_read('users', null, ['email', 'api']), 'api:(exists)');
    $user = null;

    foreach ($users as $uuid => $u) {
        if (!is_array($u) || !is_array($u['api'] ?? null)) {
            continue;
        }
        if (!empty($u['api']['access']) && hash_equals((string)($u['api']['token'] ?? ''), (string)$token)) {
            $user = $u;
            $user['uuid'] = $uuid;
            break;
        }
    }

    if (empty($user) || empty($user['api']['expires']) || !is_numeric($user['api']['expires'])) {
        return false;
    }

    if (time() > $user['api']['expires']) {
        return false;
    }
    $GLOBALS['SYSTEM']['api_user_uuid'] = $user['uuid'];

    run_library('session');
    if (!_persist_user_roles($user['email'])) {
        return false;
    }

    _persist_user_features($user['email']);
    $_SESSION['username'] = $user['email'];
    $_SESSION['user_uuid'] = $user['uuid'];
    return api_user_access($feature, $resource);
}

/** A password set through the API has the length the reset screen asks for. An empty value is not a new password. */
function api_password_too_short($value) {
    return is_string($value) && $value !== '' && strlen($value) < 8;
}

/*
 * Creates data array from json input
 * + Encrypts fields
 */
/**
 * A user's `api` as a client may send it: whether access is on, from admins
 * and roles with `grant-api-access`. The token comes from the token endpoint
 * only, and a bulk update never carries `api`.
 */
function api_users_api_input(array $data) {
    foreach ($data as $key => $value) {
        if (is_array($value) && $key !== 'api') {
            unset($data[$key]['api']);
        }
    }
    if (isset($data['api'])) {
        if (api_user_access('grant-api-access', 'users') || api_token_access('grant-api-access', 'users')) {
            $data['api'] = ['access' => is_array($data['api']) && !empty($data['api']['access'])];
        } else {
            unset($data['api']);
        }
    }
    return $data;
}

/**
 * The extra tags each html field of a resource allows: "allow_tags" in its .meta.
 */
function api_field_tags($meta): array
{
    $tags = [];
    foreach (is_array($meta['fields'] ?? null) ? $meta['fields'] : [] as $field => $definition) {
        if (($definition['type'] ?? '') === 'html' && !empty($definition['allow_tags'])) {
            $tags[$field] = (string)$definition['allow_tags'];
        }
    }
    return $tags;
}

function api_json_input($resource) {
    $meta = data_meta($resource);
    $data = api_escape_shortcodes($meta, json_input(true, api_field_tags($meta)));
    if ($resource === 'users' && is_array($data)) {
        $data = api_users_api_input($data);
    }
    if (!empty($meta['owner_field'])) {
        $data[$meta['owner_field']] = api_owner_uuid();
    }
    if (isset($meta['encrypt'])) {
        load_library('util');
        load_library('encrypt');
        $salt = generate_salt();
        $fs = explode(',', $meta['encrypt']);
        foreach ($fs as $f) {
            if (!isset($data[$f])) {
                continue;
            }
            if (api_password_too_short($data[$f])) {
                return json_result(array('message' => 'INVALID_DATA'), 400);
            }
            $data['salt'] = $salt;
            $data[$f] = encrypt($data[$f], $salt);
        }
    }
    if (isset($meta['encrypt2way'])) {
        load_library('util');
        load_library('encrypt');
        $salt = generate_salt();
        $fs = explode(',', $meta['encrypt2way']);
        foreach ($fs as $f) {
            if (!isset($data[$f])) {
                continue;
            }
            $data['salt'] = $salt;
            $data[$f] = encrypt_2way($data[$f], $salt);
        }
    }
    return $data;
}

/**
 * Record values are escaped before they are encrypted, so a two-way encrypted
 * field holds its text without a live shortcode tag too. The data layer does
 * the same for every other write (see data_create()).
 */
function api_escape_shortcodes($meta, $data) {
    load_library('request-input');
    return request_input_escape_record($meta, $data);
}

/**
 * Runs the html-field attribute sanitizer over a single resource-shaped
 * record (as opposed to resource_put's bulk uuid-keyed map, which sanitizes
 * per-record itself since the shape differs). The sanitizer turns entities
 * back into characters when it rewrites a field, so the shortcode tags are
 * escaped again afterwards.
 */
function api_sanitize_html_fields($resource, $data) {
    load_library('html-sanitize');
    $meta = data_meta($resource);
    return api_escape_shortcodes($meta, sanitize_html_fields($meta, $data));
}

/***
 * the honeypot anti-spam field, if it is there, should be empty.
 * only bots are tricked to fill it in.
 */
function api_log_excerpt($value, int $max_length = 160): string {
    if (!is_scalar($value)) {
        return '[' . gettype($value) . ']';
    }
    $value = trim(preg_replace('/\s+/', ' ', (string)$value));
    return strlen($value) > $max_length
        ? substr($value, 0, $max_length - 3) . '...'
        : $value;
}

function api_log_url($value): string {
    $parts = parse_url(trim((string)$value));
    if ($parts === false) {
        return '';
    }
    $host = isset($parts['host']) ? $parts['host'] : '';
    $path = isset($parts['path']) ? $parts['path'] : '';
    return api_log_excerpt(($host !== '' ? $host : '') . $path);
}

function api_log_field_names(array $data, int $max_fields = 24): array {
    $fields = [];
    foreach (array_keys($data) as $field) {
        if (!is_string($field)) {
            continue;
        }
        $field = preg_replace('/[^a-zA-Z0-9_.:-]+/', '', $field);
        if ($field !== '') {
            $fields[] = substr($field, 0, 64);
        }
        if (count($fields) >= $max_fields) {
            break;
        }
    }
    return array_values(array_unique($fields));
}

function api_validation_failure_log(string $resource, string $detail, array $data): string {
    $context = [
        'resource' => $resource,
        'path' => api_log_url($_SERVER['REQUEST_URI'] ?? ''),
        'referrer' => api_log_url($_SERVER['HTTP_REFERER'] ?? ''),
        'submitted_fields' => api_log_field_names($data),
    ];
    $context = array_filter($context, fn($value) => $value !== '' && $value !== []);
    return 'Resource create failed for ' . $resource . ': validation failed'
        . ($detail !== '' ? " ({$detail})" : '')
        . ' | details=' . json_encode($context, JSON_UNESCAPED_SLASHES);
}

function api_honeypot_form_label(string $resource): string {
    if ($resource === '') {
        return 'submitted form';
    }
    $label = str_replace('-', ' ', $resource);
    if (str_ends_with($label, ' messages')) {
        $label = substr($label, 0, -9);
    }
    return trim($label) . ' form';
}

/**
 * True for spam. A filled-in honeypot is spam; so is a missing one on an
 * anonymous form post, since every public form sends the field empty.
 */
function api_honeypot_check(array &$data, string $resource = '', bool $required = false): bool {
    load_library('honeypot-field');
    $field = honeypot_field_name();
    if (!isset($data[$field]) && !$required) {
        return false;
    }
    if (!isset($data[$field]) || !empty($data[$field])) {
        load_library("log");
        $context = [
            'resource' => $resource,
            'path' => api_log_url($_SERVER['REQUEST_URI'] ?? ''),
            'referrer' => api_log_url($_SERVER['HTTP_REFERER'] ?? ''),
            'value' => isset($data[$field]) ? api_log_excerpt($data[$field]) : '',
        ];
        $context = array_filter($context, fn($value) => $value !== '');
        log_system('Spam caught: honeypot field ' . (isset($data[$field]) ? 'filled' : 'missing') . ' on ' . api_honeypot_form_label($resource)
            . ' | details=' . json_encode($context, JSON_UNESCAPED_SLASHES));
        return true;
    }
    unset($data[$field]);
    return false;
}

/***
 * csrf check: if form_key is set, it should match the one in cookie or session.
 */
function api_check_csrf(&$data, string $resource = '', bool $honeypot_required = false) {
    if (api_honeypot_check($data, $resource, $honeypot_required)) {
        return false;
    }
    if (!isset($data['form_key'])) {
        return null;
    }
    $key = $data['form_key'];
    load_library("session");
    $csrf_pass = false;
    if (session_resume()) {
        $csrf_pass = isset($_SESSION['key']) && $_SESSION['key'] === $key;
    } else {
        $csrf_pass = isset($_COOKIE['key']) && $_COOKIE['key'] === $key;
    }
    if ($csrf_pass !== true) {
        load_library("log");
        log_system("session key or cookie key does not match form key");
        return false; //suspicious, could be a CSRF attack.. do nothing.
    }
    unset($data['form_key']);
    if (isset($data['form_id'])) {
        unset($data['form_id']);
    }
    return true;
}

/**
 * Fields the API never returns: the .meta "hidden" list, one-way encrypted
 * fields, and for users the values that sign a user in.
 */
function api_hidden_fields($resource) {
    $meta = data_meta($resource);
    $fields = ($meta['hidden'] ?? '') . ',' . ($meta['encrypt'] ?? '');
    if ($resource === 'users') {
        $fields .= ',password,salt,api,password_reset_token,change_email_token';
    }
    return array_filter(array_map('trim', explode(',', $fields)), 'strlen');
}

function api_hide_fields($resource, $record) {
    if (!is_array($record)) {
        return $record;
    }
    return array_diff_key($record, array_flip(api_hidden_fields($resource)));
}

function api_hide_fields_all($resource, $records) {
    if (!is_array($records) || api_hidden_fields($resource) === []) {
        return $records;
    }
    foreach ($records as $uuid => $record) {
        $records[$uuid] = api_hide_fields($resource, $record);
    }
    return $records;
}

/***
 * Default implementations on resource get, post, put, delete:
 */

function resource_get($resource) { // get all
    $owner_field = api_owner_field($resource);
    $export = filter_input(INPUT_GET, 'export', FILTER_SANITIZE_SPECIAL_CHARS);
    if (!empty($export) && $owner_field !== '') {
        return json_result(array('message' => 'ACCESS_DENIED'), 403);
    }
    if (!empty($export)) {
        load_library('api_export_resource');
        return api_export_resource($resource, $export);
    }
    $options = [
        'search' => filter_input(INPUT_GET, 'search', FILTER_SANITIZE_SPECIAL_CHARS),
        'sort' => filter_input(INPUT_GET, 'sort'),
        'filter' => filter_input(INPUT_GET, 'filter'),
        'limit' => filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT),
        'offset' => filter_input(INPUT_GET, 'offset', FILTER_VALIDATE_INT),
    ];
    if ($owner_field !== '') {
        // Two people can share a browser: an answer is never reused between them.
        $options['filter'] = api_owner_filter((string)$options['filter'], $owner_field, api_owner_uuid());
        $result = api_list($resource, $options);
        return $result === false
            ? json_result(array('message' => 'INVALID_DATA'), 400)
            : json_result($result, 200);
    }
    if (api_list_is_page($options)) {
        // A page does not walk the resource to see whether it changed
        load_library('data-list');
        $modified = data_list_modified($resource);
    } else {
        $modified = data_modified($resource);
    }
    http_header_not_modified($modified);
    $result = api_list($resource, $options);
    if ($result === false) {
        return json_result(array('message' => 'INVALID_DATA'), 400);
    }
    return json_result($result, 200, $modified);
}

/** Whether a list request asks for a part of the resource that the list files answer. */
function api_list_is_page($options) {
    return trim((string)($options['search'] ?? '')) === '' && (
        trim((string)($options['sort'] ?? '')) !== ''
        || trim((string)($options['filter'] ?? '')) !== ''
        || (int)($options['limit'] ?? 0) > 0
        || (int)($options['offset'] ?? 0) > 0
    );
}

/**
 * The list of a resource as the API answers it.
 *
 * Without options: every record. `search` looks in the title field, or in
 * every field when the resource has none. `sort` and `filter` take what
 * `[#data#]` takes; `limit` and `offset` cut a page. With any of the last four
 * the answer has `total`, the number of records before the cut.
 *
 * @return array|false False when sort or filter names a field the API never returns.
 */
function api_list($resource, $options) {
    $search = trim((string)($options['search'] ?? ''));
    $sort = trim((string)($options['sort'] ?? ''));
    $filter = trim((string)($options['filter'] ?? ''));
    $limit = max(0, (int)($options['limit'] ?? 0));
    $offset = max(0, (int)($options['offset'] ?? 0));

    // A hidden value could be found by sorting or filtering on it
    $asked = [];
    foreach (explode(',', $filter) as $part) {
        $asked[] = trim(explode(':', $part, 2)[0]);
    }
    if ($sort !== '') {
        load_library('data-sort');
        foreach (data_sort_rules($sort) as $rule) {
            $asked[] = trim($rule['field']);
        }
    }
    if (array_intersect($asked, api_hidden_fields($resource)) !== []) {
        return false;
    }

    if (api_list_is_page($options)) {
        load_library('data-list');
        $page = data_query($resource, [
            'sort' => $sort !== '' ? $sort : false,
            'filter' => $filter !== '' ? $filter : false,
            'limit' => $limit,
            'offset' => $offset,
        ]);
        $result = api_hide_fields_all($resource, $page['records']);
        return [$resource => $result, 'count' => count($result), 'total' => $page['total']];
    }

    $result = api_hide_fields_all($resource, data_read($resource));
    if ($search === '') {
        return [$resource => $result, 'count' => count($result)];
    }

    load_library('resource-title');
    $title_field = resource_title_field($resource);
    $result = $title_field !== null
        ? array_filter($result, fn($record) => stripos((string)($record[$title_field] ?? ''), $search) !== false)
        : data_search($result, $search);
    if ($sort !== '') {
        $result = data_sort_param($result, $sort);
    }
    if ($filter !== '') {
        $result = data_filter($result, $filter);
    }
    $total = count($result);
    if ($limit > 0 || $offset > 0) {
        $result = array_slice($result, $offset, $limit > 0 ? $limit : null, true);
    }
    $answer = [$resource => $result, 'count' => count($result)];
    if ($sort !== '' || $filter !== '' || $limit > 0 || $offset > 0) {
        $answer['total'] = $total;
    }
    return $answer;
}

/**
 * A record id that arrives with a request: a single file name that does not
 * start with a dot, so ".meta" and other internal files stay out of reach.
 */
function api_uuid_valid($uuid) {
    return is_scalar($uuid) && (string)$uuid !== '' && ((string)$uuid)[0] !== '.' && data_path_valid('', $uuid);
}

const API_FORM_POSTS_MAX = 10;
const API_FORM_POSTS_SECONDS = 600;

/** Counted per form and address, like wrong passwords at the login. */
function api_form_posts_path(string $resource): string {
    $address = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    return $GLOBALS['SYSTEM']['file_base'] . 'ext/data/.tmp/form-posts/' . md5($resource . '|' . $address);
}

/** Times this address sent this public form in the last ten minutes. */
function api_form_posts(string $resource): array {
    $path = api_form_posts_path($resource);
    $times = is_file($path) ? (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [];
    $since = time() - API_FORM_POSTS_SECONDS;
    return array_values(array_filter(array_map('intval', $times), fn($time) => $time > $since));
}

function api_form_posted(string $resource): void {
    $path = api_form_posts_path($resource);
    if (!is_dir(dirname($path))) {
        @mkdir(dirname($path), 0775, true);
    }
    $times = api_form_posts($resource);
    $times[] = time();
    @file_put_contents($path, implode("\n", $times) . "\n", LOCK_EX);
}

function resource_post($resource) { // create new
    if (!empty($_FILES)) {
        load_library('api_import_resource');
        return api_import_resource($resource);
    }
    $data = api_json_input($resource);
    $anonymous = api_anonymous_form();
    $csrf_check = api_check_csrf($data, $resource, $anonymous);
    if ($csrf_check === false) { //can also be null, if no key is set
        return json_result(array('message' => 'INVALID_DATA'), 400);
    }
    if ($anonymous && count(api_form_posts($resource)) >= API_FORM_POSTS_MAX) {
        load_library("log");
        log_system('Spam caught: too many posts on ' . api_honeypot_form_label($resource)
            . ' | details=' . json_encode(['resource' => $resource, 'path' => api_log_url($_SERVER['REQUEST_URI'] ?? '')], JSON_UNESCAPED_SLASHES));
        return json_result(array('message' => 'TOO_MANY_REQUESTS'), 429);
    }
    if ($anonymous) {
        // A visitor fills in fields; who created it and when is the system's to say.
        $data = array_filter($data, fn($field) => !str_starts_with((string)$field, '_'), ARRAY_FILTER_USE_KEY);
    }
    $data = api_sanitize_html_fields($resource, $data);
    $uuid = $data['uuid'];
    if (!api_uuid_valid($uuid)) {
        return json_result(array('message' => 'INVALID_DATA'), 400);
    }
    if (data_exists($resource, $uuid)) {
        return json_result(array('message' => 'RESOURCE_EXISTS'), 409);
    }
    if (data_create($resource, $uuid, $data)) {
        if ($anonymous) {
            api_form_posted($resource);
        }
        return json_result(array(
            $resource => array($uuid => api_hide_fields($resource, $data)),
            'count' => 1,
            'message' => 'RESOURCE_CREATED'),
        201);
    }
    if (data_error_get() === 'RESOURCE_EXISTS') {
        return json_result(array('message' => 'RESOURCE_EXISTS'), 409);
    }
    load_library("log");
    $error = data_error_get();
    if ($error === 'VALIDATION_FAILED') {
        $detail = preg_replace('/[^a-zA-Z0-9_.:-]+/', '', (string)data_error_detail_get());
        log_system(api_validation_failure_log($resource, $detail, $data));
        return json_result(array('message' => 'INVALID_DATA'), 422);
    }
    log_system("resource create failed for " . $resource . ": write failed");
    return json_result(array('message' => 'RESOURCE_CREATE_FAILED'), 500);
}

function resource_put($resource) { // update multiple
    $data = api_json_input($resource);
    $csrf_check = api_check_csrf($data, $resource);
    if ($csrf_check === false) { //can also be null, if no key is set
        return json_result(array('message' => 'INVALID_DATA'), 400);
    }
    load_library('html-sanitize');
    $meta = data_meta($resource);
    // The body is an object of records; json_input() adds a uuid of its own at the top
    $data = array_filter($data, 'is_array');
    if ($data === []) {
        return json_result(array('message' => 'INVALID_DATA'), 400);
    }
    foreach ($data as $pk => $updates) {
        if (is_array($updates)) {
            if (!api_uuid_valid(empty($pk) ? ($updates['uuid'] ?? '') : $pk)) {
                return json_result(array('message' => 'INVALID_DATA'), 400);
            }
            $data[$pk] = api_escape_shortcodes($meta, sanitize_html_fields($meta, $updates));
        }
    }
    $result = data_update($resource, null, $data);

    if (is_array($result)) {
        return json_result(array(
            $resource => api_hide_fields_all($resource, $result),
            'count' => count($result),
            'message' => 'RESOURCE_UPDATED'
        ), 200);
    }
    if (data_error_get() === 'RESOURCE_EXISTS') {
        return json_result(array('message' => 'RESOURCE_EXISTS'), 409);
    }
    return json_result(array('message' => 'RESOURCE_UPDATE_FAILED'), 500);
}

/** PATCH is the same partial update as PUT: only the fields sent change. */
function resource_patch($resource) {
    return resource_put($resource);
}

function resource_delete($resource) { // delete all
    $delete_count = data_delete($resource);
    if ($delete_count !== false) {
        return json_result(array('message' => 'RESOURCE_DELETED', 'count' => (int)$delete_count), 200);
    }
    return json_result(array('message' => 'RESOURCE_DELETE_FAILED'), 500);
}

/***
 * Default implementations on resource item get, post, put, delete:
 */

function resource_id_get($resource, $uuid) { // read one
    $modified = data_modified($resource, $uuid);
    http_header_not_modified($modified);
    return json_result(array($resource => array($uuid => api_hide_fields($resource, data_read($resource, $uuid))), 'count' => 1), 200, $modified);
}

function resource_id_post($resource, $uuid) { // create new with uuid
    if (data_exists($resource, $uuid)) {
        return json_result(array('message' => 'RESOURCE_EXISTS'), 409);
    }
    $data = api_json_input($resource);
    $csrf_check = api_check_csrf($data, $resource);
    if ($csrf_check === false) { //can also be null, if no key is set
        return json_result(array('message' => 'INVALID_DATA'), 400);
    }
    $data = api_sanitize_html_fields($resource, $data);
    $data['uuid'] = $uuid;
    if (data_create($resource, $uuid, $data)) {
        return json_result(array(
            $resource => array($uuid => api_hide_fields($resource, $data)),
            'count' => 1,
            'message' => 'RESOURCE_CREATED'
        ), 201);
    }
    if (data_error_get() === 'RESOURCE_EXISTS') {
        return json_result(array('message' => 'RESOURCE_EXISTS'), 409);
    }
    load_library("log");
    if (data_error_get() === 'VALIDATION_FAILED') {
        $detail = preg_replace('/[^a-zA-Z0-9_.:-]+/', '', (string)data_error_detail_get());
        log_system(api_validation_failure_log($resource, $detail, $data));
        return json_result(array('message' => 'INVALID_DATA'), 422);
    }
    log_system("resource create failed for " . $resource . "/" . $uuid . ": write failed");
    return json_result(array('message' => 'RESOURCE_CREATE_FAILED'), 500);
}

/**
 * Every user may save their own record. Without a wider right on users, that
 * save keeps only the fields the users .meta lists in "self_edit" (default: name).
 */
function api_users_self_fields($uuid, $data) {
    $features = explode(',', _api_access_str('put', 'users', $uuid));
    array_shift($features); // the right to the own record
    if (api_access(implode(',', $features), 'users')) {
        return $data;
    }
    $fields = array_map('trim', explode(',', data_meta('users')['self_edit'] ?? 'name'));
    return array_intersect_key($data, array_flip($fields));
}

function resource_id_put($resource, $uuid) { // update one
    $data = api_json_input($resource);
    $csrf_check = api_check_csrf($data, $resource);
    if ($csrf_check === false) { //can also be null, if no key is set
        return json_result(array('message' => 'INVALID_DATA'), 400);
    }
    if ($resource === 'users') {
        $data = api_users_self_fields($uuid, $data);
    }
    $data = api_sanitize_html_fields($resource, $data);
    $data['uuid'] = $uuid;
    $result = data_update($resource, $uuid, $data);
    if (is_array($result)) {
        return json_result(array(
            $resource => array($uuid => api_hide_fields($resource, $result)),
            'count' => 1,
            'message' => 'RESOURCE_UPDATED'
        ), 200);
    }
    if (data_error_get() === 'RESOURCE_EXISTS') {
        return json_result(array('message' => 'RESOURCE_EXISTS'), 409);
    }
    if (data_error_get() === 'VALIDATION_FAILED') {
        $detail = preg_replace('/[^a-zA-Z0-9_.:-]+/', '', (string)data_error_detail_get());
        return json_result(array('message' => 'INVALID_DATA', 'detail' => $detail), 422);
    }
    return json_result(array('message' => 'RESOURCE_UPDATE_FAILED'), 500);
}

function resource_id_patch($resource, $uuid) {
    return resource_id_put($resource, $uuid);
}

function resource_id_delete($resource, $uuid) { // delete one
    if (!data_exists($resource, $uuid)) {
        return json_result(array('message' => 'RESOURCE_NOT FOUND'), 404);
    } 
    if (data_delete($resource, $uuid)) {
        return json_result(array('message' => 'RESOURCE_DELETED', 'count' => 1), 200);
    }
    return json_result(array('message' => 'RESOURCE_DELETE_FAILED'), 500);
}
