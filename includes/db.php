<?php
declare(strict_types=1);

/** Shared PDO connection. Creates the schema and default data on first use. */
function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    $c = $GLOBALS['config']['db'];
    $opts = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    if ($c['driver'] === 'mysql') {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], $c['port'], $c['name']);
        $pdo = new PDO($dsn, $c['user'], $c['pass'], $opts);
    } else {
        $dir = dirname($c['sqlite_path']);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $pdo = new PDO('sqlite:' . $c['sqlite_path'], null, null, $opts);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = WAL');
    }
    migrate($pdo);
    return $pdo;
}

function db_driver(): string
{
    return $GLOBALS['config']['db']['driver'] === 'mysql' ? 'mysql' : 'sqlite';
}

function migrate(PDO $pdo): void
{
    $mysql = db_driver() === 'mysql';
    $pk  = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $str = $mysql ? 'VARCHAR(191)' : 'TEXT';
    $txt = 'TEXT';
    $int = $mysql ? 'INT' : 'INTEGER';
    $tail = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';

    $tables = [
        "users" => "id $pk, username $str NOT NULL UNIQUE, full_name $str NOT NULL,
            password_hash $str NOT NULL, role $str NOT NULL DEFAULT 'encoder',
            active $int NOT NULL DEFAULT 1, must_change_password $int NOT NULL DEFAULT 0,
            last_login $str NULL, created_at $str NOT NULL",
        "lookups" => "id $pk, type $str NOT NULL, name $str NOT NULL,
            sort_order $int NOT NULL DEFAULT 0, active $int NOT NULL DEFAULT 1,
            UNIQUE (type, name)",
        "periods" => "id $pk, label $str NOT NULL UNIQUE, start_date $str NOT NULL, end_date $str NOT NULL,
            deadline $str NOT NULL, is_current $int NOT NULL DEFAULT 0, created_at $str NOT NULL",
        "personnel" => "id $pk, full_name $str NOT NULL, municipality_id $int NULL, team_id $int NULL,
            position_id $int NULL, active $int NOT NULL DEFAULT 1, created_at $str NOT NULL, updated_at $str NOT NULL",
        "submissions" => "id $pk, tracking_no $str NULL UNIQUE, personnel_id $int NOT NULL, period_id $int NOT NULL,
            municipality_id $int NULL, team_id $int NULL, position_id $int NULL,
            date_submitted $str NOT NULL, remarks $txt NULL,
            encoded_by $int NULL, updated_by $int NULL, created_at $str NOT NULL, updated_at $str NOT NULL,
            UNIQUE (personnel_id, period_id)",
        "activity_log" => "id $pk, user_id $int NULL, action $str NOT NULL, entity $str NOT NULL,
            entity_id $int NULL, details $txt NULL, created_at $str NOT NULL",
    ];
    foreach ($tables as $name => $cols) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS $name ($cols)$tail");
    }

    // Seed defaults once.
    if ((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
        $now = date('Y-m-d H:i:s');
        $st = $pdo->prepare('INSERT INTO users (username, full_name, password_hash, role, active, must_change_password, created_at) VALUES (?,?,?,?,1,1,?)');
        $st->execute(['admin', 'System Administrator', password_hash('admin123', PASSWORD_DEFAULT), 'admin', $now]);

        $seed = [
            'municipality' => ['Koronadal', 'Tampakan', 'Tupi', 'Polomolok', 'Tantangan', 'Banga', 'Surallah', 'Sto. Niño', 'Norala', "T'boli", 'Lake Sebu'],
            'team'         => ['FVT Team 1', 'FVT Team 2', 'FVT Team 3', 'FVT Team 4', 'FVT Team 5'],
            'position'     => ['MARPO', 'ARPO III', 'ARPO II', 'ARPO I', 'Administrative Aide', 'Project Support Staff'],
        ];
        $st = $pdo->prepare('INSERT INTO lookups (type, name, sort_order) VALUES (?,?,?)');
        foreach ($seed as $type => $names) {
            foreach ($names as $i => $n) {
                $st->execute([$type, $n, $i + 1]);
            }
        }

        $st = $pdo->prepare('INSERT INTO periods (label, start_date, end_date, deadline, is_current, created_at) VALUES (?,?,?,?,?,?)');
        $st->execute(['January – June 2026', '2026-01-01', '2026-06-30', '2026-07-15', 0, $now]);
        $st->execute(['July – December 2026', '2026-07-01', '2026-12-31', '2027-01-15', 1, $now]);
    }
}
