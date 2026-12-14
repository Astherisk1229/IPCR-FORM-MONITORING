<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$entity = (string)($_GET['entity'] ?? '');
$userId = id_param($_GET, 'user_id');
$from = is_valid_date($_GET['from'] ?? '') ? $_GET['from'] : '';
$to = is_valid_date($_GET['to'] ?? '') ? $_GET['to'] : '';
$page = max(1, int_param($_GET, 'page') ?? 1);
$size = 100;
const LOG_WINDOW = 5000; // newest entries searched; older ones are kept but not listed here

$logs = array_values(array_filter(store()->all('activity_log', [], 'created_at', 'desc', LOG_WINDOW), function ($l) use ($entity, $userId, $from, $to) {
    return (!in_array($entity, ['submission', 'personnel', 'period', 'user', 'list'], true) || $l['entity'] === $entity)
        && (!$userId || ($l['user_id'] ?? null) === $userId)
        && (!$from || $l['created_at'] >= $from . ' 00:00:00')
        && (!$to || $l['created_at'] <= $to . ' 23:59:59');
}));
$total = count($logs);
$logs = array_slice($logs, ($page - 1) * $size, $size);
$users = store()->all('users');
foreach ($users as &$u) {
    $u['name'] = $u['full_name'];
}
unset($u);

render_header('Activity log');
render_settings_tabs();
?>
<div class="page-head"><div><h1>Activity log</h1><p class="muted">Every sign-in, encoding, edit and deletion, with who did it and when.</p></div></div>
<form method="get" class="filters" data-autosubmit>
  <label>What
    <select name="entity">
      <option value="">Everything</option>
      <?php foreach (['submission' => 'IPCR records', 'personnel' => 'Personnel', 'period' => 'Rating periods', 'user' => 'Users and sign-ins', 'list' => 'Lists'] as $k => $v): ?>
        <option value="<?= $k ?>"<?= $entity === $k ? ' selected' : '' ?>><?= $v ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>User <select name="user_id"><?= options($users, $userId, 'All users') ?></select></label>
  <label>From <input type="date" name="from" value="<?= e($from) ?>"></label>
  <label>To <input type="date" name="to" value="<?= e($to) ?>"></label>
  <div class="filter-actions"><button class="btn">Apply</button><a class="btn btn-link" href="activity.php">Clear</a></div>
</form>
<div class="card table-wrap">
  <?php if (!$logs): ?><p class="empty muted">No activity matches.</p><?php else: ?>
  <table class="table compact">
    <thead><tr><th>When</th><th>User</th><th>Action</th><th>Details</th></tr></thead>
    <tbody>
    <?php foreach ($logs as $l): ?>
      <tr><td class="nowrap"><?= e(fmt_datetime($l['created_at'])) ?></td><td><?= e($l['user_name'] ?? 'System') ?></td>
        <td><span class="tag tag-<?= e($l['action']) ?>"><?= e(ucfirst($l['action'])) ?></span></td><td class="wrap"><?= e($l['details']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
<?php if ($total > $size): ?>
<nav class="pager"><?php if ($page > 1): ?><a href="<?= e(qs(['page' => $page - 1])) ?>">← Newer</a><?php endif; ?>
  <span>Page <?= $page ?> of <?= (int)ceil($total / $size) ?></span>
  <?php if ($page * $size < $total): ?><a href="<?= e(qs(['page' => $page + 1])) ?>">Older →</a><?php endif; ?></nav>
<?php endif; ?>
<?php render_footer();
