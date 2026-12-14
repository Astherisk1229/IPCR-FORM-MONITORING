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
    if ($action === 'add') {
        $name = normalize_name((string)($_POST['name'] ?? ''));
        $st = db()->prepare('SELECT COUNT(*) FROM lookups WHERE type = ? AND LOWER(name) = ?');
        $st->execute([$type, mb_strtolower($name)]);
        if ($name === '') {
            flash('error', 'Enter a name.');
        } elseif ((int)$st->fetchColumn() > 0) {
            flash('error', "\"$name\" is already on the list.");
        } else {
            $max = db()->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM lookups WHERE type = ?');
            $max->execute([$type]);
            db()->prepare('INSERT INTO lookups (type, name, sort_order) VALUES (?,?,?)')->execute([$type, $name, (int)$max->fetchColumn()]);
            log_activity('create', 'list', (int)db()->lastInsertId(), "added $type $name");
            flash('success', "Added $name.");
        }
    }
    if ($action === 'rename') {
        $id = int_param($_POST, 'id');
        $name = normalize_name((string)($_POST['name'] ?? ''));
        if ($name !== '') {
            try {
                db()->prepare('UPDATE lookups SET name = ? WHERE id = ? AND type = ?')->execute([$name, $id, $type]);
                log_activity('update', 'list', $id, "renamed $type to $name");
                flash('success', "Renamed to $name. Existing records show the new name.");
            } catch (PDOException $ex) {
                flash('error', "\"$name\" is already on the list.");
            }
        }
    }
    if ($action === 'toggle') {
        $id = int_param($_POST, 'id');
        db()->prepare('UPDATE lookups SET active = 1 - active WHERE id = ? AND type = ?')->execute([$id, $type]);
        log_activity('update', 'list', $id, "changed $type visibility");
        flash('success', 'Updated. Hidden entries stay on old records but are not offered for new ones.');
    }
    redirect('lists.php#' . $type);
}

render_header('Lists');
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
