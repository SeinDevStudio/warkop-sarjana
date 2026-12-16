<?php
require_once dirname(__DIR__) . '/api/helpers.php';
$user = getCurrentStaffUser();
if ($user) {
    $role = $user['role'] ?? 'kasir';
    header('Location: ' . ($role === 'owner' ? 'owner.php' : 'kasir.php'));
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login Staf — Warkop Sarjana</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/tokens.css">
  <link rel="stylesheet" href="../assets/css/staff.css">
</head>
<body>
  <div class="login-page">
    <aside class="login-brand-panel">
      <div style="display:flex; align-items:center; gap:0.6rem; font-weight:700;">
        <span class="sidebar-brand-icon" aria-hidden="true">☕</span>
        <span>Warkop Sarjana</span>
      </div>
      <div>
        <h1>Selamat Datang di<br>Halaman Kasir<br>Warkop Sarjana!</h1>
        <p>Sistem Pemesanan Mandiri &amp; Kasir</p>
      </div>
      <div>
        <a href="../index.php" style="color:rgba(255,255,255,0.75); font-size:0.84rem; text-decoration:none;">← Kembali ke Halaman Pelanggan</a>
      </div>
    </aside>

    <main class="login-form-panel">
      <div class="login-card">
        <span class="login-eyebrow">AREA STAF</span>
        <h2>Masuk</h2>
        <p class="sub">Gunakan akun kasir atau owner Anda.</p>

        <div id="login-error" class="alert-error" hidden></div>

        <form id="form-login">
          <div class="form-group">
            <label for="username">Username</label>
            <input type="text" id="username" class="input-box" placeholder="Masukkan username" required autocomplete="username">
          </div>
          <div class="form-group">
            <label for="password">Password</label>
            <input type="password" id="password" class="input-box" placeholder="Masukkan password" required autocomplete="current-password">
          </div>
          <button type="submit" class="btn-staff-primary" style="width:100%; padding:0.9rem;">Masuk</button>
        </form>

        <div class="demo-hint">
          <strong>Akun Demo:</strong><br>
          Kasir: <code>kasir</code> / <code>kasir123</code> (atau <code>dinielisa</code> / <code>kasir123</code>)<br>
          Owner: <code>owner</code> / <code>owner123</code>
        </div>
      </div>
    </main>
  </div>

  <script>
    document.getElementById('form-login').addEventListener('submit', async (e) => {
      e.preventDefault();
      const errEl = document.getElementById('login-error');
      errEl.hidden = true;

      const username = document.getElementById('username').value.trim();
      const password = document.getElementById('password').value;

      try {
        const res = await fetch('../api/auth.php?action=login', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ username, password }),
        });
        const json = await res.json();
        if (!json.success) {
          errEl.textContent = json.message || 'Login gagal.';
          errEl.hidden = false;
          return;
        }
        window.location.href = json.redirect;
      } catch (err) {
        errEl.textContent = 'Gagal terhubung ke server.';
        errEl.hidden = false;
      }
    });
  </script>
</body>
</html>
