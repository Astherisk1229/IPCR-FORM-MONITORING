<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_role('encoder');

$sub = null;
if ($id = id_param($_GET, 'id')) {
    $sub = store()->get('submissions', $id);
    if (!$sub) {
        flash('error', 'That record no longer exists.');
        redirect('tracker.php');
    }
}

$byId = personnel_by_id();
$personnel = array_values($byId);
$periods = periods();
if (!$periods) {
    flash('warning', 'Add a rating period first.');
    redirect(can('admin') ? 'periods.php' : 'index.php');
}

$cur = current_period();
$form = $sub ?? [
    'personnel_id'    => id_param($_GET, 'personnel_id'),
    'period_id'       => id_param($_GET, 'period_id') ?? ($_SESSION['last_period'] ?? $cur['id']),
    'date_submitted'  => today(),
    'municipality_id' => null, 'team_id' => null, 'position_id' => null, 'remarks' => '',
];
if (!$sub && $form['personnel_id'] && isset($byId[$form['personnel_id']])) {
    $p = $byId[$form['personnel_id']];
    $form['municipality_id'] = $p['municipality_id'] ?? null;
    $form['team_id'] = $p['team_id'] ?? null;
    $form['position_id'] = $p['position_id'] ?? null;
}

$errors = [];
$duplicate = null;
if (is_post()) {
    csrf_check();
    $form = [
        'personnel_id'    => id_param($_POST, 'personnel_id'),
        'period_id'       => id_param($_POST, 'period_id'),
        'date_submitted'  => (string)($_POST['date_submitted'] ?? ''),
        'municipality_id' => id_param($_POST, 'municipality_id'),
        'team_id'         => id_param($_POST, 'team_id'),
        'position_id'     => id_param($_POST, 'position_id'),
        'remarks'         => trim((string)($_POST['remarks'] ?? '')),
    ];
    // The name box may have been typed without picking from the list: match "Name … #id" or an exact name.
    if (!$form['personnel_id']) {
        $typed = normalize_name((string)($_POST['personnel_name'] ?? ''));
        $byLabel = array_filter($personnel, fn($p) => strcasecmp(personnel_label($p), $typed) === 0);
        if (count($byLabel) === 1) {
            $form['personnel_id'] = array_values($byLabel)[0]['id'];
        } elseif (preg_match('/#([A-Za-z0-9_-]+)$/', $typed, $m) && isset($byId[$m[1]])) {
            $form['personnel_id'] = $m[1];
        } else {
            $hits = array_filter($personnel, fn($p) => strcasecmp($p['full_name'], $typed) === 0);
            if (count($hits) === 1) {
                $form['personnel_id'] = array_values($hits)[0]['id'];
            }
        }
    }
    $person = $byId[$form['personnel_id'] ?? ''] ?? null;
    $period = period($form['period_id']);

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
            $errors[] = duplicate_message($person, $period, $duplicate);
        }
    }

    if (!$errors) {
        $data = [
            'personnel_id'    => $person['id'],
            'period_id'       => $period['id'],
            'municipality_id' => $form['municipality_id'] ?: ($person['municipality_id'] ?? null),
            'team_id'         => $form['team_id'] ?: ($person['team_id'] ?? null),
            'position_id'     => $form['position_id'] ?: ($person['position_id'] ?? null),
            'date_submitted'  => $form['date_submitted'],
            'remarks'         => $form['remarks'] !== '' ? $form['remarks'] : null,
            'updated_by'      => $user['id'],
            'updated_at'      => now(),
        ];
        $status = status_of($form['date_submitted'], $period['deadline']);
        $newId = submission_id($person['id'], $period['id']);

        if ($sub) {
            $labels = ['personnel_id' => 'employee', 'period_id' => 'period', 'municipality_id' => 'municipality', 'team_id' => 'team',
                'position_id' => 'position', 'date_submitted' => 'date submitted', 'remarks' => 'remarks'];
            $changes = [];
            foreach ($labels as $k => $lbl) {
                if ((string)($sub[$k] ?? '') !== (string)($data[$k] ?? '')) {
                    $changes[] = $lbl . ($k === 'date_submitted' ? ' ' . $sub[$k] . ' → ' . $data[$k] : '');
                }
            }
            try {
                if ($newId === $sub['id']) {
                    store()->update('submissions', $sub['id'], $data);
                } else {
                    // Employee or period changed: the record moves to its new key.
                    $keep = array_intersect_key($sub, array_flip(['tracking_no', 'encoded_by', 'created_at']));
                    store()->create('submissions', $keep + $data, $newId);
                    store()->delete('submissions', $sub['id']);
                }
            } catch (DuplicateDocument $e) {
                flash('error', 'Duplicate: that employee already has a record for that period.');
                redirect('encode.php?id=' . $sub['id']);
            }
            log_activity('update', 'submission', $newId, sprintf('updated %s (%s)%s', $sub['tracking_no'], $person['full_name'],
                $changes ? ': changed ' . implode(', ', $changes) : ''));
            flash('success', sprintf('Saved %s. Status: %s.', $sub['tracking_no'], $status));
            redirect('tracker.php?period_id=' . $period['id']);
        }

        $seq = store()->increment('counters', 'submissions', 'value');
        $tracking = sprintf('IPCR-%s-%05d', substr($form['date_submitted'], 0, 4), $seq);
        try {
            store()->create('submissions', $data + ['tracking_no' => $tracking, 'encoded_by' => $user['id'], 'created_at' => now()], $newId);
        } catch (DuplicateDocument $e) {
            // Someone else logged the same person and period a moment ago.
            $duplicate = find_existing_submission($person['id'], $period['id']);
            $errors[] = duplicate_message($person, $period, $duplicate ?? []);
        }
        if (!$errors) {
            log_activity('create', 'submission', $newId, sprintf('received %s from %s for %s, %s', $tracking, $person['full_name'], $period['label'], $status));
            $_SESSION['last_period'] = $period['id'];
            flash('success', sprintf('Received IPCR of %s for %s. Tracking no. %s, status %s.', $person['full_name'], $period['label'], $tracking, $status));
            redirect('encode.php');
        }
    }
}

/** What the name box shows for a person: enough to tell namesakes apart, without internal ids. */
function personnel_label(array $p): string
{
    return sprintf('%s (%s · %s)', $p['full_name'], $p['municipality'] ?: 'no municipality', $p['position'] ?: 'no position');
}

function duplicate_message(array $person, array $period, array $dup): string
{
    return sprintf('Duplicate: %s already has an IPCR for %s (%s, received %s). Edit that record instead.',
        $person['full_name'], $period['label'], $dup['tracking_no'] ?? '', fmt_date($dup['date_submitted'] ?? null));
}

$sameName = null;
if (!$duplicate && !empty($form['personnel_id']) && !empty($form['period_id']) && isset($byId[$form['personnel_id']])) {
    $sameName = find_same_name_submission($byId[$form['personnel_id']]['full_name'], $form['period_id'], $form['personnel_id']);
}

$label = 'personnel_label';
$selected = $byId[$form['personnel_id'] ?? ''] ?? null;

render_header($sub ? 'Edit IPCR record' : 'Encode IPCR');
?>
<div class="page-head">
  <div>
    <h1><?= $sub ? 'Edit ' . e($sub['tracking_no']) : 'Encode IPCR' ?></h1>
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
    <input list="personnel-options" name="personnel_name" id="personnel_name" required<?= $sub ? '' : ' autofocus' ?>
           placeholder="Type a name"
           value="<?= e($selected ? $label($selected) : ($_POST['personnel_name'] ?? '')) ?>">
    <small class="hint"><a href="personnel.php?new=1">+ New person</a></small>
  </label>
  <datalist id="personnel-options">
    <?php foreach ($personnel as $p): if ((int)$p['active'] !== 1 && $p['id'] !== ($form['personnel_id'] ?? null)) continue; ?>
      <option value="<?= e($label($p)) ?>" data-id="<?= $p['id'] ?>" data-municipality="<?= e($p['municipality_id'] ?? '') ?>" data-team="<?= e($p['team_id'] ?? '') ?>" data-position="<?= e($p['position_id'] ?? '') ?>" data-summary="<?= e(implode(' · ', array_filter([$p['team'] ?? '', $p['municipality'] ?? '', $p['position'] ?? '']))) ?>"></option>
    <?php endforeach; ?>
  </datalist>

  <details class="span-2 override"<?= $sub ? ' open' : '' ?>>
    <summary>FVT team, municipality and position: <span id="pdetails"><?= $selected ? e(implode(' · ', array_filter([$selected['team'] ?? '', $selected['municipality'] ?? '', $selected['position'] ?? '']))) : 'from the master list' ?></span> </summary>
    <div class="form-grid inner">
    <label>FVT team
      <select name="team_id" id="team_id"><?= options(lookups('team'), $form['team_id'], '— From master list —') ?></select>
    </label>
    <label>Municipality (DARMO)
      <select name="municipality_id" id="municipality_id"><?= options(lookups('municipality'), $form['municipality_id'], '— From master list —') ?></select>
    </label>
    <label>Position
      <select name="position_id" id="position_id"><?= options(lookups('position'), $form['position_id'], '— From master list —') ?></select>
    </label>
    </div>
  </details>
  <label><span>Rating period <span class="req">*</span></span>
    <select name="period_id" id="period_id" required>
      <?php foreach ($periods as $pr): ?>
        <option value="<?= $pr['id'] ?>" data-deadline="<?= e($pr['deadline']) ?>"<?= $pr['id'] === $form['period_id'] ? ' selected' : '' ?>>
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
    <textarea name="remarks" rows="2" placeholder="Optional"><?= e($form['remarks'] ?? '') ?></textarea>
  </label>

  <div id="dup-warning" class="alert alert-warning span-2" role="alert"<?= $sameName ? '' : ' hidden' ?>>
    <?php if ($sameName): ?>Heads up: another master-list entry named <?= e($sameName['full_name']) ?> already has <?= e($sameName['tracking_no']) ?> for this period. Check that this is a different person.<?php endif; ?>
  </div>

  <div class="form-actions span-2">
    <button type="submit" class="btn" id="save-btn"><?= $sub ? 'Save changes' : 'Log submission' ?></button>
    <a class="btn btn-link" href="<?= $sub ? 'tracker.php?period_id=' . e($sub['period_id']) : 'index.php' ?>">Cancel</a>
    <?php if ($sub && can('admin')): ?>
      <input type="hidden" name="id" value="<?= e($sub['id']) ?>">
      <input type="hidden" name="back" value="<?= e('period_id=' . $sub['period_id']) ?>">
      <button class="linklike danger push-right" type="submit" name="action" value="delete" formaction="tracker.php" formnovalidate
              data-confirm="Delete <?= e($sub['tracking_no']) ?>? The employee goes back to Not submitted for this period.">Delete record</button>
    <?php endif; ?>
  </div>
</form>
<?php render_footer();
