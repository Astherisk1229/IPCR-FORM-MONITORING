<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$f = read_filters($_GET);
$period = $f['period_id'] ? period($f['period_id']) : null;
$period = $period ?? current_period();
if ($period) {
    $f['period_id'] = (int)$period['id'];
    $_GET['period_id'] = $period['id'];
}

render_header('Compliance');
if (!$period) {
    echo '<h1>Compliance</h1><div class="card empty"><p>No rating period yet.</p></div>';
    render_footer();
    exit;
}
$rows = compliance_rows($period, $f);
$t = totals($rows);
?>
<div class="page-head">
  <div>
    <h1>Compliance · <?= e($period['label']) ?></h1>
    <p class="muted">Everyone on the master list for this period, deadline <?= e(fmt_date($period['deadline'])) ?>.
      Showing <?= $t['total'] ?>: <?= $t['On-Time'] ?> on-time, <?= $t['Late'] ?> late, <?= $t['Pending'] ?> pending, <?= $t['Overdue'] ?> overdue (<?= $t['pct'] ?>% submitted).</p>
  </div>
  <div class="head-actions"><?php render_export_buttons('compliance'); ?></div>
</div>

<?php render_filters($f, true, true); ?>

<div class="card table-wrap">
<?php if (!$rows): ?>
  <p class="empty muted">No personnel match these filters.</p>
<?php else: ?>
  <table class="table">
    <thead><tr><th>Name</th><th>FVT team</th><th>Municipality</th><th>Position</th><th>Date submitted</th><th>Tracking no.</th><th>Status</th><?php if (can('encoder')): ?><th class="actions"></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><?= e($r['full_name']) ?><?php if (!(int)$r['active']): ?> <span class="muted">(inactive)</span><?php endif; ?></td>
        <td><?= e($r['team']) ?></td>
        <td><?= e($r['municipality']) ?></td>
        <td><?= e($r['position']) ?></td>
        <td><?= e(fmt_date($r['date_submitted'])) ?></td>
        <td class="mono"><?= e($r['tracking_no']) ?></td>
        <td><?= status_badge($r['status']) ?><?php if ($r['days_late']): ?><div class="sub muted"><?= $r['days_late'] ?> day<?= $r['days_late'] === 1 ? '' : 's' ?> late</div><?php endif; ?></td>
        <?php if (can('encoder')): ?>
        <td class="actions">
          <?php if ($r['submission_id']): ?><a href="encode.php?id=<?= $r['submission_id'] ?>">Edit</a>
          <?php else: ?><a href="encode.php?personnel_id=<?= $r['personnel_id'] ?>&period_id=<?= $period['id'] ?>">Encode</a><?php endif; ?>
        </td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>
<?php render_footer();
