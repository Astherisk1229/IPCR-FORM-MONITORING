<?php
// Fills the database with sample personnel and submissions for trying the system out.
// Usage (from the project folder):  php tools/seed_demo.php
if (PHP_SAPI !== 'cli') {
    exit('Run from the command line.');
}
require __DIR__ . '/../includes/bootstrap.php';

$pdo = db();
if ((int)$pdo->query('SELECT COUNT(*) FROM personnel')->fetchColumn() > 0) {
    exit("Personnel already exist; demo data not added.\n");
}
mt_srand(7);
$first = ['Juan', 'Maria', 'Jose', 'Ana', 'Pedro', 'Rosa', 'Carlo', 'Liza', 'Ramon', 'Grace', 'Noel', 'Joy', 'Mark', 'Cecilia', 'Rey', 'Aileen', 'Dennis', 'Marites', 'Arnel', 'Lorna'];
$last = ['Dela Cruz', 'Santos', 'Reyes', 'Garcia', 'Mendoza', 'Torres', 'Villanueva', 'Ramos', 'Castillo', 'Aquino', 'Bautista', 'Navarro', 'Flores', 'Gonzales', 'Lopez'];
$mun = array_column(lookups('municipality'), 'id');
$team = array_column(lookups('team'), 'id');
$pos = lookups('position');
$ins = $pdo->prepare('INSERT INTO personnel (full_name, municipality_id, team_id, position_id, active, created_at, updated_at) VALUES (?,?,?,?,1,?,?)');
$used = [];
for ($i = 0; $i < 60; $i++) {
    do {
        $name = $last[mt_rand(0, count($last) - 1)] . ', ' . $first[mt_rand(0, count($first) - 1)] . ' ' . chr(65 + mt_rand(0, 25)) . '.';
    } while (isset($used[$name]));
    $used[$name] = true;
    $m = $mun[$i % count($mun)];
    $ins->execute([$name, $m, $team[intdiv($i, 12) % count($team)], $pos[mt_rand(0, count($pos) - 1)]['id'], now(), now()]);
}
$people = $pdo->query('SELECT * FROM personnel')->fetchAll();
$admin = (int)$pdo->query("SELECT id FROM users WHERE username = 'admin'")->fetchColumn();
$sub = $pdo->prepare('INSERT INTO submissions (personnel_id, period_id, municipality_id, team_id, position_id, date_submitted, remarks, encoded_by, updated_by, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
foreach (periods() as $p) {
    $isCurrent = (int)$p['is_current'] === 1;
    foreach ($people as $person) {
        $roll = mt_rand(1, 100);
        if ($isCurrent ? $roll > 55 : $roll > 92) {
            continue; // not submitted
        }
        $base = strtotime(min($p['end_date'], today()));
        $date = date('Y-m-d', $base + mt_rand($isCurrent ? -45 : -20, $isCurrent ? 0 : 25) * 86400);
        if ($date > today()) {
            $date = today();
        }
        $sub->execute([$person['id'], $p['id'], $person['municipality_id'], $person['team_id'], $person['position_id'], $date, null, $admin, $admin, now(), now()]);
        $id = (int)$pdo->lastInsertId();
        $pdo->prepare('UPDATE submissions SET tracking_no = ? WHERE id = ?')->execute([sprintf('IPCR-%s-%05d', substr($date, 0, 4), $id), $id]);
    }
}
echo "Added " . count($people) . " personnel and sample submissions.\n";
