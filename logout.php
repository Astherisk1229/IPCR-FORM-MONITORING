<?php
require __DIR__ . '/includes/bootstrap.php';

if (!login_enabled()) {
    redirect('index.php');
}
if (current_user()) {
    log_activity('logout', 'user', current_user()['id'], 'Signed out');
}
$_SESSION = [];
session_destroy();
redirect('login.php');
