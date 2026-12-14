<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/report_data.php';
$user = require_login();

$view = ($_GET['view'] ?? '') === 'compliance' ? 'compliance' : 'submissions';
[$title, $lines, $headers, $rows, $raw, $period] = report_data($view, $_GET);
$statusCol = array_search('Status', $headers, true);
log_activity('export', 'submission', null, "printed $title (" . count($rows) . ' rows)');
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title><?= e($title) ?></title>
<link rel="stylesheet" href="assets/print.css">
</head>
<body>
<div class="toolbar no-print">
  <button onclick="window.print()">Print / Save as PDF</button>
  <span>In the print dialog, choose "Save as PDF" as the printer. Landscape fits best.</span>
</div>
<header class="report-head">
  <div class="office"><?= e(cfg('office_name')) ?></div>
  <h1><?= e($title) ?></h1>
  <?php foreach ($lines as $l): ?><div class="sub"><?= e($l) ?></div><?php endforeach; ?>
</header>

<?php if ($view === 'compliance' && $raw): ?>
<section class="summary">
  <h2>Summary per municipality (DARMO)</h2>
  <table>
    <thead><tr><th>Municipality</th><th>Personnel</th><th>Submitted</th><th>On-Time</th><th>Late</th><th>Pending</th><th>Overdue</th><th>Completion</th></tr></thead>
    <tbody>
    <?php foreach (summarize($raw, 'municipality') as $g): ?>
      <tr><td><?= e($g['name']) ?></td><td><?= $g['total'] ?></td><td><?= $g['submitted'] ?></td><td><?= $g['On-Time'] ?></td><td><?= $g['Late'] ?></td><td><?= $g['Pending'] ?></td><td><?= $g['Overdue'] ?></td><td><?= $g['pct'] ?>%</td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <h2>Summary per FVT team</h2>
  <table>
    <thead><tr><th>FVT team</th><th>Personnel</th><th>Submitted</th><th>On-Time</th><th>Late</th><th>Not yet</th><th>Completion</th></tr></thead>
    <tbody>
    <?php foreach (summarize($raw, 'team') as $g): ?>
      <tr><td><?= e($g['name']) ?></td><td><?= $g['total'] ?></td><td><?= $g['submitted'] ?></td><td><?= $g['On-Time'] ?></td><td><?= $g['Late'] ?></td><td><?= $g['Pending'] + $g['Overdue'] ?></td><td><?= $g['pct'] ?>%</td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <h2>Personnel list</h2>
</section>
<?php endif; ?>

<?php if (!$rows): ?>
  <p>No records match the selected filters.</p>
<?php else: ?>
<table class="data">
  <thead><tr><th>#</th><?php foreach ($headers as $h): ?><th><?= e($h) ?></th><?php endforeach; ?></tr></thead>
  <tbody>
  <?php foreach ($rows as $i => $r): ?>
    <tr><td><?= $i + 1 ?></td><?php foreach ($r as $c => $v): ?><td<?= $c === $statusCol ? ' class="st st-' . e(strtolower(str_replace('-', '', (string)$v))) . '"' : '' ?>><?= e($v) ?></td><?php endforeach; ?></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>

<footer class="sign">
  <div><span>Prepared by:</span><strong><?= e($user['full_name']) ?></strong><em><?= e(ROLES[$user['role']]) ?></em></div>
  <div><span>Noted by:</span><strong>&nbsp;</strong><em>&nbsp;</em></div>
</footer>
<p class="generated">Generated <?= e(fmt_datetime(now())) ?> · <?= e(cfg('app_name')) ?></p>
<script>if (new URLSearchParams(location.search).get('autoprint') === '1') window.print();</script>
</body>
</html>
