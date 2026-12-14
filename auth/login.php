<?php
/**
 * Halaman Login Sistem Informasi Peminjaman Sarana dan Lab Komputer
 */

require_once __DIR__ . '/../config/koneksi.php';
ensure_banned_enum($pdo);

// Jika pengguna sudah login, alihkan langsung ke dashboard yang sesuai
if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {
    if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'petugas') {
        header('Location: ' . BASE_URL . 'admin/dashboard.php');
    } else {
        header('Location: ' . BASE_URL . 'peminjam/dashboard.php');
    }
    exit;
}

// Proses Logika Autentikasi Form Login (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('login.php');
    $identitas_email = sanitize($_POST['identitas_email'] ?? '');
    $password        = $_POST['password'] ?? '';

    if (empty($identitas_email) || empty($password)) {
        $_SESSION['error'] = 'Silakan isi Username / Identitas / Email dan Password!';
        header('Location: ' . BASE_URL . 'auth/login.php');
        exit;
    }

    try {
        // Cari user berdasarkan email ATAU nomor identitas (NISN / NIP / NIK / Username)
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = :email OR identitas = :identitas LIMIT 1");
        $stmt->execute(['email' => $identitas_email, 'identitas' => $identitas_email]);
        $user = $stmt->fetch();

        // Cek password (mendukung password_verify maupun plain text fallback agar tidak gagal login)
        $is_password_valid = false;
        if ($user) {
            if (password_verify($password, $user['password'])) {
                $is_password_valid = true;
            } else if ($password === $user['password'] || md5($password) === $user['password']) {
                $is_password_valid = true;
                // Otomatis upgrade ke hash standar PHP
                $new_hash = password_hash($password, PASSWORD_DEFAULT);
                $up = $pdo->prepare("UPDATE users SET password = :pw WHERE id_user = :id");
                $up->execute(['pw' => $new_hash, 'id' => $user['id_user']]);
            }
        }

        if ($user && $is_password_valid) {
            // Set Session Data User
            $_SESSION['user_id']     = $user['id_user'];
            $_SESSION['nama']        = $user['nama'];
            $_SESSION['identitas']   = $user['identitas'];
            $_SESSION['email']       = $user['email'];
            $_SESSION['role']        = $user['role'];
            $_SESSION['status_akun'] = $user['status_akun'];

            // Jika status akun banned (SP 3) / suspended, beri notifikasi peringatan (tetap boleh login untuk melihat pemberitahuan & bayar denda)
            if ($user['status_akun'] === 'banned' || (($user['tipe_peminjam'] ?? '') === 'siswa' && (($user['status_sp'] ?? '') === 'SP 3' || (int)($user['poin_pelanggaran'] ?? 0) >= 75))) {
                $_SESSION['error'] = 'AKUN ANDA BERSTATUS BANNED (SP 3 • ' . (int)$user['poin_pelanggaran'] . ' Poin). Peminjaman sarana lab terkunci dan Anda WAJIB menghadap Guru BK untuk pembinaan dan pemulihan akun.';
            } elseif ($user['status_akun'] === 'suspended') {
                $_SESSION['warning'] = 'Akun Anda sedang berstatus DITANGGUHKAN (SUSPENDED) karena denda yang belum diselesaikan. Anda tidak dapat meminjam alat baru, namun Anda dapat menyelesaikan denda dan mengunggah bukti bayar di bawah ini.';
            } else {
                $_SESSION['success'] = 'Selamat datang kembali, ' . htmlspecialchars($user['nama']) . '!';
            }

            // Redirect Sesuai Hak Akses (Role)
            if ($user['role'] === 'admin' || $user['role'] === 'petugas') {
                header('Location: ' . BASE_URL . 'admin/dashboard.php');
            } else {
                header('Location: ' . BASE_URL . 'peminjam/dashboard.php');
            }
            exit;
        } else {
            $_SESSION['error'] = 'Username / Identitas atau Password yang Anda masukkan salah!';
            header('Location: ' . BASE_URL . 'auth/login.php');
            exit;
        }
    } catch (PDOException $e) {
        $_SESSION['error'] = 'Terjadi kesalahan sistem: ' . $e->getMessage();
        header('Location: ' . BASE_URL . 'auth/login.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - RPS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                    },
                    colors: {
                        brand: {
                            50: '#eff6ff',
                            100: '#dbeafe',
                            200: '#bfdbfe',
                            300: '#93c5fd',
                            400: '#60a5fa',
                            500: '#3b82f6',
                            600: '#2563eb',
                            700: '#1d4ed8',
                            800: '#1e40af',
                            900: '#0f294a',
                            950: '#0a1c36'
                        }
                    },
                    boxShadow: {
                        glow: '0 12px 32px rgba(15, 41, 74, 0.16)'
                    }
                }
            }
        }
    </script>
</head>
<body class="min-h-screen flex items-center justify-center p-4 relative overflow-hidden font-sans text-black" style="background: linear-gradient(135deg, #ffffff 0%, #eff6ff 50%, #dbeafe 100%);">
    <div class="absolute -top-24 -left-10 w-72 h-72 rounded-full bg-blue-200/60 blur-3xl pointer-events-none"></div>
    <div class="absolute bottom-0 right-0 w-80 h-80 rounded-full bg-blue-300/40 blur-3xl pointer-events-none"></div>

    <div class="w-full max-w-md relative z-10">
        <div class="bg-white rounded-3xl border border-blue-200 shadow-glow overflow-hidden">
            <!-- Elegant Blue Heading Banner -->
            <div class="px-7 py-7 text-center text-white border-b-2 border-blue-300" style="background: linear-gradient(135deg, #0b2447 0%, #19376d 55%, #1d4ed8 100%);">
                <div class="inline-flex items-center justify-center w-18 h-18 rounded-2xl bg-white text-black shadow-md mb-3 p-1.5 ring-2 ring-blue-300">
                    <img src="<?= BASE_URL; ?>assets/img/logo_smk.jpg" alt="Logo SMK Informatika Sumedang" class="w-14 h-14 object-contain rounded-xl">
                </div>
                <h1 class="text-2xl font-extrabold tracking-tight text-white">RPS</h1>
                <p class="text-sm text-white mt-0.5">Ruang Peminjaman Sarana</p>
                <p class="text-xs text-white mt-1">SMK Informatika Sumedang</p>
            </div>

            <div class="p-7 sm:p-8 bg-white text-black">
                <h2 class="text-xl font-bold text-black mb-6 text-center">Masuk ke Akun Anda</h2>

                <?php if (isset($_SESSION['error'])): ?>
                    <div class="mb-6 p-4 rounded-2xl bg-red-50 border-2 border-red-400 text-red-900 text-sm flex items-start gap-3">
                        <svg class="w-5 h-5 text-red-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        <div>
                            <span class="font-bold block mb-0.5 text-red-800">Pemberitahuan / Login Gagal</span>
                            <?= htmlspecialchars($_SESSION['error']); ?>
                        </div>
                    </div>
                    <?php unset($_SESSION['error']); ?>
                <?php endif; ?>

                <?php if (isset($_SESSION['success'])): ?>
                    <div class="mb-6 p-4 rounded-2xl bg-emerald-50 border-2 border-emerald-400 text-emerald-900 text-sm flex items-start gap-3">
                        <svg class="w-5 h-5 text-emerald-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        <div>
                            <?= htmlspecialchars($_SESSION['success']); ?>
                        </div>
                    </div>
                    <?php unset($_SESSION['success']); ?>
                <?php endif; ?>

                <form action="login.php" method="POST" class="space-y-5">
                    <?= csrf_field(); ?>
                    <div>
                        <label for="identitas_email" class="block text-sm font-semibold text-black mb-2">Username / Identitas / Email</label>
                        <div class="relative">
                            <input type="text" id="identitas_email" name="identitas_email" required autofocus placeholder="Contoh: 0054321001 atau nama@smkinformatikasmd.sch.id" class="w-full bg-white border border-blue-300 rounded-2xl px-4 py-3 pl-11 text-black placeholder-black/50 focus:bg-blue-50/40 focus:outline-none focus:ring-2 focus:ring-blue-600 transition duration-150">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-black">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label for="password" class="block text-sm font-semibold text-black mb-2">Password</label>
                        <div class="relative">
                            <input type="password" id="password" name="password" required placeholder="••••••••" class="w-full bg-white border border-blue-300 rounded-2xl px-4 py-3 pl-11 text-black placeholder-black/50 focus:bg-blue-50/40 focus:outline-none focus:ring-2 focus:ring-blue-600 transition duration-150">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-black">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="w-full bg-gradient-to-r from-brand-900 via-brand-800 to-brand-700 hover:from-brand-950 hover:to-brand-800 text-white font-semibold py-3 px-4 rounded-2xl shadow-md transition duration-200 ease-in-out active:scale-[0.99]">
                        Masuk Sekarang
                    </button>
                </form>

                <div class="mt-6 pt-5 border-t border-blue-200 text-center text-xs text-black">
                    Belum punya akun peminjam?
                    <a href="register.php" class="text-black font-bold underline hover:opacity-80">Daftar Akun Baru</a>
                </div>
            </div>
        </div>

        <p class="text-center text-xs text-black mt-6">
            &copy; <?= date('Y'); ?> RPS - Lab Komputer Sekolah
        </p>
    </div>

</body>
</html>







