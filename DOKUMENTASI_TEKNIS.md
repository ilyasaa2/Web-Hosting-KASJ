# Dokumentasi Teknis & Catatan Implementasi

Dokumen ini merangkum konfigurasi operasional, daftar layanan, alur kerja sistem dari sisi infrastruktur hingga monitoring, serta catatan verifikasi dan troubleshooting pada VM **Ubuntu Server 22.04 LTS**.

---

## 1. Menjalankan Akses Layanan (SSH Port Forwarding)

VM menggunakan adapter **NAT** di VirtualBox dengan port forwarding SSH pada `127.0.0.1:2222 -> 22`. Akses seluruh layanan web dan monitoring dari **Command Prompt (CMD) Windows** menggunakan **SSH Local Port Forwarding**:

```cmd
ssh -p 2222 -L 10443:127.0.0.1:10000 -L 8081:127.0.0.1:80 -L 9091:127.0.0.1:9090 -L 3001:127.0.0.1:3000 userver@127.0.0.1
```

Biarkan sesi SSH tetap terbuka selama mengakses layanan. Untuk memeriksa status seluruh service di dalam VM:

```bash
sudo systemctl is-active apache2 mariadb webmin bind9 postfix vsftpd prometheus prometheus-node-exporter prometheus-mysqld-exporter grafana-server
```

---

## 2. Daftar Layanan, Port, & Alamat Akses

| Komponen | Layanan / Software | Port di VM | Akses dari Windows / Pengujian |
|---|---|---|---|
| **Panel Hosting** | Webmin `2.680` | `10000` (HTTPS) | `https://127.0.0.1:10443` |
| **DNS Server** | BIND9 (`bind9`) | `53` (TCP/UDP) | Zone `netledger.local` (`dig @127.0.0.1 netledger.local`) |
| **Web Server** | Apache2 + PHP 8 + SSL | `80` (HTTP), `443` (HTTPS) | `http://127.0.0.1:8081/` & `https://netledger.local/` |
| **Endpoint Metrik Web** | PHP Exporter (`/metrics.php`) | `80` | `http://127.0.0.1:8081/metrics.php` |
| **Mail Server (SMTP)** | Postfix `3.6.4` | `25`, `587` | Akun lokal `mailkel5@netledger.local`, cek via `mail` / Webmin *Read User Mail* |
| **Database** | MariaDB `10.6` (InnoDB) | `3306` | Database `kasj_netledger`, user aplikasi `kasj_user` |
| **FTP Server** | vsftpd (`chroot`) | `21`, `40000-40100` | User `ftpkel5` terkunci di `/home/ftpkel5` (`chroot_local_user=YES`) |
| **Monitoring** | Prometheus + Exporters | `9090`, `9100`, `9104` | `http://127.0.0.1:9091/classic/targets` |
| **Visualisasi** | Grafana | `3000` | `http://127.0.0.1:3001` |

---

## 3. Ringkasan Konfigurasi Tiap Komponen

### A. Panel Hosting (Webmin) & Keamanan Firewall
- **Webmin (`https://127.0.0.1:10443`)** berjalan melalui HTTPS untuk mengelola server, Apache2 (*Apache Webserver*), MariaDB (*MySQL Database Server*), BIND9 (*BIND DNS Server*), Postfix (*Postfix Mail Server* & *Read User Mail*), serta file di `/var/www/netledger` (*File Manager*).
- **UFW Firewall** aktif dan hanya membuka port layanan yang digunakan: `22/tcp`, `53`, `80/tcp`, `443/tcp`, `21/tcp`, `40000:40100/tcp`, `25/tcp`, `587/tcp`, `10000/tcp`, `9090/tcp`, dan `3000/tcp`.

### B. DNS Server (`BIND9`)
- Zone master **`netledger.local`** dideklarasikan pada `/etc/bind/named.conf.local` dan file zone `/etc/bind/zones/db.netledger.local`.
- Record yang dikonfigurasi:
  - `NS`: `ns1.netledger.local.`
  - `A`: `@ -> 10.0.2.15`, `ns1 -> 10.0.2.15`, `mail -> 10.0.2.15`
  - `CNAME`: `www -> netledger.local.`
  - `MX`: `@ -> 10 mail.netledger.local.`
  - `TXT` (SPF): `"v=spf1 mx a -all"`

### C. Web Server (Apache2, VirtualHost, SSL) & Aplikasi NetLedger
- VirtualHost `/etc/apache2/sites-available/netledger.conf` melayani domain `netledger.local` dan `www.netledger.local` pada port `80` (HTTP) serta port `443` (HTTPS dengan sertifikat `/etc/ssl/certs/netledger.crt`).
- Aplikasi **NetLedger** (`/var/www/netledger`) mengelola inventaris node server (`nodes`) dan riwayat aktivitas (`service_logs`) pada database MariaDB, mendukung mode terang/gelap, serta mengekspos metrik Prometheus di `/metrics.php`.

### D. Mail Server (`Postfix` SMTP)
- `myhostname = mail.netledger.local` dan `mydestination` mencakup `netledger.local`.
- Pengujian pengiriman email dari `userver@netledger.local` ke `mailkel5@netledger.local` berhasil masuk ke `/var/mail/mailkel5` dengan status log `dsn=2.0.0, status=sent (delivered to mailbox)`.

### E. Database (`MariaDB`)
- Dipilih **MariaDB (InnoDB)** karena terintegrasi langsung dengan modul *MySQL Database Server* di Webmin, mendukung relasi foreign key (`nodes` -> `service_logs`), kompatibel penuh dengan PHP `PDO_MySQL`, dan memiliki `prometheus-mysqld-exporter` resmi.
- User aplikasi `kasj_user` hanya memiliki hak akses terbatas ke database `kasj_netledger.*`.

### F. FTP Server (`vsftpd` dengan Chroot)
- Konfigurasi `/etc/vsftpd.conf` mengaktifkan `local_enable=YES`, `write_enable=YES`, `chroot_local_user=YES`, `allow_writeable_chroot=YES`, dan rentang passive port `40000-40100` (`anonymous_enable=NO`).
- Pengujian upload, listing direktori, download dengan user `ftpkel5`, serta pembatasan akses direktori (`ftp://127.0.0.1/../../etc/passwd` ditolak) berhasil diverifikasi.

### G. Monitoring (`Prometheus` & `Grafana`)
- **Prometheus** melakukan *scrape* setiap 15 detik terhadap 4 target berstatus **UP**: `prometheus` (`:9090`), `node_exporter` (`:9100`), `mariadb_exporter` (`:9104`, `mysql_up 1`), dan `netledger_web_app` (`:80/metrics.php`).
- **Grafana** terhubung ke Prometheus (`http://localhost:9090`) dan menampilkan dashboard **CPU**, **RAM**, **Disk Root (%)**, **Trafik Jaringan VM**, **Status Koneksi MariaDB (`TERHUBUNG`)**, **Aktivitas MariaDB (`threads_connected` & `QPS`)**, dan **Jumlah Node NetLedger per Status**.

---

## 4. Catatan Troubleshooting Selama Konfigurasi

1. **Lock `apt-get` Saat Booting Awal VM**: Menunggu proses latar belakang `unattended-upgrades` selesai sebelum menjalankan instalasi paket agar `/var/lib/apt/lists/lock` tidak bentrok.
2. **Isolasi Bridged Adapter pada Wi-Fi**: Pengujian mode Bridged lewat Wi-Fi mengalami TCP timeout meski ARP terbaca, sehingga dialihkan kembali ke mode **NAT** dengan **SSH Local Port Forwarding (`-L`)**.
3. **Aturan Firewall Bawaan (`iptables INPUT DROP` & UFW Lama)**: VM memiliki aturan firewall lama yang menahan port `80` dan `10000`; diselesaikan dengan `sudo ufw reset` dan membuka hanya port layanan aktif.
4. **Prioritas VirtualHost Apache Lama**: VirtualHost bawaan (`blog.lab.local.conf`, `lab.local.conf`) dinonaktifkan menggunakan `sudo a2dissite` agar `netledger.conf` aktif utama.
5. **Konfigurasi `prometheus-mysqld-exporter` di Ubuntu 22.04**: Menggunakan user MariaDB `exporter` dengan hak minimal (`PROCESS, REPLICATION CLIENT, SELECT`) dan parameter `ARGS="--config.my-cnf=/etc/prometheus/mysqld_exporter.cnf"` pada `/etc/default/prometheus-mysqld-exporter`.
6. **Prefix UI Prometheus Paket Ubuntu**: Versi Prometheus bawaan repositori Ubuntu 22.04 melayani UI pada path `/classic/targets` dan `/classic/graph`.
