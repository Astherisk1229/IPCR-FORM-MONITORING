<?php
declare(strict_types=1);

/** URL of a static file with its version, so browsers can cache it for a year and still get updates. */
function asset(string $path): string
{
    return e($path . '?v=' . (@filemtime(__DIR__ . '/../' . $path) ?: '1'));
}

/** Sidebar sections: [heading, [[href, label, icon, minimum role], ...]] */
function nav_sections(): array
{
    $settingsIcon = 'M19.14 12.94a7.07 7.07 0 0 0 0-1.88l2.03-1.58a.5.5 0 0 0 .12-.64l-1.92-3.32a.5.5 0 0 0-.6-.22l-2.39.96a7.03 7.03 0 0 0-1.62-.94l-.36-2.54a.5.5 0 0 0-.5-.42h-3.84a.5.5 0 0 0-.5.42l-.36 2.54c-.59.24-1.13.56-1.62.94l-2.39-.96a.5.5 0 0 0-.6.22L2.71 8.84a.5.5 0 0 0 .12.64l2.03 1.58a7.07 7.07 0 0 0 0 1.88l-2.03 1.58a.5.5 0 0 0-.12.64l1.92 3.32c.14.24.42.32.6.22l2.39-.96c.49.38 1.03.7 1.62.94l.36 2.54c.05.24.26.42.5.42h3.84c.25 0 .45-.18.5-.42l.36-2.54c.59-.24 1.13-.56 1.62-.94l2.39.96c.22.08.47 0 .6-.22l1.92-3.32a.5.5 0 0 0-.12-.64l-2.03-1.58zM12 15.6a3.6 3.6 0 1 1 0-7.2 3.6 3.6 0 0 1 0 7.2z';
    $sections = [
        ['', [
            ['index.php', 'Dashboard', 'M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z', 'viewer'],
            ['encode.php', 'Encode IPCR', 'M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z', 'encoder'],
            ['tracker.php', 'IPCR Tracker', 'M9 16.2 4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4L9 16.2z', 'viewer'],
            ['personnel.php', 'Personnel', 'M16 11c1.66 0 3-1.34 3-3s-1.34-3-3-3-3 1.34-3 3 1.34 3 3 3zm-8 0c1.66 0 3-1.34 3-3S9.66 5 8 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5C15 14.17 10.33 13 8 13zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z', 'viewer'],
            [can('admin') ? 'periods.php' : 'activity.php', 'Settings', $settingsIcon, 'viewer'],
        ]],
    ];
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
<meta name="color-scheme" content="light">
<style>html,body{background:#f4f6f8}.sidebar{background:#155232}</style>
<link rel="stylesheet" href="<?= asset('assets/app.css') ?>">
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
      <?php if ($heading !== ''): ?><div class="nav-heading"><?= e($heading) ?></div><?php endif; ?>
      <?php foreach ($items as [$href, $label, $icon]): ?>
        <?php $on = $page === $href || ($label === 'Settings' && in_array($page, ['periods.php', 'lists.php', 'activity.php', 'users.php'], true)); ?>
        <a href="<?= e($href) ?>"<?= $on ? ' class="active" aria-current="page"' : '' ?>>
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
<script src="<?= asset('assets/app.js') ?>" defer></script>
</body>
</html>
<?php
}

/** Filter bar of the IPCR Tracker. $allPeriods: the "All periods" view, which lists received forms only. */
function render_filters(array $f, bool $allPeriods): void
{
    $statuses = $allPeriods ? ['On-Time', 'Late'] : [NOT_SUBMITTED, 'On-Time', 'Late', 'Pending', 'Overdue'];
    ?>
<form method="get" class="filters" data-autosubmit>
  <label class="grow">Search
    <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Name or tracking no., then Enter">
  </label>
  <label>Rating period
    <select name="period_id">
      <?= options(periods(), $allPeriods ? null : $f['period_id']) ?>
      <option value="<?= ALL_PERIODS ?>"<?= $allPeriods ? ' selected' : '' ?>>All periods (received forms)</option>
    </select>
  </label>
  <label>Municipality
    <select name="municipality_id"><?= options(lookups('municipality', false), $f['municipality_id'], 'All') ?></select>
  </label>
  <label>FVT team
    <select name="team_id"><?= options(lookups('team', false), $f['team_id'], 'All') ?></select>
  </label>
  <label>Position
    <select name="position_id"><?= options(lookups('position', false), $f['position_id'], 'All') ?></select>
  </label>
  <label>Status
    <select name="status">
      <option value="">All</option>
      <?php foreach ($statuses as $s): ?>
        <option<?= $f['status'] === $s ? ' selected' : '' ?>><?= e($s) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <div class="filter-actions">
    <a class="btn btn-link" href="?">Clear</a>
  </div>
</form>
<?php
}

/** Tabs across the top of the Settings pages. */
function render_settings_tabs(): void
{
    $page = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $tabs = array_filter(array_filter([
        ['periods.php', 'Rating periods', 'admin'],
        ['lists.php', 'Dropdown lists', 'admin'],
        ['activity.php', 'Activity log', 'viewer'],
        login_enabled() ? ['users.php', 'Users', 'admin'] : null,
    ]), fn($t) => can($t[2]));
    echo '<nav class="tabs" aria-label="Settings">';
    foreach ($tabs as [$href, $label]) {
        echo '<a href="' . e($href) . '"' . ($page === $href ? ' class="active" aria-current="page"' : '') . '>' . e($label) . '</a>';
    }
    echo '</nav>';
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
