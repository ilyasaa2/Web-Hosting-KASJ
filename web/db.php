<?php
/**
 * Helper koneksi database PDO untuk MariaDB (utama) dan SQLite (preview lokal).
 */

declare(strict_types=1);

function get_app_config(): array
{
    static $config = null;
    if ($config === null) {
        $config = require __DIR__ . '/config.php';
    }
    return $config;
}

function get_db_connection(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = get_app_config();
    $driver = strtolower((string) ($config['db_driver'] ?? 'mysql'));

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    if ($driver === 'sqlite') {
        $dbPath = $config['sqlite']['path'];
        $dir = dirname($dbPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $pdo = new PDO('sqlite:' . $dbPath, null, null, $options);
        $pdo->exec('PRAGMA foreign_keys = ON;');
        ensure_sqlite_schema($pdo);
        return $pdo;
    }

    $mysql = $config['mysql'];
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $mysql['host'],
        $mysql['port'],
        $mysql['dbname'],
        $mysql['charset']
    );

    $pdo = new PDO($dsn, $mysql['username'], $mysql['password'], $options);
    return $pdo;
}

/**
 * Inisialisasi otomatis tabel & data contoh saat berjalan dalam mode preview SQLite.
 */
function ensure_sqlite_schema(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS nodes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            hostname TEXT NOT NULL UNIQUE,
            ip_address TEXT NOT NULL,
            service_role TEXT NOT NULL,
            environment TEXT NOT NULL DEFAULT 'Lab VM',
            status TEXT NOT NULL DEFAULT 'online',
            exporter_target TEXT NOT NULL DEFAULT 'node_exporter:9100',
            notes TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS service_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            node_id INTEGER NOT NULL,
            category TEXT NOT NULL DEFAULT 'Konfigurasi',
            summary TEXT NOT NULL,
            operator_name TEXT NOT NULL,
            logged_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (node_id) REFERENCES nodes(id) ON DELETE CASCADE
        )"
    );

    $count = (int) $pdo->query('SELECT COUNT(*) FROM nodes')->fetchColumn();
    if ($count === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO nodes (hostname, ip_address, service_role, environment, status, exporter_target, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $seedNodes = [
            ['kasj-web-01', '192.168.56.10', 'Apache2 + PHP 8.2 + Webmin', 'Produksi', 'online', '192.168.56.10:9100', 'Host utama aplikasi web NetLedger dan panel Webmin pada port 10000.'],
            ['kasj-db-01', '192.168.56.10', 'MariaDB Server 10.11', 'Produksi', 'online', '192.168.56.10:9104', 'Database relasional MariaDB dipantau melalui mysqld_exporter.'],
            ['kasj-mon-01', '192.168.56.10', 'Prometheus + Grafana', 'Monitoring', 'online', '192.168.56.10:9090', 'Pengumpul metrik time-series dan visualisasi dashboard.'],
            ['kasj-gateway-lab', '192.168.56.2', 'Router / Firewall Uji', 'Lab VM', 'maintenance', '192.168.56.2:9100', 'Simulasi pengujian aturan UFW dan port forwarding.'],
        ];
        foreach ($seedNodes as $row) {
            $stmt->execute($row);
        }

        $logStmt = $pdo->prepare(
            'INSERT INTO service_logs (node_id, category, summary, operator_name) VALUES (?, ?, ?, ?)'
        );
        $logStmt->execute([1, 'Konfigurasi', 'Inisialisasi VirtualHost Apache2 dan registrasi host di Webmin.', 'Admin Lab']);
        $logStmt->execute([3, 'Monitoring', 'Aktivasi scrape target node_exporter dan mysqld_exporter di prometheus.yml.', 'Admin Lab']);
    }
}
