<?php
require __DIR__ . '/includes/bootstrap.php';
require_role('admin');

$errors = [];
$editing = period(id_param($_GET, 'id'));
$form = $editing ?? ['label' => '', 'start_date' => '', 'end_date' => '', 'deadline' => '', 'is_current' => 0];

/** Make $id the only current period. */
function set_current(string $id): void
{
    foreach (periods() as $p) {
        $want = $p['id'] === $id ? 1 : 0;
        if ((int)$p['is_current'] !== $want) {
            store()->update('periods', $p['id'], ['is_current' => $want]);
        }
    }
}

if (is_post()) {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $pid = id_param($_POST, 'id');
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
        foreach (periods() as $p) {
            if ($p['id'] !== $pid && mb_strtolower($p['label']) === mb_strtolower($form['label'])) {
                $errors[] = 'A period with this label already exists.';
            }
        }
        if (!$errors) {
            if ($pid && ($old = period($pid))) {
                store()->update('periods', $pid, $form);
                $msg = 'updated period ' . $form['label'];
                if ($old['deadline'] !== $form['deadline']) {
                    $msg .= sprintf(': deadline %s → %s (statuses recomputed)', $old['deadline'], $form['deadline']);
                }
                log_activity('update', 'period', $pid, $msg);
            } else {
                $pid = store()->create('periods', $form + ['created_at' => now()]);
                log_activity('create', 'period', $pid, 'added period ' . $form['label'] . ', deadline ' . $form['deadline']);
            }
            if ($form['is_current']) {
                set_current($pid);
            }
            flash('success', 'Saved ' . $form['label'] . '.');
            redirect('periods.php');
        }
        $editing = $pid ? ['id' => $pid] + $form : null;
    }
    if ($action === 'current' && ($p = period(id_param($_POST, 'id')))) {
        set_current($p['id']);
        log_activity('update', 'period', $p['id'], 'set current period to ' . $p['label']);
        flash('success', 'Current period changed. The dashboard now shows it by default.');
        redirect('periods.php');
    }
    if ($action === 'delete' && ($p = period(id_param($_POST, 'id')))) {
        if (store()->all('submissions', ['period_id' => $p['id']])) {
            flash('error', 'This period has IPCR records, so it cannot be deleted.');
        } else {
            store()->delete('periods', $p['id']);
            log_activity('delete', 'period', $p['id'], 'deleted period ' . $p['label']);
            flash('success', 'Deleted ' . $p['label'] . '.');
        }
        redirect('periods.php');
    }
}

$counts = [];
foreach (store()->all('submissions') as $s) {
    $counts[$s['period_id']] = ($counts[$s['period_id']] ?? 0) + 1;
}

render_header('Rating periods');
render_settings_tabs();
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
        <td class="num"><?= $counts[$p['id']] ?? 0 ?></td>
        <td class="actions">
          <a href="periods.php?id=<?= $p['id'] ?>">Edit</a>
          <?php if (!(int)$p['is_current']): ?>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="current"><input type="hidden" name="id" value="<?= $p['id'] ?>"><button class="linklike">Set current</button></form>
          <?php endif; ?>
          <?php if (empty($counts[$p['id']])): ?>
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
