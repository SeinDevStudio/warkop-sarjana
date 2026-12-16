<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

requireStaffAuth(['kasir', 'owner']);

$pdo = Database::getConnection();
$driver = Database::getDriver();

$start = trim((string) ($_GET['start'] ?? date('Y-m-d', strtotime('-6 days'))));
$end = trim((string) ($_GET['end'] ?? date('Y-m-d')));
$group = trim((string) ($_GET['group'] ?? 'daily'));

$startDt = $start . ' 00:00:00';
$endDt = $end . ' 23:59:59';

// 1. Daftar transaksi lunas pada rentang tanggal
$stmtTx = $pdo->prepare("
    SELECT p.idPesanan, p.kodePesanan, p.tanggal, p.status, p.total,
           pl.nama AS namaPelanggan, pl.nomorMeja,
           pb.metode, pb.statusBayar
    FROM pesanan p
    JOIN pelanggan pl ON pl.idPelanggan = p.idPelanggan
    JOIN pembayaran pb ON pb.idPesanan = p.idPesanan
    WHERE pb.statusBayar = 'Lunas'
      AND p.tanggal BETWEEN ? AND ?
    ORDER BY p.tanggal DESC
");
$stmtTx->execute([$startDt, $endDt]);
$transactions = $stmtTx->fetchAll();

$totalPendapatan = 0.0;
$jumlahTransaksi = count($transactions);
$txIds = array_column($transactions, 'idPesanan');

$itemsSummaryByOrder = [];
if (!empty($txIds)) {
    $placeholders = implode(',', array_fill(0, count($txIds), '?'));
    $stmtItems = $pdo->prepare("
        SELECT dp.idPesanan, dp.jumlah, m.namaMenu
        FROM detail_pesanan dp
        JOIN menu m ON m.idMenu = dp.idMenu
        WHERE dp.idPesanan IN ({$placeholders})
    ");
    $stmtItems->execute($txIds);
    foreach ($stmtItems->fetchAll() as $it) {
        $itemsSummaryByOrder[$it['idPesanan']][] = $it['jumlah'] . '× ' . $it['namaMenu'];
    }
}

foreach ($transactions as &$tx) {
    $tx['idPesanan'] = (int) $tx['idPesanan'];
    $tx['nomorMeja'] = (int) $tx['nomorMeja'];
    $tx['total'] = (float) $tx['total'];
    $tx['itemsSummary'] = implode(', ', $itemsSummaryByOrder[$tx['idPesanan']] ?? []);
    $totalPendapatan += $tx['total'];
}

$rataRata = $jumlahTransaksi > 0 ? $totalPendapatan / $jumlahTransaksi : 0.0;

// 2. Rincian menu terjual & kontribusi
$stmtMenu = $pdo->prepare("
    SELECT m.idMenu, m.namaMenu, m.kategori,
           SUM(dp.jumlah) AS porsi,
           SUM(dp.subtotal) AS omzet
    FROM detail_pesanan dp
    JOIN pesanan p ON p.idPesanan = dp.idPesanan
    JOIN pembayaran pb ON pb.idPesanan = p.idPesanan
    JOIN menu m ON m.idMenu = dp.idMenu
    WHERE pb.statusBayar = 'Lunas'
      AND p.tanggal BETWEEN ? AND ?
    GROUP BY m.idMenu, m.namaMenu, m.kategori
    ORDER BY porsi DESC, omzet DESC
");
$stmtMenu->execute([$startDt, $endDt]);
$menuBreakdown = $stmtMenu->fetchAll();

foreach ($menuBreakdown as &$mb) {
    $mb['idMenu'] = (int) $mb['idMenu'];
    $mb['porsi'] = (int) $mb['porsi'];
    $mb['omzet'] = (float) $mb['omzet'];
    $mb['kontribusi'] = $totalPendapatan > 0 ? round(($mb['omzet'] / $totalPendapatan) * 100, 1) : 0.0;
}

$menuTerlaris = !empty($menuBreakdown)
    ? ['namaMenu' => $menuBreakdown[0]['namaMenu'], 'porsi' => $menuBreakdown[0]['porsi']]
    : ['namaMenu' => '-', 'porsi' => 0];

// 3. Tren pendapatan harian / mingguan
if ($group === 'weekly') {
    if ($driver === 'mysql') {
        $trendSql = "
            SELECT DATE_FORMAT(DATE_SUB(p.tanggal, INTERVAL WEEKDAY(p.tanggal) DAY), '%Y-%m-%d') AS bucket,
                   SUM(p.total) AS total
            FROM pesanan p
            JOIN pembayaran pb ON pb.idPesanan = p.idPesanan
            WHERE pb.statusBayar = 'Lunas' AND p.tanggal BETWEEN ? AND ?
            GROUP BY bucket
            ORDER BY bucket ASC
        ";
    } else {
        $trendSql = "
            SELECT date(p.tanggal, 'weekday 0', '-6 days') AS bucket,
                   SUM(p.total) AS total
            FROM pesanan p
            JOIN pembayaran pb ON pb.idPesanan = p.idPesanan
            WHERE pb.statusBayar = 'Lunas' AND p.tanggal BETWEEN ? AND ?
            GROUP BY bucket
            ORDER BY bucket ASC
        ";
    }
} else {
    $trendSql = "
        SELECT DATE(p.tanggal) AS bucket,
               SUM(p.total) AS total
        FROM pesanan p
        JOIN pembayaran pb ON pb.idPesanan = p.idPesanan
        WHERE pb.statusBayar = 'Lunas' AND p.tanggal BETWEEN ? AND ?
        GROUP BY DATE(p.tanggal)
        ORDER BY bucket ASC
    ";
}

$stmtTrend = $pdo->prepare($trendSql);
$stmtTrend->execute([$startDt, $endDt]);
$trendRows = $stmtTrend->fetchAll();
foreach ($trendRows as &$tr) {
    $tr['total'] = (float) $tr['total'];
}

jsonResponse([
    'success' => true,
    'periode' => ['start' => $start, 'end' => $end, 'group' => $group],
    'summary' => [
        'totalPendapatan' => $totalPendapatan,
        'jumlahTransaksi' => $jumlahTransaksi,
        'rataRata' => $rataRata,
        'menuTerlaris' => $menuTerlaris,
    ],
    'trend' => $trendRows,
    'menuBreakdown' => $menuBreakdown,
    'transactions' => $transactions,
]);
