(() => {
  'use strict';

  const fmtRp = (n) => 'Rp ' + Number(n || 0).toLocaleString('id-ID');
  const pad2 = (n) => String(n).padStart(2, '0');
  const esc = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

  // Tab navigation
  document.querySelectorAll('.nav-item').forEach((btn) => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('.nav-item').forEach((b) => b.classList.remove('active'));
      btn.classList.add('active');
      const tab = btn.dataset.tab;
      document.querySelectorAll('.panel-section').forEach((sec) => {
        sec.classList.toggle('active', sec.id === `panel-${tab}`);
      });
      if (tab === 'menu') loadMenus();
      if (tab === 'rekap') loadRekap();
    });
  });

  // Logout
  document.getElementById('btn-logout').addEventListener('click', async () => {
    await fetch('../api/auth.php?action=logout', { method: 'POST' });
    window.location.href = 'login.php';
  });

  // --- 1. Pesanan Masuk (Real-time Kanban) ---
  async function loadOrders() {
    try {
      const res = await fetch('../api/orders.php?scope=kasir');
      if (res.status === 401) { window.location.href = 'login.php'; return; }
      const json = await res.json();
      if (!json.success) return;

      const s = json.summary;
      document.getElementById('kpi-baru').textContent = s.pesananBaru;
      document.getElementById('kpi-proses').textContent = s.sedangDiproses;
      document.getElementById('kpi-selesai').textContent = s.selesaiDisajikan;
      document.getElementById('kpi-omzet').textContent = fmtRp(s.omzetHariIni);
      document.getElementById('nav-order-badge').textContent = s.pesananBaru;

      const baru = json.data.filter((o) => o.status === 'Lunas');
      const proses = json.data.filter((o) => o.status === 'Sedang Diproses');
      const selesai = json.data.filter((o) => o.status === 'Selesai Disajikan');

      document.getElementById('col-count-baru').textContent = baru.length;
      document.getElementById('col-count-proses').textContent = proses.length;
      document.getElementById('col-count-selesai').textContent = selesai.length;

      renderKanbanCol('col-baru', baru, 'Lunas');
      renderKanbanCol('col-proses', proses, 'Sedang Diproses');
      renderKanbanCol('col-selesai', selesai, 'Selesai Disajikan');
    } catch (err) {
      console.error('Gagal memuat pesanan:', err);
    }
  }

  function renderKanbanCol(elId, list, colStatus) {
    const el = document.getElementById(elId);
    if (list.length === 0) {
      el.innerHTML = `<p style="text-align:center; color:var(--ws-text-muted); font-size:0.82rem; padding:1.5rem 0;">Belum ada pesanan.</p>`;
      return;
    }

    el.innerHTML = list.map((ord) => {
      const itemsHtml = (ord.items || []).map((it) => `<li>${it.jumlah}× ${esc(it.namaMenu)}</li>`).join('');
      const noteHtml = ord.catatan ? `<div class="order-note">"${esc(ord.catatan)}"</div>` : '';
      let actionHtml = '';
      if (colStatus === 'Lunas') {
        actionHtml = `<button type="button" class="btn-action-process" data-ord-id="${ord.idPesanan}" data-next="Sedang Diproses">Proses Pesanan</button>`;
      } else if (colStatus === 'Sedang Diproses') {
        actionHtml = `<button type="button" class="btn-action-done" data-ord-id="${ord.idPesanan}" data-next="Selesai Disajikan">Selesai Disajikan</button>`;
      } else {
        const jam = ord.disajikanPada ? ord.disajikanPada.slice(11, 16) : ord.tanggal.slice(11, 16);
        actionHtml = `<span style="font-size:0.74rem; color:var(--ws-text-muted);">Disajikan ${jam}</span>`;
      }

      return `
        <article class="order-card">
          <div class="order-card-top">
            <span class="meja-tag">Meja ${pad2(ord.nomorMeja)}</span>
            <span class="lunas-tag">LUNAS</span>
          </div>
          <div class="order-customer">${esc(ord.namaPelanggan)}</div>
          <div class="order-meta">${esc(ord.kodePesanan)} · ${ord.tanggal.slice(11, 16)} WIB</div>
          <ul class="order-items">${itemsHtml}</ul>
          ${noteHtml}
          <div class="order-card-foot">
            <strong>${fmtRp(ord.total)}</strong>
            ${actionHtml}
          </div>
        </article>
      `;
    }).join('');

    el.querySelectorAll('[data-ord-id]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        btn.disabled = true;
        await fetch('../api/orders.php', {
          method: 'PATCH',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            idPesanan: Number(btn.dataset.ordId),
            status: btn.dataset.next,
          }),
        });
        await loadOrders();
      });
    });
  }

  // --- 2. Kelola Menu & Stok ---
  let allMenus = [];
  const dialogMenu = document.getElementById('dialog-menu');

  async function loadMenus() {
    const res = await fetch('../api/menu.php');
    const json = await res.json();
    if (!json.success) return;
    allMenus = json.data;
    renderMenuTable();
  }

  function renderMenuTable() {
    const q = document.getElementById('menu-search').value.trim().toLowerCase();
    const cat = document.getElementById('menu-cat-filter').value;

    const availCount = allMenus.filter((m) => m.tersedia).length;
    const emptyCount = allMenus.length - availCount;
    document.getElementById('menu-stock-summary').textContent = `${availCount} tersedia · ${emptyCount} habis`;

    const filtered = allMenus.filter((m) => {
      const matchCat = cat === 'Semua' || m.kategori === cat;
      const matchQ = q === '' || m.namaMenu.toLowerCase().includes(q) || m.deskripsi.toLowerCase().includes(q);
      return matchCat && matchQ;
    });

    const tbody = document.getElementById('kasir-menu-tbody');
    tbody.innerHTML = filtered.map((m) => `
      <tr>
        <th>
          <div style="font-weight:700;">${esc(m.namaMenu)}</div>
          <div style="font-size:0.75rem; font-weight:400; color:var(--ws-text-muted);">${esc(m.deskripsi)}</div>
        </th>
        <td>${esc(m.kategori)}</td>
        <td><strong>${fmtRp(m.harga)}</strong></td>
        <td>
          <label class="switch-wrap">
            <input type="checkbox" class="switch-input" data-toggle-id="${m.idMenu}" ${m.tersedia ? 'checked' : ''}>
            <span style="color:${m.tersedia ? 'var(--ws-success)' : 'var(--ws-danger)'};">${m.tersedia ? 'Tersedia' : 'Habis'}</span>
          </label>
        </td>
        <td>
          <div style="display:flex; gap:0.4rem;">
            <button type="button" class="btn-sm" data-edit-id="${m.idMenu}">Edit</button>
            <button type="button" class="btn-sm danger" data-del-id="${m.idMenu}">Hapus</button>
          </div>
        </td>
      </tr>
    `).join('');

    tbody.querySelectorAll('[data-toggle-id]').forEach((sw) => {
      sw.addEventListener('change', async () => {
        await fetch('../api/menu.php', {
          method: 'PATCH',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ idMenu: Number(sw.dataset.toggleId), toggleOnly: true, tersedia: sw.checked }),
        });
        loadMenus();
      });
    });

    tbody.querySelectorAll('[data-edit-id]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const m = allMenus.find((x) => x.idMenu === Number(btn.dataset.editId));
        if (!m) return;
        document.getElementById('dialog-menu-title').textContent = 'Edit Menu';
        document.getElementById('fm-id').value = m.idMenu;
        document.getElementById('fm-nama').value = m.namaMenu;
        document.getElementById('fm-kategori').value = m.kategori;
        document.getElementById('fm-deskripsi').value = m.deskripsi;
        document.getElementById('fm-harga').value = m.harga;
        document.getElementById('fm-stok').value = m.stok;
        document.getElementById('fm-tersedia').checked = m.tersedia;
        dialogMenu.showModal();
      });
    });

    tbody.querySelectorAll('[data-del-id]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        if (!confirm('Hapus menu ini dari katalog?')) return;
        const res = await fetch('../api/menu.php', {
          method: 'DELETE',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ idMenu: Number(btn.dataset.delId) }),
        });
        const json = await res.json();
        if (json.softDeleted) alert(json.message);
        loadMenus();
      });
    });
  }

  document.getElementById('menu-search').addEventListener('input', renderMenuTable);
  document.getElementById('menu-cat-filter').addEventListener('change', renderMenuTable);

  document.getElementById('btn-add-menu').addEventListener('click', () => {
    document.getElementById('dialog-menu-title').textContent = 'Tambah Menu Baru';
    document.getElementById('form-menu').reset();
    document.getElementById('fm-id').value = '';
    document.getElementById('fm-tersedia').checked = true;
    dialogMenu.showModal();
  });

  document.getElementById('btn-close-menu-dialog').addEventListener('click', () => dialogMenu.close());
  document.getElementById('btn-cancel-menu-dialog').addEventListener('click', () => dialogMenu.close());

  document.getElementById('form-menu').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('fm-id').value;
    const payload = {
      idMenu: id ? Number(id) : undefined,
      namaMenu: document.getElementById('fm-nama').value.trim(),
      kategori: document.getElementById('fm-kategori').value,
      deskripsi: document.getElementById('fm-deskripsi').value.trim(),
      harga: Number(document.getElementById('fm-harga').value),
      stok: Number(document.getElementById('fm-stok').value),
      tersedia: document.getElementById('fm-tersedia').checked,
    };

    const res = await fetch('../api/menu.php', {
      method: id ? 'PUT' : 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const json = await res.json();
    if (!json.success) {
      alert(json.message || 'Gagal menyimpan menu.');
      return;
    }
    dialogMenu.close();
    loadMenus();
  });

  // --- 3. Rekapitulasi Penjualan ---
  let latestRekap = null;

  async function loadRekap() {
    const start = document.getElementById('rekap-start').value;
    const end = document.getElementById('rekap-end').value;
    const res = await fetch(`../api/reports.php?start=${encodeURIComponent(start)}&end=${encodeURIComponent(end)}`);
    const json = await res.json();
    if (!json.success) return;
    latestRekap = json;

    document.getElementById('rekap-total-omzet').textContent = fmtRp(json.summary.totalPendapatan);
    document.getElementById('rekap-total-tx').textContent = json.summary.jumlahTransaksi;
    document.getElementById('rekap-top-menu').textContent = json.summary.menuTerlaris.namaMenu;
    document.getElementById('rekap-top-porsi').textContent = json.summary.menuTerlaris.porsi
      ? `${json.summary.menuTerlaris.porsi} porsi terjual`
      : '';

    const tbody = document.getElementById('rekap-tx-tbody');
    if (json.transactions.length === 0) {
      tbody.innerHTML = `<tr><td colspan="8" style="text-align:center; color:var(--ws-text-muted); padding:1.5rem;">Tidak ada transaksi pada periode ini.</td></tr>`;
      return;
    }
    tbody.innerHTML = json.transactions.map((tx) => `
      <tr>
        <th>${esc(tx.kodePesanan)}</th>
        <td>${esc(tx.tanggal.slice(0, 16))}</td>
        <td>Meja ${pad2(tx.nomorMeja)}</td>
        <td>${esc(tx.namaPelanggan)}</td>
        <td>${esc(tx.itemsSummary)}</td>
        <td>${esc(tx.metode)}</td>
        <td><strong>${fmtRp(tx.total)}</strong></td>
        <td><span class="lunas-tag">LUNAS</span></td>
      </tr>
    `).join('');
  }

  document.getElementById('btn-kasir-print').addEventListener('click', () => window.print());
  document.getElementById('btn-kasir-export-csv').addEventListener('click', () => {
    if (!latestRekap) return;
    const csvEsc = (v) => `"${String(v ?? '').replace(/"/g, '""')}"`;
    const lines = [
      ['Laporan Rekapitulasi Penjualan Warkop Sarjana'],
      [`Periode: ${latestRekap.periode.start} s/d ${latestRekap.periode.end}`],
      [`Total Pendapatan: ${latestRekap.summary.totalPendapatan}`, `Transaksi Lunas: ${latestRekap.summary.jumlahTransaksi}`],
      [],
      ['ID Pesanan', 'Waktu', 'Meja', 'Pelanggan', 'Item', 'Metode Bayar', 'Total (Rp)', 'Status'].map(csvEsc).join(','),
    ];
    for (const tx of latestRekap.transactions) {
      lines.push([
        tx.kodePesanan,
        tx.tanggal.slice(0, 16),
        `Meja ${pad2(tx.nomorMeja)}`,
        tx.namaPelanggan,
        tx.itemsSummary,
        tx.metode,
        tx.total,
        'LUNAS',
      ].map(csvEsc).join(','));
    }
    const blob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `rekap-penjualan-${latestRekap.periode.start}-sd-${latestRekap.periode.end}.csv`;
    a.click();
    URL.revokeObjectURL(url);
  });

  document.getElementById('rekap-start').addEventListener('change', loadRekap);
  document.getElementById('rekap-end').addEventListener('change', loadRekap);
  document.getElementById('btn-rekap-today').addEventListener('click', () => {
    const today = new Date().toISOString().slice(0, 10);
    document.getElementById('rekap-start').value = today;
    document.getElementById('rekap-end').value = today;
    loadRekap();
  });
  document.getElementById('btn-rekap-month').addEventListener('click', () => {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    document.getElementById('rekap-start').value = `${y}-${m}-01`;
    document.getElementById('rekap-end').value = now.toISOString().slice(0, 10);
    loadRekap();
  });

  // Init & Real-time polling (every 3s)
  loadOrders();
  setInterval(loadOrders, 3000);
})();
