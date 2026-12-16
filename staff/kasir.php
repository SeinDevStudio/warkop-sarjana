<?php
require_once dirname(__DIR__) . '/api/helpers.php';
$user = getCurrentStaffUser();
if (!$user) {
    header('Location: login.php');
    exit;
}
if ($user['role'] === 'owner') {
    header('Location: owner.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard Kasir — Warkop Sarjana</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/tokens.css">
  <link rel="stylesheet" href="../assets/css/staff.css">
</head>
<body>
  <div class="dashboard-shell">
    <aside class="sidebar">
      <div class="sidebar-brand">
        <span class="sidebar-brand-icon" aria-hidden="true">☕</span>
        <div>
          <strong>Warkop Sarjana</strong>
          <small>Dashboard Kasir</small>
        </div>
      </div>

      <nav class="sidebar-nav" aria-label="Menu Kasir">
        <button type="button" class="nav-item active" data-tab="orders">
          <span>Pesanan Masuk</span>
          <span class="nav-badge" id="nav-order-badge">0</span>
        </button>
        <button type="button" class="nav-item" data-tab="menu">
          <span>Kelola Menu &amp; Stok</span>
        </button>
        <button type="button" class="nav-item" data-tab="rekap">
          <span>Rekapitulasi Penjualan</span>
        </button>
      </nav>

      <div class="sidebar-footer">
        <div class="user-meta">
          Masuk sebagai <strong><?= htmlspecialchars($user['nama']) ?></strong><br>
          <small>Shift: <?= htmlspecialchars($user['shift'] ?? '-') ?></small>
        </div>
        <button type="button" class="btn-logout" id="btn-logout">Keluar</button>
      </div>
    </aside>

    <main class="main-content">
      <!-- PANEL 1: PESANAN MASUK (REAL-TIME) -->
      <section id="panel-orders" class="panel-section active">
        <div class="page-head">
          <div>
            <span class="page-eyebrow">KASIR · ANTREAN REAL-TIME</span>
            <h1>Pesanan Masuk</h1>
          </div>
          <span class="realtime-pill"><span class="dot"></span> Real-time</span>
        </div>

        <div class="kpi-grid">
          <div class="kpi-card">
            <small>Pesanan Baru</small>
            <strong id="kpi-baru">0</strong>
          </div>
          <div class="kpi-card">
            <small>Sedang Diproses</small>
            <strong id="kpi-proses">0</strong>
          </div>
          <div class="kpi-card">
            <small>Selesai Disajikan</small>
            <strong id="kpi-selesai">0</strong>
          </div>
          <div class="kpi-card">
            <small>Omzet Hari Ini</small>
            <strong id="kpi-omzet">Rp 0</strong>
          </div>
        </div>

        <div class="kanban-grid">
          <div class="kanban-col">
            <div class="kanban-col-head">
              <span>Pesanan Baru · LUNAS</span>
              <span class="kanban-count" id="col-count-baru">0</span>
            </div>
            <div class="kanban-list" id="col-baru"></div>
          </div>

          <div class="kanban-col">
            <div class="kanban-col-head">
              <span>Sedang Diproses</span>
              <span class="kanban-count" id="col-count-proses">0</span>
            </div>
            <div class="kanban-list" id="col-proses"></div>
          </div>

          <div class="kanban-col">
            <div class="kanban-col-head">
              <span>Selesai Disajikan</span>
              <span class="kanban-count" id="col-count-selesai">0</span>
            </div>
            <div class="kanban-list" id="col-selesai"></div>
          </div>
        </div>
      </section>

      <!-- PANEL 2: KELOLA MENU & STOK -->
      <section id="panel-menu" class="panel-section">
        <div class="page-head">
          <div>
            <span class="page-eyebrow">KASIR · KATALOG</span>
            <h1>Kelola Menu &amp; Stok</h1>
          </div>
          <button type="button" class="btn-staff-primary" id="btn-add-menu">+ Tambah Menu</button>
        </div>

        <div class="toolbar-card">
          <div class="toolbar-left">
            <input type="search" id="menu-search" class="input-box" style="width:240px;" placeholder="Cari nama menu...">
            <select id="menu-cat-filter" class="input-box" style="width:160px;">
              <option value="Semua">Semua Kategori</option>
              <option value="Kopi">Kopi</option>
              <option value="Non-Kopi">Non-Kopi</option>
              <option value="Makanan">Makanan</option>
              <option value="Camilan">Camilan</option>
            </select>
          </div>
          <div id="menu-stock-summary" style="font-size:0.84rem; color:var(--ws-text-muted); font-weight:600;"></div>
        </div>

        <div class="table-wrapper" tabindex="0" role="region" aria-label="Daftar Katalog Menu">
          <table class="data-table">
            <thead>
              <tr>
                <th>Menu</th>
                <th>Kategori</th>
                <th>Harga</th>
                <th>Status Stok</th>
                <th>Aksi</th>
              </tr>
            </thead>
            <tbody id="kasir-menu-tbody"></tbody>
          </table>
        </div>
      </section>

      <!-- PANEL 3: REKAPITULASI PENJUALAN -->
      <section id="panel-rekap" class="panel-section">
        <div class="page-head">
          <div>
            <span class="page-eyebrow">KASIR · LAPORAN</span>
            <h1>Rekapitulasi Penjualan</h1>
          </div>
          <div class="no-print head-actions">
            <button type="button" class="btn-staff-outline" id="btn-kasir-export-csv">Download CSV</button>
            <button type="button" class="btn-staff-primary" id="btn-kasir-print">Cetak / Simpan PDF</button>
          </div>
        </div>

        <div class="toolbar-card">
          <div class="toolbar-left">
            <div>
              <label for="rekap-start" style="font-size:0.74rem; color:var(--ws-text-muted); display:block;">Periode Awal</label>
              <input type="date" id="rekap-start" class="input-box" value="<?= date('Y-m-01') ?>">
            </div>
            <div>
              <label for="rekap-end" style="font-size:0.74rem; color:var(--ws-text-muted); display:block;">Periode Akhir</label>
              <input type="date" id="rekap-end" class="input-box" value="<?= date('Y-m-d') ?>">
            </div>
            <button type="button" class="btn-staff-outline" id="btn-rekap-today" style="margin-top:1rem;">Hari Ini</button>
            <button type="button" class="btn-staff-outline" id="btn-rekap-month" style="margin-top:1rem;">Bulan Ini</button>
          </div>
        </div>

        <div class="kpi-grid cols-3">
          <div class="kpi-card">
            <small>Total Pendapatan</small>
            <strong id="rekap-total-omzet">Rp 0</strong>
          </div>
          <div class="kpi-card">
            <small>Jumlah Transaksi Lunas</small>
            <strong id="rekap-total-tx">0</strong>
          </div>
          <div class="kpi-card">
            <small>Menu Terlaris</small>
            <strong id="rekap-top-menu">-</strong>
            <div class="sub" id="rekap-top-porsi"></div>
          </div>
        </div>

        <div class="table-wrapper" tabindex="0" role="region" aria-label="Riwayat Transaksi">
          <table class="data-table">
            <thead>
              <tr>
                <th>ID Pesanan</th>
                <th>Waktu</th>
                <th>Meja</th>
                <th>Pelanggan</th>
                <th>Item</th>
                <th>Bayar</th>
                <th>Total</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody id="rekap-tx-tbody"></tbody>
          </table>
        </div>
      </section>
    </main>
  </div>

  <!-- MODAL TAMBAH / EDIT MENU -->
  <dialog id="dialog-menu" closedby="any" aria-labelledby="dialog-menu-title">
    <div style="padding:1.4rem;">
      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem;">
        <h1 id="dialog-menu-title" style="margin:0; font-size:1.15rem; font-weight:800;">Tambah Menu</h1>
        <button type="button" id="btn-close-menu-dialog" class="btn-sm" aria-label="Tutup">✕</button>
      </div>
      <form id="form-menu">
        <input type="hidden" id="fm-id">
        <div class="form-group">
          <label for="fm-nama">Nama Menu</label>
          <input type="text" id="fm-nama" class="input-box" required>
        </div>
        <div class="form-group">
          <label for="fm-kategori">Kategori</label>
          <select id="fm-kategori" class="input-box">
            <option value="Kopi">Kopi</option>
            <option value="Non-Kopi">Non-Kopi</option>
            <option value="Makanan">Makanan</option>
            <option value="Camilan">Camilan</option>
          </select>
        </div>
        <div class="form-group">
          <label for="fm-deskripsi">Deskripsi Singkat</label>
          <input type="text" id="fm-deskripsi" class="input-box" placeholder="Contoh: Espresso dengan susu segar">
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:0.75rem;">
          <div class="form-group">
            <label for="fm-harga">Harga (Rp)</label>
            <input type="number" id="fm-harga" class="input-box" min="1000" step="500" required>
          </div>
          <div class="form-group">
            <label for="fm-stok">Stok</label>
            <input type="number" id="fm-stok" class="input-box" min="0" value="20" required>
          </div>
        </div>
        <div class="form-group">
          <label style="display:flex; align-items:center; gap:0.5rem; cursor:pointer;">
            <input type="checkbox" id="fm-tersedia" checked>
            <span>Tersedia untuk dipesan pelanggan</span>
          </label>
        </div>
        <div style="display:flex; justify-content:flex-end; gap:0.5rem; margin-top:1rem;">
          <button type="button" class="btn-staff-outline" id="btn-cancel-menu-dialog">Batal</button>
          <button type="submit" class="btn-staff-primary">Simpan Menu</button>
        </div>
      </form>
    </div>
  </dialog>

  <script src="../assets/js/kasir.js"></script>
</body>
</html>
