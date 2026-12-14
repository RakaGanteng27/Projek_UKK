<?php
/**
 * Halaman Registrasi Akun Peminjam (Siswa / Guru)
 * Sistem Informasi Peminjaman Sarana dan Lab Komputer
 */

require_once __DIR__ . '/../config/koneksi.php';

// Jika sudah login, redirect sesuai role
if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {
    if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'petugas') {
        header('Location: ' . BASE_URL . 'admin/dashboard.php');
    } else {
        header('Location: ' . BASE_URL . 'peminjam/dashboard.php');
    }
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('register.php');
    $nama            = sanitize($_POST['nama'] ?? '');
    $tipe_peminjam   = in_array($_POST['tipe_peminjam'] ?? '', ['siswa', 'guru']) ? $_POST['tipe_peminjam'] : 'siswa';
    $identitas       = sanitize($_POST['identitas'] ?? '');
    $kelas           = sanitize($_POST['kelas'] ?? '');
    $mapel           = sanitize($_POST['mapel'] ?? '');
    $email           = sanitize($_POST['email'] ?? '');
    $password        = $_POST['password'] ?? '';
    $konfirmasi_pw   = $_POST['konfirmasi_password'] ?? '';

    if ($tipe_peminjam === 'siswa' && empty($kelas)) {
        $error = 'Kolom kelas untuk siswa wajib diisi!';
    } elseif ($tipe_peminjam === 'guru' && empty($mapel)) {
        $error = 'Kolom mata pelajaran untuk guru wajib diisi!';
    } elseif (empty($nama) || empty($identitas) || empty($email) || empty($password) || empty($konfirmasi_pw)) {
        $error = 'Semua kolom form wajib diisi!';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format alamat email tidak valid!';
    } elseif ($password !== $konfirmasi_pw) {
        $error = 'Konfirmasi password tidak cocok dengan password yang dimasukkan!';
    } elseif (strlen($password) < 6) {
        $error = 'Password minimal terdiri dari 6 karakter!';
    } else {
        try {
            // Cek apakah identitas atau email sudah terdaftar
            $stmt = $pdo->prepare("SELECT id_user FROM users WHERE identitas = :identitas OR email = :email LIMIT 1");
            $stmt->execute(['identitas' => $identitas, 'email' => $email]);
            if ($stmt->fetch()) {
                $error = 'Nomor Identitas (' . ($tipe_peminjam === 'guru' ? 'NIP' : 'NISN') . ') atau Email sudah terdaftar dalam sistem!';
            } else {
                // Insert User Baru dengan Role peminjam dan tipe_peminjam
                $hashed_pw = password_hash($password, PASSWORD_DEFAULT);
                $insert = $pdo->prepare("
                    INSERT INTO users (nama, identitas, email, password, role, tipe_peminjam, kelas, mapel, poin_pelanggaran, status_sp, status_akun) 
                    VALUES (:nama, :identitas, :email, :password, 'peminjam', :tipe, :kelas, :mapel, 0, 'Aman', 'aktif')
                ");
                $insert->execute([
                    'nama'      => $nama,
                    'identitas' => $identitas,
                    'email'     => $email,
                    'password'  => $hashed_pw,
                    'tipe'      => $tipe_peminjam,
                    'kelas'     => $tipe_peminjam === 'siswa' ? $kelas : null,
                    'mapel'     => $tipe_peminjam === 'guru' ? $mapel : null
                ]);

                $_SESSION['success'] = 'Registrasi akun ' . ucfirst($tipe_peminjam) . ' berhasil! Silakan masuk menggunakan Identitas atau Email Anda.';
                header('Location: ' . BASE_URL . 'auth/login.php');
                exit;
            }
        } catch (PDOException $e) {
            $error = 'Gagal mendaftar: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun Peminjam - RPS</title>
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
<body class="min-h-screen flex items-center justify-center p-4 relative overflow-x-hidden font-sans text-black" style="background: linear-gradient(135deg, #ffffff 0%, #eff6ff 50%, #dbeafe 100%);">

    <div class="absolute -top-28 -left-20 w-72 h-72 rounded-full bg-blue-200/60 blur-3xl pointer-events-none"></div>
    <div class="absolute bottom-0 right-0 w-80 h-80 rounded-full bg-blue-300/40 blur-3xl pointer-events-none"></div>

    <div class="w-full max-w-lg relative z-10 my-8">
        <div class="bg-white rounded-3xl border border-blue-200 shadow-glow overflow-hidden">
            <!-- Elegant Blue Heading Banner -->
            <div class="px-6 py-6 text-center text-white border-b-2 border-blue-300" style="background: linear-gradient(135deg, #0b2447 0%, #19376d 55%, #1d4ed8 100%);">
                <div class="inline-flex items-center justify-center w-18 h-18 rounded-2xl bg-white text-black shadow-md mb-3 p-1.5 ring-2 ring-blue-300">
                    <img src="<?= BASE_URL; ?>assets/img/logo_smk.jpg" alt="Logo SMK Informatika Sumedang" class="w-14 h-14 object-contain rounded-xl">
                </div>
                <h1 class="text-2xl font-extrabold tracking-tight text-white">RPS</h1>
                <p class="text-sm text-white mt-0.5">Ruang Peminjaman Sarana</p>
                <p class="text-xs text-white mt-1">SMK Informatika Sumedang</p>
            </div>

            <div class="p-6 sm:p-8 bg-white text-black">
                <?php
                    $register_error = !empty($error) ? $error : ($_SESSION['error'] ?? '');
                    unset($_SESSION['error']);
                ?>
                <?php if (!empty($register_error)): ?>
                    <div class="mb-5 p-4 rounded-2xl bg-red-50 border-2 border-red-400 text-red-900 text-sm flex items-start gap-3">
                        <svg class="w-5 h-5 text-red-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <div>
                            <span class="font-bold block mb-0.5 text-red-800">Registrasi Gagal</span>
                            <?= htmlspecialchars($register_error); ?>
                        </div>
                    </div>
                <?php endif; ?>

                <form action="register.php" method="POST" class="space-y-4">
                    <?= csrf_field(); ?>
                    <div>
                        <label class="block text-xs font-bold text-black uppercase tracking-wider mb-2">
                            Daftar Sebagai
                        </label>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="flex items-center gap-3 p-3 bg-white border-2 border-blue-200 rounded-2xl cursor-pointer hover:border-blue-500 transition has-[:checked]:border-brand-800 has-[:checked]:bg-blue-100">
                                <input type="radio" name="tipe_peminjam" value="siswa" class="accent-brand-800" <?= ($_POST['tipe_peminjam'] ?? 'siswa') === 'siswa' ? 'checked' : ''; ?>>
                                <div>
                                    <span class="text-xs font-bold text-black block">Siswa</span>
                                    <span class="text-[10px] text-black">Memerlukan NISN</span>
                                </div>
                            </label>
                            <label class="flex items-center gap-3 p-3 bg-white border-2 border-blue-200 rounded-2xl cursor-pointer hover:border-blue-500 transition has-[:checked]:border-brand-800 has-[:checked]:bg-blue-100">
                                <input type="radio" name="tipe_peminjam" value="guru" class="accent-brand-800" <?= ($_POST['tipe_peminjam'] ?? '') === 'guru' ? 'checked' : ''; ?>>
                                <div>
                                    <span class="text-xs font-bold text-black block">Guru</span>
                                    <span class="text-[10px] text-black">Memerlukan NIP</span>
                                </div>
                            </label>
                        </div>
                    </div>

                    <div>
                        <label for="nama" class="block text-xs font-bold text-black uppercase tracking-wider mb-1.5">
                            Nama Lengkap
                        </label>
                        <input type="text" 
                               id="nama" 
                               name="nama" 
                               required 
                               value="<?= htmlspecialchars($_POST['nama'] ?? ''); ?>"
                               placeholder="Contoh: Raka Pratama" 
                               class="w-full bg-white border border-blue-300 rounded-2xl px-4 py-2.5 text-sm text-black placeholder-black/50 focus:bg-blue-50/40 focus:outline-none focus:ring-2 focus:ring-blue-600 transition">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="identitas" class="block text-xs font-bold text-black uppercase tracking-wider mb-1.5">
                                NISN / NIP
                            </label>
                            <input type="text" 
                                   id="identitas" 
                                   name="identitas" 
                                   required 
                                   value="<?= htmlspecialchars($_POST['identitas'] ?? ''); ?>"
                                   placeholder="Contoh: 0054321001 (NISN) / NIP" 
                                   class="w-full bg-white border border-blue-300 rounded-2xl px-4 py-2.5 text-sm text-black placeholder-black/50 focus:bg-blue-50/40 focus:outline-none focus:ring-2 focus:ring-blue-600 font-mono transition">
                        </div>
                        <div>
                            <label for="kelas" class="block text-xs font-bold text-black uppercase tracking-wider mb-1.5">
                                Kelas <span class="text-black normal-case font-normal">(isi jika Siswa)</span>
                            </label>
                            <input type="text"
                                   id="kelas"
                                   name="kelas"
                                   value="<?= htmlspecialchars($_POST['kelas'] ?? ''); ?>"
                                   placeholder="Contoh: XII RPL 1"
                                   class="w-full bg-white border border-blue-300 rounded-2xl px-4 py-2.5 text-sm text-black placeholder-black/50 focus:bg-blue-50/40 focus:outline-none focus:ring-2 focus:ring-blue-600 transition">
                        </div>
                        <div>
                            <label for="mapel" class="block text-xs font-bold text-black uppercase tracking-wider mb-1.5">
                                Mata Pelajaran <span class="text-black normal-case font-normal">(isi jika Guru)</span>
                            </label>
                            <input type="text"
                                   id="mapel"
                                   name="mapel"
                                   value="<?= htmlspecialchars($_POST['mapel'] ?? ''); ?>"
                                   placeholder="Contoh: Pemrograman Web"
                                   class="w-full bg-white border border-blue-300 rounded-2xl px-4 py-2.5 text-sm text-black placeholder-black/50 focus:bg-blue-50/40 focus:outline-none focus:ring-2 focus:ring-blue-600 transition">
                        </div>
                        <div>
                            <label for="email" class="block text-xs font-bold text-black uppercase tracking-wider mb-1.5">
                                Alamat Email
                            </label>
                            <input type="email" 
                                   id="email" 
                                   name="email" 
                                   required 
                                   value="<?= htmlspecialchars($_POST['email'] ?? ''); ?>"
                                   placeholder="Contoh: raka@smkinformatikasmd.sch.id" 
                                   class="w-full bg-white border border-blue-300 rounded-2xl px-4 py-2.5 text-sm text-black placeholder-black/50 focus:bg-blue-50/40 focus:outline-none focus:ring-2 focus:ring-blue-600 transition">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="password" class="block text-xs font-bold text-black uppercase tracking-wider mb-1.5">
                                Password
                            </label>
                            <input type="password" 
                                   id="password" 
                                   name="password" 
                                   required 
                                   placeholder="Minimal 6 karakter" 
                                   class="w-full bg-white border border-blue-300 rounded-2xl px-4 py-2.5 text-sm text-black placeholder-black/50 focus:bg-blue-50/40 focus:outline-none focus:ring-2 focus:ring-blue-600 transition">
                        </div>
                        <div>
                            <label for="konfirmasi_password" class="block text-xs font-bold text-black uppercase tracking-wider mb-1.5">
                                Ulangi Password
                            </label>
                            <input type="password" 
                                   id="konfirmasi_password" 
                                   name="konfirmasi_password" 
                                   required 
                                   placeholder="••••••••" 
                                   class="w-full bg-white border border-blue-300 rounded-2xl px-4 py-2.5 text-sm text-black placeholder-black/50 focus:bg-blue-50/40 focus:outline-none focus:ring-2 focus:ring-blue-600 transition">
                        </div>
                    </div>

                    <div class="pt-2">
                        <button type="submit" class="w-full bg-gradient-to-r from-brand-900 via-brand-800 to-brand-700 hover:from-brand-950 hover:to-brand-800 text-white font-semibold py-3 px-4 rounded-2xl shadow-md transition duration-150">
                            Daftar Akun Peminjam
                        </button>
                    </div>
                </form>

                <div class="mt-6 pt-5 border-t border-blue-200 text-center text-xs text-black">
                    Sudah memiliki akun terdaftar? 
                    <a href="login.php" class="text-black font-bold underline hover:opacity-80">Masuk Ke Akun</a>
                </div>
            </div>
        </div>

        <p class="text-center text-xs text-black mt-6">
            &copy; <?= date('Y'); ?> RPS - Sistem Peminjaman Sarana
        </p>
    </div>

</body>
</html>







