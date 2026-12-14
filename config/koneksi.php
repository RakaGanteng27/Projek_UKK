<?php
/**
 * Koneksi Database & Konfigurasi Utama System
 * Sistem Informasi Peminjaman Sarana dan Lab Komputer
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Jakarta');

// Konfigurasi Database (Mendukung environment variables Railway MySQL + fallback Laragon lokal)
$host     = getenv('MYSQLHOST') ?: getenv('DB_HOST') ?: 'localhost';
$port     = getenv('MYSQLPORT') ?: getenv('DB_PORT') ?: '3306';
$dbname   = getenv('MYSQLDATABASE') ?: getenv('MYSQL_DATABASE') ?: getenv('DB_NAME') ?: 'db_ujikom_lab';
$username = getenv('MYSQLUSER') ?: getenv('DB_USER') ?: 'root';
$password = getenv('MYSQLPASSWORD');
if ($password === false) {
    $password = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';
}

$mysql_url = getenv('MYSQL_URL') ?: getenv('DATABASE_URL') ?: '';
if (!empty($mysql_url)) {
    $parts = parse_url($mysql_url);
    if ($parts !== false) {
        $host     = $parts['host'] ?? $host;
        $port     = isset($parts['port']) ? (string)$parts['port'] : $port;
        $dbname   = isset($parts['path']) ? ltrim($parts['path'], '/') : $dbname;
        $username = isset($parts['user']) ? urldecode($parts['user']) : $username;
        $password = isset($parts['pass']) ? urldecode($parts['pass']) : $password;
    }
}

try {
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    // Auto-import skema & data awal dari database.sql bila database masih kosong (misal deploy baru)
    $has_users_table = $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();
    if (!$has_users_table) {
        $sql_file = __DIR__ . '/../database.sql';
        if (is_file($sql_file)) {
            $raw_sql = file_get_contents($sql_file);
            $lines = preg_split("/\r\n|\r|\n/", $raw_sql);
            $clean_lines = [];
            foreach ($lines as $line) {
                $trimmed = ltrim($line);
                if ($trimmed === '' || strpos($trimmed, '--') === 0) {
                    continue;
                }
                if (stripos($trimmed, 'CREATE DATABASE') === 0 || stripos($trimmed, 'USE `') === 0 || stripos($trimmed, 'USE ') === 0) {
                    continue;
                }
                $clean_lines[] = $line;
            }
            $statements = array_filter(array_map('trim', explode(";\n", str_replace("\r\n", "\n", implode("\n", $clean_lines)))));
            foreach ($statements as $stmt_sql) {
                $stmt_sql = rtrim($stmt_sql, "; \t\n\r");
                if ($stmt_sql !== '') {
                    $pdo->exec($stmt_sql);
                }
            }
        }
    }
} catch (PDOException $e) {
    die("Koneksi Database Gagal: " . $e->getMessage() . "<br>Silahkan cek konfigurasi database MySQL Anda dan pastikan database <b>" . htmlspecialchars($dbname) . "</b> telah tersedia.");
}

// Definisi Base URL secara dinamis (otomatis menyesuaikan port 80/8080, proxy HTTPS, atau domain local)
if (isset($_SERVER['HTTP_HOST'])) {
    $is_https = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
    $protocol = $is_https ? 'https' : 'http';
    // Deteksi subfolder secara otomatis berdasarkan DOCUMENT_ROOT
    $doc_root = realpath($_SERVER['DOCUMENT_ROOT']);
    $app_root = realpath(__DIR__ . '/..');
    if ($doc_root && $app_root && strpos($app_root, $doc_root) === 0) {
        $subfolder = str_replace('\\', '/', substr($app_root, strlen($doc_root)));
        $subfolder = trim($subfolder, '/');
        $base_path = $subfolder ? '/' . $subfolder . '/' : '/';
    } else {
        $base_path = '/';
    }
    define('BASE_URL', $protocol . '://' . $_SERVER['HTTP_HOST'] . $base_path);
} else {
    define('BASE_URL', 'http://localhost:8080/UKK/');
}

/**
 * Helper Fungsi Sanitasi Input Form
 */
function sanitize($data) {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

/**
 * Helper Format Rupiah untuk Denda
 */
function format_rupiah($angka) {
    return 'Rp ' . number_format($angka, 0, ',', '.');
}

/**
 * Helper Flash Message (Success / Error / Info)
 */
function set_flash($type, $message) {
    $_SESSION[$type] = $message;
}

/**
 * Helper CSRF Token Protection
 */
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function verify_csrf($redirect_url = null) {
    $token = $_POST['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        $_SESSION['error'] = 'Sesi formulir tidak valid atau sudah kedaluwarsa. Silakan coba lagi.';
        $target = $redirect_url ?: basename($_SERVER['PHP_SELF'] ?? 'index.php');
        $target = str_replace(["\r", "\n"], '', $target);
        header('Location: ' . $target);
        exit;
    }
}

/**
 * Pastikan skema kolom aman & terbaru (status_akun 'banned', status 'Dibatalkan', foto_profil, jenis_pelanggaran TEXT)
 */
function ensure_banned_enum(PDO $pdo) {
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;
    try {
        $col = $pdo->query("SHOW COLUMNS FROM users LIKE 'status_akun'")->fetch();
        if ($col && stripos($col['Type'], "'banned'") === false) {
            $pdo->exec("ALTER TABLE users MODIFY COLUMN status_akun ENUM('aktif', 'suspended', 'banned') NOT NULL DEFAULT 'aktif'");
            error_log('[DB-MIGRATE] users.status_akun updated to include banned');
        }
        $col_pem = $pdo->query("SHOW COLUMNS FROM peminjaman LIKE 'status'")->fetch();
        if ($col_pem && stripos($col_pem['Type'], "'Dibatalkan'") === false) {
            $pdo->exec("ALTER TABLE peminjaman MODIFY COLUMN status ENUM('Pending', 'Disetujui', 'Ditolak', 'Dipinjam', 'Selesai', 'Dibatalkan') NOT NULL DEFAULT 'Pending'");
            error_log('[DB-MIGRATE] peminjaman.status updated to include Dibatalkan');
        }
        $col_foto = $pdo->query("SHOW COLUMNS FROM users LIKE 'foto_profil'")->fetch();
        if (!$col_foto) {
            $pdo->exec("ALTER TABLE users ADD COLUMN foto_profil VARCHAR(255) NULL COMMENT 'Path foto profil akun' AFTER mapel");
            error_log('[DB-MIGRATE] users.foto_profil column added');
        }
        $col_jp = $pdo->query("SHOW COLUMNS FROM riwayat_pelanggaran LIKE 'jenis_pelanggaran'")->fetch();
        if ($col_jp && stripos($col_jp['Type'], 'text') === false) {
            $pdo->exec("ALTER TABLE riwayat_pelanggaran MODIFY COLUMN jenis_pelanggaran TEXT NOT NULL");
            error_log('[DB-MIGRATE] riwayat_pelanggaran.jenis_pelanggaran altered to TEXT NOT NULL');
        }
    } catch (PDOException $e) {
        error_log('[DB-MIGRATE] Skipped/error: ' . $e->getMessage());
    }
}

/**
 * Helper untuk Cek Session Authentikasi
 */
function check_login() {
    if (!isset($_SESSION['user_id'])) {
        $_SESSION['error'] = 'Silahkan login terlebih dahulu untuk mengakses sistem.';
        header('Location: ' . BASE_URL . 'auth/login.php');
        exit;
    }
}

/**
 * Helper Cek Akses Role
 */
function check_role($allowed_roles = []) {
    check_login();
    if (!in_array($_SESSION['role'], $allowed_roles)) {
        $_SESSION['error'] = 'Anda tidak memiliki hak akses ke halaman tersebut!';
        // Redirect sesuai role
        if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'petugas') {
            header('Location: ' . BASE_URL . 'admin/dashboard.php');
        } else {
            header('Location: ' . BASE_URL . 'peminjam/dashboard.php');
        }
        exit;
    }
}





