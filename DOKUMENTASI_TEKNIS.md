# Dokumentasi Teknis & Catatan Implementasi

Dokumen ini merangkum konfigurasi operasional, akses layanan, alur kerja sistem dari sisi infrastruktur hingga monitoring, serta catatan penyelesaian kendala selama implementasi pada lingkungan VM **Ubuntu Server 22.04 LTS**.

---

## 1. Menjalankan Akses Layanan (SSH Port Forwarding)

Karena VM menggunakan adapter **NAT** di VirtualBox dengan port forwarding SSH pada `127.0.0.1:2222 -> 22`, seluruh layanan web dan monitoring diakses melalui **SSH Local Port Forwarding** dari **Command Prompt (CMD) Windows**:

```cmd
ssh -p 2222 -L 10443:127.0.0.1:10000 -L 8081:127.0.0.1:80 -L 9091:127.0.0.1:9090 -L 3001:127.0.0.1:3000 userver@127.0.0.1
```

Biarkan sesi terminal SSH tetap aktif selama layanan diakses dari browser host Windows. Untuk memeriksa status seluruh service di dalam VM:

```bash
sudo systemctl is-active apache2 mariadb webmin prometheus prometheus-node-exporter prometheus-mysqld-exporter grafana-server
```

---

## 2. Daftar Endpoint & Layanan Terpasang

| Layanan | Alamat Akses Lokal | Keterangan |
|---|---|---|
| **Aplikasi Web NetLedger** | `http://127.0.0.1:8081/` | Inventaris node server & log pemeliharaan (PHP 8 + MariaDB) |
| **Endpoint Metrik Aplikasi** | `http://127.0.0.1:8081/metrics.php` | Output eksposisi Prometheus langsung dari database MariaDB |
| **Webmin Control Panel** | `https://127.0.0.1:10443` | Administrasi sistem, Apache2, dan MariaDB (login user Linux `userver`) |
| **Prometheus Targets** | `http://127.0.0.1:9091/classic/targets` | Status target scraping (`prometheus`, `node_exporter`, `mariadb_exporter`, `netledger_web_app`) |
| **Prometheus Query / Graph** | `http://127.0.0.1:9091/classic/graph` | Evaluasi query PromQL (`netledger_nodes_total`, `mysql_up`, dll.) |
| **Grafana Dashboard** | `http://127.0.0.1:3001` | Dashboard *Monitoring Server Webmin, MariaDB & NetLedger (KASJ)* |

Ringkasan akun & skema database MariaDB:
- **Database**: `kasj_netledger` (`utf8mb4_unicode_ci`)
- **Tabel**: `nodes` dan `service_logs` (relasi foreign key `ON DELETE CASCADE`)
- **User Aplikasi**: `kasj_user` (`localhost` & `127.0.0.1`)
- **User Exporter**: `exporter` (`localhost`, hak akses minimal `PROCESS, REPLICATION CLIENT, SELECT`)

---

## 3. Ringkasan Implementasi Sistem (End-to-End)

### A. Persiapan Sistem & Jaringan VM
- Sistem berjalan di VM **Ubuntu Server 22.04 LTS** pada VirtualBox dengan pembaruan paket sistem (mempertahankan konfigurasi lokal `smb.conf`), instalasi LAMP (`apache2`, `mariadb-server`, `php`, `php-mysql`), dan pengamanan awal database melalui `mysql_secure_installation` (`unix_socket`, menonaktifkan anonymous user, membatasi login root hanya lokal, dan menghapus database `test`).
- Akses host ke VM menggunakan **NAT + SSH Tunnel (`-L`)** agar koneksi ke seluruh port tetap stabil tanpa bergantung pada jaringan Wi-Fi/router eksternal.

### B. Pemilihan & Perancangan Database (MariaDB)
Database yang digunakan adalah **MariaDB (MySQL-compatible)** dengan engine **InnoDB**:
1. **Dukungan Panel Webmin**: Modul bawaan *MariaDB / MySQL Database Server* memungkinkan manajemen database, hak akses user, eksekusi SQL, dan backup lewat antarmuka web.
2. **Kompatibilitas LAMP Stack**: Terintegrasi langsung dengan PHP melalui `PDO_MySQL` dan ringan pada alokasi RAM VM (2 GB).
3. **Integritas Data Relasional**: Engine InnoDB menjamin transaksi ACID dan konsistensi foreign key antara tabel `nodes` dan `service_logs`.
4. **Dukungan Monitoring**: Tersedia `prometheus-mysqld-exporter` untuk memantau status server database, koneksi aktif, serta query per detik (QPS).

### C. Hosting & Administrasi Melalui Webmin
- **Webmin (`https://127.0.0.1:10443`)** digunakan untuk memantau utilitas sistem (*System Information*), mengelola VirtualHost Apache2 (`netledger.conf` dengan DocumentRoot `/var/www/netledger`), mengelola database `kasj_netledger`, serta memeriksa file aplikasi melalui *File Manager*.
- Firewall **UFW** dikonfigurasi bersih dengan hanya membuka port yang dibutuhkan: `22/tcp`, `80/tcp`, `10000/tcp`, `9090/tcp`, dan `3000/tcp`.

### D. Aplikasi Web NetLedger
- Tersedia pada **`http://127.0.0.1:8081/`**, terhubung langsung ke MariaDB (`kasj_netledger`) untuk operasi tambah, cari/filter, ubah, hapus node server, serta pencatatan log pemeliharaan.
- Mendukung mode terang dan gelap, tata letak responsif, serta mengekspos metrik aplikasi secara langsung melalui `/metrics.php` (`netledger_database_up`, `netledger_nodes_total`, `netledger_nodes_by_environment`, dan `netledger_service_logs_total`).

### E. Monitoring Prometheus & Visualisasi Grafana
- **Prometheus (`:9090` / tunnel `:9091`)** melakukan *scrape* setiap 15 detik terhadap 4 target yang seluruhnya berstatus **UP**:
  1. `prometheus` (`localhost:9090/metrics`)
  2. `node_exporter` (`localhost:9100/metrics`) untuk CPU, RAM, disk, dan trafik jaringan Linux
  3. `mariadb_exporter` (`localhost:9104/metrics`) dengan status `mysql_up 1`
  4. `netledger_web_app` (`localhost:80/metrics.php`) untuk metrik status node dan database dari aplikasi PHP
- **Grafana (`:3000` / tunnel `:3001`)** terhubung ke data source Prometheus (`http://localhost:9090`) dan menampilkan dashboard terpadu (status koneksi MariaDB, penggunaan CPU & RAM, jumlah node terdaftar per status, trafik jaringan VM, serta koneksi & QPS MariaDB). Perubahan data pada web NetLedger langsung terefleksi di panel Grafana.

---

## 4. Catatan Troubleshooting Selama Konfigurasi

1. **Lock `apt-get` Setelah Booting VM**: Layanan `unattended-upgrades` berjalan otomatis di latar belakang sehingga menahan `/var/lib/apt/lists/lock`. Menunggu proses selesai sebelum menjalankan `apt install` menyelesaikan kendala ini tanpa menghapus file lock.
2. **Isolasi Bridged Adapter pada Wi-Fi**: Pengujian mode Bridged melalui adapter Wi-Fi menyebabkan paket TCP timeout meski ARP terbaca. Solusinya beralih ke mode **NAT** disertai **SSH Local Port Forwarding (`-L`)**.
3. **Aturan Firewall Bawaan (`iptables INPUT DROP` & UFW Lama)**: VM memiliki sisa aturan `policy DROP` dan puluhan rule UFW lama yang menahan port `80` dan `10000`. Dilakukan `sudo ufw reset` lalu mengizinkan khusus port `22`, `80`, `10000`, `9090`, dan `3000`.
4. **Prioritas VirtualHost Apache Lama**: Situs bawaan (`blog.lab.local.conf`, `lab.local.conf`) lebih dulu cocok secara alfabetis saat diakses lewat IP. Dinonaktifkan dengan `sudo a2dissite` agar `netledger.conf` menjadi aktif utama.
5. **Konfigurasi `prometheus-mysqld-exporter` di Ubuntu 22.04**: Menggunakan file kredensial `/etc/prometheus/mysqld_exporter.cnf` (`chmod 600`, milik user `prometheus`) yang dipanggil melalui `ARGS="--config.my-cnf=/etc/prometheus/mysqld_exporter.cnf"` pada `/etc/default/prometheus-mysqld-exporter`.
6. **Path UI Prometheus Bawaan Ubuntu 22.04**: Versi paket repositori Ubuntu melayani halaman target dan query di `/classic/targets` dan `/classic/graph`.
