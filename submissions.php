<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

if (is_post() && ($_POST['action'] ?? '') === 'delete') {
    require_role('admin');
    csrf_check();
    $id = int_param($_POST, 'id');
    $st = db()->prepare('SELECT s.tracking_no, p.full_name FROM submissions s JOIN personnel p ON p.id = s.personnel_id WHERE s.id = ?');
    $st->execute([$id]);
    if ($row = $st->fetch()) {
        db()->prepare('DELETE FROM submissions WHERE id = ?')->execute([$id]);
        log_activity('delete', 'submission', $id, sprintf('deleted %s (%s)', $row['tracking_no'], $row['full_name']));
        flash('success', 'Deleted ' . $row['tracking_no'] . '. The employee is back to Pending for that period.');
    }
    redirect('submissions.php' . (($_POST['back'] ?? '') !== '' ? '?' . ltrim((string)$_POST['back'], '?') : ''));
}

$f = read_filters($_GET);
$sort = (string)($_GET['sort'] ?? 'date_desc');
$size = (int)cfg('page_size');
$page = max(1, int_param($_GET, 'page') ?? 1);
[$rows, $total] = find_submissions($f, $sort, $size, ($page - 1) * $size);
$pages = max(1, (int)ceil($total / $size));

render_header('Submissions');
?>
<div class="page-head">
  <div>
    <h1>Received IPCR submissions</h1>
    <p class="muted"><?= $total ?> record<?= $total === 1 ? '' : 's' ?> found. Personnel who have not submitted are listed under <a href="compliance.php">Compliance</a>.</p>
  </div>
  <div class="head-actions">
    <?php if (can('encoder')): ?><a class="btn" href="encode.php">Encode IPCR</a><?php endif; ?>
    <?php render_export_buttons('submissions'); ?>
  </div>
</div>

<?php render_filters($f); ?>

<?php if (in_array($f['status'], ['Pending', 'Overdue'], true)): ?>
  <div class="alert alert-info">Pending and Overdue mean no form was received yet, so they have no record here. <a href="compliance.php<?= qs(['page' => null, 'sort' => null]) ?>">See them in Compliance</a>.</div>
<?php endif; ?>

<div class="card table-wrap">
<?php if (!$rows): ?>
  <p class="empty muted">No submissions match these filters.<?php if (can('encoder') && !array_filter($f)): ?> <a href="encode.php">Encode the first one</a>.<?php endif; ?></p>
<?php else: ?>
  <table class="table">
    <thead>
      <tr>
        <th>Tracking no.</th>
        <th><a href="<?= e(qs(['sort' => 'name', 'page' => null])) ?>">Name</a></th>
        <th>FVT team</th><th>Municipality</th><th>Position</th><th>Rating period</th>
        <th><a href="<?= e(qs(['sort' => $sort === 'date_desc' ? 'date_asc' : 'date_desc', 'page' => null])) ?>">Date submitted <?= $sort === 'date_asc' ? '▲' : ($sort === 'date_desc' ? '▼' : '') ?></a></th>
        <th>Status</th><th>Encoded by</th><?php if (can('encoder')): ?><th class="actions">Actions</th><?php endif; ?>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="mono"><?= e($r['tracking_no']) ?></td>
        <td class="wrap"><?= e($r['full_name']) ?><?php if ($r['remarks']): ?><div class="sub muted"><?= e($r['remarks']) ?></div><?php endif; ?></td>
        <td><?= e($r['team']) ?></td>
        <td><?= e($r['municipality']) ?></td>
        <td><?= e($r['position']) ?></td>
        <td><?= e($r['period_label']) ?></td>
        <td><?= e(fmt_date($r['date_submitted'])) ?></td>
        <td><?= status_badge($r['status']) ?><?php if ($r['days_late']): ?><div class="sub muted"><?= $r['days_late'] ?> day<?= $r['days_late'] === 1 ? '' : 's' ?> late</div><?php endif; ?></td>
        <td><?= e($r['encoder']) ?><div class="sub muted"><?= e(fmt_datetime($r['created_at'])) ?></div></td>
        <?php if (can('encoder')): ?>
        <td class="actions">
          <a href="encode.php?id=<?= $r['id'] ?>">Edit</a>
          <?php if (can('admin')): ?>
          <form method="post" class="inline" data-confirm="Delete <?= e($r['tracking_no']) ?> for <?= e($r['full_name']) ?>? The employee goes back to Pending for this period.">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>">
            <input type="hidden" name="back" value="<?= e(http_build_query($_GET)) ?>">
            <button class="linklike danger" type="submit">Delete</button>
          </form>
          <?php endif; ?>
        </td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>

<?php if ($pages > 1): ?>
<nav class="pager" aria-label="Pages">
  <?php if ($page > 1): ?><a href="<?= e(qs(['page' => $page - 1])) ?>">← Previous</a><?php endif; ?>
  <span>Page <?= $page ?> of <?= $pages ?></span>
  <?php if ($page < $pages): ?><a href="<?= e(qs(['page' => $page + 1])) ?>">Next →</a><?php endif; ?>
</nav>
<?php endif; ?>
<?php render_footer();
