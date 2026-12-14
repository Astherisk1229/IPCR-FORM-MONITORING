<?php
declare(strict_types=1);

/**
 * Document store used by the whole app. Two backends:
 *  - FirestoreStore: Google Cloud Firestore (Firebase) through its REST API. Used in production.
 *  - LocalStore:     a single SQLite file holding JSON documents. For offline use and testing.
 *
 * Documents are plain arrays; every document returned carries its id under 'id'.
 * Filters are equality only: ['field' => value, ...]. Sorting and limits happen in PHP unless
 * a single orderBy is given with no filters (which Firestore serves without extra indexes).
 */
class DuplicateDocument extends RuntimeException
{
}

abstract class Store
{
    /** @var array<string, array> per-request cache of query results */
    protected array $cache = [];

    /**
     * Folder for a cache shared between requests (null = off). Reads are kept on the server's disk
     * and dropped as soon as this app writes to that collection, so most page loads need no
     * database round trip. Entries also expire after SHARED_TTL seconds, which covers edits made
     * outside the app (Firebase console) or by a second server instance.
     */
    protected ?string $sharedDir = null;
    private const SHARED_TTL = 300;

    private function sharedPath(string $col, string $key): string
    {
        return $this->sharedDir . '/' . $col . '.' . md5($key) . '.cache';
    }

    private function sharedGen(string $col): float
    {
        $g = @file_get_contents($this->sharedDir . '/' . $col . '.gen');
        return $g === false ? 0.0 : (float)$g;
    }

    /** Read through the shared cache: $fetch runs only on a miss. */
    private function cached(string $col, string $key, callable $fetch)
    {
        if (array_key_exists($key, $this->cache)) {
            return $this->cache[$key];
        }
        if ($this->sharedDir !== null) {
            $file = $this->sharedPath($col, $key);
            $raw = @file_get_contents($file);
            if ($raw !== false) {
                $hit = @unserialize($raw, ['allowed_classes' => false]);
                if (is_array($hit) && $hit['t'] > $this->sharedGen($col) && $hit['t'] > microtime(true) - self::SHARED_TTL) {
                    return $this->cache[$key] = $hit['v'];
                }
            }
            $started = microtime(true);
            $value = $fetch();
            if (is_dir($this->sharedDir) || @mkdir($this->sharedDir, 0700, true)) {
                $tmp = $file . '.' . getmypid() . '.tmp';
                if (@file_put_contents($tmp, serialize(['t' => $started, 'v' => $value])) !== false) {
                    @rename($tmp, $file);
                }
            }
            return $this->cache[$key] = $value;
        }
        return $this->cache[$key] = $fetch();
    }

    /** After a write: forget this request's results and invalidate the collection's shared entries. */
    private function changed(string $col): void
    {
        $this->cache = [];
        if ($this->sharedDir !== null && (is_dir($this->sharedDir) || @mkdir($this->sharedDir, 0700, true))) {
            @file_put_contents($this->sharedDir . '/' . $col . '.gen', sprintf('%.6F', microtime(true) + 0.000001));
        }
    }

    abstract protected function fetchOne(string $col, string $id): ?array;
    abstract protected function fetchAll(string $col, array $where, ?string $orderBy, string $dir, ?int $limit): array;
    abstract protected function doCreate(string $col, array $data, ?string $id): string;
    abstract protected function doUpdate(string $col, string $id, array $data): void;
    abstract protected function doDelete(string $col, string $id): void;
    abstract protected function doIncrement(string $col, string $id, string $field): int;

    public function get(string $col, ?string $id): ?array
    {
        if ($id === null || $id === '' || !valid_id($id)) {
            return null;
        }
        return $this->cached($col, "get:$col/$id", fn() => $this->fetchOne($col, $id));
    }

    /** All documents of a collection matching equality filters. */
    public function all(string $col, array $where = [], ?string $orderBy = null, string $dir = 'asc', ?int $limit = null): array
    {
        $key = 'all:' . $col . ':' . json_encode([$where, $orderBy, $dir, $limit]);
        return $this->cached($col, $key, fn() => $this->fetchAll($col, $where, $orderBy, $dir, $limit));
    }

    /** Create a document. With $id, fails with DuplicateDocument if it already exists. */
    public function create(string $col, array $data, ?string $id = null): string
    {
        try {
            return $this->doCreate($col, $data, $id);
        } finally {
            $this->changed($col);
        }
    }

    public function update(string $col, string $id, array $data): void
    {
        try {
            $this->doUpdate($col, $id, $data);
        } finally {
            $this->changed($col);
        }
    }

    public function delete(string $col, string $id): void
    {
        try {
            $this->doDelete($col, $id);
        } finally {
            $this->changed($col);
        }
    }

    /** Atomically add 1 to a numeric field (creating the document if needed); returns the new value. */
    public function increment(string $col, string $id, string $field): int
    {
        try {
            return $this->doIncrement($col, $id, $field);
        } finally {
            $this->changed($col);
        }
    }

    public function count(string $col, array $where = []): int
    {
        return count($this->all($col, $where));
    }

    public function first(string $col, array $where): ?array
    {
        return $this->all($col, $where)[0] ?? null;
    }
}

function valid_id(string $id): bool
{
    return (bool)preg_match('/^[A-Za-z0-9_-]{1,100}$/', $id);
}

/* ------------------------------------------------------------------ */

class FirestoreStore extends Store
{
    private string $base;
    private ?string $emulator;

    public function __construct(private string $projectId, private ?array $serviceAccount, ?string $emulatorHost)
    {
        $this->emulator = $emulatorHost ?: null;
        $root = $this->emulator ? 'http://' . $this->emulator : 'https://firestore.googleapis.com';
        $this->base = $root . '/v1/projects/' . rawurlencode($projectId) . '/databases/(default)/documents';
        $this->sharedDir = sys_get_temp_dir() . '/ipcr-cache-' . md5($root . $projectId);
    }

    /** One connection for all calls of a request: saves a TLS handshake per database call. */
    private $curl = null;

    private function docName(string $col, string $id): string
    {
        return 'projects/' . $this->projectId . '/databases/(default)/documents/' . $col . '/' . $id;
    }

    protected function fetchOne(string $col, string $id): ?array
    {
        [$code, $body] = $this->request('GET', "/$col/$id");
        if ($code === 404) {
            return null;
        }
        $this->check($code, $body);
        return self::decodeDoc($body);
    }

    protected function fetchAll(string $col, array $where, ?string $orderBy, string $dir, ?int $limit): array
    {
        $q = ['from' => [['collectionId' => $col]]];
        $filters = [];
        foreach ($where as $field => $value) {
            $filters[] = ['fieldFilter' => ['field' => ['fieldPath' => $field], 'op' => 'EQUAL', 'value' => self::encodeValue($value)]];
        }
        if (count($filters) === 1) {
            $q['where'] = $filters[0];
        } elseif ($filters) {
            $q['where'] = ['compositeFilter' => ['op' => 'AND', 'filters' => $filters]];
        }
        // Ordering together with filters would need a composite index; sort in PHP instead.
        if ($orderBy && !$filters) {
            $q['orderBy'] = [['field' => ['fieldPath' => $orderBy], 'direction' => $dir === 'desc' ? 'DESCENDING' : 'ASCENDING']];
            if ($limit) {
                $q['limit'] = $limit;
            }
        }
        [$code, $body] = $this->request('POST', ':runQuery', ['structuredQuery' => $q]);
        $this->check($code, $body);
        $out = [];
        foreach ($body as $row) {
            if (isset($row['document'])) {
                $out[] = self::decodeDoc($row['document']);
            }
        }
        if ($orderBy && $filters) {
            $out = sort_docs($out, $orderBy, $dir);
            if ($limit) {
                $out = array_slice($out, 0, $limit);
            }
        }
        return $out;
    }

    protected function doCreate(string $col, array $data, ?string $id): string
    {
        $path = "/$col" . ($id !== null ? '?documentId=' . rawurlencode($id) : '');
        [$code, $body] = $this->request('POST', $path, ['fields' => self::encodeFields($data)]);
        if ($code === 409) {
            throw new DuplicateDocument("$col/$id already exists");
        }
        $this->check($code, $body);
        return basename($body['name']);
    }

    protected function doUpdate(string $col, string $id, array $data): void
    {
        $mask = implode('&', array_map(fn($f) => 'updateMask.fieldPaths=' . rawurlencode($f), array_keys($data)));
        [$code, $body] = $this->request('PATCH', "/$col/$id?$mask&currentDocument.exists=true", ['fields' => self::encodeFields($data)]);
        $this->check($code, $body);
    }

    protected function doDelete(string $col, string $id): void
    {
        [$code, $body] = $this->request('DELETE', "/$col/$id");
        if ($code !== 404) {
            $this->check($code, $body);
        }
    }

    protected function doIncrement(string $col, string $id, string $field): int
    {
        [$code, $body] = $this->request('POST', ':commit', ['writes' => [[
            'transform' => [
                'document'        => $this->docName($col, $id),
                'fieldTransforms' => [['fieldPath' => $field, 'increment' => ['integerValue' => '1']]],
            ],
        ]]], true);
        $this->check($code, $body);
        return (int)($body['writeResults'][0]['transformResults'][0]['integerValue'] ?? 0);
    }

    /** @return array{0:int,1:mixed} */
    private function request(string $method, string $path, ?array $json = null, bool $atDatabase = false): array
    {
        $url = $this->base . $path;
        if ($atDatabase) { // :commit lives on the database, not on /documents
            $url = substr($this->base, 0, -strlen('/documents')) . '/documents' . $path;
        }
        $headers = ['Content-Type: application/json'];
        if ($this->emulator) {
            $headers[] = 'Authorization: Bearer owner';
        } else {
            $headers[] = 'Authorization: Bearer ' . $this->accessToken();
        }
        if ($this->curl === null) {
            $this->curl = curl_init();
        } else {
            curl_reset($this->curl);
        }
        $ch = $this->curl;
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_ENCODING       => '',
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        if ($json !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json, JSON_UNESCAPED_UNICODE));
        }
        $raw = curl_exec($ch);
        if ($raw === false) {
            $err = curl_error($ch);
            throw new RuntimeException('Could not reach the database: ' . $err);
        }
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        return [$code, json_decode((string)$raw, true)];
    }

    private function check(int $code, $body): void
    {
        if ($code >= 200 && $code < 300) {
            return;
        }
        $msg = is_array($body) ? ($body['error']['message'] ?? json_encode($body)) : (string)$body;
        if (isset($body[0]['error'])) {
            $msg = $body[0]['error']['message'] ?? $msg;
        }
        throw new RuntimeException("Database error ($code): $msg");
    }

    /** OAuth access token for the service account, cached in the temp folder until it expires. */
    private function accessToken(): string
    {
        $sa = $this->serviceAccount;
        if (!$sa || empty($sa['private_key']) || empty($sa['client_email'])) {
            throw new RuntimeException('Firebase service account is not configured. Set FIREBASE_SERVICE_ACCOUNT.');
        }
        $cacheFile = sys_get_temp_dir() . '/ipcr-fs-token-' . md5($sa['client_email']) . '.json';
        if (is_file($cacheFile)) {
            $c = json_decode((string)file_get_contents($cacheFile), true);
            if (is_array($c) && ($c['exp'] ?? 0) > time() + 60) {
                return $c['token'];
            }
        }
        $now = time();
        $b64 = fn($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $header = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = $b64(json_encode([
            'iss'   => $sa['client_email'],
            'scope' => 'https://www.googleapis.com/auth/datastore',
            'aud'   => 'https://oauth2.googleapis.com/token',
            'iat'   => $now,
            'exp'   => $now + 3600,
        ]));
        $sig = '';
        if (!openssl_sign("$header.$claims", $sig, $sa['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Could not sign with the Firebase service account key.');
        }
        $ch = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_POSTFIELDS     => http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => "$header.$claims." . $b64($sig),
            ]),
        ]);
        $res = json_decode((string)curl_exec($ch), true);
        if (empty($res['access_token'])) {
            throw new RuntimeException('Firebase sign-in failed: ' . ($res['error_description'] ?? $res['error'] ?? 'no response'));
        }
        @file_put_contents($cacheFile, json_encode(['token' => $res['access_token'], 'exp' => $now + (int)$res['expires_in']]), LOCK_EX);
        @chmod($cacheFile, 0600);
        return $res['access_token'];
    }

    private static function encodeFields(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            if ($k !== 'id') {
                $out[$k] = self::encodeValue($v);
            }
        }
        return $out ?: new stdClass();
    }

    private static function encodeValue($v): array
    {
        return match (true) {
            $v === null   => ['nullValue' => null],
            is_bool($v)   => ['booleanValue' => $v],
            is_int($v)    => ['integerValue' => (string)$v],
            is_float($v)  => ['doubleValue' => $v],
            default       => ['stringValue' => (string)$v],
        };
    }

    private static function decodeDoc(array $doc): array
    {
        $out = ['id' => basename($doc['name'])];
        foreach ($doc['fields'] ?? [] as $k => $v) {
            $out[$k] = self::decodeValue($v);
        }
        return $out;
    }

    private static function decodeValue(array $v)
    {
        $type = array_key_first($v);
        return match ($type) {
            'integerValue' => (int)$v[$type],
            'doubleValue'  => (float)$v[$type],
            'booleanValue' => (bool)$v[$type],
            'nullValue'    => null,
            default        => is_scalar($v[$type]) ? $v[$type] : json_encode($v[$type]),
        };
    }
}

/* ------------------------------------------------------------------ */

class LocalStore extends Store
{
    private PDO $pdo;

    public function __construct(string $path)
    {
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        $this->pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->pdo->exec('PRAGMA journal_mode = WAL');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS docs (col TEXT NOT NULL, id TEXT NOT NULL, data TEXT NOT NULL, PRIMARY KEY (col, id))');
    }

    protected function fetchOne(string $col, string $id): ?array
    {
        $st = $this->pdo->prepare('SELECT data FROM docs WHERE col = ? AND id = ?');
        $st->execute([$col, $id]);
        $d = $st->fetchColumn();
        return $d === false ? null : ['id' => $id] + json_decode($d, true);
    }

    protected function fetchAll(string $col, array $where, ?string $orderBy, string $dir, ?int $limit): array
    {
        $st = $this->pdo->prepare('SELECT id, data FROM docs WHERE col = ?');
        $st->execute([$col]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $doc = ['id' => $r['id']] + json_decode($r['data'], true);
            foreach ($where as $k => $v) {
                if (($doc[$k] ?? null) !== $v) {
                    continue 2;
                }
            }
            $out[] = $doc;
        }
        if ($orderBy) {
            $out = sort_docs($out, $orderBy, $dir);
        }
        return $limit ? array_slice($out, 0, $limit) : $out;
    }

    protected function doCreate(string $col, array $data, ?string $id): string
    {
        unset($data['id']);
        $id ??= substr(strtr(base64_encode(random_bytes(15)), '+/', 'AB'), 0, 20);
        try {
            $this->pdo->prepare('INSERT INTO docs (col, id, data) VALUES (?,?,?)')->execute([$col, $id, json_encode($data, JSON_UNESCAPED_UNICODE)]);
        } catch (PDOException $e) {
            throw new DuplicateDocument("$col/$id already exists");
        }
        return $id;
    }

    protected function doUpdate(string $col, string $id, array $data): void
    {
        $cur = $this->fetchOne($col, $id);
        if (!$cur) {
            throw new RuntimeException("$col/$id not found");
        }
        unset($cur['id'], $data['id']);
        $this->pdo->prepare('UPDATE docs SET data = ? WHERE col = ? AND id = ?')
            ->execute([json_encode(array_merge($cur, $data), JSON_UNESCAPED_UNICODE), $col, $id]);
    }

    protected function doDelete(string $col, string $id): void
    {
        $this->pdo->prepare('DELETE FROM docs WHERE col = ? AND id = ?')->execute([$col, $id]);
    }

    protected function doIncrement(string $col, string $id, string $field): int
    {
        $this->pdo->exec('BEGIN IMMEDIATE');
        $cur = $this->fetchOne($col, $id);
        $n = (int)($cur[$field] ?? 0) + 1;
        if ($cur) {
            $this->doUpdate($col, $id, [$field => $n]);
        } else {
            $this->doCreate($col, [$field => $n], $id);
        }
        $this->pdo->exec('COMMIT');
        return $n;
    }
}

function sort_docs(array $docs, string $field, string $dir = 'asc'): array
{
    usort($docs, function ($a, $b) use ($field, $dir) {
        $c = strnatcasecmp((string)($a[$field] ?? ''), (string)($b[$field] ?? ''));
        return $dir === 'desc' ? -$c : $c;
    });
    return $docs;
}
