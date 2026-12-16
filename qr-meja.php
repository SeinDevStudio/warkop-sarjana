<?php
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$scheme = $isHttps ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$basePath = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
$baseUrl = "{$scheme}://{$host}{$basePath}";
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Cetak QR Meja — Warkop Sarjana</title>
  <link rel="stylesheet" href="assets/css/tokens.css">
  <style>
    .qr-page { max-width: 960px; margin: 0 auto; padding: 1.5rem; }
    .qr-header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.5rem; }
    .qr-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 1rem; }
    .qr-card { background: var(--ws-surface); border: 1.5px solid var(--ws-border); border-radius: var(--ws-radius-lg); padding: 1.25rem; text-align: center; break-inside: avoid; }
    .qr-card h2 { margin: 0.5rem 0 0.25rem; font-size: 1.15rem; color: var(--ws-primary); }
    .qr-card a { font-size: 0.78rem; color: var(--ws-accent); word-break: break-all; }
    .btn { padding: 0.65rem 1.1rem; border-radius: var(--ws-radius-md); border: none; background: var(--ws-primary); color: #fff; font-weight: 700; cursor: pointer; text-decoration: none; font-size: 0.88rem; }
    .btn-outline { background: var(--ws-surface); color: var(--ws-primary); border: 1.5px solid var(--ws-border); }
    @media print { .no-print { display: none !important; } body { background: #fff; } }
  </style>
</head>
<body>
  <div class="qr-page">
    <div class="qr-header no-print">
      <div>
        <h1 style="margin:0;">Stiker QR Meja Warkop Sarjana</h1>
        <p style="margin:0.25rem 0 0; color:var(--ws-text-muted); font-size:0.9rem;">Klik link meja mana saja untuk langsung menguji alur Scan QR Pelanggan.</p>
      </div>
      <div style="display:flex; gap:0.5rem;">
        <a href="index.php" class="btn btn-outline">Kembali ke Pemesanan</a>
        <button type="button" class="btn" onclick="window.print()">Cetak QR Meja</button>
      </div>
    </div>

    <div class="qr-grid">
      <?php for ($i = 1; $i <= 10; $i++):
        $pad = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
        $target = "{$baseUrl}/index.php?meja={$i}";
      ?>
        <div class="qr-card">
          <div style="font-size:0.75rem; font-weight:700; color:var(--ws-text-muted);">☕ WARKOP SARJANA</div>
          <h2>MEJA <?= $pad ?></h2>
          <img
            src="https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=<?= urlencode($target) ?>"
            alt="QR Code Meja <?= $pad ?>"
            width="140"
            height="140"
            style="margin:0.5rem auto; display:block; border-radius:8px;"
          >
          <a href="index.php?meja=<?= $i ?>">Buka Halaman Meja <?= $pad ?> →</a>
        </div>
      <?php endfor; ?>
    </div>
  </div>
</body>
</html>
