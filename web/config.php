<?php
/**
 * Konfigurasi Database NetLedger (KASJ).
 *
 * Untuk server VM Ubuntu/Debian dengan Webmin + MariaDB:
 * pastikan DB_DRIVER bernilai 'mysql' dan sesuaikan kredensial MariaDB.
 *
 * Untuk preview lokal cepat di Windows tanpa instalasi MariaDB,
 * ubah DB_DRIVER ke 'sqlite' (atau set environment variable DB_DRIVER=sqlite).
 */

return [
    'db_driver' => getenv('DB_DRIVER') ?: 'mysql',
    'mysql' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => getenv('DB_PORT') ?: '3306',
        'dbname' => getenv('DB_NAME') ?: 'kasj_netledger',
        'username' => getenv('DB_USER') ?: 'kasj_user',
        'password' => getenv('DB_PASS') ?: 'kasj_password_kuat',
        'charset' => 'utf8mb4',
    ],
    'sqlite' => [
        'path' => __DIR__ . '/data/netledger_preview.sqlite',
    ],
];
