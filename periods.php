<?php
require __DIR__ . '/includes/bootstrap.php';
require_role('admin');

$errors = [];
$editing = ($id = int_param($_GET, 'id')) ? period($id) : null;
$form = $editing ?? ['label' => '', 'start_date' => '', 'end_date' => '', 'deadline' => '', 'is_current' => 0];

if (is_post()) {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $pid = int_param($_POST, 'id');
        $form = [
            'label'      => normalize_name((string)($_POST['label'] ?? '')),
            'start_date' => (string)($_POST['start_date'] ?? ''),
            'end_date'   => (string)($_POST['end_date'] ?? ''),
            'deadline'   => (string)($_POST['deadline'] ?? ''),
            'is_current' => isset($_POST['is_current']) ? 1 : 0,
        ];
        if ($form['label'] === '') {
            $errors[] = 'Enter a label, e.g. "January – June 2027".';
        }
        foreach (['start_date' => 'start', 'end_date' => 'end', 'deadline' => 'deadline'] as $k => $l) {
            if (!is_valid_date($form[$k])) {
                $errors[] = "Enter a valid $l date.";
            }
        }
        if (!$errors && $form['end_date'] < $form['start_date']) {
            $errors[] = 'The end date must be after the start date.';
        }
        $st = db()->prepare('SELECT id FROM periods WHERE label = ? AND id <> ?');
        $st->execute([$form['label'], $pid ?? 0]);
        if ($st->fetchColumn()) {
            $errors[] = 'A period with this label already exists.';
        }
        if (!$errors) {
            db()->beginTransaction();
            if ($form['is_current']) {
                db()->exec('UPDATE periods SET is_current = 0');
            }
            $vals = [$form['label'], $form['start_date'], $form['end_date'], $form['deadline'], $form['is_current']];
            if ($pid) {
                $old = period($pid);
                db()->prepare('UPDATE periods SET label=?, start_date=?, end_date=?, deadline=?, is_current=? WHERE id=?')->execute(array_merge($vals, [$pid]));
                $msg = 'updated period ' . $form['label'];
                if ($old['deadline'] !== $form['deadline']) {
                    $msg .= sprintf(': deadline %s → %s (statuses recomputed)', $old['deadline'], $form['deadline']);
                }
                log_activity('update', 'period', $pid, $msg);
            } else {
                db()->prepare('INSERT INTO periods (label, start_date, end_date, deadline, is_current, created_at) VALUES (?,?,?,?,?,?)')->execute(array_merge($vals, [now()]));
                log_activity('create', 'period', (int)db()->lastInsertId(), 'added period ' . $form['label'] . ', deadline ' . $form['deadline']);
            }
            db()->commit();
            flash('success', 'Saved ' . $form['label'] . '.');
            redirect('periods.php');
        }
        $editing = $pid ? ['id' => $pid] + $form : null;
    }
    if ($action === 'current') {
        $pid = int_param($_POST, 'id');
        db()->exec('UPDATE periods SET is_current = 0');
        db()->prepare('UPDATE periods SET is_current = 1 WHERE id = ?')->execute([$pid]);
        log_activity('update', 'period', $pid, 'set current period to ' . (period($pid)['label'] ?? ''));
        flash('success', 'Current period changed. The dashboard now shows it by default.');
        redirect('periods.php');
    }
    if ($action === 'delete') {
        $pid = int_param($_POST, 'id');
        $st = db()->prepare('SELECT COUNT(*) FROM submissions WHERE period_id = ?');
        $st->execute([$pid]);
        if ((int)$st->fetchColumn() > 0) {
            flash('error', 'This period has IPCR records, so it cannot be deleted.');
        } else {
            $label = period($pid)['label'] ?? '';
            db()->prepare('DELETE FROM periods WHERE id = ?')->execute([$pid]);
            log_activity('delete', 'period', $pid, 'deleted period ' . $label);
            flash('success', 'Deleted ' . $label . '.');
        }
        redirect('periods.php');
    }
}

$counts = [];
foreach (db()->query('SELECT period_id, COUNT(*) c FROM submissions GROUP BY period_id') as $r) {
    $counts[(int)$r['period_id']] = (int)$r['c'];
}

render_header('Rating periods');
?>
<div class="page-head">
  <div>
    <h1>Rating periods and deadlines</h1>
    <p class="muted">A submission dated on or before the deadline is On-Time; after it, Late. Changing a deadline re-tags every record of that period.</p>
  </div>
</div>

<div class="grid-2">
<div class="card table-wrap">
  <table class="table">
    <thead><tr><th>Period</th><th>Covers</th><th>Deadline</th><th class="num">Records</th><th class="actions"></th></tr></thead>
    <tbody>
    <?php foreach (periods() as $p): ?>
      <tr>
        <td><?= e($p['label']) ?><?php if ((int)$p['is_current']): ?> <span class="badge badge-current">Current</span><?php endif; ?></td>
        <td><?= e(fmt_date($p['start_date'])) ?> – <?= e(fmt_date($p['end_date'])) ?></td>
        <td><?= e(fmt_date($p['deadline'])) ?></td>
        <td class="num"><?= $counts[(int)$p['id']] ?? 0 ?></td>
        <td class="actions">
          <a href="periods.php?id=<?= $p['id'] ?>">Edit</a>
          <?php if (!(int)$p['is_current']): ?>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="current"><input type="hidden" name="id" value="<?= $p['id'] ?>"><button class="linklike">Set current</button></form>
          <?php endif; ?>
          <?php if (empty($counts[(int)$p['id']])): ?>
          <form method="post" class="inline" data-confirm="Delete <?= e($p['label']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $p['id'] ?>"><button class="linklike danger">Delete</button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<form method="post" class="card stack">
  <h2><?= $editing ? 'Edit period' : 'Add period' ?></h2>
  <?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= e($editing['id'] ?? '') ?>">
  <label>Label <input name="label" required value="<?= e($form['label']) ?>" placeholder="January – June 2027"></label>
  <div class="row">
    <label>Start <input type="date" name="start_date" required value="<?= e($form['start_date']) ?>"></label>
    <label>End <input type="date" name="end_date" required value="<?= e($form['end_date']) ?>"></label>
  </div>
  <label>Submission deadline <input type="date" name="deadline" required value="<?= e($form['deadline']) ?>"></label>
  <label class="check"><input type="checkbox" name="is_current" value="1"<?= (int)$form['is_current'] ? ' checked' : '' ?>> Current period (shown on the dashboard)</label>
  <div class="form-actions"><button class="btn">Save period</button><?php if ($editing): ?><a class="btn btn-link" href="periods.php">Cancel</a><?php endif; ?></div>
</form>
</div>
<?php render_footer();
