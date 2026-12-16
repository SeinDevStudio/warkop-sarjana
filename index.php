<?php
require_once __DIR__ . '/config/database.php';
// Pastikan database siap sejak akses pertama
Database::getConnection();
$mejaParam = isset($_GET['meja']) ? max(1, min(99, (int) $_GET['meja'])) : 5;
$mejaLabel = str_pad((string) $mejaParam, 2, '0', STR_PAD_LEFT);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Warkop Sarjana — Pemesanan Mandiri</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/tokens.css">
  <link rel="stylesheet" href="assets/css/customer.css">
</head>
<body>
  <main class="app-shell">
    <!-- LAYAR 1: SCAN QR & IDENTITAS -->
    <section id="view-identity" class="view-section active" aria-label="Scan QR dan Identitas">
      <header class="hero-banner">
        <div class="brand-pill">
          <span class="brand-icon" aria-hidden="true">☕</span>
          <span>Warkop Sarjana</span>
        </div>
        <h1>Selamat datang di<br>Warkop Sarjana</h1>
        <p>Pesan dari kursimu, bayar digital, lalu pesananmu diantar ke meja.</p>
      </header>

      <div class="identity-card">
        <div class="table-badge-row">
          <span class="table-badge" id="badge-meja-display">
            <span class="dot" aria-hidden="true"></span>
            Meja <span id="meja-number-text"><?= htmlspecialchars($mejaLabel) ?></span>
          </span>
          <button type="button" class="btn-link-subtle" id="btn-open-qr-sim">
            Simulasi Scan QR Meja
          </button>
        </div>

        <h2>Siapa namamu?</h2>
        <div id="identity-error" class="alert-error" hidden></div>

        <form id="form-identity" novalidate>
          <input type="hidden" id="input-meja" value="<?= (int) $mejaParam ?>">
          <label class="field-label" for="input-nama">Nama Pelanggan</label>
          <input
            type="text"
            id="input-nama"
            class="input-control"
            placeholder="Contoh: Rina"
            maxlength="80"
            required
            autocomplete="name"
          >
          <div style="margin-top: 1rem;">
            <button type="submit" class="btn-primary">Mulai Pesan</button>
          </div>
          <p class="helper-note">Nama dipakai kasir untuk memanggil &amp; mengantar pesananmu.</p>
        </form>

        <div class="staff-footer-links">
          <a href="qr-meja.php">Cetak QR Meja</a>
          <a href="staff/login.php">Login Kasir / Owner</a>
        </div>
      </div>
    </section>

    <!-- LAYAR 2: E-MENU & KERANJANG -->
    <section id="view-menu" class="view-section" aria-label="Daftar e-Menu">
      <header class="menu-header">
        <div class="menu-topbar">
          <div class="brand-pill" style="margin-bottom:0; color: var(--ws-primary);">
            <span class="brand-icon" style="background:var(--ws-primary); color:#fff;" aria-hidden="true">☕</span>
            <span>Warkop Sarjana</span>
          </div>
          <button type="button" class="table-badge" id="btn-change-identity" title="Ubah nama atau meja">
            <span class="dot" aria-hidden="true"></span>
            Meja <span id="menu-meja-text"><?= htmlspecialchars($mejaLabel) ?></span>
          </button>
        </div>

        <div class="greeting-box">
          <small>Selamat datang kembali</small>
          <h2>Halo, <span id="menu-customer-name">Pelanggan</span></h2>
          <p>Mau ngopi atau ngemil apa hari ini?</p>
        </div>

        <div class="category-tabs" role="tablist" aria-label="Kategori Menu">
          <button type="button" class="cat-tab" role="tab" aria-selected="true" data-category="Semua">Semua</button>
          <button type="button" class="cat-tab" role="tab" aria-selected="false" data-category="Kopi">Kopi</button>
          <button type="button" class="cat-tab" role="tab" aria-selected="false" data-category="Non-Kopi">Non-Kopi</button>
          <button type="button" class="cat-tab" role="tab" aria-selected="false" data-category="Makanan">Makanan</button>
          <button type="button" class="cat-tab" role="tab" aria-selected="false" data-category="Camilan">Camilan</button>
        </div>
      </header>

      <div id="menu-grid" class="menu-grid" aria-live="polite"></div>

      <div id="floating-cart-wrap" class="floating-cart-wrap">
        <div class="floating-cart">
          <div class="floating-cart-info">
            <small><span id="cart-count-text">0</span> item di keranjang</small>
            <strong id="cart-total-text">Rp 0</strong>
          </div>
          <button type="button" class="btn-cart-cta" id="btn-goto-checkout">Lihat Keranjang</button>
        </div>
      </div>
    </section>

    <!-- LAYAR 3: CHECKOUT & PEMBAYARAN -->
    <section id="view-checkout" class="view-section" aria-label="Checkout dan Pembayaran">
      <header class="checkout-topbar">
        <button type="button" class="btn-back" id="btn-back-menu">← Kembali ke menu</button>
        <span class="table-badge">
          <span class="dot" aria-hidden="true"></span>
          Meja <span id="checkout-meja-text"><?= htmlspecialchars($mejaLabel) ?></span>
        </span>
      </header>

      <div class="checkout-body">
        <div class="card-box">
          <h3>Pesananmu</h3>
          <div id="checkout-items"></div>
        </div>

        <div class="card-box">
          <h3>Catatan Pesanan</h3>
          <textarea
            id="input-catatan"
            class="textarea-control"
            rows="2"
            placeholder="Contoh: es sedikit, gula terpisah"
          ></textarea>
          <div class="note-chips">
            <button type="button" class="note-chip" data-note="Es sedikit">Es sedikit</button>
            <button type="button" class="note-chip" data-note="Gula terpisah">Gula terpisah</button>
            <button type="button" class="note-chip" data-note="Tanpa es">Tanpa es</button>
            <button type="button" class="note-chip" data-note="Tidak pedas">Tidak pedas</button>
            <button type="button" class="note-chip" data-note="Tanpa gula">Tanpa gula</button>
          </div>
        </div>

        <div class="card-box">
          <h3>Metode Pembayaran Digital</h3>
          <div class="payment-methods">
            <label class="pay-option">
              <div class="pay-option-left">
                <span class="pay-badge">Q</span>
                <div>
                  <strong>QRIS</strong>
                  <small>Scan kode QR, semua e-wallet</small>
                </div>
              </div>
              <input type="radio" name="metode" value="QRIS" checked>
            </label>
            <label class="pay-option">
              <div class="pay-option-left">
                <span class="pay-badge">D</span>
                <div>
                  <strong>DANA</strong>
                  <small>Saldo DANA</small>
                </div>
              </div>
              <input type="radio" name="metode" value="DANA">
            </label>
            <label class="pay-option">
              <div class="pay-option-left">
                <span class="pay-badge">G</span>
                <div>
                  <strong>GoPay</strong>
                  <small>Saldo GoPay</small>
                </div>
              </div>
              <input type="radio" name="metode" value="GoPay">
            </label>
            <label class="pay-option">
              <div class="pay-option-left">
                <span class="pay-badge">O</span>
                <div>
                  <strong>OVO</strong>
                  <small>Saldo OVO</small>
                </div>
              </div>
              <input type="radio" name="metode" value="OVO">
            </label>
            <label class="pay-option">
              <div class="pay-option-left">
                <span class="pay-badge">S</span>
                <div>
                  <strong>ShopeePay</strong>
                  <small>Saldo ShopeePay</small>
                </div>
              </div>
              <input type="radio" name="metode" value="ShopeePay">
            </label>
          </div>
        </div>

        <div class="card-box">
          <div class="summary-row">
            <span>Subtotal (<span id="checkout-item-count">0</span> item)</span>
            <span id="checkout-subtotal">Rp 0</span>
          </div>
          <div class="summary-row">
            <span>Biaya layanan</span>
            <span>Rp 0</span>
          </div>
          <div class="summary-row total">
            <span>Total Bayar</span>
            <span id="checkout-total">Rp 0</span>
          </div>
        </div>
      </div>

      <div class="floating-cart-wrap visible" id="checkout-pay-bar">
        <div class="floating-cart">
          <div class="floating-cart-info">
            <small>Total · via <span id="selected-method-label">QRIS</span></small>
            <strong id="checkout-bar-total">Rp 0</strong>
          </div>
          <button type="button" class="btn-cart-cta" id="btn-pay-now">Bayar Sekarang</button>
        </div>
      </div>
    </section>

    <!-- LAYAR 4: STATUS & STRUK DIGITAL -->
    <section id="view-receipt" class="view-section" aria-label="Status dan Struk Digital">
      <header class="checkout-topbar no-print">
        <div class="brand-pill" style="margin-bottom:0; color: var(--ws-primary);">
          <span class="brand-icon" style="background:var(--ws-primary); color:#fff;" aria-hidden="true">☕</span>
          <span>Warkop Sarjana</span>
        </div>
        <span class="table-badge">
          <span class="dot" aria-hidden="true"></span>
          Meja <span id="receipt-meja-badge">05</span>
        </span>
      </header>

      <div class="receipt-wrap">
        <div class="receipt-card">
          <div class="receipt-status-head">
            <div class="check-circle" aria-hidden="true">✓</div>
            <div><span class="badge-lunas">LUNAS</span></div>
            <h2>Pembayaran Berhasil</h2>
            <p>Terima kasih, <span id="receipt-customer-inline">Pelanggan</span>! Pesananmu sudah masuk ke kasir.</p>
            <span class="live-status-pill" id="receipt-live-status">Menunggu Diproses Kasir</span>
          </div>

          <div class="receipt-meta">
            <div class="meta-row"><span>ID Pesanan</span><strong id="receipt-kode">-</strong></div>
            <div class="meta-row"><span>Nomor Meja</span><strong id="receipt-meja">-</strong></div>
            <div class="meta-row"><span>Waktu Transaksi</span><strong id="receipt-waktu">-</strong></div>
            <div class="meta-row"><span>Metode Bayar</span><strong id="receipt-metode">-</strong></div>
          </div>

          <div>
            <strong style="font-size:0.85rem;">Detail Item</strong>
            <div id="receipt-items" class="receipt-meta" style="border-top:none; margin-top:0.4rem;"></div>
          </div>

          <div class="meta-row" id="receipt-note-row" style="font-size:0.83rem; margin-bottom:0.75rem;" hidden>
            <span style="color:var(--ws-text-muted);">Catatan</span>
            <strong id="receipt-note"></strong>
          </div>

          <div class="summary-row total" style="margin-bottom:1rem;">
            <span>Total Dibayar</span>
            <span id="receipt-total">Rp 0</span>
          </div>

          <div class="status-tracker" aria-label="Progres Status Pesanan">
            <div class="tracker-step done" id="step-lunas">
              <span class="tracker-dot"></span>
              <span>Pembayaran lunas</span>
            </div>
            <div class="tracker-step" id="step-diproses">
              <span class="tracker-dot"></span>
              <span>Kasir memproses pesanan</span>
            </div>
            <div class="tracker-step" id="step-selesai">
              <span class="tracker-dot"></span>
              <span>Disajikan di mejamu</span>
            </div>
          </div>

          <div class="no-print" style="display:flex; flex-direction:column; gap:0.6rem;">
            <button type="button" class="btn-primary" id="btn-print-receipt">Unduh / Simpan Struk</button>
            <button type="button" class="btn-secondary" id="btn-order-again">Pesan Lagi</button>
            <p class="helper-note" style="margin:0.2rem 0 0;">Di jendela cetak, pilih "Simpan sebagai PDF" untuk menyimpan struk.</p>
          </div>
        </div>
      </div>
    </section>
  </main>

  <!-- DIALOG SIMULASI SCAN QR MEJA -->
  <dialog id="dialog-qr-sim" closedby="any" aria-labelledby="qr-sim-title">
    <div class="dialog-body">
      <div class="dialog-head">
        <h1 id="qr-sim-title">Simulasi Scan QR Meja</h1>
        <button type="button" class="dialog-close" data-close-dialog="dialog-qr-sim" aria-label="Tutup">✕</button>
      </div>
      <p style="font-size:0.86rem; color:var(--ws-text-muted); margin-top:0;">
        Pilih nomor meja seolah-olah Anda memindai stiker QR di sudut meja Warkop Sarjana:
      </p>
      <div style="display:grid; grid-template-columns: repeat(5, 1fr); gap:0.5rem; margin:1rem 0;">
        <?php for ($i = 1; $i <= 10; $i++): ?>
          <button type="button" class="btn-secondary qr-pick-btn" data-meja="<?= $i ?>" style="padding:0.65rem 0.25rem; font-size:0.85rem;">
            Meja <?= str_pad((string) $i, 2, '0', STR_PAD_LEFT) ?>
          </button>
        <?php endfor; ?>
      </div>
    </div>
  </dialog>

  <!-- DIALOG VERIFIKASI PEMBAYARAN E-WALLET -->
  <dialog id="dialog-ewallet" closedby="none" aria-labelledby="ewallet-title">
    <div class="dialog-body">
      <div class="dialog-head">
        <h1 id="ewallet-title">Pembayaran <span id="ewallet-method-name">QRIS</span></h1>
        <button type="button" class="dialog-close" id="btn-cancel-ewallet" aria-label="Batal">✕</button>
      </div>

      <div id="ewallet-error" class="alert-error" hidden></div>

      <div class="ewallet-sim-box">
        <div style="font-size:0.8rem; color:var(--ws-text-muted); margin-bottom:0.35rem;">Kode Pesanan: <strong id="ewallet-kode">-</strong></div>
        <div style="font-size:1.4rem; font-weight:800; color:var(--ws-primary); margin-bottom:0.75rem;" id="ewallet-amount">Rp 0</div>
        <svg width="128" height="128" viewBox="0 0 120 120" aria-label="Simulasi Kode QR Pembayaran" style="background:#fff; padding:8px; border-radius:10px; border:1px solid var(--ws-border);">
          <rect x="8" y="8" width="32" height="32" fill="#3E2723" rx="3"/>
          <rect x="14" y="14" width="20" height="20" fill="#fff" rx="2"/>
          <rect x="19" y="19" width="10" height="10" fill="#3E2723"/>
          <rect x="80" y="8" width="32" height="32" fill="#3E2723" rx="3"/>
          <rect x="86" y="14" width="20" height="20" fill="#fff" rx="2"/>
          <rect x="91" y="19" width="10" height="10" fill="#3E2723"/>
          <rect x="8" y="80" width="32" height="32" fill="#3E2723" rx="3"/>
          <rect x="14" y="86" width="20" height="20" fill="#fff" rx="2"/>
          <rect x="19" y="91" width="10" height="10" fill="#3E2723"/>
          <rect x="48" y="14" width="10" height="10" fill="#3E2723"/>
          <rect x="62" y="24" width="10" height="10" fill="#3E2723"/>
          <rect x="48" y="48" width="24" height="24" fill="#3E2723" rx="3"/>
          <rect x="14" y="52" width="14" height="14" fill="#3E2723"/>
          <rect x="82" y="54" width="18" height="10" fill="#3E2723"/>
          <rect x="52" y="82" width="14" height="14" fill="#3E2723"/>
          <rect x="78" y="80" width="28" height="28" fill="#3E2723" rx="3"/>
          <rect x="85" y="87" width="14" height="14" fill="#fff"/>
        </svg>
        <p style="font-size:0.76rem; color:var(--ws-text-muted); margin:0.65rem 0 0;">
          Mode simulasi E-Wallet sesuai State Diagram Pemesanan (Lunas / Gagal).
        </p>
      </div>

      <div style="display:flex; flex-direction:column; gap:0.55rem;">
        <button type="button" class="btn-primary" id="btn-confirm-ewallet-ok">Konfirmasi Bayar (Simulasi Berhasil)</button>
        <button type="button" class="btn-secondary" id="btn-confirm-ewallet-fail" style="color:var(--ws-danger); border-color:#F5C6CB;">Simulasi Pembayaran Gagal</button>
      </div>
    </div>
  </dialog>

  <script src="assets/js/customer.js"></script>
</body>
</html>
