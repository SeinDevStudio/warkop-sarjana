<?php
require_once dirname(__DIR__) . '/api/helpers.php';
$user = getCurrentStaffUser();
if (!$user) {
    header('Location: login.php');
    exit;
}
if ($user['role'] !== 'owner') {
    header('Location: kasir.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard Owner — Warkop Sarjana</title>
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
          <small>Dashboard Owner</small>
        </div>
      </div>

      <nav class="sidebar-nav" aria-label="Menu Owner">
        <button type="button" class="nav-item active">
          <span>Pemantauan &amp; Laporan</span>
        </button>
      </nav>

      <div class="sidebar-footer">
        <div class="user-meta">
          Masuk sebagai <strong><?= htmlspecialchars($user['nama']) ?></strong><br>
          <small>Pemilik Usaha (Owner)</small>
        </div>
        <button type="button" class="btn-logout" id="btn-logout">Keluar</button>
      </div>
    </aside>

    <main class="main-content">
      <div class="page-head">
        <div>
          <span class="page-eyebrow">OWNER · PEMANTAUAN</span>
          <h1>Performa Penjualan</h1>
        </div>
        <div class="no-print" style="display:flex; gap:0.5rem;">
          <button type="button" class="btn-staff-outline" id="btn-export-csv">Export CSV</button>
          <button type="button" class="btn-staff-primary" id="btn-print-report">Cetak / Export Laporan</button>
        </div>
      </div>

      <div class="toolbar-card no-print">
        <div class="toolbar-left">
          <button type="button" class="btn-staff-outline active" data-preset="7">7 Hari</button>
          <button type="button" class="btn-staff-outline" data-preset="30">30 Hari</button>
          <button type="button" class="btn-staff-outline" data-preset="month">Bulan Ini</button>
        </div>
        <div class="toolbar-left">
          <div>
            <label for="owner-start" style="font-size:0.72rem; color:var(--ws-text-muted); display:block;">Periode Awal</label>
            <input type="date" id="owner-start" class="input-box" value="<?= date('Y-m-d', strtotime('-6 days')) ?>">
          </div>
          <div>
            <label for="owner-end" style="font-size:0.72rem; color:var(--ws-text-muted); display:block;">Periode Akhir</label>
            <input type="date" id="owner-end" class="input-box" value="<?= date('Y-m-d') ?>">
          </div>
        </div>
      </div>

      <div class="kpi-grid">
        <div class="kpi-card">
          <small>Total Pendapatan</small>
          <strong id="own-omzet">Rp 0</strong>
        </div>
        <div class="kpi-card">
          <small>Transaksi Lunas</small>
          <strong id="own-tx">0</strong>
        </div>
        <div class="kpi-card">
          <small>Rata-rata per Transaksi</small>
          <strong id="own-avg">Rp 0</strong>
        </div>
        <div class="kpi-card">
          <small>Menu Terlaris</small>
          <strong id="own-top">-</strong>
          <div class="sub" id="own-top-porsi"></div>
        </div>
      </div>

      <div class="chart-card">
        <div class="chart-head">
          <div>
            <h2 style="margin:0; font-size:1.05rem; font-weight:800;" id="chart-title">Pendapatan Harian</h2>
            <small style="color:var(--ws-text-muted);" id="chart-subtitle">Total omzet per hari</small>
          </div>
          <div class="no-print" style="display:flex; gap:0.4rem;">
            <button type="button" class="btn-staff-outline active" data-group="daily">Harian</button>
            <button type="button" class="btn-staff-outline" data-group="weekly">Mingguan</button>
          </div>
        </div>
        <div class="bar-chart" id="owner-bar-chart"></div>
      </div>

      <div class="table-wrapper" tabindex="0" role="region" aria-label="Rincian Menu Terjual">
        <div style="padding:1rem 1rem 0.5rem; display:flex; justify-content:space-between; align-items:center;">
          <h2 style="margin:0; font-size:1rem; font-weight:800;">Rincian Menu Terjual</h2>
          <small style="color:var(--ws-text-muted);" id="breakdown-meta"></small>
        </div>
        <table class="data-table">
          <thead>
            <tr>
              <th>Menu</th>
              <th>Kategori</th>
              <th>Porsi</th>
              <th>Omzet</th>
              <th>Kontribusi</th>
            </tr>
          </thead>
          <tbody id="owner-menu-tbody"></tbody>
        </table>
      </div>
    </main>
  </div>

  <script src="../assets/js/owner.js"></script>
</body>
</html>
