<?php
/**
 * REST JSON API untuk NetLedger (Inventaris Node & Log Layanan Jaringan).
 * Mendukung operasi CRUD node, pencatatan log pemeliharaan, dan health check database.
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/db.php';

function json_response(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function validate_node_payload(array $data): array
{
    $hostname = trim((string) ($data['hostname'] ?? ''));
    $ip = trim((string) ($data['ip_address'] ?? ''));
    $role = trim((string) ($data['service_role'] ?? ''));
    $env = trim((string) ($data['environment'] ?? 'Lab VM'));
    $status = trim((string) ($data['status'] ?? 'online'));
    $exporter = trim((string) ($data['exporter_target'] ?? 'node_exporter:9100'));
    $notes = trim((string) ($data['notes'] ?? ''));

    $errors = [];
    if ($hostname === '' || !preg_match('/^[a-zA-Z0-9.-]{2,100}$/', $hostname)) {
        $errors[] = 'Hostname wajib diisi (2-100 karakter huruf, angka, titik, atau tanda hubung).';
    }
    if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
        $errors[] = 'Alamat IP harus berupa IPv4 atau IPv6 yang valid (contoh: 192.168.56.10).';
    }
    if ($role === '' || mb_strlen($role) > 120) {
        $errors[] = 'Peran layanan wajib diisi (maksimal 120 karakter).';
    }
    if (!in_array($env, ['Produksi', 'Lab VM', 'Monitoring'], true)) {
        $errors[] = 'Lingkungan tidak valid.';
    }
    if (!in_array($status, ['online', 'maintenance', 'offline'], true)) {
        $errors[] = 'Status node harus online, maintenance, atau offline.';
    }
    if ($exporter === '' || mb_strlen($exporter) > 120) {
        $errors[] = 'Target exporter wajib diisi (contoh: 192.168.56.10:9100).';
    }

    return [
        'errors' => $errors,
        'clean' => [
            'hostname' => $hostname,
            'ip_address' => $ip,
            'service_role' => $role,
            'environment' => $env,
            'status' => $status,
            'exporter_target' => $exporter,
            'notes' => $notes,
        ],
    ];
}

try {
    $pdo = get_db_connection();
    $config = get_app_config();
    $driver = strtolower((string) ($config['db_driver'] ?? 'mysql'));
} catch (Throwable $e) {
    json_response(500, [
        'ok' => false,
        'error' => 'Koneksi database gagal: ' . $e->getMessage(),
    ]);
}

$resource = (string) ($_GET['resource'] ?? 'nodes');
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

try {
    if ($resource === 'health') {
        $version = $driver === 'sqlite'
            ? (string) $pdo->query('SELECT sqlite_version()')->fetchColumn()
            : (string) $pdo->query('SELECT VERSION()')->fetchColumn();

        json_response(200, [
            'ok' => true,
            'driver' => $driver === 'sqlite' ? 'SQLite (Mode Preview Lokal)' : 'MariaDB / MySQL (PDO)',
            'db_version' => $version,
            'database_name' => $driver === 'sqlite' ? basename($config['sqlite']['path']) : $config['mysql']['dbname'],
        ]);
    }

    if ($resource === 'nodes') {
        if ($method === 'GET') {
            $search = trim((string) ($_GET['q'] ?? ''));
            $status = trim((string) ($_GET['status'] ?? ''));
            $env = trim((string) ($_GET['env'] ?? ''));

            $where = [];
            $params = [];

            if ($search !== '') {
                $where[] = '(hostname LIKE :q1 OR ip_address LIKE :q2 OR service_role LIKE :q3)';
                $like = '%' . $search . '%';
                $params[':q1'] = $like;
                $params[':q2'] = $like;
                $params[':q3'] = $like;
            }
            if ($status !== '' && in_array($status, ['online', 'maintenance', 'offline'], true)) {
                $where[] = 'status = :status';
                $params[':status'] = $status;
            }
            if ($env !== '' && in_array($env, ['Produksi', 'Lab VM', 'Monitoring'], true)) {
                $where[] = 'environment = :env';
                $params[':env'] = $env;
            }

            $sql = 'SELECT id, hostname, ip_address, service_role, environment, status, exporter_target, notes, created_at, updated_at FROM nodes';
            if ($where) {
                $sql .= ' WHERE ' . implode(' AND ', $where);
            }
            $sql .= ' ORDER BY id DESC';

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $nodes = $stmt->fetchAll();

            $summaryRows = $pdo->query('SELECT status, COUNT(*) AS total FROM nodes GROUP BY status')->fetchAll();
            $counts = ['total' => 0, 'online' => 0, 'maintenance' => 0, 'offline' => 0];
            foreach ($summaryRows as $row) {
                $st = (string) $row['status'];
                $cnt = (int) $row['total'];
                if (isset($counts[$st])) {
                    $counts[$st] = $cnt;
                }
                $counts['total'] += $cnt;
            }

            json_response(200, [
                'ok' => true,
                'nodes' => $nodes,
                'summary' => $counts,
            ]);
        }

        if ($method === 'POST') {
            $body = read_json_body();
            $validated = validate_node_payload($body);
            if ($validated['errors']) {
                json_response(422, ['ok' => false, 'error' => implode(' ', $validated['errors'])]);
            }
            $c = $validated['clean'];
            $stmt = $pdo->prepare(
                'INSERT INTO nodes (hostname, ip_address, service_role, environment, status, exporter_target, notes)
                 VALUES (:hostname, :ip_address, :service_role, :environment, :status, :exporter_target, :notes)'
            );
            $stmt->execute($c);
            $newId = (int) $pdo->lastInsertId();

            json_response(201, ['ok' => true, 'id' => $newId, 'message' => 'Node berhasil ditambahkan ke database.']);
        }

        if ($method === 'PUT') {
            $body = read_json_body();
            $id = (int) ($body['id'] ?? 0);
            if ($id <= 0) {
                json_response(400, ['ok' => false, 'error' => 'ID node tidak valid.']);
            }
            $validated = validate_node_payload($body);
            if ($validated['errors']) {
                json_response(422, ['ok' => false, 'error' => implode(' ', $validated['errors'])]);
            }
            $c = $validated['clean'];
            $c['id'] = $id;
            $c['updated_at'] = date('Y-m-d H:i:s');

            $stmt = $pdo->prepare(
                'UPDATE nodes
                 SET hostname = :hostname,
                     ip_address = :ip_address,
                     service_role = :service_role,
                     environment = :environment,
                     status = :status,
                     exporter_target = :exporter_target,
                     notes = :notes,
                     updated_at = :updated_at
                 WHERE id = :id'
            );
            $stmt->execute($c);

            if ($stmt->rowCount() === 0) {
                $exists = $pdo->prepare('SELECT id FROM nodes WHERE id = ?');
                $exists->execute([$id]);
                if (!$exists->fetch()) {
                    json_response(404, ['ok' => false, 'error' => 'Node tidak ditemukan.']);
                }
            }

            json_response(200, ['ok' => true, 'message' => 'Data node berhasil diperbarui.']);
        }

        if ($method === 'DELETE') {
            $id = (int) ($_GET['id'] ?? 0);
            if ($id <= 0) {
                $body = read_json_body();
                $id = (int) ($body['id'] ?? 0);
            }
            if ($id <= 0) {
                json_response(400, ['ok' => false, 'error' => 'ID node wajib disertakan untuk penghapusan.']);
            }

            $stmt = $pdo->prepare('DELETE FROM nodes WHERE id = ?');
            $stmt->execute([$id]);
            if ($stmt->rowCount() === 0) {
                json_response(404, ['ok' => false, 'error' => 'Node tidak ditemukan atau sudah dihapus.']);
            }
            json_response(200, ['ok' => true, 'message' => 'Node dan riwayat log terkait berhasil dihapus.']);
        }

        json_response(405, ['ok' => false, 'error' => 'Metode HTTP tidak didukung untuk resource nodes.']);
    }

    if ($resource === 'logs') {
        if ($method === 'GET') {
            $nodeId = (int) ($_GET['node_id'] ?? 0);
            $category = trim((string) ($_GET['category'] ?? ''));

            $where = [];
            $params = [];
            if ($nodeId > 0) {
                $where[] = 'l.node_id = :node_id';
                $params[':node_id'] = $nodeId;
            }
            if ($category !== '' && in_array($category, ['Konfigurasi', 'Update', 'Monitoring', 'Insiden'], true)) {
                $where[] = 'l.category = :category';
                $params[':category'] = $category;
            }

            $sql = 'SELECT l.id, l.node_id, n.hostname, n.ip_address, l.category, l.summary, l.operator_name, l.logged_at
                    FROM service_logs l
                    INNER JOIN nodes n ON n.id = l.node_id';
            if ($where) {
                $sql .= ' WHERE ' . implode(' AND ', $where);
            }
            $sql .= ' ORDER BY l.id DESC LIMIT 100';

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            json_response(200, ['ok' => true, 'logs' => $stmt->fetchAll()]);
        }

        if ($method === 'POST') {
            $body = read_json_body();
            $nodeId = (int) ($body['node_id'] ?? 0);
            $category = trim((string) ($body['category'] ?? 'Konfigurasi'));
            $summary = trim((string) ($body['summary'] ?? ''));
            $operator = trim((string) ($body['operator_name'] ?? ''));

            $errors = [];
            if ($nodeId <= 0) {
                $errors[] = 'Pilih node tujuan terlebih dahulu.';
            }
            if (!in_array($category, ['Konfigurasi', 'Update', 'Monitoring', 'Insiden'], true)) {
                $errors[] = 'Kategori log tidak valid.';
            }
            if ($summary === '' || mb_strlen($summary) > 255) {
                $errors[] = 'Ringkasan aktivitas wajib diisi (maksimal 255 karakter).';
            }
            if ($operator === '' || mb_strlen($operator) > 80) {
                $errors[] = 'Nama operator wajib diisi (maksimal 80 karakter).';
            }
            if ($errors) {
                json_response(422, ['ok' => false, 'error' => implode(' ', $errors)]);
            }

            $checkNode = $pdo->prepare('SELECT id FROM nodes WHERE id = ?');
            $checkNode->execute([$nodeId]);
            if (!$checkNode->fetch()) {
                json_response(404, ['ok' => false, 'error' => 'Node yang dipilih tidak ditemukan di database.']);
            }

            $stmt = $pdo->prepare(
                'INSERT INTO service_logs (node_id, category, summary, operator_name) VALUES (?, ?, ?, ?)'
            );
            $stmt->execute([$nodeId, $category, $summary, $operator]);

            json_response(201, ['ok' => true, 'id' => (int) $pdo->lastInsertId(), 'message' => 'Log pemeliharaan berhasil disimpan.']);
        }

        json_response(405, ['ok' => false, 'error' => 'Metode HTTP tidak didukung untuk resource logs.']);
    }

    json_response(404, ['ok' => false, 'error' => 'Resource API tidak dikenal.']);
} catch (PDOException $e) {
    if (str_contains($e->getMessage(), 'UNIQUE') || $e->getCode() === '23000') {
        json_response(409, ['ok' => false, 'error' => 'Hostname sudah terdaftar. Gunakan hostname yang unik.']);
    }
    json_response(500, ['ok' => false, 'error' => 'Kesalahan database: ' . $e->getMessage()]);
}
