<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$pdo = Database::getConnection();

if ($method === 'GET') {
    $kategori = trim((string) ($_GET['kategori'] ?? ''));
    $q = trim((string) ($_GET['q'] ?? ''));

    $sql = 'SELECT idMenu, namaMenu, kategori, deskripsi, harga, stok, tersedia, foto FROM menu WHERE 1=1';
    $params = [];

    if ($kategori !== '' && $kategori !== 'Semua') {
        $sql .= ' AND kategori = ?';
        $params[] = $kategori;
    }
    if ($q !== '') {
        $sql .= ' AND (namaMenu LIKE ? OR deskripsi LIKE ?)';
        $params[] = "%{$q}%";
        $params[] = "%{$q}%";
    }
    $sql .= " ORDER BY CASE kategori WHEN 'Kopi' THEN 1 WHEN 'Non-Kopi' THEN 2 WHEN 'Makanan' THEN 3 ELSE 4 END, idMenu ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['idMenu'] = (int) $row['idMenu'];
        $row['harga'] = (float) $row['harga'];
        $row['stok'] = (int) $row['stok'];
        $row['tersedia'] = (bool) $row['tersedia'];
    }

    jsonResponse(['success' => true, 'data' => $rows]);
}

// Operasi tulis hanya untuk Kasir (BR-04)
requireStaffAuth(['kasir']);
$body = getJsonBody();

if ($method === 'POST') {
    $namaMenu = trim((string) ($body['namaMenu'] ?? ''));
    $kategori = trim((string) ($body['kategori'] ?? 'Kopi'));
    $deskripsi = trim((string) ($body['deskripsi'] ?? ''));
    $harga = (float) ($body['harga'] ?? 0);
    $stok = (int) ($body['stok'] ?? 20);
    $tersedia = isset($body['tersedia']) ? ((bool) $body['tersedia'] ? 1 : 0) : 1;
    $foto = trim((string) ($body['foto'] ?? 'default'));

    $validCategories = ['Kopi', 'Non-Kopi', 'Makanan', 'Camilan'];
    if ($namaMenu === '' || $harga <= 0 || !in_array($kategori, $validCategories, true)) {
        jsonResponse(['success' => false, 'message' => 'Nama menu, kategori valid, dan harga (> 0) wajib diisi.'], 422);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO menu (namaMenu, kategori, deskripsi, harga, stok, tersedia, foto) VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$namaMenu, $kategori, $deskripsi, $harga, $stok, $tersedia, $foto ?: 'default']);

    jsonResponse([
        'success' => true,
        'message' => 'Menu baru berhasil ditambahkan.',
        'idMenu' => (int) $pdo->lastInsertId(),
    ], 201);
}

if ($method === 'PUT' || $method === 'PATCH') {
    $idMenu = (int) ($body['idMenu'] ?? $_GET['id'] ?? 0);
    if ($idMenu <= 0) {
        jsonResponse(['success' => false, 'message' => 'ID menu tidak valid.'], 422);
    }

    $stmtExist = $pdo->prepare('SELECT * FROM menu WHERE idMenu = ?');
    $stmtExist->execute([$idMenu]);
    $existing = $stmtExist->fetch();
    if (!$existing) {
        jsonResponse(['success' => false, 'message' => 'Menu tidak ditemukan.'], 404);
    }

    // Toggle cepat status Tersedia/Habis
    if (isset($body['toggleOnly']) && $body['toggleOnly']) {
        $newStatus = isset($body['tersedia']) ? ((bool) $body['tersedia'] ? 1 : 0) : ((int) $existing['tersedia'] === 1 ? 0 : 1);
        $newStok = $newStatus === 1 ? max(1, (int) $existing['stok']) : 0;
        $stmt = $pdo->prepare('UPDATE menu SET tersedia = ?, stok = ? WHERE idMenu = ?');
        $stmt->execute([$newStatus, $newStok, $idMenu]);
        jsonResponse([
            'success' => true,
            'message' => 'Status ketersediaan menu diperbarui.',
            'tersedia' => (bool) $newStatus,
        ]);
    }

    $namaMenu = trim((string) ($body['namaMenu'] ?? $existing['namaMenu']));
    $kategori = trim((string) ($body['kategori'] ?? $existing['kategori']));
    $deskripsi = trim((string) ($body['deskripsi'] ?? $existing['deskripsi']));
    $harga = isset($body['harga']) ? (float) $body['harga'] : (float) $existing['harga'];
    $stok = isset($body['stok']) ? (int) $body['stok'] : (int) $existing['stok'];
    $tersedia = isset($body['tersedia']) ? ((bool) $body['tersedia'] ? 1 : 0) : (int) $existing['tersedia'];
    $foto = trim((string) ($body['foto'] ?? $existing['foto'] ?? 'default'));

    if ($namaMenu === '' || $harga <= 0) {
        jsonResponse(['success' => false, 'message' => 'Nama menu dan harga (> 0) wajib valid.'], 422);
    }

    $stmt = $pdo->prepare(
        'UPDATE menu SET namaMenu = ?, kategori = ?, deskripsi = ?, harga = ?, stok = ?, tersedia = ?, foto = ? WHERE idMenu = ?'
    );
    $stmt->execute([$namaMenu, $kategori, $deskripsi, $harga, $stok, $tersedia, $foto ?: 'default', $idMenu]);

    jsonResponse(['success' => true, 'message' => 'Data menu berhasil diperbarui.']);
}

if ($method === 'DELETE') {
    $idMenu = (int) ($body['idMenu'] ?? $_GET['id'] ?? 0);
    if ($idMenu <= 0) {
        jsonResponse(['success' => false, 'message' => 'ID menu tidak valid.'], 422);
    }

    $used = (int) $pdo->prepare('SELECT COUNT(*) FROM detail_pesanan WHERE idMenu = ?')->execute([$idMenu])
        ? 0 : 0;
    $stmtCheck = $pdo->prepare('SELECT COUNT(*) FROM detail_pesanan WHERE idMenu = ?');
    $stmtCheck->execute([$idMenu]);
    if ((int) $stmtCheck->fetchColumn() > 0) {
        // Jika sudah ada di riwayat transaksi, nonaktifkan saja agar integritas laporan terjaga
        $stmt = $pdo->prepare('UPDATE menu SET tersedia = 0, stok = 0 WHERE idMenu = ?');
        $stmt->execute([$idMenu]);
        jsonResponse([
            'success' => true,
            'softDeleted' => true,
            'message' => 'Menu memiliki riwayat transaksi sehingga dinonaktifkan menjadi Habis agar laporan tetap akurat.',
        ]);
    }

    $stmt = $pdo->prepare('DELETE FROM menu WHERE idMenu = ?');
    $stmt->execute([$idMenu]);
    jsonResponse(['success' => true, 'message' => 'Menu berhasil dihapus.']);
}

jsonResponse(['success' => false, 'message' => 'Metode tidak didukung.'], 405);
