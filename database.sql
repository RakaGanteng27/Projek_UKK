-- Database Schema for Sistem Informasi Peminjaman Sarana dan Lab Komputer
-- Uji Kompetensi Keahlian (UKK) Rekayasa Perangkat Lunak (RPL)

CREATE DATABASE IF NOT EXISTS `db_ujikom_lab` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `db_ujikom_lab`;

-- 1. Table users
DROP TABLE IF EXISTS `riwayat_pelanggaran`;
DROP TABLE IF EXISTS `pembayaran_denda`;
DROP TABLE IF EXISTS `detail_peminjaman`;
DROP TABLE IF EXISTS `peminjaman`;
DROP TABLE IF EXISTS `sarana_lab`;
DROP TABLE IF EXISTS `kategori`;
DROP TABLE IF EXISTS `users`;

CREATE TABLE `users` (
  `id_user` INT AUTO_INCREMENT PRIMARY KEY,
  `nama` VARCHAR(100) NOT NULL,
  `identitas` VARCHAR(50) NOT NULL UNIQUE COMMENT 'NISN untuk Siswa, NIP untuk Guru, NIP/NIK untuk Petugas/Admin',
  `email` VARCHAR(100) NOT NULL UNIQUE,
  `password` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'petugas', 'peminjam') NOT NULL DEFAULT 'peminjam',
  `tipe_peminjam` ENUM('siswa', 'guru') NULL DEFAULT 'siswa' COMMENT 'Membedakan penanganan sanksi siswa vs guru',
  `kelas` VARCHAR(50) NULL COMMENT 'Kelas untuk siswa',
  `mapel` VARCHAR(100) NULL COMMENT 'Mata pelajaran untuk guru',
  `foto_profil` VARCHAR(255) NULL COMMENT 'Path foto profil akun',
  `poin_pelanggaran` INT NOT NULL DEFAULT 0 COMMENT 'Total akumulasi poin pelanggaran kedisiplinan siswa (75+ = SP 3 / banned & wajib menghadap Guru BK)',
  `status_sp` ENUM('Aman', 'SP 1', 'SP 2', 'SP 3') NOT NULL DEFAULT 'Aman' COMMENT 'Tingkat Surat Peringatan khusus siswa',
  `status_akun` ENUM('aktif', 'suspended', 'banned') NOT NULL DEFAULT 'aktif',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Table kategori
CREATE TABLE `kategori` (
  `id_kategori` INT AUTO_INCREMENT PRIMARY KEY,
  `nama_kategori` VARCHAR(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Table sarana_lab
CREATE TABLE `sarana_lab` (
  `id_sarana` INT AUTO_INCREMENT PRIMARY KEY,
  `id_kategori` INT NULL,
  `kode_sarana` VARCHAR(50) NOT NULL UNIQUE COMMENT 'Kode Unik Sarana',
  `nama_sarana` VARCHAR(100) NOT NULL,
  `jenis_barang` ENUM('Aset', 'Habis Pakai') NOT NULL DEFAULT 'Aset',
  `stok` INT NOT NULL DEFAULT 0,
  `kondisi` ENUM('Baik', 'Rusak', 'Hilang') NOT NULL DEFAULT 'Baik',
  `keterangan` VARCHAR(255) NULL COMMENT 'Catatan tambahan, misal: Hanya digunakan di RPS',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_sarana_kategori` FOREIGN KEY (`id_kategori`) REFERENCES `kategori` (`id_kategori`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Table peminjaman
CREATE TABLE `peminjaman` (
  `id_peminjaman` INT AUTO_INCREMENT PRIMARY KEY,
  `kode_peminjaman` VARCHAR(30) NOT NULL UNIQUE,
  `id_user` INT NOT NULL,
  `tgl_pengajuan` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `tgl_mulai` DATE NOT NULL,
  `tgl_selesai` DATE NOT NULL,
  `status` ENUM('Pending', 'Disetujui', 'Ditolak', 'Dipinjam', 'Selesai', 'Dibatalkan') NOT NULL DEFAULT 'Pending',
  `catatan_petugas` TEXT NULL,
  CONSTRAINT `fk_peminjaman_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. Table detail_peminjaman
CREATE TABLE `detail_peminjaman` (
  `id_detail` INT AUTO_INCREMENT PRIMARY KEY,
  `id_peminjaman` INT NOT NULL,
  `id_sarana` INT NOT NULL,
  `jumlah_pinjam` INT NOT NULL DEFAULT 1,
  `kondisi_kembali` ENUM('Baik', 'Rusak', 'Hilang') NULL,
  `denda` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `status_denda` ENUM('Lunas', 'Belum Lunas', 'Tidak Ada') NOT NULL DEFAULT 'Tidak Ada',
  `status_penggantian_fisik` ENUM('Tidak Perlu', 'Wajib Mengganti', 'Sudah Diganti') NOT NULL DEFAULT 'Tidak Perlu' COMMENT 'Khusus barang hilang: wajib ganti unit fisik',
  CONSTRAINT `fk_detail_peminjaman` FOREIGN KEY (`id_peminjaman`) REFERENCES `peminjaman` (`id_peminjaman`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_detail_sarana` FOREIGN KEY (`id_sarana`) REFERENCES `sarana_lab` (`id_sarana`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. Table pembayaran_denda
CREATE TABLE `pembayaran_denda` (
  `id_pembayaran` INT AUTO_INCREMENT PRIMARY KEY,
  `id_detail` INT NOT NULL,
  `metode_bayar` ENUM('Transfer Bank', 'GoPay', 'Dana', 'QRIS', 'Tunai') NOT NULL,
  `nama_bank` VARCHAR(50) NULL COMMENT 'BCA, BRI, BNI, Mandiri, dll (jika Transfer Bank)',
  `no_referensi` VARCHAR(100) NULL COMMENT 'Nomor referensi / ID transaksi transfer',
  `bukti_transfer` VARCHAR(255) NULL COMMENT 'Path file gambar bukti transfer',
  `catatan_peminjam` TEXT NULL,
  `status_verifikasi` ENUM('Menunggu', 'Diverifikasi', 'Ditolak') NOT NULL DEFAULT 'Menunggu',
  `catatan_admin` TEXT NULL,
  `tgl_pembayaran` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `tgl_verifikasi` TIMESTAMP NULL,
  CONSTRAINT `fk_bayar_detail` FOREIGN KEY (`id_detail`) REFERENCES `detail_peminjaman` (`id_detail`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7. Table riwayat_pelanggaran (Khusus Catatan Kedisiplinan Siswa)
CREATE TABLE `riwayat_pelanggaran` (
  `id_pelanggaran` INT AUTO_INCREMENT PRIMARY KEY,
  `id_user` INT NOT NULL,
  `id_peminjaman` INT NULL,
  `jenis_pelanggaran` TEXT NOT NULL,
  `poin` INT NOT NULL DEFAULT 0,
  `keterangan` TEXT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_pelanggaran_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Data Seeder / Initial Dummy Data
-- Default Password for all accounts: admin123 / peminjam123 / petugas123 (hashed with password_hash)

INSERT INTO `users` (`id_user`, `nama`, `identitas`, `email`, `password`, `role`, `tipe_peminjam`, `kelas`, `mapel`, `foto_profil`, `poin_pelanggaran`, `status_sp`, `status_akun`) VALUES
(1, 'Administrator Utama', '10001', 'admin@lab.sch.id', '$2y$10$.kWGFrPCuEIcJbDXVxiD4OGvfaAs8507CkbG0zdPnr5GlaAZUi4kO', 'admin', NULL, NULL, NULL, NULL, 0, 'Aman', 'aktif'),
(2, 'Petugas Lab Komputer', 'petugaslab', 'petugaslab@lab.sch.id', '$2y$10$vMjyHO5j3OPuNCDKLLhqNeQE4G441qAnItKDqZOutn32.UeRU3Yp.', 'petugas', NULL, NULL, NULL, NULL, 0, 'Aman', 'aktif'),
(3, 'Budi Santoso (Siswa)', '0054321001', 'budi@siswa.sch.id', '$2y$10$uPPRcuOjsvhe3UodTSYzY.xWORDAITY6t4MFbrDYRRmD5L7KHyuL2', 'peminjam', 'siswa', 'X RPL 1', NULL, NULL, 0, 'Aman', 'aktif'),
(4, 'Siti Nurhaliza (Guru)', '198501012010012001', 'siti@guru.sch.id', '$2y$10$uPPRcuOjsvhe3UodTSYzY.xWORDAITY6t4MFbrDYRRmD5L7KHyuL2', 'peminjam', 'guru', NULL, 'Bahasa Indonesia', NULL, 0, 'Aman', 'aktif');

-- Passwords: admin (10001 / admin123), petugas (petugaslab / petugas123), peminjam (peminjam123)

INSERT INTO `kategori` (`id_kategori`, `nama_kategori`) VALUES
(1, 'Perangkat Komputer'),
(2, 'Aksesoris & Periferal'),
(3, 'Audio Visual'),
(4, 'Kabel & Konektivitas');

INSERT INTO `sarana_lab` (`id_sarana`, `id_kategori`, `kode_sarana`, `nama_sarana`, `jenis_barang`, `stok`, `kondisi`, `keterangan`) VALUES
(1, 1, 'SRN-KOM-001', 'Komputer Desktop RPS', 'Aset', 20, 'Baik', 'Hanya digunakan di dalam RPS, tidak dapat dibawa keluar'),
(2, 2, 'SRN-KBD-001', 'Keyboard USB', 'Aset', 25, 'Baik', NULL),
(3, 2, 'SRN-MOU-001', 'Mouse USB', 'Aset', 25, 'Baik', NULL),
(4, 3, 'SRN-SPK-001', 'Speaker Aktif', 'Aset', 10, 'Baik', NULL),
(5, 3, 'SRN-PRJ-001', 'Proyektor HDMI', 'Aset', 6, 'Baik', NULL),
(6, 4, 'SRN-KBL-001', 'Kabel HDMI', 'Aset', 15, 'Baik', NULL),
(7, 4, 'SRN-KBL-002', 'Kabel VGA', 'Aset', 10, 'Baik', NULL),
(8, 4, 'SRN-KBL-003', 'Kabel UTP / LAN (Per Meter)', 'Habis Pakai', 100, 'Baik', NULL);
