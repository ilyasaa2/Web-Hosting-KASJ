<?php
/**
 * Endpoint Prometheus Exporter untuk Aplikasi NetLedger (/metrics.php).
 * Prometheus akan melakukan scrape berkala ke endpoint ini untuk membaca
 * metrik aplikasi dan status koneksi database MariaDB.
 */

declare(strict_types=1);

header('Content-Type: text/plain; version=0.0.4; charset=utf-8');

require_once __DIR__ . '/db.php';

$dbUp = 0;
$statusCounts = [
    'online' => 0,
    'maintenance' => 0,
    'offline' => 0,
];
$envCounts = [
    'Produksi' => 0,
    'Lab VM' => 0,
    'Monitoring' => 0,
];
$totalLogs = 0;

try {
    $pdo = get_db_connection();
    $pdo->query('SELECT 1');
    $dbUp = 1;

    $rows = $pdo->query('SELECT status, COUNT(*) AS cnt FROM nodes GROUP BY status')->fetchAll();
    foreach ($rows as $r) {
        $st = (string) $r['status'];
        if (array_key_exists($st, $statusCounts)) {
            $statusCounts[$st] = (int) $r['cnt'];
        }
    }

    $envRows = $pdo->query('SELECT environment, COUNT(*) AS cnt FROM nodes GROUP BY environment')->fetchAll();
    foreach ($envRows as $r) {
        $env = (string) $r['environment'];
        if (array_key_exists($env, $envCounts)) {
            $envCounts[$env] = (int) $r['cnt'];
        }
    }

    $totalLogs = (int) $pdo->query('SELECT COUNT(*) FROM service_logs')->fetchColumn();
} catch (Throwable $e) {
    $dbUp = 0;
}

echo "# HELP netledger_database_up Status koneksi aplikasi NetLedger ke database (1 = terhubung, 0 = gagal).\n";
echo "# TYPE netledger_database_up gauge\n";
echo "netledger_database_up {$dbUp}\n\n";

echo "# HELP netledger_nodes_total Jumlah node terdaftar berdasarkan status operasional.\n";
echo "# TYPE netledger_nodes_total gauge\n";
foreach ($statusCounts as $status => $count) {
    echo "netledger_nodes_total{status=\"{$status}\"} {$count}\n";
}
echo "\n";

echo "# HELP netledger_nodes_by_environment Jumlah node terdaftar berdasarkan lingkungan server.\n";
echo "# TYPE netledger_nodes_by_environment gauge\n";
foreach ($envCounts as $env => $count) {
    echo "netledger_nodes_by_environment{environment=\"{$env}\"} {$count}\n";
}
echo "\n";

echo "# HELP netledger_service_logs_total Total catatan log pemeliharaan dan insiden yang tersimpan.\n";
echo "# TYPE netledger_service_logs_total counter\n";
echo "netledger_service_logs_total {$totalLogs}\n";
