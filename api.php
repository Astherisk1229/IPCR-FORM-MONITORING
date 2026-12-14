<?php
// Small JSON endpoint for the encoding form's live duplicate warning.
require __DIR__ . '/includes/bootstrap.php';
header('Content-Type: application/json');
if (!current_user() || !can('encoder')) {
    http_response_code(403);
    echo json_encode(['error' => 'not allowed']);
    exit;
}
$pid = int_param($_GET, 'personnel_id');
$per = int_param($_GET, 'period_id');
$except = int_param($_GET, 'exclude_id');
$out = ['duplicate' => null, 'same_name' => null];
if ($pid && $per) {
    if ($d = find_existing_submission($pid, $per, $except)) {
        $out['duplicate'] = ['id' => (int)$d['id'], 'tracking_no' => $d['tracking_no'], 'date_submitted' => fmt_date($d['date_submitted']), 'encoder' => $d['encoder']];
    } else {
        $st = db()->prepare('SELECT full_name FROM personnel WHERE id = ?');
        $st->execute([$pid]);
        if (($name = $st->fetchColumn()) && ($s = find_same_name_submission($name, $per, $pid))) {
            $out['same_name'] = ['tracking_no' => $s['tracking_no'], 'full_name' => $s['full_name']];
        }
    }
}
echo json_encode($out);
