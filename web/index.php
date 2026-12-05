<!DOCTYPE html>
<html lang="id" data-theme="light">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>NetLedger KASJ | Inventaris Node &amp; Monitoring Layanan Jaringan</title>
  <script>
    (function () {
      try {
        var saved = localStorage.getItem('netledger_theme');
        if (saved === 'dark' || saved === 'light') {
          document.documentElement.setAttribute('data-theme', saved);
        } else if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
          document.documentElement.setAttribute('data-theme', 'dark');
        }
      } catch (e) {}
    })();
  </script>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
  <a class="skip-link" href="#main-content">Lewati ke konten utama</a>

  <header class="site-header">
    <div class="container header-inner">
      <div class="brand">
        <a href="#nodes" class="brand-link" data-nav-target="nodes">
          <span class="brand-mark" aria-hidden="true">[NL]</span>
          <span class="brand-text">
            <span class="brand-name">NetLedger</span>
            <span class="brand-sub">Inventaris Node &amp; Log KASJ</span>
          </span>
        </a>
      </div>

      <div class="header-controls">
        <button
          type="button"
          id="mobile-menu-toggle"
          class="btn btn-secondary mobile-menu-btn"
          aria-expanded="false"
          aria-controls="primary-nav"
        >
          Menu
        </button>

        <nav id="primary-nav" class="primary-nav" aria-label="Navigasi utama">
          <ul class="nav-list" role="tablist">
            <li role="presentation">
              <button type="button" class="nav-tab is-active" role="tab" aria-selected="true" aria-controls="panel-nodes" id="tab-nodes" data-tab="nodes">
                Daftar Node
              </button>
            </li>
            <li role="presentation">
              <button type="button" class="nav-tab" role="tab" aria-selected="false" aria-controls="panel-logs" id="tab-logs" data-tab="logs">
                Log Pemeliharaan
              </button>
            </li>
            <li role="presentation">
              <button type="button" class="nav-tab" role="tab" aria-selected="false" aria-controls="panel-monitoring" id="tab-monitoring" data-tab="monitoring">
                Integrasi Prometheus
              </button>
            </li>
          </ul>
        </nav>

        <div class="utility-actions">
          <button
            type="button"
            id="theme-toggle"
            class="btn btn-secondary"
            aria-pressed="false"
            aria-label="Ubah ke mode gelap"
          >
            Mode Gelap
          </button>
          <button type="button" id="btn-add-node" class="btn btn-primary">
            + Tambah Node
          </button>
        </div>
      </div>
    </div>
  </header>

  <main id="main-content" class="container main-shell">
    <section class="page-intro" aria-labelledby="page-title">
      <div class="intro-copy">
        <h1 id="page-title">Konsol Inventaris Node &amp; Layanan Jaringan</h1>
        <p class="intro-desc">
          Kelola daftar host server, peran layanan, dan catatan pemeliharaan pada database MariaDB.
          Status node dan jumlah log diekspos langsung ke Prometheus melalui endpoint <code class="inline-code">/metrics.php</code>.
        </p>
      </div>
      <div class="db-pill" id="db-status-box" aria-live="polite">
        <span class="status-dot is-loading" aria-hidden="true"></span>
        <span id="db-status-text">Memeriksa koneksi database...</span>
      </div>
    </section>

    <section class="summary-strip" aria-label="Ringkasan jumlah node dari database">
      <div class="summary-item">
        <span class="summary-label">Total Node</span>
        <strong class="summary-value" id="count-total">-</strong>
      </div>
      <div class="summary-item">
        <span class="summary-label">Online</span>
        <strong class="summary-value status-text-online" id="count-online">-</strong>
      </div>
      <div class="summary-item">
        <span class="summary-label">Maintenance</span>
        <strong class="summary-value status-text-maintenance" id="count-maintenance">-</strong>
      </div>
      <div class="summary-item">
        <span class="summary-label">Offline</span>
        <strong class="summary-value status-text-offline" id="count-offline">-</strong>
      </div>
    </section>

    <div id="global-feedback" class="feedback-banner" role="status" aria-live="polite" hidden></div>

    <!-- PANEL 1: DAFTAR NODE -->
    <section id="panel-nodes" class="tab-panel" role="tabpanel" aria-labelledby="tab-nodes">
      <div class="toolbar">
        <div class="filter-group">
          <div class="field-inline">
            <label for="search-node" class="sr-only">Cari hostname, IP, atau layanan</label>
            <input
              type="search"
              id="search-node"
              class="input-control"
              placeholder="Cari hostname, IP, atau peran..."
              autocomplete="off"
            >
          </div>
          <div class="field-inline">
            <label for="filter-status" class="sr-only">Filter status node</label>
            <select id="filter-status" class="input-control">
              <option value="">Semua Status</option>
              <option value="online">Online</option>
              <option value="maintenance">Maintenance</option>
              <option value="offline">Offline</option>
            </select>
          </div>
          <div class="field-inline">
            <label for="filter-env" class="sr-only">Filter lingkungan server</label>
            <select id="filter-env" class="input-control">
              <option value="">Semua Lingkungan</option>
              <option value="Produksi">Produksi</option>
              <option value="Lab VM">Lab VM</option>
              <option value="Monitoring">Monitoring</option>
            </select>
          </div>
        </div>
        <button type="button" id="btn-refresh-nodes" class="btn btn-secondary">
          Muat Ulang
        </button>
      </div>

      <div id="nodes-state-loading" class="state-box" hidden>
        <p class="state-title">Memuat daftar node dari database...</p>
        <p class="state-desc">Sedang mengambil data inventaris host dan status layanan terbaru.</p>
      </div>

      <div id="nodes-state-error" class="state-box state-error" role="alert" hidden>
        <p class="state-title">Gagal memuat data node</p>
        <p class="state-desc" id="nodes-error-message">Terjadi gangguan saat menghubungi API database.</p>
        <button type="button" id="btn-retry-nodes" class="btn btn-secondary">Coba Lagi</button>
      </div>

      <div id="nodes-state-empty" class="state-box" hidden>
        <p class="state-title" id="nodes-empty-title">Belum ada node terdaftar</p>
        <p class="state-desc" id="nodes-empty-desc">Tambahkan node server pertama Anda atau ubah kriteria pencarian.</p>
        <div class="state-actions">
          <button type="button" id="btn-empty-reset" class="btn btn-secondary" hidden>Reset Filter</button>
          <button type="button" id="btn-empty-add" class="btn btn-primary">+ Tambah Node</button>
        </div>
      </div>

      <div id="nodes-table-wrap" class="table-wrap" hidden>
        <table class="data-table">
          <thead>
            <tr>
              <th scope="col">Hostname &amp; Peran</th>
              <th scope="col">Alamat IP</th>
              <th scope="col">Lingkungan</th>
              <th scope="col">Status</th>
              <th scope="col">Target Exporter</th>
              <th scope="col">Aksi</th>
            </tr>
          </thead>
          <tbody id="nodes-tbody"></tbody>
        </table>
      </div>
    </section>

    <!-- PANEL 2: LOG PEMELIHARAAN -->
    <section id="panel-logs" class="tab-panel" role="tabpanel" aria-labelledby="tab-logs" hidden>
      <div class="logs-layout">
        <form id="log-form" class="card-panel" novalidate>
          <h2>Catat Log Pemeliharaan</h2>
          <p class="panel-hint">Simpan riwayat konfigurasi, pembaruan paket, atau insiden jaringan ke tabel <code class="inline-code">service_logs</code>.</p>

          <div class="form-field">
            <label for="log-node-id">Node Tujuan</label>
            <select id="log-node-id" name="node_id" class="input-control" required>
              <option value="">Pilih node...</option>
            </select>
          </div>

          <div class="form-field">
            <label for="log-category">Kategori Aktivitas</label>
            <select id="log-category" name="category" class="input-control" required>
              <option value="Konfigurasi">Konfigurasi</option>
              <option value="Update">Update</option>
              <option value="Monitoring">Monitoring</option>
              <option value="Insiden">Insiden</option>
            </select>
          </div>

          <div class="form-field">
            <label for="log-operator">Nama Operator / Mahasiswa</label>
            <input type="text" id="log-operator" name="operator_name" class="input-control" placeholder="Contoh: Admin Lab" maxlength="80" required>
          </div>

          <div class="form-field">
            <label for="log-summary">Ringkasan Tindakan</label>
            <textarea id="log-summary" name="summary" class="input-control" rows="3" placeholder="Contoh: Menambahkan target scrape mysqld_exporter pada prometheus.yml" maxlength="255" required></textarea>
          </div>

          <p id="log-form-error" class="field-error" role="alert" hidden></p>

          <button type="submit" id="btn-submit-log" class="btn btn-primary btn-full">
            Simpan Log Aktivitas
          </button>
        </form>

        <div class="logs-feed-panel">
          <div class="toolbar">
            <h2>Riwayat Aktivitas Terbaru</h2>
            <div class="filter-group">
              <div class="field-inline">
                <label for="filter-log-category" class="sr-only">Filter kategori log</label>
                <select id="filter-log-category" class="input-control">
                  <option value="">Semua Kategori</option>
                  <option value="Konfigurasi">Konfigurasi</option>
                  <option value="Update">Update</option>
                  <option value="Monitoring">Monitoring</option>
                  <option value="Insiden">Insiden</option>
                </select>
              </div>
              <button type="button" id="btn-refresh-logs" class="btn btn-secondary">Muat Ulang</button>
            </div>
          </div>

          <div id="logs-state-loading" class="state-box" hidden>
            <p class="state-title">Memuat riwayat log...</p>
            <p class="state-desc">Mengambil catatan terbaru dari database.</p>
          </div>

          <div id="logs-state-error" class="state-box state-error" role="alert" hidden>
            <p class="state-title">Gagal memuat log pemeliharaan</p>
            <p class="state-desc" id="logs-error-message">Tidak dapat mengambil data log.</p>
            <button type="button" id="btn-retry-logs" class="btn btn-secondary">Coba Lagi</button>
          </div>

          <div id="logs-state-empty" class="state-box" hidden>
            <p class="state-title">Belum ada catatan log</p>
            <p class="state-desc">Gunakan formulir di samping untuk mencatat aktivitas konfigurasi pertama.</p>
          </div>

          <ul id="logs-list" class="logs-list" hidden></ul>
        </div>
      </div>
    </section>

    <!-- PANEL 3: INTEGRASI PROMETHEUS & DATABASE -->
    <section id="panel-monitoring" class="tab-panel" role="tabpanel" aria-labelledby="tab-monitoring" hidden>
      <div class="monitoring-grid">
        <div class="card-panel">
          <div class="panel-header-row">
            <div>
              <h2>Pratinjau Endpoint Prometheus (<code class="inline-code">/metrics.php</code>)</h2>
              <p class="panel-hint">Output format teks Prometheus langsung dari aplikasi PHP dan database aktif.</p>
            </div>
            <button type="button" id="btn-refresh-metrics" class="btn btn-secondary">
              Muat Ulang Metrik
            </button>
          </div>

          <div id="metrics-state-loading" class="state-box" hidden>
            <p class="state-title">Mengambil data metrik...</p>
            <p class="state-desc">Membaca output eksposisi dari metrics.php.</p>
          </div>

          <div id="metrics-state-error" class="state-box state-error" role="alert" hidden>
            <p class="state-title">Gagal membaca endpoint metrik</p>
            <p class="state-desc" id="metrics-error-message">Endpoint metrics.php tidak merespons.</p>
            <button type="button" id="btn-retry-metrics" class="btn btn-secondary">Coba Lagi</button>
          </div>

          <pre id="metrics-output" class="metrics-pre" aria-label="Output metrik Prometheus"></pre>
        </div>

        <aside class="card-panel">
          <h2>Referensi Port &amp; Stack Server VM</h2>
          <p class="panel-hint">Daftar layanan yang diintegrasikan pada praktikum hosting Webmin, Prometheus, dan Grafana.</p>
          <dl class="stack-dl">
            <div class="stack-row">
              <dt>Web Server &amp; Aplikasi</dt>
              <dd>Apache2 + PHP 8.x (Port <code class="inline-code">80</code>)</dd>
            </div>
            <div class="stack-row">
              <dt>Control Panel Hosting</dt>
              <dd>Webmin HTTPS (Port <code class="inline-code">10000</code>)</dd>
            </div>
            <div class="stack-row">
              <dt>Database Relasional</dt>
              <dd>MariaDB / MySQL (Port <code class="inline-code">3306</code>)</dd>
            </div>
            <div class="stack-row">
              <dt>Node Exporter (OS)</dt>
              <dd>Metrik CPU, RAM, Disk, Network (Port <code class="inline-code">9100</code>)</dd>
            </div>
            <div class="stack-row">
              <dt>MySQLd Exporter (DB)</dt>
              <dd>Metrik koneksi &amp; query MariaDB (Port <code class="inline-code">9104</code>)</dd>
            </div>
            <div class="stack-row">
              <dt>Prometheus Server</dt>
              <dd>Scraper &amp; TSDB (Port <code class="inline-code">9090</code>)</dd>
            </div>
            <div class="stack-row">
              <dt>Grafana Dashboard</dt>
              <dd>Visualisasi &amp; Alerting (Port <code class="inline-code">3000</code>)</dd>
            </div>
          </dl>
          <div class="panel-actions">
            <a href="metrics.php" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-full">
              Buka Raw metrics.php di Tab Baru
            </a>
          </div>
        </aside>
      </div>
    </section>
  </main>

  <footer class="site-footer">
    <div class="container footer-inner">
      <p>NetLedger KASJ: Sistem Inventaris Node &amp; Monitoring Layanan Berbasis PHP + MariaDB.</p>
      <p class="footer-meta">Siap di-host via Webmin dan dipantau dengan Prometheus serta Grafana.</p>
    </div>
  </footer>

  <!-- MODAL TAMBAH / UBAH NODE -->
  <dialog id="node-modal" class="app-dialog" aria-labelledby="node-modal-title">
    <form id="node-form" class="dialog-form" novalidate>
      <div class="dialog-header">
        <h2 id="node-modal-title">Tambah Node Baru</h2>
        <button type="button" class="btn-icon" id="btn-close-node-modal" aria-label="Tutup dialog">
          Tutup
        </button>
      </div>

      <input type="hidden" id="node-id" name="id" value="">

      <div class="dialog-body">
        <div class="form-grid-2">
          <div class="form-field">
            <label for="node-hostname">Hostname</label>
            <input type="text" id="node-hostname" name="hostname" class="input-control" placeholder="kasj-web-02" required maxlength="100">
          </div>
          <div class="form-field">
            <label for="node-ip">Alamat IP</label>
            <input type="text" id="node-ip" name="ip_address" class="input-control mono-input" placeholder="192.168.56.11" required maxlength="45">
          </div>
        </div>

        <div class="form-field">
          <label for="node-role">Peran Layanan</label>
          <input type="text" id="node-role" name="service_role" class="input-control" placeholder="Apache2 + PHP + MariaDB" required maxlength="120">
        </div>

        <div class="form-grid-2">
          <div class="form-field">
            <label for="node-env">Lingkungan</label>
            <select id="node-env" name="environment" class="input-control" required>
              <option value="Produksi">Produksi</option>
              <option value="Lab VM" selected>Lab VM</option>
              <option value="Monitoring">Monitoring</option>
            </select>
          </div>
          <div class="form-field">
            <label for="node-status">Status Operasional</label>
            <select id="node-status" name="status" class="input-control" required>
              <option value="online">Online</option>
              <option value="maintenance">Maintenance</option>
              <option value="offline">Offline</option>
            </select>
          </div>
        </div>

        <div class="form-field">
          <label for="node-exporter">Target Exporter Prometheus (Host:Port)</label>
          <input type="text" id="node-exporter" name="exporter_target" class="input-control mono-input" value="192.168.56.10:9100" required maxlength="120">
        </div>

        <div class="form-field">
          <label for="node-notes">Catatan Konfigurasi (Opsional)</label>
          <textarea id="node-notes" name="notes" class="input-control" rows="2" placeholder="Informasi port, aturan firewall, atau lokasi VM"></textarea>
        </div>

        <p id="node-form-error" class="field-error" role="alert" hidden></p>
      </div>

      <div class="dialog-footer">
        <button type="button" id="btn-cancel-node" class="btn btn-secondary">Batal</button>
        <button type="submit" id="btn-save-node" class="btn btn-primary">Simpan Node</button>
      </div>
    </form>
  </dialog>

  <!-- MODAL KONFIRMASI HAPUS -->
  <dialog id="delete-modal" class="app-dialog app-dialog-sm" aria-labelledby="delete-modal-title">
    <div class="dialog-form">
      <div class="dialog-header">
        <h2 id="delete-modal-title">Hapus Node</h2>
        <button type="button" class="btn-icon" id="btn-close-delete-modal" aria-label="Tutup dialog konfirmasi">
          Tutup
        </button>
      </div>
      <div class="dialog-body">
        <p id="delete-modal-desc">Anda yakin ingin menghapus node ini beserta seluruh log pemeliharaannya?</p>
      </div>
      <div class="dialog-footer">
        <button type="button" id="btn-cancel-delete" class="btn btn-secondary">Batal</button>
        <button type="button" id="btn-confirm-delete" class="btn btn-danger">Hapus Permanen</button>
      </div>
    </div>
  </dialog>

  <script src="assets/app.js" defer></script>
</body>
</html>
