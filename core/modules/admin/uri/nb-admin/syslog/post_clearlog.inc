<?php

load_library('log');
log_rotate();
log_system_event('system_log.cleared', ['user_uuid' => (string)($_SESSION['user_uuid'] ?? '')]);

load_library('system-messages');
system_message('Log cleared');
