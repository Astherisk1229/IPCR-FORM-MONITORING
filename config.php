<?php
/**
 * Settings come from environment variables (set them in Render's dashboard),
 * or from config.local.php for a local install (see config.local.sample.php).
 */
$env = fn(string $k, $default = null) => ($v = getenv($k)) !== false && $v !== '' ? $v : $default;

return [
    'app_name'    => $env('APP_NAME', 'IPCR Monitoring System'),
    // Shown on printed reports and the login page.
    'office_name' => $env('OFFICE_NAME', 'Department of Agrarian Reform – Provincial Office'),
    'timezone'    => $env('APP_TIMEZONE', 'Asia/Manila'),
    'db' => [
        // 'firestore' (Firebase) or 'local' (a SQLite file in data/, for offline use and testing).
        'driver'             => $env('DB_DRIVER', $env('FIREBASE_PROJECT_ID') ? 'firestore' : 'local'),
        'firebase_project'   => $env('FIREBASE_PROJECT_ID'),
        // The service account key JSON, pasted as-is or base64-encoded.
        'service_account'    => $env('FIREBASE_SERVICE_ACCOUNT'),
        'emulator_host'      => $env('FIRESTORE_EMULATOR_HOST'),
        'local_path'         => $env('LOCAL_DB_PATH', __DIR__ . '/data/ipcr.sqlite'),
    ],
    // true: people sign in with username/password and roles apply.
    // false (default): no sign-in; everyone opens the app straight away with full access.
    'require_login' => filter_var($env('REQUIRE_LOGIN', 'false'), FILTER_VALIDATE_BOOLEAN),
    // Password of the first "admin" account, created on first start. Changed at first sign-in.
    'initial_admin_password' => $env('ADMIN_INITIAL_PASSWORD', 'admin123'),
    'page_size' => (int)$env('PAGE_SIZE', 50),
];
