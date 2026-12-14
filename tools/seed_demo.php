<?php
// Fills an empty database with sample personnel and submissions for trying the system out.
// Usage (from the project folder):  php tools/seed_demo.php
if (PHP_SAPI !== 'cli') {
    exit('Run from the command line.');
}
require __DIR__ . '/../includes/bootstrap.php';

$s = store();
if ($s->all('personnel')) {
    exit("Personnel already exist; demo data not added.\n");
}
mt_srand(7);
$first = ['Juan', 'Maria', 'Jose', 'Ana', 'Pedro', 'Rosa', 'Carlo', 'Liza', 'Ramon', 'Grace', 'Noel', 'Joy', 'Mark', 'Cecilia', 'Rey', 'Aileen', 'Dennis', 'Marites', 'Arnel', 'Lorna'];
$last = ['Dela Cruz', 'Santos', 'Reyes', 'Garcia', 'Mendoza', 'Torres', 'Villanueva', 'Ramos', 'Castillo', 'Aquino', 'Bautista', 'Navarro', 'Flores', 'Gonzales', 'Lopez'];
$mun = array_column(lookups('municipality'), 'id');
$team = array_column(lookups('team'), 'id');
$pos = array_column(lookups('position'), 'id');
$admin = $s->first('users', ['username' => 'admin'])['id'] ?? null;
$used = [];
$people = [];
for ($i = 0; $i < 60; $i++) {
    do {
        $name = $last[mt_rand(0, count($last) - 1)] . ', ' . $first[mt_rand(0, count($first) - 1)] . ' ' . chr(65 + mt_rand(0, 25)) . '.';
    } while (isset($used[$name]));
    $used[$name] = true;
    $p = ['full_name' => $name, 'municipality_id' => $mun[$i % count($mun)], 'team_id' => $team[intdiv($i, 12) % count($team)],
        'position_id' => $pos[mt_rand(0, count($pos) - 1)], 'active' => 1, 'created_at' => now(), 'updated_at' => now()];
    $p['id'] = $s->create('personnel', $p);
    $people[] = $p;
}
$n = 0;
foreach (periods() as $pr) {
    $isCurrent = (int)$pr['is_current'] === 1;
    foreach ($people as $person) {
        if (mt_rand(1, 100) > ($isCurrent ? 55 : 92)) {
            continue; // not submitted
        }
        $base = strtotime(min($pr['end_date'], today()));
        $date = min(today(), date('Y-m-d', $base + mt_rand($isCurrent ? -45 : -20, $isCurrent ? 0 : 25) * 86400));
        $seq = $s->increment('counters', 'submissions', 'value');
        $s->create('submissions', [
            'personnel_id' => $person['id'], 'period_id' => $pr['id'], 'municipality_id' => $person['municipality_id'],
            'team_id' => $person['team_id'], 'position_id' => $person['position_id'], 'date_submitted' => $date, 'remarks' => null,
            'tracking_no' => sprintf('IPCR-%s-%05d', substr($date, 0, 4), $seq),
            'encoded_by' => $admin, 'updated_by' => $admin, 'created_at' => now(), 'updated_at' => now(),
        ], submission_id($person['id'], $pr['id']));
        $n++;
    }
}
echo "Added " . count($people) . " personnel and $n sample submissions.\n";
