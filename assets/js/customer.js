(() => {
  'use strict';

  const state = {
    nama: localStorage.getItem('ws_nama') || '',
    meja: Number(document.getElementById('input-meja')?.value || localStorage.getItem('ws_meja') || 5),
    menus: [],
    category: 'Semua',
    cart: JSON.parse(localStorage.getItem('ws_cart') || '{}'),
    activeOrderKode: localStorage.getItem('ws_last_kode') || '',
    lastOrder: null,
    pollReceiptTimer: null,
    pollMenuTimer: null,
  };

  const formatRupiah = (n) => 'Rp ' + Number(n || 0).toLocaleString('id-ID');
  const pad2 = (n) => String(n).padStart(2, '0');

  // Light-dismiss fallback for <dialog closedby="any">
  if (!('closedBy' in HTMLDialogElement.prototype)) {
    document.querySelectorAll('dialog[closedby="any"]').forEach((dlg) => {
      let pressedOut = false;
      const isOut = (e) => {
        const r = dlg.getBoundingClientRect();
        return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
      };
      dlg.addEventListener('pointerdown', (e) => { pressedOut = isOut(e); });
      dlg.addEventListener('pointerup', (e) => { if (pressedOut && isOut(e)) dlg.close(); });
    });
  }

  document.querySelectorAll('[data-close-dialog]').forEach((btn) => {
    btn.addEventListener('click', () => {
      document.getElementById(btn.dataset.closeDialog)?.close();
    });
  });

  function showView(viewId) {
    document.querySelectorAll('.view-section').forEach((el) => {
      el.classList.toggle('active', el.id === viewId);
    });
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function updateMejaDisplay() {
    const label = pad2(state.meja);
    document.getElementById('meja-number-text').textContent = label;
    document.getElementById('menu-meja-text').textContent = label;
    document.getElementById('checkout-meja-text').textContent = label;
    document.getElementById('receipt-meja-badge').textContent = label;
    document.getElementById('input-meja').value = state.meja;
  }

  function menuSvg(kategori) {
    if (kategori === 'Kopi') {
      return `<svg width="64" height="64" viewBox="0 0 64 64" fill="none" aria-hidden="true">
        <rect x="16" y="20" width="28" height="28" rx="6" fill="#5D4037"/>
        <path d="M44 26h5a5 5 0 0 1 0 10h-5" stroke="#5D4037" stroke-width="4" stroke-linecap="round"/>
        <path d="M22 14c0-3 3-4 3-7M30 14c0-3 3-4 3-7M38 14c0-3 3-4 3-7" stroke="#8D6E63" stroke-width="2.5" stroke-linecap="round"/>
        <ellipse cx="30" cy="24" rx="11" ry="3" fill="#D7CCC8"/>
      </svg>`;
    }
    if (kategori === 'Non-Kopi') {
      return `<svg width="64" height="64" viewBox="0 0 64 64" fill="none" aria-hidden="true">
        <path d="M20 18h24l-3 32H23L20 18z" fill="#689F38" fill-opacity="0.85"/>
        <path d="M22 28h20l-2 22H24l-2-22z" fill="#8BC34A"/>
        <path d="M36 10l-4 24" stroke="#3E2723" stroke-width="3" stroke-linecap="round"/>
      </svg>`;
    }
    if (kategori === 'Makanan') {
      return `<svg width="64" height="64" viewBox="0 0 64 64" fill="none" aria-hidden="true">
        <ellipse cx="32" cy="40" rx="22" ry="8" fill="#8D6E63"/>
        <path d="M16 38c0-9 7-16 16-16s16 7 16 16H16z" fill="#FFB74D"/>
        <circle cx="28" cy="31" r="4" fill="#E65100"/>
        <circle cx="38" cy="33" r="3" fill="#2E7D32"/>
      </svg>`;
    }
    return `<svg width="64" height="64" viewBox="0 0 64 64" fill="none" aria-hidden="true">
      <rect x="18" y="24" width="28" height="24" rx="5" fill="#D84315" fill-opacity="0.85"/>
      <path d="M22 24l2-10M29 24l1-12M36 24l-1-11M42 24l2-9" stroke="#FFB300" stroke-width="4" stroke-linecap="round"/>
    </svg>`;
  }

  async function loadMenus() {
    try {
      const res = await fetch('api/menu.php');
      const json = await res.json();
      if (json.success) {
        state.menus = json.data;
        // Hapus item keranjang jika stok berubah menjadi Habis
        let changed = false;
        for (const id of Object.keys(state.cart)) {
          const m = state.menus.find((x) => x.idMenu === Number(id));
          if (!m || !m.tersedia) {
            delete state.cart[id];
            changed = true;
          }
        }
        if (changed) saveCart();
        renderMenuGrid();
        renderFloatingCart();
      }
    } catch (err) {
      console.error('Gagal memuat menu:', err);
    }
  }

  function saveCart() {
    localStorage.setItem('ws_cart', JSON.stringify(state.cart));
  }

  function updateCart(idMenu, delta) {
    const menu = state.menus.find((m) => m.idMenu === idMenu);
    if (!menu || !menu.tersedia) return;
    const current = state.cart[idMenu] || 0;
    const next = current + delta;
    if (next <= 0) {
      delete state.cart[idMenu];
    } else {
      state.cart[idMenu] = next;
    }
    saveCart();
    renderMenuGrid();
    renderFloatingCart();
    if (document.getElementById('view-checkout').classList.contains('active')) {
      renderCheckout();
    }
  }

  function renderMenuGrid() {
    const grid = document.getElementById('menu-grid');
    const filtered = state.category === 'Semua'
      ? state.menus
      : state.menus.filter((m) => m.kategori === state.category);

    if (filtered.length === 0) {
      grid.innerHTML = `<p style="grid-column:1/-1; text-align:center; color:var(--ws-text-muted); padding:2rem 0;">Belum ada menu pada kategori ini.</p>`;
      return;
    }

    grid.innerHTML = filtered.map((m) => {
      const qty = state.cart[m.idMenu] || 0;
      const avail = m.tersedia;
      const actionHtml = !avail
        ? `<button type="button" class="btn-add" disabled>Habis</button>`
        : qty > 0
          ? `<div class="qty-stepper">
               <button type="button" class="qty-btn" data-qty-id="${m.idMenu}" data-delta="-1" aria-label="Kurangi ${m.namaMenu}">−</button>
               <span class="qty-val">${qty}</span>
               <button type="button" class="qty-btn" data-qty-id="${m.idMenu}" data-delta="1" aria-label="Tambah ${m.namaMenu}">+</button>
             </div>`
          : `<button type="button" class="btn-add" data-qty-id="${m.idMenu}" data-delta="1">Tambah</button>`;

      return `
        <article class="menu-card ${avail ? '' : 'out-of-stock'}">
          <div class="menu-thumb">
            <span class="status-badge ${avail ? 'available' : 'unavailable'}">${avail ? 'Tersedia' : 'Habis'}</span>
            ${menuSvg(m.kategori)}
          </div>
          <div class="menu-body">
            <h3 class="menu-title">${escapeHtml(m.namaMenu)}</h3>
            <p class="menu-desc">${escapeHtml(m.deskripsi)}</p>
            <div class="menu-footer">
              <span class="menu-price">${formatRupiah(m.harga)}</span>
              ${actionHtml}
            </div>
          </div>
        </article>
      `;
    }).join('');

    grid.querySelectorAll('[data-qty-id]').forEach((btn) => {
      btn.addEventListener('click', () => {
        updateCart(Number(btn.dataset.qtyId), Number(btn.dataset.delta));
      });
    });
  }

  function getCartTotals() {
    let count = 0;
    let total = 0;
    const items = [];
    for (const [idStr, qty] of Object.entries(state.cart)) {
      const m = state.menus.find((x) => x.idMenu === Number(idStr));
      if (m && qty > 0) {
        count += qty;
        total += m.harga * qty;
        items.push({ ...m, jumlah: qty, subtotal: m.harga * qty });
      }
    }
    return { count, total, items };
  }

  function renderFloatingCart() {
    const { count, total } = getCartTotals();
    const wrap = document.getElementById('floating-cart-wrap');
    document.getElementById('cart-count-text').textContent = count;
    document.getElementById('cart-total-text').textContent = formatRupiah(total);
    wrap.classList.toggle('visible', count > 0);
  }

  function renderCheckout() {
    const { count, total, items } = getCartTotals();
    const container = document.getElementById('checkout-items');

    if (items.length === 0) {
      showView('view-menu');
      return;
    }

    container.innerHTML = items.map((item) => `
      <div class="cart-item-row">
        <div>
          <div class="cart-item-name">${escapeHtml(item.namaMenu)}</div>
          <div class="cart-item-price">${formatRupiah(item.harga)}</div>
        </div>
        <div class="qty-stepper">
          <button type="button" class="qty-btn" data-co-id="${item.idMenu}" data-delta="-1">−</button>
          <span class="qty-val">${item.jumlah}</span>
          <button type="button" class="qty-btn" data-co-id="${item.idMenu}" data-delta="1">+</button>
        </div>
      </div>
    `).join('');

    container.querySelectorAll('[data-co-id]').forEach((btn) => {
      btn.addEventListener('click', () => {
        updateCart(Number(btn.dataset.coId), Number(btn.dataset.delta));
      });
    });

    document.getElementById('checkout-item-count').textContent = count;
    document.getElementById('checkout-subtotal').textContent = formatRupiah(total);
    document.getElementById('checkout-total').textContent = formatRupiah(total);
    document.getElementById('checkout-bar-total').textContent = formatRupiah(total);
  }

  function renderReceipt(order) {
    state.lastOrder = order;
    document.getElementById('receipt-customer-inline').textContent = order.namaPelanggan;
    document.getElementById('receipt-kode').textContent = order.kodePesanan;
    document.getElementById('receipt-meja').textContent = pad2(order.nomorMeja);
    document.getElementById('receipt-meja-badge').textContent = pad2(order.nomorMeja);
    document.getElementById('receipt-waktu').textContent = order.tanggal;
    document.getElementById('receipt-metode').textContent = order.metode || 'QRIS';
    document.getElementById('receipt-total').textContent = formatRupiah(order.total);

    const itemsEl = document.getElementById('receipt-items');
    itemsEl.innerHTML = (order.items || []).map((it) => `
      <div class="meta-row">
        <span>${it.jumlah}× ${escapeHtml(it.namaMenu)}</span>
        <strong>${formatRupiah(it.subtotal)}</strong>
      </div>
    `).join('');

    const noteRow = document.getElementById('receipt-note-row');
    if (order.catatan && order.catatan.trim() !== '') {
      noteRow.hidden = false;
      document.getElementById('receipt-note').textContent = order.catatan;
    } else {
      noteRow.hidden = true;
    }

    // Status pill & 3-step tracker
    const pill = document.getElementById('receipt-live-status');
    const stepDiproses = document.getElementById('step-diproses');
    const stepSelesai = document.getElementById('step-selesai');

    stepDiproses.className = 'tracker-step';
    stepSelesai.className = 'tracker-step';
    pill.classList.remove('done');

    if (order.status === 'Lunas') {
      pill.textContent = 'Pesanan Masuk (Menunggu Kasir)';
      stepDiproses.classList.add('current');
    } else if (order.status === 'Sedang Diproses') {
      pill.textContent = 'Sedang Diproses Kasir';
      stepDiproses.classList.add('done');
      stepSelesai.classList.add('current');
    } else if (order.status === 'Selesai Disajikan') {
      pill.textContent = 'Selesai Disajikan di Mejamu';
      pill.classList.add('done');
      stepDiproses.classList.add('done');
      stepSelesai.classList.add('done');
    }
  }

  function startReceiptPolling(kode) {
    stopReceiptPolling();
    state.pollReceiptTimer = setInterval(async () => {
      try {
        const res = await fetch(`api/orders.php?kode=${encodeURIComponent(kode)}`);
        const json = await res.json();
        if (json.success && json.data) {
          renderReceipt(json.data);
          if (json.data.status === 'Selesai Disajikan') {
            stopReceiptPolling();
          }
        }
      } catch (e) { /* ignore transient poll errors */ }
    }, 3000);
  }

  function stopReceiptPolling() {
    if (state.pollReceiptTimer) {
      clearInterval(state.pollReceiptTimer);
      state.pollReceiptTimer = null;
    }
  }

  function escapeHtml(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  // --- Event Listeners ---
  document.getElementById('btn-open-qr-sim').addEventListener('click', () => {
    document.getElementById('dialog-qr-sim').showModal();
  });

  document.querySelectorAll('.qr-pick-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      state.meja = Number(btn.dataset.meja);
      localStorage.setItem('ws_meja', String(state.meja));
      updateMejaDisplay();
      document.getElementById('dialog-qr-sim').close();
    });
  });

  document.getElementById('form-identity').addEventListener('submit', async (e) => {
    e.preventDefault();
    const namaInput = document.getElementById('input-nama');
    const errEl = document.getElementById('identity-error');
    const nama = namaInput.value.trim();

    if (nama === '') {
      errEl.textContent = 'Silakan masukkan nama Anda terlebih dahulu sebelum melihat e-Menu.';
      errEl.hidden = false;
      namaInput.focus();
      return;
    }

    errEl.hidden = true;
    state.nama = nama;
    localStorage.setItem('ws_nama', nama);
    localStorage.setItem('ws_meja', String(state.meja));
    document.getElementById('menu-customer-name').textContent = nama;
    updateMejaDisplay();
    await loadMenus();
    showView('view-menu');
  });

  document.getElementById('btn-change-identity').addEventListener('click', () => {
    showView('view-identity');
  });

  document.querySelectorAll('.cat-tab').forEach((tab) => {
    tab.addEventListener('click', () => {
      document.querySelectorAll('.cat-tab').forEach((t) => t.setAttribute('aria-selected', 'false'));
      tab.setAttribute('aria-selected', 'true');
      state.category = tab.dataset.category;
      renderMenuGrid();
    });
  });

  document.getElementById('btn-goto-checkout').addEventListener('click', () => {
    renderCheckout();
    showView('view-checkout');
  });

  document.getElementById('btn-back-menu').addEventListener('click', () => {
    showView('view-menu');
  });

  document.querySelectorAll('.note-chip').forEach((chip) => {
    chip.addEventListener('click', () => {
      const ta = document.getElementById('input-catatan');
      const val = ta.value.trim();
      const note = chip.dataset.note;
      if (!val.toLowerCase().includes(note.toLowerCase())) {
        ta.value = val ? `${val}, ${note}` : note;
      }
    });
  });

  document.querySelectorAll('input[name="metode"]').forEach((radio) => {
    radio.addEventListener('change', () => {
      document.getElementById('selected-method-label').textContent = radio.value;
    });
  });

  let pendingOrderKode = '';

  document.getElementById('btn-pay-now').addEventListener('click', async () => {
    const { items, total } = getCartTotals();
    if (items.length === 0) return;

    const metode = document.querySelector('input[name="metode"]:checked')?.value || 'QRIS';
    const catatan = document.getElementById('input-catatan').value.trim();
    const btn = document.getElementById('btn-pay-now');
    btn.disabled = true;
    btn.textContent = 'Memproses...';

    try {
      const res = await fetch('api/orders.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'create',
          nama: state.nama,
          nomorMeja: state.meja,
          catatan,
          metode,
          items: items.map((i) => ({ idMenu: i.idMenu, jumlah: i.jumlah })),
        }),
      });
      const json = await res.json();
      if (!json.success) {
        alert(json.message || 'Gagal membuat pesanan.');
        await loadMenus();
        return;
      }

      pendingOrderKode = json.data.kodePesanan;
      document.getElementById('ewallet-method-name').textContent = metode;
      document.getElementById('ewallet-kode').textContent = pendingOrderKode;
      document.getElementById('ewallet-amount').textContent = formatRupiah(total);
      document.getElementById('ewallet-error').hidden = true;
      document.getElementById('dialog-ewallet').showModal();
    } catch (err) {
      alert('Terjadi kesalahan jaringan.');
    } finally {
      btn.disabled = false;
      btn.textContent = 'Bayar Sekarang';
    }
  });

  async function processPayment(simulateFail) {
    const metode = document.querySelector('input[name="metode"]:checked')?.value || 'QRIS';
    const errEl = document.getElementById('ewallet-error');

    const res = await fetch('api/orders.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        action: 'pay',
        kodePesanan: pendingOrderKode,
        metode,
        simulateFail,
      }),
    });
    const json = await res.json();

    if (!json.success) {
      errEl.textContent = json.message || 'Pembayaran gagal.';
      errEl.hidden = false;
      return;
    }

    document.getElementById('dialog-ewallet').close();
    state.cart = {};
    saveCart();
    state.activeOrderKode = json.data.kodePesanan;
    localStorage.setItem('ws_last_kode', state.activeOrderKode);

    renderReceipt(json.data);
    showView('view-receipt');
    startReceiptPolling(state.activeOrderKode);
  }

  document.getElementById('btn-confirm-ewallet-ok').addEventListener('click', () => processPayment(false));
  document.getElementById('btn-confirm-ewallet-fail').addEventListener('click', () => processPayment(true));
  document.getElementById('btn-cancel-ewallet').addEventListener('click', () => {
    document.getElementById('dialog-ewallet').close();
  });

  function downloadReceiptPng(order) {
    if (!order) return;
    const items = order.items || [];
    const width = 640;
    const lineH = 34;
    const baseHeight = 470 + items.length * lineH + (order.catatan ? 42 : 0);

    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = baseHeight;
    const ctx = canvas.getContext('2d');

    // Background & Card
    ctx.fillStyle = '#FAF7F2';
    ctx.fillRect(0, 0, width, baseHeight);
    ctx.fillStyle = '#FFFFFF';
    ctx.strokeStyle = '#E8E0D5';
    ctx.lineWidth = 2;
    ctx.beginPath();
    ctx.roundRect(24, 24, width - 48, baseHeight - 48, 20);
    ctx.fill();
    ctx.stroke();

    // Header
    ctx.fillStyle = '#3E2723';
    ctx.font = 'bold 26px sans-serif';
    ctx.textAlign = 'center';
    ctx.fillText('Warkop Sarjana', width / 2, 74);

    // LUNAS Badge
    ctx.fillStyle = '#2E7D32';
    ctx.beginPath();
    ctx.roundRect(width / 2 - 55, 92, 110, 30, 15);
    ctx.fill();
    ctx.fillStyle = '#FFFFFF';
    ctx.font = 'bold 15px sans-serif';
    ctx.fillText('LUNAS', width / 2, 112);

    ctx.fillStyle = '#2B211E';
    ctx.font = 'bold 20px sans-serif';
    ctx.fillText('Struk Pembayaran Digital', width / 2, 150);

    // Divider
    const drawDash = (y) => {
      ctx.save();
      ctx.strokeStyle = '#D7CCC8';
      ctx.setLineDash([6, 6]);
      ctx.beginPath();
      ctx.moveTo(52, y);
      ctx.lineTo(width - 52, y);
      ctx.stroke();
      ctx.restore();
    };

    const drawRow = (label, value, y, boldVal = true) => {
      ctx.textAlign = 'left';
      ctx.fillStyle = '#6D5D57';
      ctx.font = '16px sans-serif';
      ctx.fillText(label, 52, y);
      ctx.textAlign = 'right';
      ctx.fillStyle = '#2B211E';
      ctx.font = (boldVal ? 'bold ' : '') + '16px sans-serif';
      ctx.fillText(String(value), width - 52, y);
    };

    drawDash(172);
    let y = 204;
    drawRow('ID Pesanan', order.kodePesanan, y); y += 30;
    drawRow('Pelanggan', order.namaPelanggan, y); y += 30;
    drawRow('Nomor Meja', 'Meja ' + pad2(order.nomorMeja), y); y += 30;
    drawRow('Waktu', order.tanggal, y); y += 30;
    drawRow('Metode Bayar', order.metode || 'QRIS', y); y += 22;

    drawDash(y);
    y += 32;
    ctx.textAlign = 'left';
    ctx.fillStyle = '#3E2723';
    ctx.font = 'bold 16px sans-serif';
    ctx.fillText('Detail Pesanan', 52, y);
    y += 28;

    for (const it of items) {
      drawRow(`${it.jumlah}x ${it.namaMenu}`, formatRupiah(it.subtotal), y, false);
      y += lineH;
    }

    if (order.catatan && order.catatan.trim() !== '') {
      drawRow('Catatan', order.catatan, y, false);
      y += 34;
    }

    drawDash(y - 6);
    y += 28;
    ctx.textAlign = 'left';
    ctx.fillStyle = '#2B211E';
    ctx.font = 'bold 20px sans-serif';
    ctx.fillText('Total Dibayar', 52, y);
    ctx.textAlign = 'right';
    ctx.fillStyle = '#3E2723';
    ctx.fillText(formatRupiah(order.total), width - 52, y);

    ctx.textAlign = 'center';
    ctx.fillStyle = '#6D5D57';
    ctx.font = '13px sans-serif';
    ctx.fillText('Terima kasih telah memesan di Warkop Sarjana!', width / 2, baseHeight - 44);

    canvas.toBlob((blob) => {
      if (!blob) return;
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `struk-${order.kodePesanan}.png`;
      document.body.appendChild(a);
      a.click();
      a.remove();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
    }, 'image/png');
  }

  document.getElementById('btn-download-receipt').addEventListener('click', () => {
    downloadReceiptPng(state.lastOrder);
  });

  document.getElementById('btn-print-receipt').addEventListener('click', () => window.print());

  document.getElementById('btn-order-again').addEventListener('click', async () => {
    stopReceiptPolling();
    await loadMenus();
    showView('view-menu');
  });

  // Init
  updateMejaDisplay();
  if (state.nama) {
    document.getElementById('input-nama').value = state.nama;
  }
  // Sinkronisasi status menu berkala setiap 10 detik
  state.pollMenuTimer = setInterval(() => {
    if (document.getElementById('view-menu').classList.contains('active')) {
      loadMenus();
    }
  }, 10000);
})();
