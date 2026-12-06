# NetLedger KASJ: Web Hosting Webmin, MariaDB, Prometheus & Grafana

Proyek ini disiapkan untuk tugas mata kuliah **Konfigurasi dan Administrasi Sistem Jaringan (KASJ)**. Aplikasi web yang dibangun adalah **NetLedger**, sistem inventaris node server dan pencatatan log layanan jaringan berbasis **PHP + MariaDB** yang di-host melalui **Webmin** serta dipantau dengan **Prometheus** dan **Grafana**.

## Arsitektur Sistem

1. **Aplikasi Web (`web/`)**: PHP 8.x dengan REST API JSON (`api.php`), antarmuka CRUD inventaris node dan log pemeliharaan (`index.php`), serta endpoint metrik Prometheus (`metrics.php`).
2. **Database (`database/schema_mariadb.sql`)**: **MariaDB (MySQL-compatible)** dengan dua tabel berelasi (`nodes` dan `service_logs`).
3. **Control Panel Hosting**: **Webmin** (port `10000`) untuk mengelola Apache2 VirtualHost (+ SSL port `443`), database MariaDB, DNS BIND9, Mail Server Postfix, file aplikasi, dan firewall UFW.
4. **Layanan Pendukung (DNS, SMTP, FTP)**:
   - **BIND9** (`53`): zone `netledger.local` (`NS`, `A`, `CNAME`, `MX`, `TXT` SPF).
   - **Postfix** (`25`, `587`): mail server lokal untuk domain `netledger.local`.
   - **vsftpd** (`21`, `40000-40100`): FTP server dengan isolasi `chroot` per user.
5. **Monitoring & Visualisasi**:
   - `node_exporter` (port `9100`): metrik CPU, RAM, disk, dan trafik jaringan Linux.
   - `mysqld_exporter` (port `9104`): metrik koneksi aktif, query per detik, dan kesehatan MariaDB.
   - `/metrics.php` (port `80`): metrik aplikasi NetLedger (jumlah node per status dan koneksi database).
   - **Prometheus** (port `9090`): mengambil (*scrape*) seluruh target setiap 15 detik.
   - **Grafana** (port `3000`): menampilkan dashboard terintegrasi (CPU, RAM, Disk, Network, DB, & Node NetLedger) dari file `config/grafana-dashboard-kasj.json`.

## Alasan Pemilihan Database MariaDB

1. **Kompatibilitas Penuh dengan Webmin**: Webmin menyediakan modul bawaan *MariaDB / MySQL Database Server* untuk membuat database, mengatur user/hak akses, mengimpor SQL, dan melakukan backup lewat antarmuka web.
2. **Integrasi Native dengan PHP (LAMP Stack)**: Didukung langsung oleh ekstensi `php-mysql` (`PDO_MySQL`) dengan performa ringan di VM praktikum (1-2 GB RAM).
3. **Ekosistem Monitoring Prometheus yang Matang**: Tersedia `prometheus-mysqld-exporter` resmi sehingga performa query dan koneksi database dapat langsung dipantau di Grafana.
4. **Integritas Data Relasional (ACID & Foreign Key)**: Tabel `service_logs` terhubung ke `nodes` menggunakan foreign key `ON DELETE CASCADE` pada engine InnoDB.

## Struktur Direktori

- `web/` : Source code aplikasi web PHP siap upload ke `/var/www/netledger`.
- `database/schema_mariadb.sql` : Skema database dan data contoh untuk MariaDB.
- `config/prometheus.yml` : Konfigurasi target scrape Prometheus.
- `config/apache-vhost.conf` : Template VirtualHost Apache2 yang dapat dikonfigurasi via Webmin.
- `config/grafana-dashboard-kasj.json` : File dashboard Grafana siap impor.
- `PANDUAN_INSTALASI.md` : Panduan instalasi lengkap dari nol pada VM Ubuntu/Debian Server.
- `DOKUMENTASI_TEKNIS.md` : Ringkasan konfigurasi sistem, daftar endpoint, alur integrasi, dan catatan troubleshooting.

## Akses Cepat Layanan (via SSH Tunnel Windows)

Jalankan perintah SSH tunnel ini di **Command Prompt Windows** (1 baris utuh, biarkan sesi SSH tetap aktif):

```cmd
ssh -p 2222 -L 10443:127.0.0.1:10000 -L 8081:127.0.0.1:80 -L 9091:127.0.0.1:9090 -L 3001:127.0.0.1:3000 userver@127.0.0.1
```

Endpoint yang dapat diakses di browser Windows:
- **Aplikasi Web NetLedger**: `http://127.0.0.1:8081/`
- **Endpoint Metrik Web**: `http://127.0.0.1:8081/metrics.php`
- **Webmin**: `https://127.0.0.1:10443`
- **Prometheus Targets**: `http://127.0.0.1:9091/classic/targets`
- **Grafana**: `http://127.0.0.1:3001`
