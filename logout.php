<?php
require __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    log_activity('logout', 'user', (int)current_user()['id'], 'Signed out');
}
$_SESSION = [];
session_destroy();
redirect('login.php');
