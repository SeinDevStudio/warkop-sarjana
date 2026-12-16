-- Skema Basis Data Sistem Informasi Pemesanan Menu dan Kasir Warkop Sarjana
-- Mengacu pada Class Diagram (Gambar 3.18) dan DFD Level 1 (Gambar 3.4)

CREATE DATABASE IF NOT EXISTS `warkop_sarjana`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `warkop_sarjana`;

-- D1: Data Pengguna (Pengguna, Kasir, Owner)
CREATE TABLE IF NOT EXISTS `pengguna` (
  `idPengguna` INT(11) NOT NULL AUTO_INCREMENT,
  `nama` VARCHAR(100) NOT NULL,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `password` VARCHAR(255) NOT NULL,
  `role` ENUM('kasir', 'owner') NOT NULL DEFAULT 'kasir',
  `shift` VARCHAR(10) DEFAULT NULL,
  `noTelepon` VARCHAR(15) DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`idPengguna`)
) ENGINE=InnoDB;

-- Entitas Pelanggan
CREATE TABLE IF NOT EXISTS `pelanggan` (
  `idPelanggan` INT(11) NOT NULL AUTO_INCREMENT,
  `nama` VARCHAR(100) NOT NULL,
  `nomorMeja` INT(3) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`idPelanggan`)
) ENGINE=InnoDB;

-- D2: Data Menu & Stok
CREATE TABLE IF NOT EXISTS `menu` (
  `idMenu` INT(11) NOT NULL AUTO_INCREMENT,
  `namaMenu` VARCHAR(100) NOT NULL,
  `kategori` ENUM('Kopi', 'Non-Kopi', 'Makanan', 'Camilan') NOT NULL DEFAULT 'Kopi',
  `deskripsi` VARCHAR(255) NOT NULL DEFAULT '',
  `harga` DECIMAL(10,2) NOT NULL,
  `stok` INT(5) NOT NULL DEFAULT 20,
  `tersedia` TINYINT(1) NOT NULL DEFAULT 1,
  `foto` VARCHAR(255) DEFAULT NULL,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`idMenu`)
) ENGINE=InnoDB;

-- D3: Data Pesanan & Transaksi
CREATE TABLE IF NOT EXISTS `pesanan` (
  `idPesanan` INT(11) NOT NULL AUTO_INCREMENT,
  `kodePesanan` VARCHAR(30) NOT NULL UNIQUE,
  `idPelanggan` INT(11) NOT NULL,
  `idPengguna` INT(11) DEFAULT NULL,
  `tanggal` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `status` ENUM('Menunggu Pembayaran', 'Menunggu Verifikasi', 'Lunas', 'Sedang Diproses', 'Selesai Disajikan', 'Dibatalkan') NOT NULL DEFAULT 'Menunggu Pembayaran',
  `catatan` TEXT DEFAULT NULL,
  `total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `disajikanPada` DATETIME DEFAULT NULL,
  PRIMARY KEY (`idPesanan`),
  KEY `idx_pesanan_pelanggan` (`idPelanggan`),
  KEY `idx_pesanan_tanggal` (`tanggal`),
  KEY `idx_pesanan_status` (`status`),
  CONSTRAINT `fk_pesanan_pelanggan` FOREIGN KEY (`idPelanggan`) REFERENCES `pelanggan` (`idPelanggan`) ON DELETE CASCADE,
  CONSTRAINT `fk_pesanan_pengguna` FOREIGN KEY (`idPengguna`) REFERENCES `pengguna` (`idPengguna`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `detail_pesanan` (
  `idDetail` INT(11) NOT NULL AUTO_INCREMENT,
  `idPesanan` INT(11) NOT NULL,
  `idMenu` INT(11) NOT NULL,
  `jumlah` INT(3) NOT NULL,
  `hargaSatuan` DECIMAL(10,2) NOT NULL,
  `subtotal` DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (`idDetail`),
  KEY `idx_detail_pesanan` (`idPesanan`),
  KEY `idx_detail_menu` (`idMenu`),
  CONSTRAINT `fk_detail_pesanan` FOREIGN KEY (`idPesanan`) REFERENCES `pesanan` (`idPesanan`) ON DELETE CASCADE,
  CONSTRAINT `fk_detail_menu` FOREIGN KEY (`idMenu`) REFERENCES `menu` (`idMenu`) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `pembayaran` (
  `idPembayaran` INT(11) NOT NULL AUTO_INCREMENT,
  `idPesanan` INT(11) NOT NULL UNIQUE,
  `idPengguna` INT(11) DEFAULT NULL,
  `metode` ENUM('QRIS', 'DANA', 'GoPay', 'OVO', 'ShopeePay') NOT NULL DEFAULT 'QRIS',
  `jumlah` DECIMAL(12,2) NOT NULL,
  `statusBayar` ENUM('Menunggu', 'Lunas', 'Gagal') NOT NULL DEFAULT 'Menunggu',
  `waktuBayar` DATETIME DEFAULT NULL,
  PRIMARY KEY (`idPembayaran`),
  CONSTRAINT `fk_pembayaran_pesanan` FOREIGN KEY (`idPesanan`) REFERENCES `pesanan` (`idPesanan`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `struk` (
  `idStruk` INT(11) NOT NULL AUTO_INCREMENT,
  `idPembayaran` INT(11) NOT NULL UNIQUE,
  `waktuCetak` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`idStruk`),
  CONSTRAINT `fk_struk_pembayaran` FOREIGN KEY (`idPembayaran`) REFERENCES `pembayaran` (`idPembayaran`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `rekapitulasi` (
  `idRekap` INT(11) NOT NULL AUTO_INCREMENT,
  `idPengguna` INT(11) DEFAULT NULL,
  `periode` VARCHAR(20) NOT NULL,
  `totalTransaksi` INT(11) NOT NULL DEFAULT 0,
  `totalPendapatan` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `dibuatPada` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`idRekap`),
  CONSTRAINT `fk_rekap_pengguna` FOREIGN KEY (`idPengguna`) REFERENCES `pengguna` (`idPengguna`) ON DELETE SET NULL
) ENGINE=InnoDB;
