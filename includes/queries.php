<?php
declare(strict_types=1);

/** Filters read from the query string, shared by lists, exports and printed reports. */
function read_filters(array $src): array
{
    $status = $src['status'] ?? '';
    return [
        'q'               => trim((string)($src['q'] ?? '')),
        'municipality_id' => id_param($src, 'municipality_id'),
        'team_id'         => id_param($src, 'team_id'),
        'position_id'     => id_param($src, 'position_id'),
        'period_id'       => id_param($src, 'period_id'),
        'status'          => in_array($status, [...STATUSES, NOT_SUBMITTED], true) ? $status : '',
    ];
}

/** Submission document id: one per person per period, which makes duplicates impossible. */
function submission_id(string $personnelId, string $periodId): string
{
    return $personnelId . '__' . $periodId;
}

/** Personnel keyed by id, with lookup names attached. */
function personnel_by_id(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $mun = lookup_map('municipality');
    $team = lookup_map('team');
    $pos = lookup_map('position');
    $cache = [];
    foreach (store()->all('personnel') as $p) {
        $p['municipality'] = $mun[$p['municipality_id'] ?? ''] ?? '';
        $p['team'] = $team[$p['team_id'] ?? ''] ?? '';
        $p['position'] = $pos[$p['position_id'] ?? ''] ?? '';
        $cache[$p['id']] = $p;
    }
    uasort($cache, fn($a, $b) => strnatcasecmp($a['full_name'], $b['full_name']));
    return $cache;
}

function personnel_list(bool $activeOnly = true): array
{
    return array_values(array_filter(personnel_by_id(), fn($p) => !$activeOnly || (int)$p['active'] === 1));
}

function users_by_id(): array
{
    $out = [];
    foreach (store()->all('users') as $u) {
        $out[$u['id']] = $u;
    }
    return $out;
}

/**
 * Encoded submissions (one per IPCR received), with names and computed status.
 * Returns [rows, total]. Pass $limit = null for all rows (exports).
 */
function find_submissions(array $f, string $sort = 'date_desc', ?int $limit = null, int $offset = 0): array
{
    $docs = $f['period_id'] ? store()->all('submissions', ['period_id' => $f['period_id']]) : store()->all('submissions');
    $people = personnel_by_id();
    $periods = [];
    foreach (periods() as $p) {
        $periods[$p['id']] = $p;
    }
    $users = users_by_id();
    $mun = lookup_map('municipality');
    $team = lookup_map('team');
    $pos = lookup_map('position');
    $q = mb_strtolower($f['q']);

    $rows = [];
    foreach ($docs as $s) {
        $pr = $periods[$s['period_id']] ?? null;
        if (!$pr) {
            continue;
        }
        $s['full_name'] = $people[$s['personnel_id']]['full_name'] ?? '(removed)';
        $s['period_label'] = $pr['label'];
        $s['deadline'] = $pr['deadline'];
        $s['municipality'] = $mun[$s['municipality_id'] ?? ''] ?? '';
        $s['team'] = $team[$s['team_id'] ?? ''] ?? '';
        $s['position'] = $pos[$s['position_id'] ?? ''] ?? '';
        $s['encoder'] = $users[$s['encoded_by'] ?? '']['full_name'] ?? '';
        $s['status'] = status_of($s['date_submitted'], $pr['deadline']);
        $s['days_late'] = days_late($s['date_submitted'], $pr['deadline']);

        if ($q !== '' && !str_contains(mb_strtolower($s['full_name'] . ' ' . $s['tracking_no']), $q)) {
            continue;
        }
        foreach (['municipality_id', 'team_id', 'position_id'] as $k) {
            if ($f[$k] && ($s[$k] ?? null) !== $f[$k]) {
                continue 2;
            }
        }
        if ($f['status'] !== '' && $s['status'] !== $f['status']) {
            continue;
        }
        $rows[] = $s;
    }

    $cmp = match ($sort) {
        'date_asc' => fn($a, $b) => [$a['date_submitted'], $a['created_at']] <=> [$b['date_submitted'], $b['created_at']],
        'name'     => fn($a, $b) => strnatcasecmp($a['full_name'], $b['full_name']),
        'encoded'  => fn($a, $b) => $b['created_at'] <=> $a['created_at'],
        default    => fn($a, $b) => [$b['date_submitted'], $b['created_at']] <=> [$a['date_submitted'], $a['created_at']],
    };
    usort($rows, $cmp);
    $total = count($rows);
    if ($limit !== null) {
        $rows = array_slice($rows, $offset, $limit);
    }
    return [$rows, $total];
}

/**
 * Compliance for one rating period: every active personnel in the master list
 * (plus inactive ones who did submit), with On-Time / Late / Pending / Overdue.
 */
function compliance_rows(array $period, array $f = []): array
{
    $subs = [];
    foreach (store()->all('submissions', ['period_id' => $period['id']]) as $s) {
        $subs[$s['personnel_id']] = $s;
    }
    $mun = lookup_map('municipality');
    $team = lookup_map('team');
    $pos = lookup_map('position');
    $q = mb_strtolower($f['q'] ?? '');

    $out = [];
    foreach (personnel_by_id() as $p) {
        $s = $subs[$p['id']] ?? null;
        if ((int)$p['active'] !== 1 && !$s) {
            continue;
        }
        $r = [
            'personnel_id'    => $p['id'],
            'full_name'       => $p['full_name'],
            'active'          => $p['active'],
            'submission_id'   => $s['id'] ?? null,
            'tracking_no'     => $s['tracking_no'] ?? null,
            'date_submitted'  => $s['date_submitted'] ?? null,
            'remarks'         => $s['remarks'] ?? null,
            'municipality_id' => $s['municipality_id'] ?? $p['municipality_id'] ?? null,
            'team_id'         => $s['team_id'] ?? $p['team_id'] ?? null,
            'position_id'     => $s['position_id'] ?? $p['position_id'] ?? null,
        ];
        $r['status'] = status_of($r['date_submitted'], $period['deadline']);
        $r['days_late'] = $r['date_submitted'] ? days_late($r['date_submitted'], $period['deadline']) : 0;
        $r['municipality'] = $mun[$r['municipality_id'] ?? ''] ?? '';
        $r['team'] = $team[$r['team_id'] ?? ''] ?? '';
        $r['position'] = $pos[$r['position_id'] ?? ''] ?? '';
        if ($q !== '' && !str_contains(mb_strtolower($r['full_name'] . ' ' . $r['tracking_no']), $q)) {
            continue;
        }
        foreach (['municipality_id', 'team_id', 'position_id'] as $k) {
            if (!empty($f[$k]) && $r[$k] !== $f[$k]) {
                continue 2;
            }
        }
        if (!empty($f['status']) && $r['status'] !== $f['status']
            && !($f['status'] === NOT_SUBMITTED && !$r['date_submitted'])) {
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
        $g = $g ?? ['name' => $name, 'id' => $r[$key . '_id'] ?? null, 'total' => 0, 'submitted' => 0, 'On-Time' => 0, 'Late' => 0, 'Pending' => 0, 'Overdue' => 0];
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

function find_existing_submission(string $personnelId, string $periodId, ?string $exceptId = null): ?array
{
    $id = submission_id($personnelId, $periodId);
    if ($id === $exceptId) {
        return null;
    }
    $s = store()->get('submissions', $id);
    if ($s) {
        $s['encoder'] = users_by_id()[$s['encoded_by'] ?? '']['full_name'] ?? '';
    }
    return $s;
}

/** A submission in the same period by a different master-list entry with the same name. */
function find_same_name_submission(string $name, string $periodId, ?string $exceptPersonnelId = null): ?array
{
    $name = mb_strtolower(normalize_name($name));
    foreach (personnel_by_id() as $p) {
        if ($p['id'] !== $exceptPersonnelId && mb_strtolower($p['full_name']) === $name
            && ($s = store()->get('submissions', submission_id($p['id'], $periodId)))) {
            return $s + ['full_name' => $p['full_name']];
        }
    }
    return null;
}
