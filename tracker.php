<?php
// IPCR Tracker: one list for a rating period (everyone on the master list, submitted or not),
// or every received form across all periods. Replaces the old Submissions and Compliance pages.
require __DIR__ . '/includes/bootstrap.php';
require_login();

if (is_post() && ($_POST['action'] ?? '') === 'delete') {
    require_role('admin');
    csrf_check();
    $id = id_param($_POST, 'id');
    if ($id && ($row = store()->get('submissions', $id))) {
        $row['full_name'] = personnel_by_id()[$row['personnel_id']]['full_name'] ?? '';
        store()->delete('submissions', $id);
        log_activity('delete', 'submission', $id, sprintf('deleted %s (%s)', $row['tracking_no'], $row['full_name']));
        flash('success', 'Deleted ' . $row['tracking_no'] . '. The employee is back to Not submitted for that period.');
    }
    redirect('tracker.php' . (($_POST['back'] ?? '') !== '' ? '?' . ltrim((string)$_POST['back'], '?') : ''));
}

$allPeriods = ($_GET['period_id'] ?? '') === ALL_PERIODS;
$f = read_filters($_GET);
$period = null;
if (!$allPeriods) {
    $period = ($f['period_id'] ? period($f['period_id']) : null) ?? current_period();
    $f['period_id'] = $period['id'] ?? null;
    if ($period) {
        $_GET['period_id'] = $period['id'];
    }
} else {
    $f['period_id'] = null;
    if (in_array($f['status'], ['Pending', 'Overdue', NOT_SUBMITTED], true)) {
        $f['status'] = '';
    }
}

render_header('IPCR Tracker');
if (!$allPeriods && !$period) {
    echo '<h1>IPCR Tracker</h1><div class="card empty"><p>No rating period yet. ';
    echo can('admin') ? '<a href="periods.php">Add a rating period</a> to start.' : 'Ask the administrator to add one.';
    echo '</p></div>';
    render_footer();
    exit;
}

if ($allPeriods) {
    $sort = (string)($_GET['sort'] ?? 'date_desc');
    $size = (int)cfg('page_size');
    $page = max(1, int_param($_GET, 'page') ?? 1);
    [$rows, $total] = find_submissions($f, $sort, $size, ($page - 1) * $size);
    $pages = max(1, (int)ceil($total / $size));
} else {
    $rows = compliance_rows($period, $f);
    $t = totals($f['status'] === '' ? $rows : compliance_rows($period, ['status' => ''] + $f)); // summary ignores the status filter
}
$back = http_build_query($_GET);
?>
<div class="page-head">
  <div>
    <?php if ($allPeriods): ?>
      <h1>IPCR Tracker · All periods</h1>
      <p class="muted"><?= $total ?> received form<?= $total === 1 ? '' : 's' ?>. Pick a rating period to also see who has not submitted.</p>
    <?php else: ?>
      <h1>IPCR Tracker · <?= e($period['label']) ?></h1>
      <p class="muted">Deadline <?= e(fmt_date($period['deadline'])) ?>.
        <?= $t['submitted'] ?> of <?= $t['total'] ?> submitted (<?= $t['pct'] ?>%, <?= $t['Late'] ?> late), <?= $t['Pending'] + $t['Overdue'] ?> not submitted.
        <?php if ($f['status'] !== ''): ?>Showing <?= count($rows) ?> <?= e(mb_strtolower($f['status'])) ?>.<?php endif; ?></p>
    <?php endif; ?>
  </div>
  <div class="head-actions"><?php render_export_buttons($allPeriods ? 'submissions' : 'compliance'); ?></div>
</div>

<?php render_filters($f, $allPeriods); ?>

<div class="card table-wrap">
<?php if (!$rows): ?>
  <p class="empty muted">Nothing matches these filters.</p>
<?php else: ?>
  <table class="table">
    <thead>
      <tr>
        <th><?php if ($allPeriods): ?><a href="<?= e(qs(['sort' => 'name', 'page' => null])) ?>">Name</a><?php else: ?>Name<?php endif; ?></th>
        <th>FVT team</th><th>Municipality</th><th>Position</th>
        <?php if ($allPeriods): ?><th>Rating period</th><?php endif; ?>
        <th><?php if ($allPeriods): ?><a href="<?= e(qs(['sort' => $sort === 'date_desc' ? 'date_asc' : 'date_desc', 'page' => null])) ?>">Date submitted <?= $sort === 'date_asc' ? '▲' : ($sort === 'date_desc' ? '▼' : '') ?></a><?php else: ?>Date submitted<?php endif; ?></th>
        <th>Tracking no.</th><th>Status</th>
        <?php if (can('encoder')): ?><th class="actions">Actions</th><?php endif; ?>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($rows as $r): $sid = $allPeriods ? $r['id'] : $r['submission_id']; ?>
      <tr>
        <td class="wrap"><?= e($r['full_name']) ?><?php if (!$allPeriods && !(int)$r['active']): ?> <span class="muted">(inactive)</span><?php endif; ?>
          <?php if (!empty($r['remarks'])): ?><div class="sub muted"><?= e($r['remarks']) ?></div><?php endif; ?></td>
        <td><?= e($r['team']) ?></td>
        <td><?= e($r['municipality']) ?></td>
        <td><?= e($r['position']) ?></td>
        <?php if ($allPeriods): ?><td><?= e($r['period_label']) ?></td><?php endif; ?>
        <td><?= e(fmt_date($r['date_submitted'])) ?></td>
        <td class="mono"><?= e($r['tracking_no']) ?></td>
        <td><?= status_badge($r['status']) ?><?php if ($r['days_late']): ?><div class="sub muted"><?= $r['days_late'] ?> day<?= $r['days_late'] === 1 ? '' : 's' ?> late</div><?php endif; ?></td>
        <?php if (can('encoder')): ?>
        <td class="actions">
          <?php if ($sid): ?>
            <a href="encode.php?id=<?= e($sid) ?>">Edit</a>
            <?php if (can('admin')): ?>
            <form method="post" class="inline" data-confirm="Delete <?= e($r['tracking_no']) ?> for <?= e($r['full_name']) ?>? The employee goes back to Not submitted for that period.">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= e($sid) ?>">
              <input type="hidden" name="back" value="<?= e($back) ?>">
              <button class="linklike danger" type="submit">Delete</button>
            </form>
            <?php endif; ?>
          <?php else: ?>
            <a href="encode.php?personnel_id=<?= e($r['personnel_id']) ?>&period_id=<?= e($period['id']) ?>">Encode</a>
          <?php endif; ?>
        </td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>

<?php if ($allPeriods && $pages > 1): ?>
<nav class="pager" aria-label="Pages">
  <?php if ($page > 1): ?><a href="<?= e(qs(['page' => $page - 1])) ?>">← Previous</a><?php endif; ?>
  <span>Page <?= $page ?> of <?= $pages ?></span>
  <?php if ($page < $pages): ?><a href="<?= e(qs(['page' => $page + 1])) ?>">Next →</a><?php endif; ?>
</nav>
<?php endif; ?>
<?php render_footer();
