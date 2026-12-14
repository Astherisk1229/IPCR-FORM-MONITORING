<?php
declare(strict_types=1);

/** Shared by export.php and report.php: returns [title, subtitle lines, headers, rows, raw rows, period|null]. */
function report_data(string $view, array $get): array
{
    $f = read_filters($get);
    $mun = lookup_map('municipality');
    $team = lookup_map('team');
    $pos = lookup_map('position');
    $desc = [];
    if ($f['q'] !== '') $desc[] = 'Search: "' . $f['q'] . '"';
    if ($f['municipality_id']) $desc[] = 'Municipality: ' . ($mun[$f['municipality_id']] ?? '');
    if ($f['team_id']) $desc[] = 'FVT team: ' . ($team[$f['team_id']] ?? '');
    if ($f['position_id']) $desc[] = 'Position: ' . ($pos[$f['position_id']] ?? '');
    if ($f['status']) $desc[] = 'Status: ' . $f['status'];

    if ($view === 'compliance') {
        $period = ($f['period_id'] ? period($f['period_id']) : null) ?? current_period();
        if (!$period) {
            return ['IPCR Compliance Report', [], [], [], [], null];
        }
        $raw = compliance_rows($period, $f);
        $rows = array_map(fn($r) => [
            $r['full_name'], $r['team'], $r['municipality'], $r['position'], $period['label'],
            $r['date_submitted'] ? fmt_date($r['date_submitted']) : '', $r['tracking_no'] ?? '', $r['status'],
            $r['days_late'] ?: '',
        ], $raw);
        $t = totals($raw);
        $lines = array_merge([
            'Rating period: ' . $period['label'] . ' · Deadline: ' . fmt_date($period['deadline']),
            sprintf('Total %d · Submitted %d (%s%%) · On-Time %d · Late %d · Pending %d · Overdue %d',
                $t['total'], $t['submitted'], $t['pct'], $t['On-Time'], $t['Late'], $t['Pending'], $t['Overdue']),
        ], $desc ? [implode(' · ', $desc)] : []);
        return ['IPCR Compliance Report', $lines,
            ['Name', 'FVT Team', 'Municipality (DARMO)', 'Position', 'Rating Period', 'Date Submitted', 'Tracking No.', 'Status', 'Days Late'],
            $rows, $raw, $period];
    }

    [$raw] = find_submissions($f, (string)($get['sort'] ?? 'date_desc'));
    if ($f['period_id'] && ($p = period($f['period_id']))) {
        array_unshift($desc, 'Rating period: ' . $p['label'] . ' · Deadline: ' . fmt_date($p['deadline']));
    }
    $rows = array_map(fn($r) => [
        $r['tracking_no'], $r['full_name'], $r['team'], $r['municipality'], $r['position'], $r['period_label'],
        fmt_date($r['date_submitted']), $r['status'], $r['days_late'] ?: '', $r['remarks'] ?? '', $r['encoder'] ?? '',
    ], $raw);
    $lines = array_merge($desc, [count($rows) . ' record(s)']);
    return ['IPCR Submissions Log', $lines,
        ['Tracking No.', 'Name', 'FVT Team', 'Municipality (DARMO)', 'Position', 'Rating Period', 'Date Submitted', 'Status', 'Days Late', 'Remarks', 'Encoded By'],
        $rows, $raw, null];
}
