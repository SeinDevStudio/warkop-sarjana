<?php
declare(strict_types=1);

/**
 * Koneksi & inisialisasi basis data Warkop Sarjana.
 * Menggunakan MySQL (Laragon) sebagai prioritas utama, dengan fallback otomatis
 * ke SQLite lokal jika layanan MySQL belum dijalankan.
 */
final class Database
{
    private static ?PDO $pdo = null;
    private static string $driver = 'mysql';

    public static function getDriver(): string
    {
        self::getConnection();
        return self::$driver;
    }

    public static function getConnection(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $port = getenv('DB_PORT') ?: '3306';
        $dbName = getenv('DB_NAME') ?: 'warkop_sarjana';
        $user = getenv('DB_USER') ?: 'root';
        $pass = getenv('DB_PASS') ?: '';
        $useSsl = getenv('DB_SSL');
        $isRemote = !in_array($host, ['127.0.0.1', 'localhost'], true);

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 5,
        ];

        if ($useSsl === 'true' || $useSsl === '1' || ($useSsl === false && $isRemote)) {
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
            $options[PDO::MYSQL_ATTR_SSL_CA] = getenv('DB_SSL_CA') ?: null;
            if ($options[PDO::MYSQL_ATTR_SSL_CA] === null) {
                unset($options[PDO::MYSQL_ATTR_SSL_CA]);
            }
        }

        try {
            // Coba konek langsung ke database target (cocok untuk Aiven defaultdb)
            try {
                $dsn = "mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4";
                $pdo = new PDO($dsn, $user, $pass, $options);
            } catch (PDOException $e) {
                // Jika database belum ada di MySQL lokal (error 1049), buat otomatis
                if (str_contains($e->getMessage(), '1049') || str_contains($e->getMessage(), 'Unknown database')) {
                    $dsnNoDb = "mysql:host={$host};port={$port};charset=utf8mb4";
                    $pdo = new PDO($dsnNoDb, $user, $pass, $options);
                    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                    $pdo->exec("USE `{$dbName}`");
                } else {
                    throw $e;
                }
            }

            self::$driver = 'mysql';
            self::$pdo = $pdo;
            self::ensureSchemaAndSeed($pdo, 'mysql');
            return self::$pdo;
        } catch (Throwable $e) {
            // Fallback ke SQLite jika MySQL tidak tersedia
            $dbDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database';
            $sqlitePath = is_writable($dbDir) || (!file_exists($dbDir) && is_writable(dirname(__DIR__)))
                ? $dbDir . DIRECTORY_SEPARATOR . 'warkop_sarjana.sqlite'
                : sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'warkop_sarjana.sqlite';

            $dirToEnsure = dirname($sqlitePath);
            if (!is_dir($dirToEnsure)) {
                mkdir($dirToEnsure, 0775, true);
            }
            $pdo = new PDO("sqlite:{$sqlitePath}", null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pdo->exec('PRAGMA foreign_keys = ON');
            self::$driver = 'sqlite';
            self::$pdo = $pdo;
            self::ensureSchemaAndSeed($pdo, 'sqlite');
            return self::$pdo;
        }
    }

    private static function ensureSchemaAndSeed(PDO $pdo, string $driver): void
    {
        $check = $driver === 'mysql'
            ? $pdo->query("SHOW TABLES LIKE 'pengguna'")->fetchColumn()
            : $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='pengguna'")->fetchColumn();

        if (!$check) {
            if ($driver === 'mysql') {
                $schemaPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema.sql';
                $sql = file_get_contents($schemaPath);
                // Hilangkan CREATE DATABASE / USE agar aman dijalankan pada koneksi aktif
                $statements = array_filter(array_map('trim', explode(';', $sql)));
                foreach ($statements as $stmt) {
                    if ($stmt === '' || stripos($stmt, 'CREATE DATABASE') === 0 || stripos($stmt, 'USE ') === 0) {
                        continue;
                    }
                    $pdo->exec($stmt);
                }
            } else {
                self::createSqliteSchema($pdo);
            }
        }

        $userCount = (int) $pdo->query('SELECT COUNT(*) FROM pengguna')->fetchColumn();
        if ($userCount === 0) {
            self::seedData($pdo);
        }
    }

    private static function createSqliteSchema(PDO $pdo): void
    {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS pengguna (
                idPengguna INTEGER PRIMARY KEY AUTOINCREMENT,
                nama VARCHAR(100) NOT NULL,
                username VARCHAR(50) NOT NULL UNIQUE,
                password VARCHAR(255) NOT NULL,
                role VARCHAR(10) NOT NULL DEFAULT 'kasir',
                shift VARCHAR(10) DEFAULT NULL,
                noTelepon VARCHAR(15) DEFAULT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );
            CREATE TABLE IF NOT EXISTS pelanggan (
                idPelanggan INTEGER PRIMARY KEY AUTOINCREMENT,
                nama VARCHAR(100) NOT NULL,
                nomorMeja INTEGER NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );
            CREATE TABLE IF NOT EXISTS menu (
                idMenu INTEGER PRIMARY KEY AUTOINCREMENT,
                namaMenu VARCHAR(100) NOT NULL,
                kategori VARCHAR(30) NOT NULL DEFAULT 'Kopi',
                deskripsi VARCHAR(255) NOT NULL DEFAULT '',
                harga DECIMAL(10,2) NOT NULL,
                stok INTEGER NOT NULL DEFAULT 20,
                tersedia INTEGER NOT NULL DEFAULT 1,
                foto VARCHAR(255) DEFAULT NULL,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );
            CREATE TABLE IF NOT EXISTS pesanan (
                idPesanan INTEGER PRIMARY KEY AUTOINCREMENT,
                kodePesanan VARCHAR(30) NOT NULL UNIQUE,
                idPelanggan INTEGER NOT NULL,
                idPengguna INTEGER DEFAULT NULL,
                tanggal DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                status VARCHAR(30) NOT NULL DEFAULT 'Menunggu Pembayaran',
                catatan TEXT DEFAULT NULL,
                total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                disajikanPada DATETIME DEFAULT NULL,
                FOREIGN KEY (idPelanggan) REFERENCES pelanggan(idPelanggan) ON DELETE CASCADE,
                FOREIGN KEY (idPengguna) REFERENCES pengguna(idPengguna) ON DELETE SET NULL
            );
            CREATE TABLE IF NOT EXISTS detail_pesanan (
                idDetail INTEGER PRIMARY KEY AUTOINCREMENT,
                idPesanan INTEGER NOT NULL,
                idMenu INTEGER NOT NULL,
                jumlah INTEGER NOT NULL,
                hargaSatuan DECIMAL(10,2) NOT NULL,
                subtotal DECIMAL(12,2) NOT NULL,
                FOREIGN KEY (idPesanan) REFERENCES pesanan(idPesanan) ON DELETE CASCADE,
                FOREIGN KEY (idMenu) REFERENCES menu(idMenu) ON DELETE RESTRICT
            );
            CREATE TABLE IF NOT EXISTS pembayaran (
                idPembayaran INTEGER PRIMARY KEY AUTOINCREMENT,
                idPesanan INTEGER NOT NULL UNIQUE,
                idPengguna INTEGER DEFAULT NULL,
                metode VARCHAR(20) NOT NULL DEFAULT 'QRIS',
                jumlah DECIMAL(12,2) NOT NULL,
                statusBayar VARCHAR(20) NOT NULL DEFAULT 'Menunggu',
                waktuBayar DATETIME DEFAULT NULL,
                FOREIGN KEY (idPesanan) REFERENCES pesanan(idPesanan) ON DELETE CASCADE
            );
            CREATE TABLE IF NOT EXISTS struk (
                idStruk INTEGER PRIMARY KEY AUTOINCREMENT,
                idPembayaran INTEGER NOT NULL UNIQUE,
                waktuCetak DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (idPembayaran) REFERENCES pembayaran(idPembayaran) ON DELETE CASCADE
            );
            CREATE TABLE IF NOT EXISTS rekapitulasi (
                idRekap INTEGER PRIMARY KEY AUTOINCREMENT,
                idPengguna INTEGER DEFAULT NULL,
                periode VARCHAR(20) NOT NULL,
                totalTransaksi INTEGER NOT NULL DEFAULT 0,
                totalPendapatan DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                dibuatPada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (idPengguna) REFERENCES pengguna(idPengguna) ON DELETE SET NULL
            );
        ");
    }

    private static function seedData(PDO $pdo): void
    {
        $pdo->beginTransaction();
        try {
            // Pengguna (Tabel 2.1 & Halaman 58-59)
            $stmtUser = $pdo->prepare(
                'INSERT INTO pengguna (nama, username, password, role, shift, noTelepon) VALUES (?, ?, ?, ?, ?, ?)'
            );
            $kasirPass = password_hash('kasir123', PASSWORD_DEFAULT);
            $ownerPass = password_hash('owner123', PASSWORD_DEFAULT);

            $stmtUser->execute(['Bintang April Yolanda', 'kasir', $kasirPass, 'kasir', 'Pagi', null]);
            $stmtUser->execute(['Dini Elisa', 'dinielisa', $kasirPass, 'kasir', 'Siang', null]);
            $stmtUser->execute(['Muhammad Ikbal', 'owner', $ownerPass, 'owner', null, '081234567890']);

            // Menu (Halaman 55, 56, 58, 71)
            $menus = [
                ['Kopi Susu Gula Aren', 'Kopi', 'Espresso, susu segar, dan gula aren cair.', 18000, 30, 1, 'kopi-susu'],
                ['Espresso', 'Kopi', 'Shot tunggal yang pekat dan beraroma cokelat.', 15000, 25, 1, 'espresso'],
                ['Cappuccino', 'Kopi', 'Espresso dengan busa susu yang lembut.', 22000, 20, 1, 'cappuccino'],
                ['Americano', 'Kopi', 'Espresso dengan air panas, ringan dan bersih.', 16000, 0, 0, 'americano'],
                ['Matcha Latte', 'Non-Kopi', 'Matcha Jepang dengan susu yang creamy.', 24000, 18, 1, 'matcha-latte'],
                ['Cokelat Es', 'Non-Kopi', 'Cokelat pekat, susu dingin, es batu.', 20000, 22, 1, 'cokelat-es'],
                ['Lemon Tea', 'Non-Kopi', 'Teh segar dengan perasan lemon asli.', 14000, 0, 0, 'lemon-tea'],
                ['Nasi Goreng Kampung', 'Makanan', 'Bumbu rumahan, telur mata sapi, kerupuk.', 25000, 15, 1, 'nasi-goreng'],
                ['Nasi Ayam Bakar', 'Makanan', 'Ayam bakar kecap manis dengan sambal terasi.', 28000, 12, 1, 'nasi-ayam'],
                ['French Fries', 'Camilan', 'Kentang goreng renyah dengan saus sambal.', 18000, 25, 1, 'french-fries'],
                ['Croissant Cokelat', 'Camilan', 'Croissant mentega dengan isian cokelat lumer.', 22000, 10, 1, 'croissant'],
                ['Cookies Cokelat', 'Camilan', 'Cookies hangat dengan potongan cokelat.', 12000, 20, 1, 'cookies'],
            ];

            $stmtMenu = $pdo->prepare(
                'INSERT INTO menu (namaMenu, kategori, deskripsi, harga, stok, tersedia, foto) VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $menuIds = [];
            foreach ($menus as $m) {
                $stmtMenu->execute($m);
                $menuIds[$m[0]] = (int) $pdo->lastInsertId();
            }

            // Seed contoh pesanan hari ini & beberapa hari terakhir agar Kanban dan Laporan Owner langsung hidup
            $today = date('Y-m-d');
            $sampleOrders = [
                // Hari ini - Lunas (Pesanan Baru)
                [
                    'kode' => 'WS-' . date('Ymd') . '-001',
                    'nama' => 'Mira',
                    'meja' => 1,
                    'tanggal' => $today . ' 16:15:00',
                    'status' => 'Lunas',
                    'catatan' => 'Gula terpisah',
                    'metode' => 'QRIS',
                    'items' => [['Espresso', 2], ['Cappuccino', 1]],
                ],
                [
                    'kode' => 'WS-' . date('Ymd') . '-002',
                    'nama' => 'Rina',
                    'meja' => 5,
                    'tanggal' => $today . ' 16:14:00',
                    'status' => 'Lunas',
                    'catatan' => 'Es sedikit',
                    'metode' => 'GoPay',
                    'items' => [['French Fries', 1], ['Nasi Goreng Kampung', 1]],
                ],
                // Hari ini - Sedang Diproses
                [
                    'kode' => 'WS-' . date('Ymd') . '-003',
                    'nama' => 'Dimas',
                    'meja' => 7,
                    'tanggal' => $today . ' 15:55:00',
                    'status' => 'Sedang Diproses',
                    'catatan' => 'Tidak pedas',
                    'metode' => 'DANA',
                    'items' => [['Nasi Ayam Bakar', 1], ['Matcha Latte', 1]],
                ],
                // Hari ini - Selesai Disajikan
                [
                    'kode' => 'WS-' . date('Ymd') . '-004',
                    'nama' => 'Sari',
                    'meja' => 11,
                    'tanggal' => $today . ' 15:30:00',
                    'status' => 'Selesai Disajikan',
                    'catatan' => 'Gula terpisah',
                    'metode' => 'QRIS',
                    'items' => [['Cappuccino', 1], ['Croissant Cokelat', 1]],
                ],
                // Beberapa hari sebelumnya untuk grafik tren Owner
                [
                    'kode' => 'WS-' . date('Ymd', strtotime('-1 day')) . '-001',
                    'nama' => 'Budi',
                    'meja' => 2,
                    'tanggal' => date('Y-m-d', strtotime('-1 day')) . ' 14:20:00',
                    'status' => 'Selesai Disajikan',
                    'catatan' => '',
                    'metode' => 'OVO',
                    'items' => [['Nasi Goreng Kampung', 2], ['Kopi Susu Gula Aren', 2]],
                ],
                [
                    'kode' => 'WS-' . date('Ymd', strtotime('-2 days')) . '-001',
                    'nama' => 'Zelvia',
                    'meja' => 4,
                    'tanggal' => date('Y-m-d', strtotime('-2 days')) . ' 17:10:00',
                    'status' => 'Selesai Disajikan',
                    'catatan' => 'Tanpa es',
                    'metode' => 'ShopeePay',
                    'items' => [['Matcha Latte', 2], ['French Fries', 2], ['Cookies Cokelat', 2]],
                ],
                [
                    'kode' => 'WS-' . date('Ymd', strtotime('-3 days')) . '-001',
                    'nama' => 'Sutan',
                    'meja' => 3,
                    'tanggal' => date('Y-m-d', strtotime('-3 days')) . ' 19:05:00',
                    'status' => 'Selesai Disajikan',
                    'catatan' => '',
                    'metode' => 'QRIS',
                    'items' => [['Nasi Ayam Bakar', 3], ['Kopi Susu Gula Aren', 3]],
                ],
                [
                    'kode' => 'WS-' . date('Ymd', strtotime('-4 days')) . '-001',
                    'nama' => 'Rasti',
                    'meja' => 6,
                    'tanggal' => date('Y-m-d', strtotime('-4 days')) . ' 13:45:00',
                    'status' => 'Selesai Disajikan',
                    'catatan' => '',
                    'metode' => 'DANA',
                    'items' => [['Cappuccino', 2], ['Croissant Cokelat', 2]],
                ],
                [
                    'kode' => 'WS-' . date('Ymd', strtotime('-5 days')) . '-001',
                    'nama' => 'Husein',
                    'meja' => 8,
                    'tanggal' => date('Y-m-d', strtotime('-5 days')) . ' 20:15:00',
                    'status' => 'Selesai Disajikan',
                    'catatan' => 'Es sedikit',
                    'metode' => 'QRIS',
                    'items' => [['Cokelat Es', 2], ['French Fries', 3]],
                ],
            ];

            $stmtPelanggan = $pdo->prepare('INSERT INTO pelanggan (nama, nomorMeja) VALUES (?, ?)');
            $stmtPesanan = $pdo->prepare(
                'INSERT INTO pesanan (kodePesanan, idPelanggan, tanggal, status, catatan, total, disajikanPada) VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmtDetail = $pdo->prepare(
                'INSERT INTO detail_pesanan (idPesanan, idMenu, jumlah, hargaSatuan, subtotal) VALUES (?, ?, ?, ?, ?)'
            );
            $stmtBayar = $pdo->prepare(
                'INSERT INTO pembayaran (idPesanan, metode, jumlah, statusBayar, waktuBayar) VALUES (?, ?, ?, ?, ?)'
            );
            $stmtStruk = $pdo->prepare('INSERT INTO struk (idPembayaran, waktuCetak) VALUES (?, ?)');

            $priceLookup = [];
            foreach ($menus as $m) {
                $priceLookup[$m[0]] = (float) $m[3];
            }

            foreach ($sampleOrders as $ord) {
                $stmtPelanggan->execute([$ord['nama'], $ord['meja']]);
                $idPelanggan = (int) $pdo->lastInsertId();

                $total = 0;
                foreach ($ord['items'] as [$menuName, $qty]) {
                    $total += $priceLookup[$menuName] * $qty;
                }

                $disajikan = $ord['status'] === 'Selesai Disajikan' ? $ord['tanggal'] : null;
                $stmtPesanan->execute([
                    $ord['kode'],
                    $idPelanggan,
                    $ord['tanggal'],
                    $ord['status'],
                    $ord['catatan'],
                    $total,
                    $disajikan,
                ]);
                $idPesanan = (int) $pdo->lastInsertId();

                foreach ($ord['items'] as [$menuName, $qty]) {
                    $harga = $priceLookup[$menuName];
                    $stmtDetail->execute([$idPesanan, $menuIds[$menuName], $qty, $harga, $harga * $qty]);
                }

                $stmtBayar->execute([$idPesanan, $ord['metode'], $total, 'Lunas', $ord['tanggal']]);
                $idPembayaran = (int) $pdo->lastInsertId();
                $stmtStruk->execute([$idPembayaran, $ord['tanggal']]);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
