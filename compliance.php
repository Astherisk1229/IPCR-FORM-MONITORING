<?php
// Merged into the IPCR Tracker; kept so old links and bookmarks still work.
require __DIR__ . '/includes/bootstrap.php';
redirect('tracker.php' . ($_GET ? '?' . http_build_query($_GET) : ''));
