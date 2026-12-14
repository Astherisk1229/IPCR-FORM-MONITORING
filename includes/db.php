<?php
declare(strict_types=1);

require_once __DIR__ . '/store.php';

/** The app's document store (Firestore or local file), seeded with defaults on first use. */
function store(): Store
{
    static $store = null;
    if ($store !== null) {
        return $store;
    }
    $c = $GLOBALS['config']['db'];
    if ($c['driver'] === 'firestore') {
        if (empty($c['firebase_project'])) {
            throw new RuntimeException('FIREBASE_PROJECT_ID is not set.');
        }
        $store = new FirestoreStore($c['firebase_project'], parse_service_account($c['service_account']), $c['emulator_host']);
    } else {
        $store = new LocalStore($c['local_path']);
    }
    seed_once($store);
    return $store;
}

function parse_service_account(?string $value): ?array
{
    if (!$value) {
        return null;
    }
    $value = trim($value);
    if ($value[0] !== '{' && is_file($value)) {
        $value = (string)file_get_contents($value);
    } elseif ($value[0] !== '{') {
        $value = (string)base64_decode($value, true);
    }
    $sa = json_decode($value, true);
    if (!is_array($sa)) {
        throw new RuntimeException('FIREBASE_SERVICE_ACCOUNT is not valid JSON (paste the whole key file, or its base64).');
    }
    return $sa;
}

function seed_once(Store $s): void
{
    $flag = sys_get_temp_dir() . '/ipcr-seeded-' . md5(json_encode($GLOBALS['config']['db']));
    if (is_file($flag)) {
        return;
    }
    if (!$s->get('meta', 'seed')) {
        try {
            $s->create('meta', ['seeded_at' => now()], 'seed');
        } catch (DuplicateDocument $e) {
            touch($flag);
            return; // another request is seeding
        }
        if (!$s->all('users')) {
            $s->create('users', [
                'username' => 'admin', 'full_name' => 'System Administrator',
                'password_hash' => password_hash((string)$GLOBALS['config']['initial_admin_password'], PASSWORD_DEFAULT),
                'role' => 'admin', 'active' => 1, 'must_change_password' => 1, 'last_login' => null, 'created_at' => now(),
            ]);
        }
        if (!$s->all('lookups')) {
            $seed = [
                'municipality' => ['Koronadal', 'Tampakan', 'Tupi', 'Polomolok', 'Tantangan', 'Banga', 'Surallah', 'Sto. Niño', 'Norala', "T'boli", 'Lake Sebu'],
                'team'         => ['FVT Team 1', 'FVT Team 2', 'FVT Team 3', 'FVT Team 4', 'FVT Team 5'],
                'position'     => ['MARPO', 'ARPO III', 'ARPO II', 'ARPO I', 'Administrative Aide', 'Project Support Staff'],
            ];
            foreach ($seed as $type => $names) {
                foreach ($names as $i => $n) {
                    $s->create('lookups', ['type' => $type, 'name' => $n, 'sort_order' => $i + 1, 'active' => 1]);
                }
            }
        }
        if (!$s->all('periods')) {
            $s->create('periods', ['label' => 'January – June 2026', 'start_date' => '2026-01-01', 'end_date' => '2026-06-30', 'deadline' => '2026-07-15', 'is_current' => 0, 'created_at' => now()]);
            $s->create('periods', ['label' => 'July – December 2026', 'start_date' => '2026-07-01', 'end_date' => '2026-12-31', 'deadline' => '2027-01-15', 'is_current' => 1, 'created_at' => now()]);
        }
    }
    @touch($flag);
}
