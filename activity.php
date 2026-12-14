<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$entity = (string)($_GET['entity'] ?? '');
$userId = int_param($_GET, 'user_id');
$from = is_valid_date($_GET['from'] ?? '') ? $_GET['from'] : '';
$to = is_valid_date($_GET['to'] ?? '') ? $_GET['to'] : '';
$page = max(1, int_param($_GET, 'page') ?? 1);
$size = 100;

$where = ['1=1'];
$args = [];
if (in_array($entity, ['submission', 'personnel', 'period', 'user', 'list'], true)) {
    $where[] = 'a.entity = ?';
    $args[] = $entity;
}
if ($userId) {
    $where[] = 'a.user_id = ?';
    $args[] = $userId;
}
if ($from) {
    $where[] = 'a.created_at >= ?';
    $args[] = $from . ' 00:00:00';
}
if ($to) {
    $where[] = 'a.created_at <= ?';
    $args[] = $to . ' 23:59:59';
}
$sqlWhere = implode(' AND ', $where);
$st = db()->prepare("SELECT COUNT(*) FROM activity_log a WHERE $sqlWhere");
$st->execute($args);
$total = (int)$st->fetchColumn();
$st = db()->prepare("SELECT a.*, u.full_name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id WHERE $sqlWhere ORDER BY a.id DESC LIMIT $size OFFSET " . (($page - 1) * $size));
$st->execute($args);
$logs = $st->fetchAll();
$users = db()->query('SELECT id, full_name AS name FROM users ORDER BY full_name')->fetchAll();

render_header('Activity log');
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
      <tr><td class="nowrap"><?= e(fmt_datetime($l['created_at'])) ?></td><td><?= e($l['full_name'] ?? 'System') ?></td>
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
