<?php
declare(strict_types=1);

function nav_items(): array
{
    $items = [
        ['index.php', 'Dashboard', 'viewer'],
        ['encode.php', 'Encode IPCR', 'encoder'],
        ['submissions.php', 'Submissions', 'viewer'],
        ['compliance.php', 'Compliance', 'viewer'],
        ['personnel.php', 'Personnel', 'viewer'],
        ['periods.php', 'Periods', 'admin'],
        ['lists.php', 'Lists', 'admin'],
        ['users.php', 'Users', 'admin'],
        ['activity.php', 'Activity Log', 'viewer'],
    ];
    return array_filter($items, fn($i) => can($i[2]));
}

function render_header(string $title): void
{
    $u = current_user();
    $page = basename($_SERVER['SCRIPT_NAME'] ?? '');
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= e($title) ?> · <?= e(cfg('app_name')) ?></title>
<link rel="stylesheet" href="assets/app.css">
</head>
<body>
<?php if ($u): ?>
<header class="topbar">
  <a class="brand" href="index.php" title="<?= e(cfg('app_name')) ?>"><span class="logo">IPCR</span><span class="brand-text"><?= e(cfg('app_name')) ?></span></a>
  <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="mainnav">Menu</button>
  <nav id="mainnav" class="mainnav">
    <?php foreach (nav_items() as [$href, $label]): ?>
      <a href="<?= e($href) ?>"<?= $page === $href ? ' class="active" aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="userbox">
    <a href="account.php" title="My account"><?= e($u['full_name']) ?></a>
    <span class="role"><?= e(ROLES[$u['role']]) ?></span>
    <a href="logout.php" class="logout">Sign out</a>
  </div>
</header>
<?php endif; ?>
<main class="container">
<?php foreach (flash() as [$type, $msg]): ?>
  <div class="alert alert-<?= e($type) ?>" role="status"><?= e($msg) ?></div>
<?php endforeach; ?>
<?php
}

function render_footer(): void
{
    ?>
</main>
<footer class="footer"><?= e(cfg('office_name')) ?> · <?= e(cfg('app_name')) ?></footer>
<script src="assets/app.js"></script>
</body>
</html>
<?php
}

/** Filter bar used by Submissions and Compliance. */
function render_filters(array $f, bool $withPeriod = true, bool $periodRequired = false): void
{
    ?>
<form method="get" class="filters" data-autosubmit>
  <label class="grow">Search name or tracking no.
    <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="e.g. Dela Cruz or IPCR-2026-00012">
  </label>
  <?php if ($withPeriod): ?>
  <label>Rating period
    <select name="period_id"><?= options(periods(), $f['period_id'], $periodRequired ? '' : 'All periods') ?></select>
  </label>
  <?php endif; ?>
  <label>Municipality (DARMO)
    <select name="municipality_id"><?= options(lookups('municipality', false), $f['municipality_id'], 'All municipalities') ?></select>
  </label>
  <label>FVT team
    <select name="team_id"><?= options(lookups('team', false), $f['team_id'], 'All teams') ?></select>
  </label>
  <label>Position
    <select name="position_id"><?= options(lookups('position', false), $f['position_id'], 'All positions') ?></select>
  </label>
  <label>Status
    <select name="status">
      <option value="">All statuses</option>
      <?php foreach (STATUSES as $s): ?>
        <option<?= $f['status'] === $s ? ' selected' : '' ?>><?= e($s) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <div class="filter-actions">
    <button type="submit" class="btn">Apply</button>
    <a class="btn btn-link" href="?">Clear</a>
  </div>
</form>
<?php
}

function render_export_buttons(string $view): void
{
    $q = $_GET;
    $q['view'] = $view;
    $xlsx = 'export.php?' . http_build_query($q);
    $pdf = 'report.php?' . http_build_query($q);
    ?>
<div class="export">
  <a class="btn btn-secondary" href="<?= e($xlsx) ?>">Export to Excel</a>
  <a class="btn btn-secondary" href="<?= e($pdf) ?>" target="_blank" rel="noopener">Print / Save as PDF</a>
</div>
<?php
}
