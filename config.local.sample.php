<?php
// For a local install without environment variables: copy to config.local.php.
// Only the keys you set here replace the defaults in config.php.
return [
    'office_name' => 'Department of Agrarian Reform – Provincial Office',
    'db' => [
        'driver'           => 'firestore',
        'firebase_project' => 'your-firebase-project-id',
        // Path to, or contents of, the service account key JSON downloaded from Firebase.
        'service_account'  => __DIR__ . '/data/service-account.json',
    ],
];
