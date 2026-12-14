<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/xlsx.php';
require __DIR__ . '/includes/report_data.php';
require_login();

$view = ($_GET['view'] ?? '') === 'compliance' ? 'compliance' : 'submissions';
[$title, $lines, $headers, $rows] = report_data($view, $_GET);
array_unshift($lines, cfg('office_name'));
$lines[] = 'Generated ' . fmt_datetime(now()) . ' by ' . current_user()['full_name'];

log_activity('export', 'submission', null, "exported $title to Excel (" . count($rows) . ' rows)');
$widths = $view === 'compliance' ? [32, 14, 22, 22, 22, 16, 18, 11, 10] : [18, 32, 14, 22, 22, 22, 16, 11, 10, 30, 22];
xlsx_download(strtolower(str_replace(' ', '-', $title)) . '-' . date('Ymd-His') . '.xlsx', $view === 'compliance' ? 'Compliance' : 'Submissions',
    array_merge([$title], $lines), $headers, $rows, $widths);
