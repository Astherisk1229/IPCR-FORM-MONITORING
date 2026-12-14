<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

if (($_GET['template'] ?? '') === '1') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="personnel-template.csv"');
    echo "\xEF\xBB\xBF" . "Name,FVT Team,Municipality,Position\r\n\"Dela Cruz, Juan P.\",FVT Team 1,Koronadal,ARPO I\r\n";
    exit;
}

/** Find a lookup by name (case-insensitive); create it when $create is true. */
function lookup_id(string $type, string $name, bool $create): ?string
{
    static $maps = [];
    $name = normalize_name($name);
    if ($name === '') {
        return null;
    }
    if (!isset($maps[$type])) {
        $maps[$type] = [];
        foreach (lookups($type, false) as $l) {
            $maps[$type][mb_strtolower($l['name'])] = $l['id'];
        }
    }
    $key = mb_strtolower($name);
    if (!isset($maps[$type][$key]) && $create) {
        $maps[$type][$key] = store()->create('lookups', ['type' => $type, 'name' => $name, 'sort_order' => 999, 'active' => 1]);
    }
    return $maps[$type][$key] ?? null;
}

function name_taken(string $name, ?string $exceptId): bool
{
    foreach (personnel_by_id() as $p) {
        if ($p['id'] !== $exceptId && mb_strtolower($p['full_name']) === mb_strtolower($name)) {
            return true;
        }
    }
    return false;
}

$errors = [];
$editing = store()->get('personnel', id_param($_GET, 'id'));
$showForm = $editing || isset($_GET['new']);
$form = $editing ?? ['full_name' => '', 'municipality_id' => null, 'team_id' => null, 'position_id' => null, 'active' => 1];

if (is_post()) {
    $user = require_role('encoder');
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $pid = id_param($_POST, 'id');
        $form = [
            'full_name'       => normalize_name((string)($_POST['full_name'] ?? '')),
            'municipality_id' => id_param($_POST, 'municipality_id'),
            'team_id'         => id_param($_POST, 'team_id'),
            'position_id'     => id_param($_POST, 'position_id'),
            'active'          => isset($_POST['active']) ? 1 : 0,
        ];
        if ($form['full_name'] === '') {
            $errors[] = 'Enter the name.';
        }
        if (!$form['municipality_id'] || !$form['position_id']) {
            $errors[] = 'Choose the municipality and position.';
        }
        if (!$errors && name_taken($form['full_name'], $pid) && empty($_POST['confirm_same_name'])) {
            $errors[] = 'Someone with this exact name is already on the master list. Tick "This is a different person" to save anyway.';
            $needsConfirm = true;
        }
        if (!$errors) {
            if ($pid && store()->get('personnel', $pid)) {
                store()->update('personnel', $pid, $form + ['updated_at' => now()]);
                log_activity('update', 'personnel', $pid, 'updated personnel ' . $form['full_name']);
                flash('success', 'Saved ' . $form['full_name'] . '.');
            } else {
                $pid = store()->create('personnel', $form + ['created_at' => now(), 'updated_at' => now()]);
                log_activity('create', 'personnel', $pid, 'added personnel ' . $form['full_name']);
                flash('success', 'Added ' . $form['full_name'] . ' to the master list.');
            }
            redirect(isset($_POST['and_encode']) ? 'encode.php?personnel_id=' . $pid : 'personnel.php');
        }
        $showForm = true;
        $editing = $pid ? ['id' => $pid] + $form : null;
    }

    if ($action === 'toggle' && ($p = store()->get('personnel', id_param($_POST, 'id')))) {
        store()->update('personnel', $p['id'], ['active' => (int)$p['active'] === 1 ? 0 : 1, 'updated_at' => now()]);
        log_activity('update', 'personnel', $p['id'], ((int)$p['active'] === 1 ? 'deactivated ' : 'reactivated ') . $p['full_name']);
        flash('success', 'Updated ' . $p['full_name'] . '.');
        redirect('personnel.php' . qs());
    }

    if ($action === 'delete') {
        require_role('admin');
        if ($p = store()->get('personnel', id_param($_POST, 'id'))) {
            if (store()->all('submissions', ['personnel_id' => $p['id']])) {
                flash('error', 'This person has IPCR records, so they cannot be deleted. Mark them inactive instead.');
            } else {
                store()->delete('personnel', $p['id']);
                log_activity('delete', 'personnel', $p['id'], 'deleted personnel ' . $p['full_name']);
                flash('success', 'Deleted ' . $p['full_name'] . '.');
            }
        }
        redirect('personnel.php');
    }

    if ($action === 'import') {
        $file = $_FILES['csv']['tmp_name'] ?? '';
        if (!$file || !is_uploaded_file($file)) {
            flash('error', 'Choose a CSV file to import.');
            redirect('personnel.php');
        }
        $fh = fopen($file, 'r');
        $header = fgetcsv($fh, 0, ',', '"', '');
        $header = array_map(fn($h) => mb_strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$h))), $header ?: []);
        $find = function (array $names) use ($header) {
            foreach ($header as $i => $h) {
                if (in_array($h, $names, true)) {
                    return $i;
                }
            }
            return false;
        };
        $idx = [
            'name' => $find(['name', 'full name', 'employee']),
            'team' => $find(['fvt team', 'team', 'fvt']),
            'mun'  => $find(['municipality', 'darmo', 'municipality (darmo)']),
            'pos'  => $find(['position', 'designation']),
        ];
        if ($idx['name'] === false) {
            flash('error', 'The CSV needs a "Name" column. Download the template to see the layout.');
            redirect('personnel.php');
        }
        $added = $skipped = 0;
        $seen = [];
        foreach (personnel_by_id() as $p) {
            $seen[mb_strtolower($p['full_name'])] = true;
        }
        while (($row = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            $name = normalize_name((string)($row[$idx['name']] ?? ''));
            if ($name === '') {
                continue;
            }
            if (isset($seen[mb_strtolower($name)])) {
                $skipped++;
                continue;
            }
            $seen[mb_strtolower($name)] = true;
            $get = fn($k) => $idx[$k] === false ? '' : (string)($row[$idx[$k]] ?? '');
            store()->create('personnel', [
                'full_name' => $name,
                'municipality_id' => lookup_id('municipality', $get('mun'), true),
                'team_id' => lookup_id('team', $get('team'), true),
                'position_id' => lookup_id('position', $get('pos'), true),
                'active' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $added++;
        }
        fclose($fh);
        log_activity('import', 'personnel', null, "imported personnel CSV: $added added, $skipped skipped");
        flash('success', "Imported $added personnel." . ($skipped ? " Skipped $skipped already on the list." : ''));
        redirect('personnel.php');
    }
}

$q = mb_strtolower(trim((string)($_GET['q'] ?? '')));
$fm = id_param($_GET, 'municipality_id');
$ft = id_param($_GET, 'team_id');
$showInactive = !empty($_GET['inactive']);
$list = array_filter(personnel_list(!$showInactive), function ($p) use ($q, $fm, $ft) {
    return ($q === '' || str_contains(mb_strtolower($p['full_name']), $q))
        && (!$fm || ($p['municipality_id'] ?? null) === $fm)
        && (!$ft || ($p['team_id'] ?? null) === $ft);
});

render_header('Personnel');
?>
<div class="page-head">
  <div>
    <h1>Personnel master list</h1>
    <p class="muted">Everyone expected to submit an IPCR. Active personnel without a record for a period show as Pending or Overdue.</p>
  </div>
  <?php if (can('encoder') && !$showForm): ?>
  <div class="head-actions"><a class="btn" href="personnel.php?new=1">Add personnel</a></div>
  <?php endif; ?>
</div>

<?php if ($showForm && can('encoder')): ?>
<form method="post" class="card form-grid">
  <h2 class="span-2"><?= $editing ? 'Edit personnel' : 'Add personnel' ?></h2>
  <?php foreach ($errors as $err): ?><div class="alert alert-error span-2"><?= e($err) ?></div><?php endforeach; ?>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">
  <input type="hidden" name="id" value="<?= e($editing['id'] ?? '') ?>">
  <label class="span-2"><span>Full name <span class="req">*</span></span>
    <input name="full_name" required value="<?= e($form['full_name']) ?>" placeholder="Last name, First name M.I." autofocus>
  </label>
  <label>FVT team <select name="team_id"><?= options(lookups('team'), $form['team_id'], '— None —') ?></select></label>
  <label><span>Municipality (DARMO) <span class="req">*</span></span><select name="municipality_id" required><?= options(lookups('municipality'), $form['municipality_id'], '— Choose —') ?></select></label>
  <label><span>Position <span class="req">*</span></span><select name="position_id" required><?= options(lookups('position'), $form['position_id'], '— Choose —') ?></select></label>
  <label class="check"><input type="checkbox" name="active" value="1"<?= (int)$form['active'] ? ' checked' : '' ?>> Active (expected to submit IPCR)</label>
  <?php if (!empty($needsConfirm)): ?><label class="check span-2"><input type="checkbox" name="confirm_same_name" value="1"> This is a different person with the same name</label><?php endif; ?>
  <div class="form-actions span-2">
    <button class="btn" type="submit">Save</button>
    <?php if (!$editing): ?><button class="btn btn-secondary" type="submit" name="and_encode" value="1">Save and encode IPCR</button><?php endif; ?>
    <a class="btn btn-link" href="personnel.php">Cancel</a>
  </div>
</form>
<?php endif; ?>

<form method="get" class="filters" data-autosubmit>
  <label class="grow">Search name <input type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>"></label>
  <label>Municipality <select name="municipality_id"><?= options(lookups('municipality', false), $fm, 'All') ?></select></label>
  <label>FVT team <select name="team_id"><?= options(lookups('team', false), $ft, 'All') ?></select></label>
  <label class="check"><input type="checkbox" name="inactive" value="1"<?= $showInactive ? ' checked' : '' ?>> Include inactive</label>
  <div class="filter-actions"><button class="btn">Apply</button><a class="btn btn-link" href="personnel.php">Clear</a></div>
</form>

<div class="card table-wrap">
  <p class="muted"><?= count($list) ?> personnel</p>
  <?php if (!$list): ?><p class="empty muted">No personnel yet. Add them one by one or import a CSV below.</p><?php else: ?>
  <table class="table">
    <thead><tr><th>Name</th><th>FVT team</th><th>Municipality</th><th>Position</th><th>Status</th><?php if (can('encoder')): ?><th class="actions">Actions</th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($list as $p): ?>
      <tr<?= (int)$p['active'] ? '' : ' class="inactive"' ?>>
        <td><?= e($p['full_name']) ?></td><td><?= e($p['team']) ?></td><td><?= e($p['municipality']) ?></td><td><?= e($p['position']) ?></td>
        <td><?= (int)$p['active'] ? 'Active' : 'Inactive' ?></td>
        <?php if (can('encoder')): ?>
        <td class="actions">
          <a href="encode.php?personnel_id=<?= $p['id'] ?>">Encode</a>
          <a href="personnel.php?id=<?= $p['id'] ?>">Edit</a>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $p['id'] ?>">
            <button class="linklike" type="submit"><?= (int)$p['active'] ? 'Deactivate' : 'Activate' ?></button></form>
          <?php if (can('admin')): ?>
          <form method="post" class="inline" data-confirm="Delete <?= e($p['full_name']) ?> from the master list?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $p['id'] ?>">
            <button class="linklike danger" type="submit">Delete</button></form>
          <?php endif; ?>
        </td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>

<?php if (can('encoder')): ?>
<form method="post" enctype="multipart/form-data" class="card">
  <h2>Import personnel from CSV</h2>
  <p class="muted">Columns: Name, FVT Team, Municipality, Position. Save your Excel sheet as "CSV UTF-8". Names already on the list are skipped; new teams, municipalities or positions are added to the lists. <a href="personnel.php?template=1">Download template</a></p>
  <?= csrf_field() ?><input type="hidden" name="action" value="import">
  <div class="inline-form"><input type="file" name="csv" accept=".csv,text/csv" required><button class="btn btn-secondary" type="submit">Import</button></div>
</form>
<?php endif; ?>
<?php render_footer();
