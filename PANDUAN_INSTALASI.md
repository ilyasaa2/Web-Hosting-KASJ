# Panduan Instalasi & Konfigurasi VM Ubuntu/Debian (Webmin + LAMP + DNS + SMTP + FTP + Prometheus + Grafana)

Panduan ini disusun untuk lingkungan **VM Lokal (VirtualBox / VMware / Proxmox)** menggunakan **Ubuntu Server 22.04 / 24.04 LTS** atau **Debian 12**.

## Spesifikasi VM & Jaringan yang Disarankan

- **OS**: Ubuntu Server 22.04 LTS atau 24.04 LTS (64-bit)
- **RAM**: minimal 2 GB (disarankan 3-4 GB agar Apache, MariaDB, Webmin, BIND9, Postfix, vsftpd, Prometheus, dan Grafana berjalan lancar)
- **Storage**: 20 GB
- **Network Adapter**: **NAT** (dengan Port Forwarding SSH `127.0.0.1:2222 -> 22`) ditambah **SSH Local Port Forwarding (`-L`)** dari Windows agar seluruh port layanan dapat diakses stabil lewat `127.0.0.1` tanpa bergantung pada konfigurasi router Wi-Fi eksternal.

Perintah SSH Tunnel dari **Command Prompt (CMD) Windows** ke VM:

```cmd
ssh -p 2222 -L 10443:127.0.0.1:10000 -L 8081:127.0.0.1:80 -L 9091:127.0.0.1:9090 -L 3001:127.0.0.1:3000 userver@127.0.0.1
```

---

## Tahap 1: Persiapan Sistem & Instalasi LAMP (Apache2, PHP, MariaDB)

Masuk ke terminal VM (atau via SSH), lalu perbarui paket dan instal Apache2, PHP, MariaDB, serta utilitas pendukung:

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y apache2 mariadb-server php libapache2-mod-php php-mysql php-mbstring php-json curl wget gnupg2 ufw git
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

## Tahap 2: Instalasi Webmin & Konfigurasi Firewall UFW

Tambahkan repositori resmi Webmin menggunakan script setup resmi Webmin, lalu instal:

```bash
curl -o webmin-setup-repo.sh https://raw.githubusercontent.com/webmin/webmin/master/webmin-setup-repo.sh
sudo sh webmin-setup-repo.sh
sudo apt install -y --install-recommends webmin
sudo systemctl status webmin
```

Jika firewall UFW diaktifkan (gunakan `sudo ufw reset` terlebih dahulu bila terdapat sisa aturan lama), buka hanya port layanan yang digunakan:

```bash
sudo ufw allow 22/tcp
sudo ufw allow 53
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw allow 21/tcp
sudo ufw allow 40000:40100/tcp
sudo ufw allow 25/tcp
sudo ufw allow 587/tcp
sudo ufw allow 10000/tcp
sudo ufw allow 9090/tcp
sudo ufw allow 3000/tcp
sudo ufw enable
```

Akses Webmin melalui browser di Windows (via tunnel):
`https://127.0.0.1:10443` (login menggunakan user sudo Ubuntu Anda, lalu terima sertifikat self-signed pada browser).

---

## Tahap 3: Setup Database MariaDB via Webmin (atau CLI)

### Opsi A: Lewat Webmin GUI
1. Buka Webmin -> **Servers** -> **MySQL Database Server** (modul Webmin untuk MariaDB/MySQL; klik **Refresh Modules** di sidebar kiri bawah jika belum muncul).
2. Klik **Create a new database** -> beri nama `kasj_netledger` -> **Create**.
3. Masuk ke menu **User Permissions** -> **Create new user**:
   - Username: `kasj_user`
   - Password: `kasj_password_kuat` (sesuaikan dengan `web/config.php` dan gunakan password yang kuat)
   - Hosts: `localhost` dan `127.0.0.1`
   - Permissions: berikan hak akses terbatas hanya untuk database `kasj_netledger`.
4. Buka database `kasj_netledger` -> klik **Execute SQL** -> unggah atau tempel isi file `database/schema_mariadb.sql`, lalu klik **Execute**.

### Opsi B: Lewat Terminal VM (Jika butuh cepat)
```bash
git clone https://github.com/ilyasaa2/Web-Hosting-KASJ.git
cd Web-Hosting-KASJ
sudo mariadb -e "CREATE DATABASE IF NOT EXISTS kasj_netledger CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
sudo mariadb -e "CREATE USER IF NOT EXISTS 'kasj_user'@'localhost' IDENTIFIED BY 'kasj_password_kuat';"
sudo mariadb -e "CREATE USER IF NOT EXISTS 'kasj_user'@'127.0.0.1' IDENTIFIED BY 'kasj_password_kuat';"
sudo mariadb -e "GRANT ALL PRIVILEGES ON kasj_netledger.* TO 'kasj_user'@'localhost', 'kasj_user'@'127.0.0.1'; FLUSH PRIVILEGES;"
sudo mariadb kasj_netledger < database/schema_mariadb.sql
```

---

## Tahap 4: Konfigurasi DNS Server (`BIND9`)

Instal `bind9` dan `dnsutils` (jika belum terpasang), lalu buat zone master `netledger.local`:

```bash
sudo apt install -y bind9 dnsutils
sudo mkdir -p /etc/bind/zones
sudo tee /etc/bind/zones/db.netledger.local >/dev/null <<'EOF'
$TTL 604800
@   IN  SOA ns1.netledger.local. admin.netledger.local. (
            2026120601 ; Serial
            604800     ; Refresh
            86400      ; Retry
            2419200    ; Expire
            604800 )   ; Negative Cache TTL
;
@       IN  NS      ns1.netledger.local.
@       IN  A       10.0.2.15
ns1     IN  A       10.0.2.15
mail    IN  A       10.0.2.15
www     IN  CNAME   netledger.local.
@       IN  MX  10  mail.netledger.local.
@       IN  TXT     "v=spf1 mx a -all"
EOF
```

Tambahkan deklarasi zone ke `/etc/bind/named.conf.local`:

```bash
sudo tee -a /etc/bind/named.conf.local >/dev/null <<'EOF'

zone "netledger.local" {
    type master;
    file "/etc/bind/zones/db.netledger.local";
    allow-update { none; };
};
EOF
```

Validasi dan restart `bind9`, lalu uji resolve record:

```bash
sudo named-checkconf
sudo named-checkzone netledger.local /etc/bind/zones/db.netledger.local
sudo systemctl enable --now bind9
sudo systemctl restart bind9
dig @127.0.0.1 netledger.local A +short
dig @127.0.0.1 www.netledger.local +short
dig @127.0.0.1 netledger.local MX +short
dig @127.0.0.1 netledger.local TXT +short
```

---

## Tahap 5: Deploy Aplikasi Web NetLedger & SSL Apache2

1. Salin seluruh isi folder `web/` ke `/var/www/netledger` dan atur izin folder:

```bash
sudo mkdir -p /var/www/netledger
sudo cp -r web/* /var/www/netledger/
sudo chown -R www-data:www-data /var/www/netledger
sudo chmod -R 755 /var/www/netledger
```

2. Buat sertifikat SSL self-signed untuk `netledger.local` dan aktifkan modul SSL:

```bash
sudo openssl req -x509 -nodes -days 365 -newkey rsa:2048 -keyout /etc/ssl/private/netledger.key -out /etc/ssl/certs/netledger.crt -subj "/C=ID/ST=Jateng/O=KASJ-Kel5/CN=netledger.local"
sudo a2enmod ssl
```

3. Terapkan `config/apache-vhost.conf`, tambahkan VirtualHost HTTPS (`*:443`), nonaktifkan situs default/bawaan lain bila ada, lalu reload Apache2:

```bash
sudo cp config/apache-vhost.conf /etc/apache2/sites-available/netledger.conf
sudo tee -a /etc/apache2/sites-available/netledger.conf >/dev/null <<'EOF'

<VirtualHost *:443>
    ServerName netledger.local
    ServerAlias www.netledger.local
    DocumentRoot /var/www/netledger
    SSLEngine on
    SSLCertificateFile /etc/ssl/certs/netledger.crt
    SSLCertificateKeyFile /etc/ssl/private/netledger.key
    <Directory /var/www/netledger>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
EOF
sudo a2dissite 000-default.conf
sudo a2ensite netledger.conf
sudo systemctl reload apache2
```

4. Uji akses web melalui domain (`HTTP` & `HTTPS` SSL) dan browser Windows:

```bash
curl -I --resolve netledger.local:80:10.0.2.15 http://netledger.local/
curl -k -I --resolve netledger.local:443:10.0.2.15 https://netledger.local/
```

Di browser Windows (via SSH tunnel): `http://127.0.0.1:8081/` dan `http://127.0.0.1:8081/metrics.php`.

---

## Tahap 6: Konfigurasi SMTP Mail Server (`Postfix`)

Instal `postfix` dan `mailutils`, lalu arahkan ke domain `netledger.local`:

```bash
sudo DEBIAN_FRONTEND=noninteractive apt install -y postfix mailutils
sudo postconf -e "myhostname = mail.netledger.local"
sudo postconf -e "mydestination = \$myhostname, netledger.local, Ubuntu-Server-22-04, localhost.localdomain, localhost"
sudo systemctl enable --now postfix
sudo systemctl restart postfix
```

Buat user akun email lokal (`mailkel5` dengan password yang kuat) dan lakukan uji kirim-terima email:

```bash
sudo adduser --gecos "" mailkel5
echo "Uji kirim email SMTP server" | mail -s "Tes SMTP KASJ" -r userver@netledger.local mailkel5@netledger.local
sleep 2
sudo tail -n 15 /var/mail/mailkel5
sudo tail -n 10 /var/log/mail.log
```

Email masuk juga dapat diperiksa melalui Webmin pada **Servers -> Read User Mail -> mailkel5**.

---

## Tahap 7: Konfigurasi FTP Server (`vsftpd` dengan Chroot)

Instal `vsftpd` dan `ftp`, aktifkan upload serta penguncian direktori (`chroot_local_user=YES`):

```bash
sudo apt install -y vsftpd ftp
sudo tee -a /etc/vsftpd.conf >/dev/null <<'EOF'
write_enable=YES
chroot_local_user=YES
allow_writeable_chroot=YES
pasv_enable=YES
pasv_min_port=40000
pasv_max_port=40100
EOF
sudo systemctl enable --now vsftpd
sudo systemctl restart vsftpd
```

Buat user FTP khusus (`ftpkel5` dengan password yang kuat), lalu uji login, upload, download, dan isolasi chroot:

```bash
sudo adduser --gecos "" ftpkel5
echo "File uji FTP" > /tmp/uji_ftp.txt
curl -u ftpkel5:<PASSWORD_KUAT> -T /tmp/uji_ftp.txt ftp://127.0.0.1/uji_ftp.txt
curl -u ftpkel5:<PASSWORD_KUAT> ftp://127.0.0.1/
curl -u ftpkel5:<PASSWORD_KUAT> ftp://127.0.0.1/uji_ftp.txt -o /tmp/hasil_download.txt
cat /tmp/hasil_download.txt
curl -u ftpkel5:<PASSWORD_KUAT> ftp://127.0.0.1/../../etc/passwd
```

---

## Tahap 8: Instalasi Prometheus & Exporter

### 8.1 Instal Prometheus, Node Exporter, & MySQLd Exporter
```bash
sudo apt install -y prometheus prometheus-node-exporter prometheus-mysqld-exporter
sudo systemctl enable --now prometheus prometheus-node-exporter
```

### 8.2 Konfigurasi MySQLd Exporter
Buat user monitoring MariaDB dengan hak akses minimal:

```bash
sudo mariadb -e "CREATE USER IF NOT EXISTS 'exporter'@'localhost' IDENTIFIED BY 'exporter_pass' WITH MAX_USER_CONNECTIONS 3;"
sudo mariadb -e "GRANT PROCESS, REPLICATION CLIENT, SELECT ON *.* TO 'exporter'@'localhost'; FLUSH PRIVILEGES;"
```

Buat `/etc/prometheus/mysqld_exporter.cnf` dan hubungkan di `/etc/default/prometheus-mysqld-exporter`:

```bash
sudo tee /etc/prometheus/mysqld_exporter.cnf >/dev/null <<'EOF'
[client]
user=exporter
password=exporter_pass
EOF
sudo chown prometheus:prometheus /etc/prometheus/mysqld_exporter.cnf
sudo chmod 600 /etc/prometheus/mysqld_exporter.cnf
sudo sed -i 's|^ARGS=.*|ARGS="--config.my-cnf=/etc/prometheus/mysqld_exporter.cnf"|' /etc/default/prometheus-mysqld-exporter
sudo systemctl enable --now prometheus-mysqld-exporter
sudo systemctl restart prometheus-mysqld-exporter
curl -s http://localhost:9104/metrics | grep mysql_up
```

### 8.3 Terapkan Konfigurasi `prometheus.yml`
```bash
sudo cp config/prometheus.yml /etc/prometheus/prometheus.yml
sudo systemctl restart prometheus
```

Buka `http://127.0.0.1:9091/classic/targets` di browser Windows untuk memastikan keempat target (`prometheus`, `node_exporter`, `mariadb_exporter`, `netledger_web_app`) berstatus **UP**.

---

## Tahap 9: Instalasi & Konfigurasi Grafana

Tambahkan repositori resmi Grafana APT dan instal (lewati jika sudah terpasang):

```bash
sudo mkdir -p /etc/apt/keyrings/
wget -q -O - https://apt.grafana.com/gpg.key | gpg --dearmor | sudo tee /etc/apt/keyrings/grafana.gpg > /dev/null
echo "deb [signed-by=/etc/apt/keyrings/grafana.gpg] https://apt.grafana.com stable main" | sudo tee /etc/apt/sources.list.d/grafana.list
sudo apt update
sudo apt install -y grafana
sudo systemctl enable --now grafana-server
```

Ubah password default `admin` Grafana dengan password yang kuat:

```bash
sudo grafana-cli admin reset-admin-password <PASSWORD_KUAT_GRAFANA>
```

1. Buka Grafana di browser: `http://127.0.0.1:3001` dan login dengan password baru.
2. Masuk ke **Connections -> Add new connection -> Prometheus -> Add new data source**.
3. Isi URL Prometheus: `http://localhost:9090` -> klik **Save & test**.
4. Masuk ke **Dashboards -> New -> Import** -> unggah file `config/grafana-dashboard-kasj.json` (berisi panel Status Koneksi MariaDB, CPU, RAM, **Disk Root (%)**, Trafik Jaringan, Aktivitas MariaDB, dan Jumlah Node NetLedger).
5. Pilih data source Prometheus yang baru dibuat -> klik **Import**.

---

## Checklist Verifikasi Sistem

1. **Panel Webmin (`https://127.0.0.1:10443`)**: Login berhasil, modul *Apache Webserver*, *MySQL Database Server*, *BIND DNS Server*, *Postfix Mail Server*, dan *Read User Mail* tampil, serta UFW aktif.
2. **DNS (`dig @127.0.0.1 netledger.local`)**: Record `A`, `NS`, `CNAME`, `MX`, dan `TXT` (SPF) resolve dengan benar.
3. **Web Server (`http://127.0.0.1:8081/` & `https://netledger.local/`)**: VirtualHost dan SSL berfungsi; CRUD node dan log NetLedger tersimpan ke MariaDB.
4. **SMTP (`Postfix`)**: Email uji ke `mailkel5@netledger.local` masuk ke `/var/mail/mailkel5` dan terbaca di log serta Webmin *Read User Mail*.
5. **Database (`MariaDB`)**: Database `kasj_netledger` dan user `kasj_user` (hak terbatas) terhubung ke aplikasi web.
6. **FTP (`vsftpd`)**: Login user `ftpkel5`, upload, download, dan pembatasan direktori (`chroot`) berhasil.
7. **Monitoring (`Prometheus & Grafana`)**: Keempat target berstatus **UP** di `/classic/targets` dan dashboard Grafana menampilkan metrik CPU, RAM, Disk, Network, DB, serta jumlah node NetLedger secara real-time.
