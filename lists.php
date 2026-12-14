<?php
require __DIR__ . '/includes/bootstrap.php';
require_role('admin');

const LIST_TYPES = ['municipality' => 'Municipalities (DARMO)', 'team' => 'FVT teams', 'position' => 'Positions'];

if (is_post()) {
    csrf_check();
    $type = (string)($_POST['type'] ?? '');
    if (!isset(LIST_TYPES[$type])) {
        redirect('lists.php');
    }
    $action = $_POST['action'] ?? '';
    $exists = function (string $name, ?string $except = null) use ($type) {
        foreach (lookups($type, false) as $l) {
            if ($l['id'] !== $except && mb_strtolower($l['name']) === mb_strtolower($name)) {
                return true;
            }
        }
        return false;
    };
    if ($action === 'add') {
        $name = normalize_name((string)($_POST['name'] ?? ''));
        if ($name === '') {
            flash('error', 'Enter a name.');
        } elseif ($exists($name)) {
            flash('error', "\"$name\" is already on the list.");
        } else {
            $max = 0;
            foreach (lookups($type, false) as $l) {
                $max = max($max, (int)$l['sort_order']);
            }
            $id = store()->create('lookups', ['type' => $type, 'name' => $name, 'sort_order' => $max + 1, 'active' => 1]);
            log_activity('create', 'list', $id, "added $type $name");
            flash('success', "Added $name.");
        }
    }
    $item = store()->get('lookups', id_param($_POST, 'id'));
    if ($item && $item['type'] === $type && $action === 'rename') {
        $name = normalize_name((string)($_POST['name'] ?? ''));
        if ($name !== '' && $exists($name, $item['id'])) {
            flash('error', "\"$name\" is already on the list.");
        } elseif ($name !== '' && $name !== $item['name']) {
            store()->update('lookups', $item['id'], ['name' => $name]);
            log_activity('update', 'list', $item['id'], "renamed $type {$item['name']} to $name");
            flash('success', "Renamed to $name. Existing records show the new name.");
        }
    }
    if ($item && $item['type'] === $type && $action === 'toggle') {
        store()->update('lookups', $item['id'], ['active' => (int)$item['active'] === 1 ? 0 : 1]);
        log_activity('update', 'list', $item['id'], ((int)$item['active'] === 1 ? 'hid ' : 'showed ') . "$type {$item['name']}");
        flash('success', 'Updated. Hidden entries stay on old records but are not offered for new ones.');
    }
    redirect('lists.php#' . $type);
}

render_header('Lists');
render_settings_tabs();
?>
<div class="page-head"><div><h1>Dropdown lists</h1><p class="muted">The choices offered when encoding. Hide an entry instead of deleting it so old records keep their values.</p></div></div>
<div class="grid-3">
<?php foreach (LIST_TYPES as $type => $title): ?>
  <section class="card" id="<?= $type ?>">
    <h2><?= e($title) ?></h2>
    <ul class="plain-list">
      <?php foreach (lookups($type, false) as $l): ?>
        <li<?= (int)$l['active'] ? '' : ' class="inactive"' ?>>
          <form method="post" class="inline-form">
            <?= csrf_field() ?><input type="hidden" name="type" value="<?= $type ?>"><input type="hidden" name="id" value="<?= $l['id'] ?>">
            <input name="name" value="<?= e($l['name']) ?>" aria-label="Name">
            <button class="linklike" name="action" value="rename">Rename</button>
            <button class="linklike" name="action" value="toggle"><?= (int)$l['active'] ? 'Hide' : 'Show' ?></button>
          </form>
        </li>
      <?php endforeach; ?>
    </ul>
    <form method="post" class="inline-form">
      <?= csrf_field() ?><input type="hidden" name="type" value="<?= $type ?>"><input type="hidden" name="action" value="add">
      <input name="name" placeholder="Add new…" required aria-label="New entry"><button class="btn btn-secondary">Add</button>
    </form>
  </section>
<?php endforeach; ?>
</div>
<?php render_footer();
