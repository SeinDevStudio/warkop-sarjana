<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$pdo = Database::getConnection();

function fetchOrderFull(PDO $pdo, string $kodePesanan): ?array
{
    $stmt = $pdo->prepare("
        SELECT p.idPesanan, p.kodePesanan, p.tanggal, p.status, p.catatan, p.total, p.disajikanPada,
               pl.nama AS namaPelanggan, pl.nomorMeja,
               pb.idPembayaran, pb.metode, pb.jumlah AS jumlahBayar, pb.statusBayar, pb.waktuBayar,
               s.idStruk, s.waktuCetak
        FROM pesanan p
        JOIN pelanggan pl ON pl.idPelanggan = p.idPelanggan
        LEFT JOIN pembayaran pb ON pb.idPesanan = p.idPesanan
        LEFT JOIN struk s ON s.idPembayaran = pb.idPembayaran
        WHERE p.kodePesanan = ?
        LIMIT 1
    ");
    $stmt->execute([$kodePesanan]);
    $order = $stmt->fetch();
    if (!$order) {
        return null;
    }

    $stmtItems = $pdo->prepare("
        SELECT dp.idMenu, m.namaMenu, dp.jumlah, dp.hargaSatuan, dp.subtotal
        FROM detail_pesanan dp
        JOIN menu m ON m.idMenu = dp.idMenu
        WHERE dp.idPesanan = ?
    ");
    $stmtItems->execute([$order['idPesanan']]);
    $items = $stmtItems->fetchAll();
    foreach ($items as &$item) {
        $item['idMenu'] = (int) $item['idMenu'];
        $item['jumlah'] = (int) $item['jumlah'];
        $item['hargaSatuan'] = (float) $item['hargaSatuan'];
        $item['subtotal'] = (float) $item['subtotal'];
    }

    $order['idPesanan'] = (int) $order['idPesanan'];
    $order['nomorMeja'] = (int) $order['nomorMeja'];
    $order['total'] = (float) $order['total'];
    $order['items'] = $items;

    return $order;
}

if ($method === 'GET') {
    $kode = trim((string) ($_GET['kode'] ?? ''));
    if ($kode !== '') {
        $order = fetchOrderFull($pdo, $kode);
        if (!$order) {
            jsonResponse(['success' => false, 'message' => 'Pesanan tidak ditemukan.'], 404);
        }
        jsonResponse(['success' => true, 'data' => $order]);
    }

    $scope = trim((string) ($_GET['scope'] ?? ''));
    if ($scope === 'kasir') {
        requireStaffAuth(['kasir', 'owner']);
        $today = date('Y-m-d');
        $stmt = $pdo->prepare("
            SELECT p.idPesanan, p.kodePesanan, p.tanggal, p.status, p.catatan, p.total, p.disajikanPada,
                   pl.nama AS namaPelanggan, pl.nomorMeja,
                   pb.metode, pb.statusBayar
            FROM pesanan p
            JOIN pelanggan pl ON pl.idPelanggan = p.idPelanggan
            LEFT JOIN pembayaran pb ON pb.idPesanan = p.idPesanan
            WHERE DATE(p.tanggal) = ?
              AND p.status IN ('Lunas', 'Sedang Diproses', 'Selesai Disajikan')
            ORDER BY p.tanggal DESC
        ");
        $stmt->execute([$today]);
        $orders = $stmt->fetchAll();

        $orderIds = array_column($orders, 'idPesanan');
        $itemsByOrder = [];
        if (!empty($orderIds)) {
            $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
            $stmtItems = $pdo->prepare("
                SELECT dp.idPesanan, dp.jumlah, m.namaMenu
                FROM detail_pesanan dp
                JOIN menu m ON m.idMenu = dp.idMenu
                WHERE dp.idPesanan IN ({$placeholders})
            ");
            $stmtItems->execute($orderIds);
            foreach ($stmtItems->fetchAll() as $it) {
                $itemsByOrder[$it['idPesanan']][] = [
                    'jumlah' => (int) $it['jumlah'],
                    'namaMenu' => $it['namaMenu'],
                ];
            }
        }

        $baru = 0;
        $diproses = 0;
        $selesai = 0;
        $omzet = 0.0;

        foreach ($orders as &$ord) {
            $ord['idPesanan'] = (int) $ord['idPesanan'];
            $ord['nomorMeja'] = (int) $ord['nomorMeja'];
            $ord['total'] = (float) $ord['total'];
            $ord['items'] = $itemsByOrder[$ord['idPesanan']] ?? [];
            $omzet += $ord['total'];
            if ($ord['status'] === 'Lunas') {
                $baru++;
            } elseif ($ord['status'] === 'Sedang Diproses') {
                $diproses++;
            } elseif ($ord['status'] === 'Selesai Disajikan') {
                $selesai++;
            }
        }

        jsonResponse([
            'success' => true,
            'summary' => [
                'pesananBaru' => $baru,
                'sedangDiproses' => $diproses,
                'selesaiDisajikan' => $selesai,
                'omzetHariIni' => $omzet,
            ],
            'data' => $orders,
        ]);
    }

    jsonResponse(['success' => false, 'message' => 'Parameter tidak lengkap.'], 400);
}

$body = getJsonBody();

if ($method === 'POST') {
    $action = $body['action'] ?? 'create';

    if ($action === 'create') {
        $nama = trim((string) ($body['nama'] ?? ''));
        $nomorMeja = (int) ($body['nomorMeja'] ?? 0);
        $catatan = trim((string) ($body['catatan'] ?? ''));
        $items = $body['items'] ?? [];

        if ($nama === '' || $nomorMeja <= 0 || !is_array($items) || count($items) === 0) {
            jsonResponse(['success' => false, 'message' => 'Nama pelanggan, nomor meja, dan minimal 1 item menu wajib diisi.'], 422);
        }

        $pdo->beginTransaction();
        try {
            $stmtPelanggan = $pdo->prepare('INSERT INTO pelanggan (nama, nomorMeja) VALUES (?, ?)');
            $stmtPelanggan->execute([$nama, $nomorMeja]);
            $idPelanggan = (int) $pdo->lastInsertId();

            $total = 0.0;
            $resolvedItems = [];
            $stmtMenu = $pdo->prepare('SELECT idMenu, namaMenu, harga, tersedia FROM menu WHERE idMenu = ? LIMIT 1');

            foreach ($items as $item) {
                $idMenu = (int) ($item['idMenu'] ?? 0);
                $qty = (int) ($item['jumlah'] ?? 0);
                if ($idMenu <= 0 || $qty <= 0) {
                    continue;
                }
                $stmtMenu->execute([$idMenu]);
                $menu = $stmtMenu->fetch();
                if (!$menu) {
                    throw new RuntimeException('Menu tidak ditemukan.');
                }
                if ((int) $menu['tersedia'] !== 1) {
                    throw new RuntimeException("Menu \"{$menu['namaMenu']}\" sedang Habis dan tidak dapat dipesan.");
                }
                $harga = (float) $menu['harga'];
                $subtotal = $harga * $qty;
                $total += $subtotal;
                $resolvedItems[] = [
                    'idMenu' => $idMenu,
                    'jumlah' => $qty,
                    'hargaSatuan' => $harga,
                    'subtotal' => $subtotal,
                ];
            }

            if (empty($resolvedItems)) {
                throw new RuntimeException('Keranjang pesanan kosong.');
            }

            $kodePesanan = 'WS-' . date('Ymd') . '-' . str_pad((string) random_int(100, 999), 3, '0', STR_PAD_LEFT);
            $now = date('Y-m-d H:i:s');

            $stmtPesanan = $pdo->prepare(
                'INSERT INTO pesanan (kodePesanan, idPelanggan, tanggal, status, catatan, total) VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmtPesanan->execute([$kodePesanan, $idPelanggan, $now, 'Menunggu Pembayaran', $catatan, $total]);
            $idPesanan = (int) $pdo->lastInsertId();

            $stmtDetail = $pdo->prepare(
                'INSERT INTO detail_pesanan (idPesanan, idMenu, jumlah, hargaSatuan, subtotal) VALUES (?, ?, ?, ?, ?)'
            );
            foreach ($resolvedItems as $ri) {
                $stmtDetail->execute([$idPesanan, $ri['idMenu'], $ri['jumlah'], $ri['hargaSatuan'], $ri['subtotal']]);
            }

            $metode = trim((string) ($body['metode'] ?? 'QRIS'));
            $validMethods = ['QRIS', 'DANA', 'GoPay', 'OVO', 'ShopeePay'];
            if (!in_array($metode, $validMethods, true)) {
                $metode = 'QRIS';
            }

            $stmtBayar = $pdo->prepare(
                'INSERT INTO pembayaran (idPesanan, metode, jumlah, statusBayar) VALUES (?, ?, ?, ?)'
            );
            $stmtBayar->execute([$idPesanan, $metode, $total, 'Menunggu']);

            $pdo->commit();
            jsonResponse([
                'success' => true,
                'message' => 'Pesanan dibuat, menunggu pembayaran.',
                'data' => fetchOrderFull($pdo, $kodePesanan),
            ], 201);
        } catch (Throwable $e) {
            $pdo->rollBack();
            jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    if ($action === 'pay') {
        $kodePesanan = trim((string) ($body['kodePesanan'] ?? ''));
        $metode = trim((string) ($body['metode'] ?? 'QRIS'));
        $simulateFail = (bool) ($body['simulateFail'] ?? false);

        $validMethods = ['QRIS', 'DANA', 'GoPay', 'OVO', 'ShopeePay'];
        if (!in_array($metode, $validMethods, true)) {
            $metode = 'QRIS';
        }

        $stmt = $pdo->prepare('SELECT idPesanan, total, status FROM pesanan WHERE kodePesanan = ? LIMIT 1');
        $stmt->execute([$kodePesanan]);
        $pesanan = $stmt->fetch();

        if (!$pesanan) {
            jsonResponse(['success' => false, 'message' => 'Pesanan tidak ditemukan.'], 404);
        }

        if ($simulateFail) {
            $pdo->prepare('UPDATE pembayaran SET metode = ?, statusBayar = ? WHERE idPesanan = ?')
                ->execute([$metode, 'Gagal', $pesanan['idPesanan']]);
            jsonResponse([
                'success' => false,
                'message' => 'Verifikasi pembayaran E-Wallet gagal atau dibatalkan. Silakan coba lagi.',
            ], 402);
        }

        $now = date('Y-m-d H:i:s');
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE pesanan SET status = ? WHERE idPesanan = ?')
                ->execute(['Lunas', $pesanan['idPesanan']]);

            $pdo->prepare('UPDATE pembayaran SET metode = ?, statusBayar = ?, waktuBayar = ? WHERE idPesanan = ?')
                ->execute([$metode, 'Lunas', $now, $pesanan['idPesanan']]);

            $stmtPb = $pdo->prepare('SELECT idPembayaran FROM pembayaran WHERE idPesanan = ? LIMIT 1');
            $stmtPb->execute([$pesanan['idPesanan']]);
            $idPembayaran = (int) $stmtPb->fetchColumn();

            $stmtStrukExist = $pdo->prepare('SELECT idStruk FROM struk WHERE idPembayaran = ? LIMIT 1');
            $stmtStrukExist->execute([$idPembayaran]);
            if (!$stmtStrukExist->fetchColumn()) {
                $pdo->prepare('INSERT INTO struk (idPembayaran, waktuCetak) VALUES (?, ?)')
                    ->execute([$idPembayaran, $now]);
            }

            $pdo->commit();
            jsonResponse([
                'success' => true,
                'message' => 'Pembayaran berhasil diverifikasi (LUNAS).',
                'data' => fetchOrderFull($pdo, $kodePesanan),
            ]);
        } catch (Throwable $e) {
            $pdo->rollBack();
            jsonResponse(['success' => false, 'message' => 'Gagal memproses pembayaran.'], 500);
        }
    }
}

if ($method === 'PATCH') {
    $staff = requireStaffAuth(['kasir']);
    $idPesanan = (int) ($body['idPesanan'] ?? 0);
    $newStatus = trim((string) ($body['status'] ?? ''));
    $allowedStatuses = ['Sedang Diproses', 'Selesai Disajikan', 'Dibatalkan'];

    if ($idPesanan <= 0 || !in_array($newStatus, $allowedStatuses, true)) {
        jsonResponse(['success' => false, 'message' => 'ID pesanan atau status tidak valid.'], 422);
    }

    $disajikanPada = $newStatus === 'Selesai Disajikan' ? date('Y-m-d H:i:s') : null;
    $stmt = $pdo->prepare('UPDATE pesanan SET status = ?, idPengguna = ?, disajikanPada = COALESCE(?, disajikanPada) WHERE idPesanan = ?');
    $stmt->execute([$newStatus, $staff['idPengguna'], $disajikanPada, $idPesanan]);

    jsonResponse(['success' => true, 'message' => "Status pesanan diperbarui menjadi {$newStatus}."]);
}

jsonResponse(['success' => false, 'message' => 'Metode tidak didukung.'], 405);
