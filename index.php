<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$period = period(id_param($_GET, 'period_id'));
$period = $period ?? current_period();

render_header('Dashboard');

if (!$period): ?>
  <h1>Dashboard</h1>
  <div class="card empty">
    <p>No rating period yet. <?php if (can('admin')): ?><a href="periods.php">Add a rating period</a> to start monitoring.<?php else: ?>Ask the administrator to add one.<?php endif; ?></p>
  </div>
<?php render_footer(); exit; endif;

$rows = compliance_rows($period);
$t = totals($rows);
$byMun = summarize($rows, 'municipality');
$byTeam = summarize($rows, 'team');
$missing = array_values(array_filter($rows, fn($r) => !$r['date_submitted']));
$daysLeft = (int)floor((strtotime($period['deadline']) - strtotime(today())) / 86400);

$recent = array_values(array_filter(store()->all('activity_log', [], 'created_at', 'desc', 60), fn($a) => $a['entity'] === 'submission'));
$recent = array_slice($recent, 0, 8);
?>
<div class="page-head">
  <div>
    <h1>Compliance dashboard</h1>
    <p class="muted">
      <?= e($period['label']) ?> · Deadline <strong><?= e(fmt_date($period['deadline'])) ?></strong>
      <?php if ($daysLeft > 0): ?>(<?= $daysLeft ?> day<?= $daysLeft === 1 ? '' : 's' ?> left)
      <?php elseif ($daysLeft === 0): ?>(due today)
      <?php else: ?>(<?= -$daysLeft ?> day<?= $daysLeft === -1 ? '' : 's' ?> past)<?php endif; ?>
    </p>
  </div>
  <form method="get" class="inline">
    <label>Rating period
      <select name="period_id" onchange="this.form.submit()"><?= options(periods(), $period['id']) ?></select>
    </label>
    <noscript><button class="btn">Go</button></noscript>
  </form>
</div>

<section class="kpis">
  <div class="kpi"><span class="kpi-label">Personnel on master list</span><span class="kpi-value"><?= $t['total'] ?></span></div>
  <div class="kpi"><span class="kpi-label">Submitted</span><span class="kpi-value"><?= $t['submitted'] ?></span><span class="kpi-sub"><?= $t['pct'] ?>% complete</span></div>
  <a class="kpi kpi-ontime" href="compliance.php?period_id=<?= $period['id'] ?>&status=On-Time"><span class="kpi-label">On-Time</span><span class="kpi-value"><?= $t['On-Time'] ?></span></a>
  <a class="kpi kpi-late" href="compliance.php?period_id=<?= $period['id'] ?>&status=Late"><span class="kpi-label">Late</span><span class="kpi-value"><?= $t['Late'] ?></span></a>
  <a class="kpi <?= $daysLeft < 0 ? 'kpi-overdue' : 'kpi-pending' ?>" href="compliance.php?period_id=<?= $period['id'] ?>&status=<?= urlencode(NOT_SUBMITTED) ?>">
    <span class="kpi-label"><?= $daysLeft < 0 ? 'Overdue (not submitted)' : 'Pending' ?></span>
    <span class="kpi-value"><?= $t['Pending'] + $t['Overdue'] ?></span>
  </a>
</section>

<div class="progress big" role="img" aria-label="<?= $t['pct'] ?>% submitted">
  <span class="seg seg-ontime" style="width:<?= pct($t['On-Time'], $t['total']) ?>%"></span>
  <span class="seg seg-late" style="width:<?= pct($t['Late'], $t['total']) ?>%"></span>
</div>
<p class="legend"><span class="dot dot-ontime"></span>On-Time <span class="dot dot-late"></span>Late <span class="dot dot-pending"></span>Not yet submitted</p>

<div class="grid-2">
  <section class="card">
    <h2>Submissions per municipality (DARMO)</h2>
    <?php if (!$byMun): ?><p class="muted">No personnel on the master list yet. <a href="personnel.php">Add personnel</a>.</p><?php else: ?>
    <table class="table compact">
      <thead><tr><th>Municipality</th><th class="num">Personnel</th><th class="num">On-Time</th><th class="num">Late</th><th class="num">Not yet</th><th>Completion</th></tr></thead>
      <tbody>
      <?php foreach ($byMun as $g): ?>
        <tr>
          <td><?= e($g['name']) ?></td>
          <td class="num"><?= $g['total'] ?></td>
          <td class="num"><?= $g['On-Time'] ?></td>
          <td class="num"><?= $g['Late'] ?></td>
          <td class="num"><?= notyet_link($g, 'municipality_id', $period) ?></td>
          <td><?= bar($g) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>Completion per FVT team</h2>
    <?php if (!$byTeam): ?><p class="muted">No data yet.</p><?php else: ?>
    <table class="table compact">
      <thead><tr><th>FVT team</th><th class="num">Submitted</th><th class="num">Not yet</th><th>Completion</th></tr></thead>
      <tbody>
      <?php foreach ($byTeam as $g): ?>
        <tr><td><?= e($g['name']) ?></td><td class="num"><?= $g['submitted'] ?> / <?= $g['total'] ?></td><td class="num"><?= notyet_link($g, 'team_id', $period) ?></td><td><?= bar($g) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </section>
</div>

<div class="grid-2">
  <section class="card">
    <div class="card-head">
      <h2>Not yet submitted (<?= count($missing) ?>)</h2>
      <a href="compliance.php?period_id=<?= $period['id'] ?>&status=<?= urlencode(NOT_SUBMITTED) ?>">See all</a>
    </div>
    <?php if (!$missing): ?>
      <p class="muted"><?= $t['total'] ? 'Everyone on the master list has submitted for this period.' : 'No personnel on the master list yet.' ?></p>
    <?php else: ?>
    <table class="table compact">
      <thead><tr><th>Name</th><th>Municipality</th><th>FVT team</th><th>Status</th><?php if (can('encoder')): ?><th></th><?php endif; ?></tr></thead>
      <tbody>
      <?php foreach (array_slice($missing, 0, 15) as $r): ?>
        <tr>
          <td><?= e($r['full_name']) ?></td><td><?= e($r['municipality']) ?></td><td><?= e($r['team']) ?></td>
          <td><?= status_badge($r['status']) ?></td>
          <?php if (can('encoder')): ?><td><a href="encode.php?personnel_id=<?= $r['personnel_id'] ?>&period_id=<?= $period['id'] ?>">Encode</a></td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php if (count($missing) > 15): ?><p class="muted">and <?= count($missing) - 15 ?> more.</p><?php endif; ?>
    <?php endif; ?>
  </section>

  <section class="card">
    <div class="card-head"><h2>Recent encoding activity</h2><a href="activity.php">Activity log</a></div>
    <?php if (!$recent): ?><p class="muted">Nothing encoded yet.</p><?php else: ?>
    <ul class="timeline">
      <?php foreach ($recent as $a): ?>
        <li><span class="when"><?= e(fmt_datetime($a['created_at'])) ?></span> <strong><?= e($a['user_name'] ?? 'System') ?></strong> <?= e($a['details']) ?></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>
</div>
<?php
render_footer();

/** "Not yet" count that opens the Compliance list of that municipality or team's non-submitters. */
function notyet_link(array $g, string $key, array $period): string
{
    $n = $g['Pending'] + $g['Overdue'];
    if (!$n || empty($g['id'])) {
        return (string)$n;
    }
    $href = 'compliance.php?' . http_build_query(['period_id' => $period['id'], $key => $g['id'], 'status' => NOT_SUBMITTED]);
    return '<a href="' . e($href) . '" title="Show who has not submitted">' . $n . '</a>';
}

function bar(array $g): string
{
    $on = pct($g['On-Time'], $g['total']);
    $late = pct($g['Late'], $g['total']);
    return '<div class="barcell"><div class="progress" aria-hidden="true"><span class="seg seg-ontime" style="width:' . $on . '%"></span><span class="seg seg-late" style="width:' . $late . '%"></span></div><span class="pct">' . $g['pct'] . '%</span></div>';
}
