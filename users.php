<?php
require __DIR__ . '/includes/bootstrap.php';
$me = require_role('admin');

$errors = [];
$editing = null;
if ($id = int_param($_GET, 'id')) {
    $st = db()->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$id]);
    $editing = $st->fetch() ?: null;
}
$form = $editing ?? ['username' => '', 'full_name' => '', 'role' => 'encoder', 'active' => 1];

if (is_post()) {
    csrf_check();
    $uid = int_param($_POST, 'id');
    $form = [
        'username'  => strtolower(trim((string)($_POST['username'] ?? ''))),
        'full_name' => normalize_name((string)($_POST['full_name'] ?? '')),
        'role'      => (string)($_POST['role'] ?? ''),
        'active'    => isset($_POST['active']) ? 1 : 0,
    ];
    $password = (string)($_POST['password'] ?? '');
    if (!preg_match('/^[a-z0-9._-]{3,40}$/', $form['username'])) {
        $errors[] = 'Username: 3–40 letters, numbers, dots, dashes or underscores.';
    }
    if ($form['full_name'] === '') {
        $errors[] = 'Enter the full name.';
    }
    if (!isset(ROLES[$form['role']])) {
        $errors[] = 'Choose a role.';
    }
    if ((!$uid || $password !== '') && strlen($password) < 8) {
        $errors[] = 'The password needs at least 8 characters.';
    }
    if ($uid === (int)$me['id'] && ($form['role'] !== 'admin' || !$form['active'])) {
        $errors[] = 'You cannot remove your own administrator access or deactivate yourself.';
    }
    $st = db()->prepare('SELECT id FROM users WHERE username = ? AND id <> ?');
    $st->execute([$form['username'], $uid ?? 0]);
    if ($st->fetchColumn()) {
        $errors[] = 'That username is taken.';
    }
    if (!$errors) {
        if ($uid) {
            db()->prepare('UPDATE users SET username=?, full_name=?, role=?, active=? WHERE id=?')
                ->execute([$form['username'], $form['full_name'], $form['role'], $form['active'], $uid]);
            if ($password !== '') {
                db()->prepare('UPDATE users SET password_hash=?, must_change_password=1 WHERE id=?')->execute([password_hash($password, PASSWORD_DEFAULT), $uid]);
            }
            log_activity('update', 'user', $uid, "updated user {$form['username']} ({$form['role']})" . ($password !== '' ? ', reset password' : ''));
        } else {
            db()->prepare('INSERT INTO users (username, full_name, password_hash, role, active, must_change_password, created_at) VALUES (?,?,?,?,?,1,?)')
                ->execute([$form['username'], $form['full_name'], password_hash($password, PASSWORD_DEFAULT), $form['role'], $form['active'], now()]);
            log_activity('create', 'user', (int)db()->lastInsertId(), "added user {$form['username']} ({$form['role']})");
        }
        flash('success', 'Saved ' . $form['username'] . '. They will be asked to change the password on first sign-in.');
        redirect('users.php');
    }
    $editing = $uid ? ['id' => $uid] + $form : null;
}

$users = db()->query('SELECT * FROM users ORDER BY active DESC, full_name')->fetchAll();
render_header('Users');
?>
<div class="page-head"><div><h1>User accounts</h1>
<p class="muted">Administrators manage everything. Encoders log submissions and maintain personnel. Viewers can only look and export.</p></div></div>
<div class="grid-2">
<div class="card table-wrap">
  <table class="table">
    <thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Last sign-in</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): ?>
      <tr<?= (int)$u['active'] ? '' : ' class="inactive"' ?>>
        <td><?= e($u['full_name']) ?><?= (int)$u['active'] ? '' : ' <span class="muted">(inactive)</span>' ?></td>
        <td class="mono"><?= e($u['username']) ?></td>
        <td><?= e(ROLES[$u['role']] ?? $u['role']) ?></td>
        <td><?= e(fmt_datetime($u['last_login'])) ?: '<span class="muted">Never</span>' ?></td>
        <td><a href="users.php?id=<?= $u['id'] ?>">Edit</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<form method="post" class="card stack" autocomplete="off">
  <h2><?= $editing ? 'Edit user' : 'Add user' ?></h2>
  <?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= e($editing['id'] ?? '') ?>">
  <label>Full name <input name="full_name" required value="<?= e($form['full_name']) ?>"></label>
  <label>Username <input name="username" required value="<?= e($form['username']) ?>" autocomplete="off"></label>
  <label>Role <select name="role"><?php foreach (ROLES as $k => $v): ?><option value="<?= $k ?>"<?= $form['role'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
  <label><?= $editing ? 'New password (leave blank to keep)' : 'Temporary password' ?> <input type="password" name="password" <?= $editing ? '' : 'required' ?> minlength="8" autocomplete="new-password"></label>
  <label class="check"><input type="checkbox" name="active" value="1"<?= (int)$form['active'] ? ' checked' : '' ?>> Active</label>
  <div class="form-actions"><button class="btn">Save user</button><?php if ($editing): ?><a class="btn btn-link" href="users.php">Cancel</a><?php endif; ?></div>
</form>
</div>
<?php render_footer();
