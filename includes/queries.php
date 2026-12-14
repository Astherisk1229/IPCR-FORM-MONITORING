<?php
declare(strict_types=1);

/** Filters read from the query string, shared by lists, exports and printed reports. */
function read_filters(array $src): array
{
    $status = $src['status'] ?? '';
    return [
        'q'               => trim((string)($src['q'] ?? '')),
        'municipality_id' => int_param($src, 'municipality_id'),
        'team_id'         => int_param($src, 'team_id'),
        'position_id'     => int_param($src, 'position_id'),
        'period_id'       => int_param($src, 'period_id'),
        'status'          => in_array($status, STATUSES, true) ? $status : '',
    ];
}

/**
 * Encoded submissions (one row per IPCR received), with computed status.
 * Returns [rows, total]. Pass $limit = null for all rows (exports).
 */
function find_submissions(array $f, string $sort = 'date_desc', ?int $limit = null, int $offset = 0): array
{
    $where = ['1=1'];
    $args = [];
    if ($f['q'] !== '') {
        $where[] = '(LOWER(p.full_name) LIKE ? OR LOWER(s.tracking_no) LIKE ?)';
        $like = '%' . mb_strtolower($f['q']) . '%';
        $args[] = $like;
        $args[] = $like;
    }
    foreach (['municipality_id', 'team_id', 'position_id', 'period_id'] as $k) {
        if ($f[$k]) {
            $where[] = "s.$k = ?";
            $args[] = $f[$k];
        }
    }
    if ($f['status'] === 'On-Time') {
        $where[] = 's.date_submitted <= pr.deadline';
    } elseif ($f['status'] === 'Late') {
        $where[] = 's.date_submitted > pr.deadline';
    } elseif ($f['status'] !== '') {
        $where[] = '1=0'; // Pending/Overdue have no submission record.
    }

    $orders = [
        'date_desc' => 's.date_submitted DESC, s.id DESC',
        'date_asc'  => 's.date_submitted ASC, s.id ASC',
        'name'      => 'p.full_name ASC',
        'encoded'   => 's.created_at DESC',
    ];
    $order = $orders[$sort] ?? $orders['date_desc'];

    $from = 'FROM submissions s
        JOIN personnel p ON p.id = s.personnel_id
        JOIN periods pr ON pr.id = s.period_id
        LEFT JOIN lookups m ON m.id = s.municipality_id
        LEFT JOIN lookups t ON t.id = s.team_id
        LEFT JOIN lookups po ON po.id = s.position_id
        LEFT JOIN users u ON u.id = s.encoded_by
        WHERE ' . implode(' AND ', $where);

    $st = db()->prepare("SELECT COUNT(*) $from");
    $st->execute($args);
    $total = (int)$st->fetchColumn();

    $sql = "SELECT s.*, p.full_name, pr.label AS period_label, pr.deadline,
            m.name AS municipality, t.name AS team, po.name AS position, u.full_name AS encoder
        $from ORDER BY $order";
    if ($limit !== null) {
        $sql .= ' LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset;
    }
    $st = db()->prepare($sql);
    $st->execute($args);
    $rows = $st->fetchAll();
    foreach ($rows as &$r) {
        $r['status'] = status_of($r['date_submitted'], $r['deadline']);
        $r['days_late'] = days_late($r['date_submitted'], $r['deadline']);
    }
    return [$rows, $total];
}

/**
 * Compliance for one rating period: every active personnel in the master list
 * (plus inactive ones who did submit), with On-Time / Late / Pending / Overdue.
 */
function compliance_rows(array $period, array $f = []): array
{
    $sql = 'SELECT p.id AS personnel_id, p.full_name, p.active,
            s.id AS submission_id, s.tracking_no, s.date_submitted, s.remarks,
            COALESCE(s.municipality_id, p.municipality_id) AS municipality_id,
            COALESCE(s.team_id, p.team_id) AS team_id,
            COALESCE(s.position_id, p.position_id) AS position_id
        FROM personnel p
        LEFT JOIN submissions s ON s.personnel_id = p.id AND s.period_id = ?
        WHERE p.active = 1 OR s.id IS NOT NULL
        ORDER BY p.full_name';
    $st = db()->prepare($sql);
    $st->execute([$period['id']]);

    $mun = lookup_map('municipality');
    $team = lookup_map('team');
    $pos = lookup_map('position');
    $q = mb_strtolower($f['q'] ?? '');

    $out = [];
    foreach ($st->fetchAll() as $r) {
        $r['status'] = status_of($r['date_submitted'], $period['deadline']);
        $r['days_late'] = $r['date_submitted'] ? days_late($r['date_submitted'], $period['deadline']) : 0;
        $r['municipality'] = $mun[(int)$r['municipality_id']] ?? '';
        $r['team'] = $team[(int)$r['team_id']] ?? '';
        $r['position'] = $pos[(int)$r['position_id']] ?? '';
        if ($q !== '' && strpos(mb_strtolower($r['full_name'] . ' ' . $r['tracking_no']), $q) === false) {
            continue;
        }
        foreach (['municipality_id', 'team_id', 'position_id'] as $k) {
            if (!empty($f[$k]) && (int)$r[$k] !== (int)$f[$k]) {
                continue 2;
            }
        }
        if (!empty($f['status']) && $r['status'] !== $f['status']) {
            continue;
        }
        $out[] = $r;
    }
    return $out;
}

/** Group compliance rows by a key and count statuses. */
function summarize(array $rows, string $key): array
{
    $groups = [];
    foreach ($rows as $r) {
        $name = $r[$key] !== '' ? $r[$key] : '(Not set)';
        $g = &$groups[$name];
        $g = $g ?? ['name' => $name, 'total' => 0, 'submitted' => 0, 'On-Time' => 0, 'Late' => 0, 'Pending' => 0, 'Overdue' => 0];
        $g['total']++;
        $g[$r['status']]++;
        if ($r['date_submitted']) {
            $g['submitted']++;
        }
        unset($g);
    }
    foreach ($groups as &$g) {
        $g['pct'] = pct($g['submitted'], $g['total']);
    }
    unset($g);
    ksort($groups, SORT_NATURAL | SORT_FLAG_CASE);
    return array_values($groups);
}

function totals(array $rows): array
{
    $t = ['total' => count($rows), 'submitted' => 0, 'On-Time' => 0, 'Late' => 0, 'Pending' => 0, 'Overdue' => 0];
    foreach ($rows as $r) {
        $t[$r['status']]++;
        if ($r['date_submitted']) {
            $t['submitted']++;
        }
    }
    $t['pct'] = pct($t['submitted'], $t['total']);
    return $t;
}

function find_existing_submission(int $personnelId, int $periodId, ?int $exceptId = null): ?array
{
    $sql = 'SELECT s.*, u.full_name AS encoder FROM submissions s LEFT JOIN users u ON u.id = s.encoded_by
        WHERE s.personnel_id = ? AND s.period_id = ?';
    $args = [$personnelId, $periodId];
    if ($exceptId) {
        $sql .= ' AND s.id <> ?';
        $args[] = $exceptId;
    }
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st->fetch() ?: null;
}

/** Other submissions in the same period by a person with the same name (separate master-list entries). */
function find_same_name_submission(string $name, int $periodId, ?int $exceptPersonnelId = null): ?array
{
    $st = db()->prepare('SELECT s.*, p.full_name FROM submissions s JOIN personnel p ON p.id = s.personnel_id
        WHERE LOWER(p.full_name) = ? AND s.period_id = ? AND p.id <> ?');
    $st->execute([mb_strtolower(normalize_name($name)), $periodId, $exceptPersonnelId ?? 0]);
    return $st->fetch() ?: null;
}

function personnel_list(bool $activeOnly = true): array
{
    $sql = 'SELECT p.*, m.name AS municipality, t.name AS team, po.name AS position
        FROM personnel p
        LEFT JOIN lookups m ON m.id = p.municipality_id
        LEFT JOIN lookups t ON t.id = p.team_id
        LEFT JOIN lookups po ON po.id = p.position_id'
        . ($activeOnly ? ' WHERE p.active = 1' : '') . ' ORDER BY p.full_name';
    return db()->query($sql)->fetchAll();
}
