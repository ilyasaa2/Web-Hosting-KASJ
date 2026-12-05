# Panduan Storytelling & Demo Presentasi KASJ

Dokumen ini disiapkan sebagai alur cerita (storytelling) lengkap dari awal sampai akhir untuk demo tugas **Konfigurasi dan Administrasi Sistem Jaringan (KASJ)**, lengkap dengan daftar URL, perintah persiapan di Windows, dan poin penjelasan saat presentasi.

---

## 1. Persiapan Sebelum Mulai Presentasi (Di Laptop Windows)

1. Nyalakan VM **`Ubuntu-Server-22-04`** di VirtualBox sampai selesai booting.
2. Buka **Command Prompt (CMD)** di Windows, lalu jalankan perintah **SSH Tunnel** ini sebagai **1 baris utuh** (klik ikon Copy di kanan atas kotak kode):

```cmd
ssh -p 2222 -L 10443:127.0.0.1:10000 -L 8081:127.0.0.1:80 -L 9091:127.0.0.1:9090 -L 3001:127.0.0.1:3000 userver@127.0.0.1
```

3. Masukkan password `userver`, lalu **biarkan jendela CMD SSH tersebut tetap terbuka** selama presentasi berlangsung (jika ditutup, akses browser ke port tunnel akan terputus).
4. *(Opsional)* Pastikan seluruh layanan di VM berstatus `active (running)` dengan perintah ini di terminal SSH:

```bash
sudo systemctl is-active apache2 mariadb webmin prometheus prometheus-node-exporter prometheus-mysqld-exporter grafana-server
```

---

## 2. Daftar URL & Akses Penting Saat Demo

| Layanan | URL di Browser Windows | Keterangan / Login |
|---|---|---|
| **Aplikasi Web NetLedger** | `http://127.0.0.1:8081/` | Aplikasi inventaris node & log layanan jaringan (PHP + MariaDB) |
| **Endpoint Metrik Aplikasi** | `http://127.0.0.1:8081/metrics.php` | Output eksposisi Prometheus langsung dari database MariaDB |
| **Webmin Control Panel** | `https://127.0.0.1:10443` | Login dengan user Linux (`userver`). Terima peringatan sertifikat self-signed. |
| **Prometheus Targets** | `http://127.0.0.1:9091/classic/targets` | Menampilkan status `UP` untuk 4 target scraping |
| **Prometheus Query / Graph** | `http://127.0.0.1:9091/classic/graph` | Menguji query PromQL langsung (mis. `netledger_nodes_total`, `mysql_up`) |
| **Grafana Dashboard** | `http://127.0.0.1:3001` | Login `admin`, buka dashboard *Monitoring Server Webmin, MariaDB & NetLedger (KASJ)* |

Informasi Database MariaDB di VM:
- **Database**: `kasj_netledger`
- **Tabel**: `nodes` (daftar host/layanan) dan `service_logs` (riwayat pemeliharaan dengan foreign key ke `nodes`)
- **User Aplikasi Web**: `kasj_user` (`localhost` dan `127.0.0.1`)
- **User Monitoring Prometheus**: `exporter` (`localhost`, hak akses minimal `PROCESS, REPLICATION CLIENT, SELECT`)

---

## 3. Alur Storytelling Presentasi (Dari Awal Sampai Akhir)

### Babak 1: Konsep, Arsitektur, & Persiapan Awal Server
- **Cerita pembuka**: Tugas KASJ ini membangun satu alur sistem utuh mulai dari aplikasi web, penyimpanan database, pengelolaan server berbasis panel web (Webmin), hingga pemantauan performa infrastruktur dan aplikasi secara real-time menggunakan Prometheus dan Grafana.
- **Lingkungan server & persiapan OS**: Berjalan di VM **Ubuntu Server 22.04 LTS** di VirtualBox. Tahap awal dimulai dari pembaruan paket (`apt update && apt upgrade` sambil mempertahankan konfigurasi lokal `smb.conf` yang sudah ada), instalasi LAMP stack (`apache2`, `mariadb-server`, `php`, `php-mysql`), serta pengamanan awal database melalui `mysql_secure_installation` (`unix_socket`, hapus anonymous user, nonaktifkan remote root login, dan hapus database `test`).
- **Akses jaringan**: Menggunakan adapter **NAT** (port forwarding SSH `2222 -> 22`) yang dipadukan dengan **SSH Local Port Forwarding (`-L`)** dari Windows ke VM, sehingga seluruh layanan (`Web`, `Webmin`, `Prometheus`, `Grafana`) dapat diakses aman lewat `127.0.0.1` tanpa bergantung pada konfigurasi router Wi-Fi eksternal.

### Babak 2: Pemilihan Jenis Database & Skema Data
- **Jenis database**: **MariaDB (MySQL-compatible)** dengan storage engine **InnoDB**.
- **Alasan pemilihan MariaDB**:
  1. **Dukungan Native di Webmin**: Webmin memiliki modul bawaan *MariaDB / MySQL Database Server* untuk membuat database, mengatur user/permission, menjalankan SQL, dan backup lewat GUI.
  2. **Integrasi LAMP Stack (PHP)**: Terhubung langsung lewat `PDO_MySQL` dengan penggunaan memori yang ringan pada VM (2 GB RAM).
  3. **Integritas Relasional (ACID & Foreign Key)**: Tabel `service_logs` terhubung ke `nodes` menggunakan foreign key `ON DELETE CASCADE`, sehingga riwayat log tetap konsisten.
  4. **Kesiapan Monitoring**: Tersedia `prometheus-mysqld-exporter` resmi untuk membaca koneksi aktif dan query per detik (QPS) MariaDB di Grafana.

### Babak 3: Hosting Web & Administrasi Melalui Webmin
- Buka **`https://127.0.0.1:10443`** di browser:
  1. Tunjukkan halaman **Dashboard / System Information** (CPU, RAM, Disk, versi Webmin `2.680` di Ubuntu `22.04`).
  2. Tunjukkan **Servers -> Apache Webserver** (VirtualHost `netledger.conf` yang mengarah ke `/var/www/netledger` pada port `80`).
  3. Tunjukkan **Servers -> MariaDB Database Server** -> buka database `kasj_netledger` untuk memperlihatkan tabel `nodes` dan `service_logs` beserta data aslinya.
  4. Tunjukkan **Tools -> File Manager** pada `/var/www/netledger` untuk membuktikan file web (`index.php`, `api.php`, `metrics.php`, `config.php`, `db.php`, `assets/`) berada di server.
- Jelaskan juga keamanan port di VM: firewall **UFW** aktif dalam kondisi bersih dan hanya mengizinkan port `22/tcp` (SSH), `80/tcp` (HTTP), `10000/tcp` (Webmin), `9090/tcp` (Prometheus), dan `3000/tcp` (Grafana).

### Babak 4: Demo Aplikasi Web NetLedger
- Buka **`http://127.0.0.1:8081/`** di browser:
  1. Tunjukkan indikator koneksi hijau di kanan atas: **`MariaDB / MySQL (PDO) (kasj_netledger ...)`** dan ringkasan jumlah node (`Total Node`, `Online`, `Maintenance`, `Offline`) yang dihitung langsung dari database.
  2. Demo fitur **CRUD**: klik **`+ Tambah Node`**, masukkan contoh node baru (misalnya `kasj-web-03`), lalu simpan. Tunjukkan data langsung masuk ke tabel dan jumlah node bertambah.
  3. Demo fitur **Ubah Status / Filter / Log**: ubah status salah satu node atau klik **`Catat Log`** untuk menambahkan catatan di tab **Log Pemeliharaan**.
  4. Tunjukkan tombol **Mode Gelap / Mode Terang** serta desain responsifnya.
  5. Buka tab **Integrasi Prometheus** (atau langsung `http://127.0.0.1:8081/metrics.php`) dan jelaskan bahwa aplikasi PHP ini langsung mengekspor 4 metrik (`netledger_database_up`, `netledger_nodes_total`, `netledger_nodes_by_environment`, `netledger_service_logs_total`) agar bisa dibaca Prometheus.

### Babak 5: Monitoring Real-Time dengan Prometheus & Grafana
- Buka **`http://127.0.0.1:9091/classic/targets`**:
  - Tunjukkan bahwa Prometheus menarik (*scrape*) metrik setiap 15 detik dari 4 target yang semuanya berstatus **`UP`**:
    1. `prometheus` (`localhost:9090/metrics`): kesehatan server Prometheus sendiri.
    2. `node_exporter` (`localhost:9100/metrics`): metrik sistem operasi (CPU, RAM, disk, trafik jaringan).
    3. `mariadb_exporter` (`localhost:9104/metrics`): metrik database MariaDB (koneksi aktif, QPS, status `mysql_up 1`).
    4. `netledger_web_app` (`localhost:80/metrics.php`): metrik bisnis/aplikasi dari NetLedger.
- Buka **`http://127.0.0.1:3001`** (Dashboard Grafana):
  - Tunjukkan panel-panel pada dashboard *Monitoring Server Webmin, MariaDB & NetLedger (KASJ)*:
    - **Status Koneksi MariaDB (NetLedger)**: tampil hijau **`TERHUBUNG`**.
    - **Penggunaan CPU & Memori RAM Server**: gauge real-time dari `node_exporter`.
    - **Jumlah Node Terdaftar per Status**: menampilkan jumlah `online`, `maintenance`, `offline` yang baru saja berubah saat node ditambahkan di web NetLedger.
    - **Trafik Jaringan VM** dan **Aktivitas Database MariaDB** (`threads_connected` & `QPS`).

---

## 4. Tantangan Teknis yang Ditemui & Solusinya (Untuk Sesi Tanya-Jawab)

Jika dosen bertanya kendala apa saja yang sempat ditemui saat konfigurasi dan bagaimana menyelesaikannya, berikut poin nyatanya:

1. **Lock `apt-get` Saat VM Baru Menyala**: Proses `unattended-upgrades` masih berjalan di latar belakang sehingga memicu lock `/var/lib/apt/lists/lock`. Solusinya menunggu proses selesai (tanpa menghapus file lock) baru menjalankan instalasi paket.
2. **Kendala Bridged Adapter di Wi-Fi**: Saat VM dipindah ke Bridged Adapter lewat Wi-Fi, ARP sempat terbaca tetapi paket TCP tetap timeout karena isolasi/driver Wi-Fi. Solusinya kembali ke **NAT** dan mengakses seluruh port secara aman melalui **SSH Local Port Forwarding (`ssh -p 2222 -L ...`)**.
3. **Sisa Aturan Firewall Lama (`iptables INPUT DROP`)**: Pada awal konfigurasi, VM memiliki aturan firewall lama (`policy DROP` dan puluhan rule UFW lama) yang memblokir port `80` dan `10000`. Solusinya melakukan `sudo ufw reset` dan membuka hanya 5 port yang dibutuhkan (`22`, `80`, `10000`, `9090`, `3000`).
4. **Bentrok VirtualHost Apache Bawaan VM**: Situs default lama (`blog.lab.local.conf`, `lab.local.conf`) tampil lebih dulu secara alfabetis ketika diakses lewat IP. Solusinya menonaktifkan VirtualHost lama dengan `sudo a2dissite` dan mengaktifkan `netledger.conf`.
5. **Konfigurasi `prometheus-mysqld-exporter` di Ubuntu 22.04**: Service membutuhkan argumen `--config.my-cnf=/etc/prometheus/mysqld_exporter.cnf` pada `/etc/default/prometheus-mysqld-exporter` serta user MariaDB khusus (`exporter`) dengan hak akses terbatas.
6. **Prefix UI Prometheus Paket Ubuntu**: Pada versi Prometheus di repositori Ubuntu 22.04, halaman target dan grafik berada pada path `/classic/targets` dan `/classic/graph`.
