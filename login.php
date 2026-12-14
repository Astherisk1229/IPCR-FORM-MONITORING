<?php
require __DIR__ . '/includes/bootstrap.php';

if (!login_enabled() || current_user()) {
    redirect('index.php');
}
$error = null;
if (is_post()) {
    csrf_check();
    $error = attempt_login(trim((string)($_POST['username'] ?? '')), (string)($_POST['password'] ?? ''));
    if ($error === null) {
        redirect('index.php');
    }
}
render_header('Sign in');
?>
<div class="login-wrap">
  <form method="post" class="card login">
    <div class="login-head">
      <span class="logo big">IPCR</span>
      <h1><?= e(cfg('app_name')) ?></h1>
      <p class="muted"><?= e(cfg('office_name')) ?></p>
    </div>
    <?= csrf_field() ?>
    <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <label>Username <input name="username" autocomplete="username" required autofocus value="<?= e($_POST['username'] ?? '') ?>"></label>
    <label>Password <input type="password" name="password" autocomplete="current-password" required></label>
    <button class="btn btn-block" type="submit">Sign in</button>
  </form>
</div>
<?php render_footer();
