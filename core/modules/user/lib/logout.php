<?php

function logout_sc($params) {
    run_library('session');
    load_libraries(['redirect', 'text', 'system-messages', 'access']);
    if (!empty($_SESSION['user_uuid'])) {
        user_login_log('logout', ['user_uuid' => (string)$_SESSION['user_uuid']]);
    }
    $_SESSION = array();
    session_initialize();
    system_message(text_sc(['text' => 'user_logged_out']));
    redirect(get_param_value($params, "redirect", ""));
}
