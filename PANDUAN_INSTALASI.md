# Panduan Instalasi & Konfigurasi VM Ubuntu/Debian (Webmin + MariaDB + Prometheus + Grafana)

Panduan ini disusun untuk lingkungan **VM Lokal (VirtualBox / VMware / Proxmox)** menggunakan **Ubuntu Server 22.04 / 24.04 LTS** atau **Debian 12**.

## Spesifikasi VM yang Disarankan

- **OS**: Ubuntu Server 22.04 LTS atau 24.04 LTS (64-bit)
- **RAM**: minimal 2 GB (disarankan 3-4 GB agar Apache, MariaDB, Prometheus, dan Grafana berjalan lancar)
- **Storage**: 20 GB
- **Network Adapter**: Bridged Adapter atau Host-Only + NAT (agar VM mendapat IP lokal seperti `192.168.56.10` yang bisa diakses dari browser host Windows)

---

## Tahap 1: Persiapan Sistem & Instalasi LAMP (Apache2, PHP, MariaDB)

Masuk ke terminal VM (atau via SSH), lalu perbarui paket dan instal Apache2, PHP, serta MariaDB:

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y apache2 mariadb-server php libapache2-mod-php php-mysql php-mbstring php-json curl wget gnupg2 ufw
```

Amankan instalasi awal MariaDB:

```bash
sudo mysql_secure_installation
```

Aktifkan layanan saat boot:

```bash
sudo systemctl enable --now apache2 mariadb
```

---

## Tahap 2: Instalasi Webmin

Tambahkan repositori resmi Webmin menggunakan script setup resmi Webmin, lalu instal:

```bash
curl -o webmin-setup-repo.sh https://raw.githubusercontent.com/webmin/webmin/master/webmin-setup-repo.sh
sudo sh webmin-setup-repo.sh
sudo apt install -y --install-recommends webmin
```

Pastikan Webmin aktif di port `10000`:

```bash
sudo systemctl status webmin
```

Jika firewall UFW diaktifkan, buka port yang diperlukan:

```bash
sudo ufw allow OpenSSH
sudo ufw allow 80/tcp
sudo ufw allow 10000/tcp
sudo ufw allow 9090/tcp
sudo ufw allow 3000/tcp
sudo ufw enable
```

Akses Webmin melalui browser di Windows:
`https://<IP-VM>:10000` (login menggunakan user `root` atau user sudo Ubuntu Anda; terima sertifikat self-signed pada browser).

---

## Tahap 3: Setup Database MariaDB via Webmin (atau CLI)

### Opsi A: Lewat Webmin GUI (Direkomendasikan untuk Demo KASJ)
1. Buka Webmin -> **Servers** -> **MariaDB Database Server** (atau **MySQL Database Server**).
2. Klik **Create a new database** -> beri nama `kasj_netledger` -> **Create**.
3. Masuk ke menu **User Permissions** -> **Create new user**:
   - Username: `kasj_user`
   - Password: `kasj_password_kuat` (sesuaikan dengan `web/config.php`)
   - Hosts: `localhost` dan `127.0.0.1`
   - Permissions: pilih hak akses penuh untuk database `kasj_netledger` (atau melalui **Database Permissions**).
4. Buka database `kasj_netledger` -> klik **Execute SQL** -> unggah atau tempel isi file `database/schema_mariadb.sql`, lalu klik **Execute**.

### Opsi B: Lewat Terminal VM (Jika butuh cepat)
```bash
sudo mariadb -e "CREATE DATABASE IF NOT EXISTS kasj_netledger CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
sudo mariadb -e "CREATE USER IF NOT EXISTS 'kasj_user'@'localhost' IDENTIFIED BY 'kasj_password_kuat';"
sudo mariadb -e "CREATE USER IF NOT EXISTS 'kasj_user'@'127.0.0.1' IDENTIFIED BY 'kasj_password_kuat';"
sudo mariadb -e "GRANT ALL PRIVILEGES ON kasj_netledger.* TO 'kasj_user'@'localhost', 'kasj_user'@'127.0.0.1'; FLUSH PRIVILEGES;"
sudo mariadb kasj_netledger < database/schema_mariadb.sql
```

---

## Tahap 4: Deploy Aplikasi Web NetLedger via Webmin

1. Buka Webmin -> **Tools** -> **File Manager**.
2. Buat folder `/var/www/netledger`.
3. Unggah seluruh isi folder `web/` (`index.php`, `api.php`, `metrics.php`, `config.php`, `db.php`, dan folder `assets/`) ke `/var/www/netledger`.
4. Pastikan file `web/config.php` memiliki `'db_driver' => 'mysql'` serta username/password MariaDB yang sesuai.
5. Atur kepemilikan folder agar bisa dibaca Apache2:
   ```bash
   sudo chown -R www-data:www-data /var/www/netledger
   sudo chmod -R 755 /var/www/netledger
   ```
6. Buat VirtualHost melalui Webmin:
   - Buka **Servers** -> **Apache Webserver** -> **Create virtual host**.
   - **Port**: `80`, **Document Root**: `/var/www/netledger`, **Server Name**: `netledger.local` (atau biarkan default jika diakses lewat IP VM).
   - Atau salin `config/apache-vhost.conf` ke `/etc/apache2/sites-available/netledger.conf`, lalu aktifkan:
     ```bash
     sudo a2dissite 000-default.conf
     sudo a2ensite netledger.conf
     sudo systemctl reload apache2
     ```
7. Uji akses web di browser host Windows: `http://<IP-VM>/` dan uji endpoint metrik di `http://<IP-VM>/metrics.php`.

*(Catatan: Jika ingin akses pakai domain `http://netledger.local`, tambahkan baris `<IP-VM> netledger.local` pada file `C:\Windows\System32\drivers\etc\hosts` di Windows).*

---

## Tahap 5: Instalasi Prometheus & Exporter

### 5.1 Instal Prometheus & Node Exporter
Di Ubuntu/Debian modern, paket tersedia di repositori apt:

```bash
sudo apt install -y prometheus prometheus-node-exporter
```

Verifikasi kedua layanan aktif:

```bash
sudo systemctl enable --now prometheus prometheus-node-exporter
```

### 5.2 Instal MySQLd Exporter (Untuk Memantau MariaDB)
```bash
sudo apt install -y prometheus-mysqld-exporter
```

Buat user khusus monitoring di MariaDB dengan hak akses minimal:

```bash
sudo mariadb -e "CREATE USER IF NOT EXISTS 'exporter'@'localhost' IDENTIFIED BY 'exporter_pass' WITH MAX_USER_CONNECTIONS 3;"
sudo mariadb -e "GRANT PROCESS, REPLICATION CLIENT, SELECT ON *.* TO 'exporter'@'localhost'; FLUSH PRIVILEGES;"
```

Konfigurasikan kredensial pada `/etc/prometheus/mysqld_exporter.cnf` (atau `/etc/.mysqld_exporter.cnf` sesuai unit systemd distro Anda, cek dengan `systemctl cat prometheus-mysqld-exporter`):

```ini
[client]
user=exporter
password=exporter_pass
```

Lalu jalankan exporter:

```bash
sudo systemctl enable --now prometheus-mysqld-exporter
```

### 5.3 Terapkan Konfigurasi `prometheus.yml`
Salin isi `config/prometheus.yml` ke `/etc/prometheus/prometheus.yml`, lalu restart Prometheus:

```bash
sudo systemctl restart prometheus
```

Buka `http://<IP-VM>:9090/targets` untuk memastikan keempat target (`prometheus`, `node_exporter`, `mariadb_exporter`, `netledger_web_app`) berstatus **UP**.

---

## Tahap 6: Instalasi & Konfigurasi Grafana

Tambahkan repositori resmi Grafana APT dan instal:

```bash
sudo mkdir -p /etc/apt/keyrings/
wget -q -O - https://apt.grafana.com/gpg.key | gpg --dearmor | sudo tee /etc/apt/keyrings/grafana.gpg > /dev/null
echo "deb [signed-by=/etc/apt/keyrings/grafana.gpg] https://apt.grafana.com stable main" | sudo tee /etc/apt/sources.list.d/grafana.list
sudo apt update
sudo apt install -y grafana
sudo systemctl enable --now grafana-server
```

1. Buka Grafana di browser: `http://<IP-VM>:3000` (login default: `admin` / `admin`).
2. Masuk ke **Connections** -> **Data sources** -> **Add data source** -> pilih **Prometheus**.
3. Isi URL Prometheus: `http://localhost:9090` -> klik **Save & test**.
4. Masuk ke **Dashboards** -> **New** -> **Import** -> unggah file `config/grafana-dashboard-kasj.json`.
5. Pilih data source Prometheus yang baru dibuat -> klik **Import**.

---

## Checklist Verifikasi Sebelum Presentasi / Pengumpulan

1. **Webmin (`https://<IP-VM>:10000`)**: Tunjukkan modul *Apache Webserver*, *MariaDB Database Server*, dan *System Logs / Systemd Services*.
2. **Aplikasi Web (`http://<IP-VM>/`)**: Demo tambah node baru, ubah status node menjadi `maintenance` atau `offline`, catat log pemeliharaan, dan uji mode terang/gelap.
3. **Database MariaDB**: Tunjukkan di Webmin bahwa data node dan `service_logs` benar-benar tersimpan di database `kasj_netledger`.
4. **Prometheus (`http://<IP-VM>:9090/targets`)**: Tunjukkan seluruh target berstatus **UP** dan jalankan query `netledger_nodes_total`.
5. **Grafana (`http://<IP-VM>:3000`)**: Tunjukkan panel CPU, RAM, trafik jaringan, koneksi MariaDB, serta jumlah node NetLedger berubah secara real-time setelah data diubah di web.
