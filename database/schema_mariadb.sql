-- Skema Database MariaDB / MySQL untuk NetLedger (Tugas KASJ)
-- Dapat diimpor langsung melalui Webmin -> Servers -> MariaDB Database Server -> Execute SQL

CREATE DATABASE IF NOT EXISTS `kasj_netledger`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `kasj_netledger`;

-- Tabel utama inventaris node server & layanan jaringan
CREATE TABLE IF NOT EXISTS `nodes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `hostname` VARCHAR(100) NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `service_role` VARCHAR(120) NOT NULL,
  `environment` ENUM('Produksi', 'Lab VM', 'Monitoring') NOT NULL DEFAULT 'Lab VM',
  `status` ENUM('online', 'maintenance', 'offline') NOT NULL DEFAULT 'online',
  `exporter_target` VARCHAR(120) NOT NULL DEFAULT 'node_exporter:9100',
  `notes` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_hostname` (`hostname`),
  KEY `idx_status` (`status`),
  KEY `idx_environment` (`environment`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabel riwayat pemeliharaan, perubahan konfigurasi, dan insiden
CREATE TABLE IF NOT EXISTS `service_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `node_id` INT UNSIGNED NOT NULL,
  `category` ENUM('Konfigurasi', 'Update', 'Monitoring', 'Insiden') NOT NULL DEFAULT 'Konfigurasi',
  `summary` VARCHAR(255) NOT NULL,
  `operator_name` VARCHAR(80) NOT NULL,
  `logged_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_node_id` (`node_id`),
  KEY `idx_logged_at` (`logged_at`),
  CONSTRAINT `fk_service_logs_node`
    FOREIGN KEY (`node_id`) REFERENCES `nodes` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Contoh data awal untuk lingkungan lab VM KASJ
INSERT INTO `nodes` (`hostname`, `ip_address`, `service_role`, `environment`, `status`, `exporter_target`, `notes`) VALUES
  ('kasj-web-01', '192.168.56.10', 'Apache2 + PHP 8.2 + Webmin', 'Produksi', 'online', '192.168.56.10:9100', 'Host utama aplikasi web NetLedger dan panel Webmin pada port 10000.'),
  ('kasj-db-01', '192.168.56.10', 'MariaDB Server 10.11', 'Produksi', 'online', '192.168.56.10:9104', 'Database relasional MariaDB dipantau melalui mysqld_exporter.'),
  ('kasj-mon-01', '192.168.56.10', 'Prometheus + Grafana', 'Monitoring', 'online', '192.168.56.10:9090', 'Pengumpul metrik time-series dan visualisasi dashboard.'),
  ('kasj-gateway-lab', '192.168.56.2', 'Router / Firewall Uji', 'Lab VM', 'maintenance', '192.168.56.2:9100', 'Simulasi pengujian aturan UFW dan port forwarding.')
ON DUPLICATE KEY UPDATE
  `ip_address` = VALUES(`ip_address`),
  `service_role` = VALUES(`service_role`),
  `status` = VALUES(`status`);

INSERT INTO `service_logs` (`node_id`, `category`, `summary`, `operator_name`)
SELECT `id`, 'Konfigurasi', 'Inisialisasi VirtualHost Apache2 dan registrasi host di Webmin.', 'Admin Lab'
FROM `nodes` WHERE `hostname` = 'kasj-web-01'
LIMIT 1;

INSERT INTO `service_logs` (`node_id`, `category`, `summary`, `operator_name`)
SELECT `id`, 'Monitoring', 'Aktivasi scrape target node_exporter dan mysqld_exporter di prometheus.yml.', 'Admin Lab'
FROM `nodes` WHERE `hostname` = 'kasj-mon-01'
LIMIT 1;
