<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_role('encoder');

$id = int_param($_GET, 'id');
$sub = null;
if ($id) {
    $st = db()->prepare('SELECT s.*, p.full_name FROM submissions s JOIN personnel p ON p.id = s.personnel_id WHERE s.id = ?');
    $st->execute([$id]);
    $sub = $st->fetch();
    if (!$sub) {
        flash('error', 'That record no longer exists.');
        redirect('submissions.php');
    }
}

$personnel = personnel_list(false);
$byId = [];
foreach ($personnel as $p) {
    $byId[(int)$p['id']] = $p;
}
$periods = periods();
if (!$periods) {
    flash('warning', 'Add a rating period first.');
    redirect(can('admin') ? 'periods.php' : 'index.php');
}

$cur = current_period();
$form = $sub ?? [
    'personnel_id'    => int_param($_GET, 'personnel_id'),
    'period_id'       => int_param($_GET, 'period_id') ?? ($_SESSION['last_period'] ?? $cur['id']),
    'date_submitted'  => today(),
    'municipality_id' => null, 'team_id' => null, 'position_id' => null, 'remarks' => '',
];
if (!$sub && $form['personnel_id'] && isset($byId[$form['personnel_id']])) {
    $p = $byId[$form['personnel_id']];
    $form['municipality_id'] = $p['municipality_id'];
    $form['team_id'] = $p['team_id'];
    $form['position_id'] = $p['position_id'];
}

$errors = [];
$duplicate = null;
if (is_post()) {
    csrf_check();
    $form = [
        'personnel_id'    => int_param($_POST, 'personnel_id'),
        'period_id'       => int_param($_POST, 'period_id'),
        'date_submitted'  => (string)($_POST['date_submitted'] ?? ''),
        'municipality_id' => int_param($_POST, 'municipality_id'),
        'team_id'         => int_param($_POST, 'team_id'),
        'position_id'     => int_param($_POST, 'position_id'),
        'remarks'         => trim((string)($_POST['remarks'] ?? '')),
    ];
    // The name box may have been typed without picking from the list: match "Name … #id" or an exact name.
    if (!$form['personnel_id']) {
        $typed = normalize_name((string)($_POST['personnel_name'] ?? ''));
        if (preg_match('/#(\d+)\)?$/', $typed, $m) && isset($byId[(int)$m[1]])) {
            $form['personnel_id'] = (int)$m[1];
        } else {
            $hits = array_filter($personnel, fn($p) => strcasecmp($p['full_name'], $typed) === 0);
            if (count($hits) === 1) {
                $form['personnel_id'] = (int)array_values($hits)[0]['id'];
            }
        }
    }
    $person = $byId[$form['personnel_id'] ?? 0] ?? null;
    $period = $form['period_id'] ? period($form['period_id']) : null;

    if (!$person) {
        $errors[] = 'Choose the employee from the master list. If the name is not there, add them under Personnel first.';
    }
    if (!$period) {
        $errors[] = 'Choose the rating period.';
    }
    if (!is_valid_date($form['date_submitted'])) {
        $errors[] = 'Enter a valid date submitted.';
    } elseif ($form['date_submitted'] > today()) {
        $errors[] = 'Date submitted cannot be later than today.';
    }
    if ($person && $period) {
        $duplicate = find_existing_submission($person['id'], $period['id'], $sub['id'] ?? null);
        if ($duplicate) {
            $errors[] = sprintf('Duplicate: %s already has an IPCR for %s (%s, received %s). Edit that record instead.',
                $person['full_name'], $period['label'], $duplicate['tracking_no'], fmt_date($duplicate['date_submitted']));
        }
    }

    if (!$errors) {
        $vals = [
            $person['id'], $period['id'],
            $form['municipality_id'] ?: $person['municipality_id'],
            $form['team_id'] ?: $person['team_id'],
            $form['position_id'] ?: $person['position_id'],
            $form['date_submitted'], $form['remarks'] !== '' ? $form['remarks'] : null,
        ];
        $status = status_of($form['date_submitted'], $period['deadline']);
        if ($sub) {
            db()->prepare('UPDATE submissions SET personnel_id=?, period_id=?, municipality_id=?, team_id=?, position_id=?,
                date_submitted=?, remarks=?, updated_by=?, updated_at=? WHERE id=?')
                ->execute(array_merge($vals, [$user['id'], now(), $sub['id']]));
            $newVals = array_combine(['personnel_id', 'period_id', 'municipality_id', 'team_id', 'position_id', 'date_submitted', 'remarks'], $vals);
            $labels = ['personnel_id' => 'employee', 'period_id' => 'period', 'municipality_id' => 'municipality', 'team_id' => 'team',
                'position_id' => 'position', 'date_submitted' => 'date submitted', 'remarks' => 'remarks'];
            $changes = [];
            foreach ($labels as $k => $lbl) {
                if ((string)$sub[$k] !== (string)$newVals[$k]) {
                    $changes[] = $lbl . ($k === 'date_submitted' ? ' ' . $sub[$k] . ' → ' . $newVals[$k] : '');
                }
            }
            log_activity('update', 'submission', (int)$sub['id'], sprintf('updated %s (%s)%s', $sub['tracking_no'], $person['full_name'],
                $changes ? ': changed ' . implode(', ', $changes) : ''));
            flash('success', sprintf('Saved %s. Status: %s.', $sub['tracking_no'], $status));
            redirect('submissions.php');
        }
        db()->prepare('INSERT INTO submissions (personnel_id, period_id, municipality_id, team_id, position_id, date_submitted, remarks,
            encoded_by, updated_by, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
            ->execute(array_merge($vals, [$user['id'], $user['id'], now(), now()]));
        $newId = (int)db()->lastInsertId();
        $tracking = sprintf('IPCR-%s-%05d', substr($form['date_submitted'], 0, 4), $newId);
        db()->prepare('UPDATE submissions SET tracking_no = ? WHERE id = ?')->execute([$tracking, $newId]);
        log_activity('create', 'submission', $newId, sprintf('received %s from %s for %s, %s', $tracking, $person['full_name'], $period['label'], $status));
        $_SESSION['last_period'] = $period['id'];
        flash('success', sprintf('Received IPCR of %s for %s. Tracking no. %s, status %s.', $person['full_name'], $period['label'], $tracking, $status));
        redirect('encode.php');
    }
}

$sameName = null;
if (!$duplicate && !empty($form['personnel_id']) && !empty($form['period_id']) && isset($byId[$form['personnel_id']])) {
    $sameName = find_same_name_submission($byId[$form['personnel_id']]['full_name'], (int)$form['period_id'], (int)$form['personnel_id']);
}

$label = fn($p) => sprintf('%s (%s · %s) #%d', $p['full_name'], $p['municipality'] ?: 'no municipality', $p['position'] ?: 'no position', $p['id']);
$selected = $byId[$form['personnel_id'] ?? 0] ?? null;

render_header($sub ? 'Edit IPCR record' : 'Encode IPCR');
?>
<div class="page-head">
  <div>
    <h1><?= $sub ? 'Edit IPCR record ' . e($sub['tracking_no']) : 'Encode received IPCR' ?></h1>
    <p class="muted">Pick the employee, the rating period and the date the form was received. Status is set automatically from the period deadline.</p>
  </div>
</div>

<?php foreach ($errors as $err): ?><div class="alert alert-error" role="alert"><?= e($err) ?>
  <?php if ($duplicate && str_starts_with($err, 'Duplicate')): ?> <a href="encode.php?id=<?= $duplicate['id'] ?>">Open existing record</a><?php endif; ?>
</div><?php endforeach; ?>

<form method="post" class="card form-grid" id="encode-form" autocomplete="off"
      data-exclude-id="<?= e($sub['id'] ?? '') ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="personnel_id" id="personnel_id" value="<?= e($form['personnel_id'] ?? '') ?>">

  <label class="span-2"><span>Name <span class="req">*</span></span>
    <input list="personnel-options" name="personnel_name" id="personnel_name" required
           placeholder="Start typing a name from the master list"
           value="<?= e($selected ? $label($selected) : ($_POST['personnel_name'] ?? '')) ?>">
    <small class="hint">Not on the list? <a href="personnel.php?new=1">Add personnel</a> first.</small>
  </label>
  <datalist id="personnel-options">
    <?php foreach ($personnel as $p): if ((int)$p['active'] !== 1 && (int)$p['id'] !== (int)($form['personnel_id'] ?? 0)) continue; ?>
      <option value="<?= e($label($p)) ?>" data-id="<?= $p['id'] ?>" data-municipality="<?= e($p['municipality_id']) ?>" data-team="<?= e($p['team_id']) ?>" data-position="<?= e($p['position_id']) ?>"></option>
    <?php endforeach; ?>
  </datalist>

  <label>FVT team
    <select name="team_id" id="team_id"><?= options(lookups('team'), $form['team_id'], '— From master list —') ?></select>
  </label>
  <label>Municipality (DARMO)
    <select name="municipality_id" id="municipality_id"><?= options(lookups('municipality'), $form['municipality_id'], '— From master list —') ?></select>
  </label>
  <label>Position
    <select name="position_id" id="position_id"><?= options(lookups('position'), $form['position_id'], '— From master list —') ?></select>
  </label>
  <label><span>Rating period <span class="req">*</span></span>
    <select name="period_id" id="period_id" required>
      <?php foreach ($periods as $pr): ?>
        <option value="<?= $pr['id'] ?>" data-deadline="<?= e($pr['deadline']) ?>"<?= (int)$pr['id'] === (int)$form['period_id'] ? ' selected' : '' ?>>
          <?= e($pr['label']) ?> (deadline <?= e(fmt_date($pr['deadline'])) ?>)
        </option>
      <?php endforeach; ?>
    </select>
  </label>
  <label><span>Date submitted <span class="req">*</span></span>
    <input type="date" name="date_submitted" id="date_submitted" required max="<?= today() ?>" value="<?= e($form['date_submitted']) ?>">
  </label>
  <div class="status-preview" aria-live="polite">Status: <span id="status-preview">—</span></div>

  <label class="span-2">Remarks
    <textarea name="remarks" rows="2" placeholder="Optional, e.g. received by mail, incomplete signatures"><?= e($form['remarks'] ?? '') ?></textarea>
  </label>

  <div id="dup-warning" class="alert alert-warning span-2" role="alert"<?= $sameName ? '' : ' hidden' ?>>
    <?php if ($sameName): ?>Heads up: another master-list entry named <?= e($sameName['full_name']) ?> already has <?= e($sameName['tracking_no']) ?> for this period. Check that this is a different person.<?php endif; ?>
  </div>

  <div class="form-actions span-2">
    <button type="submit" class="btn" id="save-btn"><?= $sub ? 'Save changes' : 'Log submission' ?></button>
    <a class="btn btn-link" href="<?= $sub ? 'submissions.php' : 'index.php' ?>">Cancel</a>
  </div>
</form>
<?php render_footer();
