<?php
// Merged into the IPCR Tracker (All periods view); kept so old links and bookmarks still work.
require __DIR__ . '/includes/bootstrap.php';
redirect('tracker.php?' . http_build_query(['period_id' => $_GET['period_id'] ?? ALL_PERIODS] + $_GET));
