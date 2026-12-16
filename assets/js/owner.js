(() => {
  'use strict';

  const fmtRp = (n) => 'Rp ' + Number(n || 0).toLocaleString('id-ID');
  const esc = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

  let groupMode = 'daily';
  let latestReport = null;

  document.getElementById('btn-logout').addEventListener('click', async () => {
    await fetch('../api/auth.php?action=logout', { method: 'POST' });
    window.location.href = 'login.php';
  });

  async function loadReport() {
    const start = document.getElementById('owner-start').value;
    const end = document.getElementById('owner-end').value;
    const res = await fetch(`../api/reports.php?start=${encodeURIComponent(start)}&end=${encodeURIComponent(end)}&group=${groupMode}`);
    if (res.status === 401 || res.status === 403) {
      window.location.href = 'login.php';
      return;
    }
    const json = await res.json();
    if (!json.success) return;
    latestReport = json;

    document.getElementById('own-omzet').textContent = fmtRp(json.summary.totalPendapatan);
    document.getElementById('own-tx').textContent = json.summary.jumlahTransaksi;
    document.getElementById('own-avg').textContent = fmtRp(Math.round(json.summary.rataRata));
    document.getElementById('own-top').textContent = json.summary.menuTerlaris.namaMenu;
    document.getElementById('own-top-porsi').textContent = json.summary.menuTerlaris.porsi
      ? `${json.summary.menuTerlaris.porsi} porsi`
      : '';

    renderChart(json.trend);
    renderBreakdown(json.menuBreakdown, start, end);
  }

  function renderChart(trend) {
    const chartEl = document.getElementById('owner-bar-chart');
    if (!trend || trend.length === 0) {
      chartEl.innerHTML = `<p style="width:100%; text-align:center; color:var(--ws-text-muted); align-self:center;">Belum ada data transaksi pada periode ini.</p>`;
      return;
    }

    const maxVal = Math.max(...trend.map((t) => t.total), 1);
    chartEl.innerHTML = trend.map((t) => {
      const pct = Math.max(4, Math.round((t.total / maxVal) * 100));
      const shortVal = t.total >= 1000000
        ? (t.total / 1000000).toFixed(1) + ' jt'
        : Math.round(t.total / 1000) + ' rb';
      const label = groupMode === 'weekly' ? `Mgg ${t.bucket.slice(5)}` : t.bucket.slice(5);

      return `
        <div class="bar-col">
          <span class="bar-val">${shortVal}</span>
          <div class="bar-fill" style="height:${pct}%;" title="${t.bucket}: ${fmtRp(t.total)}"></div>
          <span class="bar-label">${label}</span>
        </div>
      `;
    }).join('');
  }

  function renderBreakdown(rows, start, end) {
    document.getElementById('breakdown-meta').textContent = `${rows.length} menu · ${start} s/d ${end}`;
    const tbody = document.getElementById('owner-menu-tbody');
    if (!rows || rows.length === 0) {
      tbody.innerHTML = `<tr><td colspan="5" style="text-align:center; color:var(--ws-text-muted); padding:1.5rem;">Belum ada menu terjual.</td></tr>`;
      return;
    }

    tbody.innerHTML = rows.map((r) => `
      <tr>
        <th>${esc(r.namaMenu)}</th>
        <td>${esc(r.kategori)}</td>
        <td>${r.porsi}</td>
        <td><strong>${fmtRp(r.omzet)}</strong></td>
        <td>
          <div class="contrib-wrap">
            <span style="min-width:42px; font-weight:700;">${r.kontribusi}%</span>
            <div class="contrib-bar">
              <div class="contrib-fill" style="width:${r.kontribusi}%;"></div>
            </div>
          </div>
        </td>
      </tr>
    `).join('');
  }

  document.querySelectorAll('[data-preset]').forEach((btn) => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('[data-preset]').forEach((b) => b.classList.remove('active'));
      btn.classList.add('active');
      const now = new Date();
      const end = now.toISOString().slice(0, 10);
      let start = end;
      if (btn.dataset.preset === '7') {
        const d = new Date(now);
        d.setDate(d.getDate() - 6);
        start = d.toISOString().slice(0, 10);
      } else if (btn.dataset.preset === '30') {
        const d = new Date(now);
        d.setDate(d.getDate() - 29);
        start = d.toISOString().slice(0, 10);
      } else {
        start = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-01`;
      }
      document.getElementById('owner-start').value = start;
      document.getElementById('owner-end').value = end;
      loadReport();
    });
  });

  document.querySelectorAll('[data-group]').forEach((btn) => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('[data-group]').forEach((b) => b.classList.remove('active'));
      btn.classList.add('active');
      groupMode = btn.dataset.group;
      document.getElementById('chart-title').textContent = groupMode === 'weekly' ? 'Pendapatan Mingguan' : 'Pendapatan Harian';
      document.getElementById('chart-subtitle').textContent = groupMode === 'weekly' ? 'Total omzet per minggu' : 'Total omzet per hari';
      loadReport();
    });
  });

  document.getElementById('owner-start').addEventListener('change', loadReport);
  document.getElementById('owner-end').addEventListener('change', loadReport);
  document.getElementById('btn-print-report').addEventListener('click', () => window.print());

  document.getElementById('btn-export-csv').addEventListener('click', () => {
    if (!latestReport) return;
    const csvEsc = (v) => `"${String(v ?? '').replace(/"/g, '""')}"`;
    const lines = [
      ['Laporan Performa Penjualan Warkop Sarjana'],
      [`Periode: ${latestReport.periode.start} s/d ${latestReport.periode.end}`],
      [
        `Total Pendapatan: ${latestReport.summary.totalPendapatan}`,
        `Transaksi Lunas: ${latestReport.summary.jumlahTransaksi}`,
        `Rata-rata/Transaksi: ${Math.round(latestReport.summary.rataRata)}`,
      ],
      [],
      ['RINCIAN MENU TERJUAL'],
      ['Menu', 'Kategori', 'Porsi', 'Omzet (Rp)', 'Kontribusi (%)'].map(csvEsc).join(','),
    ];
    for (const r of latestReport.menuBreakdown) {
      lines.push([r.namaMenu, r.kategori, r.porsi, r.omzet, r.kontribusi].map(csvEsc).join(','));
    }
    lines.push([], ['RIWAYAT TRANSAKSI LUNAS'], ['ID Pesanan', 'Waktu', 'Meja', 'Pelanggan', 'Item', 'Metode', 'Total (Rp)'].map(csvEsc).join(','));
    for (const tx of latestReport.transactions || []) {
      lines.push([
        tx.kodePesanan,
        tx.tanggal.slice(0, 16),
        `Meja ${String(tx.nomorMeja).padStart(2, '0')}`,
        tx.namaPelanggan,
        tx.itemsSummary,
        tx.metode,
        tx.total,
      ].map(csvEsc).join(','));
    }
    const blob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `laporan-owner-warkop-sarjana-${latestReport.periode.start}-sd-${latestReport.periode.end}.csv`;
    a.click();
    URL.revokeObjectURL(url);
  });

  loadReport();
})();
