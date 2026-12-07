<?php
/**
 * Root Router / Entry Point
 * Sistem Informasi Peminjaman Sarana dan Lab Komputer
 */

require_once __DIR__ . '/config/koneksi.php';

// Jika pengguna belum login, alihkan ke halaman login
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header('Location: ' . BASE_URL . 'auth/login.php');
    exit;
}

// Alihkan berdasarkan role
if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'petugas') {
    header('Location: ' . BASE_URL . 'admin/dashboard.php');
} else {
    header('Location: ' . BASE_URL . 'peminjam/dashboard.php');
}
exit;





