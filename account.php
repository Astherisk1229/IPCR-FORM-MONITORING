<?php
require __DIR__ . '/includes/bootstrap.php';
if (!login_enabled()) {
    redirect('index.php');
}
$u = require_login();

$errors = [];
if (is_post()) {
    csrf_check();
    $cur = (string)($_POST['current'] ?? '');
    $new = (string)($_POST['new'] ?? '');
    $rep = (string)($_POST['repeat'] ?? '');
    if (!password_verify($cur, $u['password_hash'])) {
        $errors[] = 'Your current password is not correct.';
    }
    if (strlen($new) < 8) {
        $errors[] = 'Use at least 8 characters for the new password.';
    }
    if ($new !== $rep) {
        $errors[] = 'The two new passwords do not match.';
    }
    if ($new === $cur) {
        $errors[] = 'Choose a password different from the current one.';
    }
    if (!$errors) {
        store()->update('users', $u['id'], ['password_hash' => password_hash($new, PASSWORD_DEFAULT), 'must_change_password' => 0]);
        log_activity('update', 'user', $u['id'], 'Changed own password');
        flash('success', 'Password changed.');
        redirect('index.php');
    }
}
render_header('My account');
?>
<h1>My account</h1>
<div class="card narrow">
  <dl class="meta">
    <dt>Name</dt><dd><?= e($u['full_name']) ?></dd>
    <dt>Username</dt><dd><?= e($u['username']) ?></dd>
    <dt>Role</dt><dd><?= e(ROLES[$u['role']]) ?></dd>
  </dl>
  <h2>Change password</h2>
  <?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
  <form method="post" class="stack">
    <?= csrf_field() ?>
    <label>Current password <input type="password" name="current" required autocomplete="current-password"></label>
    <label>New password <input type="password" name="new" required minlength="8" autocomplete="new-password"></label>
    <label>Repeat new password <input type="password" name="repeat" required minlength="8" autocomplete="new-password"></label>
    <button class="btn" type="submit">Save password</button>
  </form>
</div>
<?php render_footer();
