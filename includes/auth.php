<?php
declare(strict_types=1);

/**
 * Roles:
 *  admin   – everything, including users, rating periods and lists
 *  encoder – encode/edit submissions and maintain the personnel master list
 *  viewer  – view dashboards and lists, export reports
 */
const ROLES = ['admin' => 'Administrator', 'encoder' => 'Encoder', 'viewer' => 'Viewer'];
const ROLE_RANK = ['viewer' => 1, 'encoder' => 2, 'admin' => 3];

function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $user = null;
    if (!empty($_SESSION['uid'])) {
        $st = db()->prepare('SELECT * FROM users WHERE id = ? AND active = 1');
        $st->execute([$_SESSION['uid']]);
        $user = $st->fetch() ?: null;
    }
    return $user;
}

function can(string $role): bool
{
    $u = current_user();
    return $u && (ROLE_RANK[$u['role']] ?? 0) >= ROLE_RANK[$role];
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        redirect('login.php');
    }
    $page = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if ((int)$u['must_change_password'] === 1 && !in_array($page, ['account.php', 'logout.php'], true)) {
        flash('warning', 'Please change the default password before continuing.');
        redirect('account.php');
    }
    return $u;
}

function require_role(string $role): array
{
    $u = require_login();
    if (!can($role)) {
        http_response_code(403);
        render_header('Not allowed');
        echo '<div class="card"><h2>Not allowed</h2><p>Your account (' . e(ROLES[$u['role']]) . ') cannot open this page.</p></div>';
        render_footer();
        exit;
    }
    return $u;
}

function attempt_login(string $username, string $password): ?string
{
    $now = time();
    $_SESSION['login_fail'] = array_filter($_SESSION['login_fail'] ?? [], fn($t) => $t > $now - 300);
    if (count($_SESSION['login_fail']) >= 5) {
        return 'Too many failed attempts. Wait 5 minutes and try again.';
    }
    $st = db()->prepare('SELECT * FROM users WHERE username = ?');
    $st->execute([$username]);
    $u = $st->fetch();
    if (!$u || !password_verify($password, $u['password_hash'])) {
        $_SESSION['login_fail'][] = $now;
        return 'Wrong username or password.';
    }
    if ((int)$u['active'] !== 1) {
        return 'This account is deactivated. Ask the administrator.';
    }
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    unset($_SESSION['login_fail']);
    db()->prepare('UPDATE users SET last_login = ? WHERE id = ?')->execute([now(), $u['id']]);
    $st = db()->prepare('INSERT INTO activity_log (user_id, action, entity, entity_id, details, created_at) VALUES (?,?,?,?,?,?)');
    $st->execute([$u['id'], 'login', 'user', $u['id'], 'Signed in', now()]);
    return null;
}
