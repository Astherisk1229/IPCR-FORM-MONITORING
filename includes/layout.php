<?php
declare(strict_types=1);

/** Sidebar sections: [heading, [[href, label, icon, minimum role], ...]] */
function nav_sections(): array
{
    $sections = [
        ['Monitoring', [
            ['index.php', 'Dashboard', 'M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z', 'viewer'],
            ['encode.php', 'Encode IPCR', 'M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z', 'encoder'],
            ['submissions.php', 'Submissions', 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z', 'viewer'],
            ['compliance.php', 'Compliance', 'M9 16.2 4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4L9 16.2z', 'viewer'],
        ]],
        ['Records', [
            ['personnel.php', 'Personnel', 'M16 11c1.66 0 3-1.34 3-3s-1.34-3-3-3-3 1.34-3 3 1.34 3 3 3zm-8 0c1.66 0 3-1.34 3-3S9.66 5 8 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5C15 14.17 10.33 13 8 13zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z', 'viewer'],
            ['activity.php', 'Activity Log', 'M13 3a9 9 0 0 0-9 9H1l3.89 3.89.07.14L9 12H6a7 7 0 1 1 2.05 4.95l-1.42 1.42A9 9 0 1 0 13 3zm-1 5v5l4.28 2.54.72-1.21-3.5-2.08V8H12z', 'viewer'],
        ]],
        ['Settings', [
            ['periods.php', 'Rating Periods', 'M19 4h-1V2h-2v2H8V2H6v2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2zm0 16H5V9h14v11z', 'admin'],
            ['lists.php', 'Lists', 'M3 13h2v-2H3v2zm0 4h2v-2H3v2zm0-8h2V7H3v2zm4 4h14v-2H7v2zm0 4h14v-2H7v2zM7 7v2h14V7H7z', 'admin'],
        ]],
    ];
    if (login_enabled()) {
        $sections[2][1][] = ['users.php', 'Users', 'M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z', 'admin'];
    }
    foreach ($sections as &$sec) {
        $sec[1] = array_values(array_filter($sec[1], fn($i) => can($i[3])));
    }
    unset($sec);
    return array_values(array_filter($sections, fn($sec) => $sec[1]));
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
<body class="<?= $u ? 'with-sidebar' : 'no-sidebar' ?>">
<?php if ($u): ?>
<header class="mobilebar">
  <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="sidebar">☰ Menu</button>
  <a class="brand" href="index.php"><span class="logo">IPCR</span><span><?= e(cfg('app_name')) ?></span></a>
</header>
<aside id="sidebar" class="sidebar">
  <a class="brand" href="index.php"><span class="logo">IPCR</span><span class="brand-text"><?= e(cfg('app_name')) ?><small><?= e(cfg('office_name')) ?></small></span></a>
  <nav class="sidenav" aria-label="Main">
    <?php foreach (nav_sections() as [$heading, $items]): ?>
      <div class="nav-heading"><?= e($heading) ?></div>
      <?php foreach ($items as [$href, $label, $icon]): ?>
        <a href="<?= e($href) ?>"<?= $page === $href ? ' class="active" aria-current="page"' : '' ?>>
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="<?= $icon ?>"/></svg><?= e($label) ?>
        </a>
      <?php endforeach; ?>
    <?php endforeach; ?>
  </nav>
  <?php if (login_enabled()): ?>
  <div class="userbox">
    <a href="account.php" title="My account"><?= e($u['full_name']) ?></a>
    <span class="role"><?= e(ROLES[$u['role']]) ?></span>
    <a href="logout.php" class="logout">Sign out</a>
  </div>
  <?php endif; ?>
</aside>
<div class="sidebar-backdrop" hidden></div>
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
function render_filters(array $f, bool $withPeriod = true, bool $periodRequired = false, bool $receivedOnly = false): void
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
      <?php if (!$receivedOnly): ?><option<?= $f['status'] === NOT_SUBMITTED ? ' selected' : '' ?>><?= NOT_SUBMITTED ?></option><?php endif; ?>
      <?php foreach ($receivedOnly ? ['On-Time', 'Late'] : STATUSES as $s): ?>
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
