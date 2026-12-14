<?php
declare(strict_types=1);

const STATUSES = ['On-Time', 'Late', 'Pending', 'Overdue'];
/** Filter value meaning "no form received yet" (Pending or Overdue). */
const NOT_SUBMITTED = 'Not submitted';
/** period_id value for the tracker's "All periods" view (received forms only). */
const ALL_PERIODS = 'all';

function e($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function cfg(string $key)
{
    return $GLOBALS['config'][$key] ?? null;
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function today(): string
{
    return date('Y-m-d');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function flash(?string $type = null, ?string $msg = null): array
{
    if ($type !== null) {
        $_SESSION['flash'][] = [$type, preg_replace('/\.\.(\s|$)/', '.$1', (string)$msg)];
        return [];
    }
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function is_valid_date(?string $d): bool
{
    if (!$d || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    [$y, $m, $day] = array_map('intval', explode('-', $d));
    return checkdate($m, $day, $y);
}

function fmt_date(?string $d): string
{
    if (!$d) {
        return '';
    }
    $t = strtotime($d);
    return $t ? date('M j, Y', $t) : $d;
}

function fmt_datetime(?string $d): string
{
    if (!$d) {
        return '';
    }
    $t = strtotime($d);
    return $t ? date('M j, Y g:i A', $t) : $d;
}

/**
 * Status rule:
 *  - submitted on or before the period deadline  => On-Time
 *  - submitted after the deadline                 => Late
 *  - not submitted, deadline not yet passed       => Pending
 *  - not submitted, deadline already passed       => Overdue
 */
function status_of(?string $dateSubmitted, string $deadline, ?string $asOf = null): string
{
    if ($dateSubmitted) {
        return $dateSubmitted <= $deadline ? 'On-Time' : 'Late';
    }
    return ($asOf ?? today()) > $deadline ? 'Overdue' : 'Pending';
}

function days_late(string $dateSubmitted, string $deadline): int
{
    if ($dateSubmitted <= $deadline) {
        return 0;
    }
    return (int)((strtotime($dateSubmitted) - strtotime($deadline)) / 86400);
}

function status_badge(string $status): string
{
    $cls = strtolower(str_replace(['-', ' '], '', $status));
    return '<span class="badge badge-' . e($cls) . '">' . e($status) . '</span>';
}

function pct(int $part, int $whole): float
{
    return $whole > 0 ? round($part * 100 / $whole, 1) : 0.0;
}

function lookups(string $type, bool $activeOnly = true): array
{
    $rows = store()->all('lookups', ['type' => $type]);
    if ($activeOnly) {
        $rows = array_values(array_filter($rows, fn($l) => (int)$l['active'] === 1));
    }
    usort($rows, fn($a, $b) => [(int)$a['sort_order'], $a['name']] <=> [(int)$b['sort_order'], $b['name']]);
    return $rows;
}

function lookup_map(string $type): array
{
    $out = [];
    foreach (lookups($type, false) as $l) {
        $out[$l['id']] = $l['name'];
    }
    return $out;
}

function periods(): array
{
    return sort_docs(store()->all('periods'), 'start_date', 'desc');
}

function period(?string $id): ?array
{
    return $id ? store()->get('periods', $id) : null;
}

function current_period(): ?array
{
    $all = periods();
    foreach ($all as $p) {
        if ((int)$p['is_current'] === 1) {
            return $p;
        }
    }
    return $all[0] ?? null;
}

function log_activity(string $action, string $entity, ?string $entityId = null, string $details = '', ?array $user = null): void
{
    $user ??= current_user();
    store()->create('activity_log', [
        'user_id' => $user['id'] ?? null,
        'user_name' => $user['full_name'] ?? 'System',
        'action' => $action, 'entity' => $entity, 'entity_id' => $entityId,
        'details' => $details, 'created_at' => now(),
    ]);
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $sent = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(400);
        exit('Your session expired. Go back, reload the page and try again.');
    }
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Build a query string from the current GET params, overriding some. */
function qs(array $override = []): string
{
    $q = array_merge($_GET, $override);
    $q = array_filter($q, fn($v) => $v !== null && $v !== '');
    return $q ? '?' . http_build_query($q) : '';
}

function int_param(array $src, string $key): ?int
{
    $v = $src[$key] ?? '';
    return ctype_digit((string)$v) ? (int)$v : null;
}

/** A document id from the request, or null. */
function id_param(array $src, string $key): ?string
{
    $v = $src[$key] ?? '';
    return is_string($v) && valid_id($v) ? $v : null;
}

function options(array $rows, $selected, string $placeholder = ''): string
{
    $html = $placeholder !== '' ? '<option value="">' . e($placeholder) . '</option>' : '';
    foreach ($rows as $r) {
        $sel = ((string)$r['id'] === (string)$selected) ? ' selected' : '';
        $label = $r['name'] ?? $r['label'];
        $html .= '<option value="' . e($r['id']) . '"' . $sel . '>' . e($label) . '</option>';
    }
    return $html;
}

function normalize_name(string $s): string
{
    return trim(preg_replace('/\s+/', ' ', $s));
}
