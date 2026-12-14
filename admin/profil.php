<?php
/**
 * Profil & Pengaturan Akun Admin / Petugas
 * Admin & Petugas dapat mengedit data diri dan mengganti password secara mandiri
 */

require_once __DIR__ . '/../config/koneksi.php';
check_role(['admin', 'petugas']);
ensure_banned_enum($pdo);

$user_id = (int)$_SESSION['user_id'];

$stmt_user = $pdo->prepare("SELECT * FROM users WHERE id_user = :uid LIMIT 1");
$stmt_user->execute(['uid' => $user_id]);
$user = $stmt_user->fetch();

if (!$user) {
    header('Location: ' . BASE_URL . 'auth/logout.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('profil.php');
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profil') {
        $nama  = sanitize($_POST['nama'] ?? '');
        $email = sanitize($_POST['email'] ?? '');

        if (empty($nama) || empty($email)) {
            set_flash('error', 'Nama lengkap dan email wajib diisi!');
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            set_flash('error', 'Format alamat email tidak valid!');
        } else {
            try {
                $cek = $pdo->prepare("SELECT id_user FROM users WHERE email = :email AND id_user != :uid LIMIT 1");
                $cek->execute(['email' => $email, 'uid' => $user_id]);
                if ($cek->fetch()) {
                    set_flash('error', 'Email tersebut sudah digunakan oleh akun lain!');
                } else {
                    $pdo->prepare("UPDATE users SET nama = :nama, email = :email WHERE id_user = :uid")
                        ->execute(['nama' => $nama, 'email' => $email, 'uid' => $user_id]);

                    $_SESSION['nama']  = $nama;
                    $_SESSION['email'] = $email;
                    set_flash('success', 'Data profil berhasil diperbarui!');
                }
            } catch (PDOException $e) {
                set_flash('error', 'Gagal memperbarui profil: ' . $e->getMessage());
            }
        }
        header('Location: profil.php');
        exit;
    }

    if ($action === 'ubah_password') {
        $password_lama       = $_POST['password_lama'] ?? '';
        $password_baru       = $_POST['password_baru'] ?? '';
        $konfirmasi_password = $_POST['konfirmasi_password'] ?? '';

        if (empty($password_lama) || empty($password_baru) || empty($konfirmasi_password)) {
            set_flash('error', 'Semua kolom password wajib diisi!');
        } elseif (strlen($password_baru) < 6) {
            set_flash('error', 'Password baru minimal terdiri dari 6 karakter!');
        } elseif ($password_baru !== $konfirmasi_password) {
            set_flash('error', 'Konfirmasi password baru tidak cocok!');
        } else {
            $old_valid = false;
            if (password_verify($password_lama, $user['password'])) {
                $old_valid = true;
            } elseif ($password_lama === $user['password'] || md5($password_lama) === $user['password']) {
                $old_valid = true;
            }

            if (!$old_valid) {
                set_flash('error', 'Password lama yang Anda masukkan salah!');
            } else {
                $new_hash = password_hash($password_baru, PASSWORD_DEFAULT);
                $pdo->prepare("UPDATE users SET password = :pw WHERE id_user = :uid")
                    ->execute(['pw' => $new_hash, 'uid' => $user_id]);
                set_flash('success', 'Password berhasil diperbarui! Gunakan password baru saat login berikutnya.');
            }
        }
        header('Location: profil.php');
        exit;
    }

    if ($action === 'ubah_foto') {
        if (!isset($_FILES['foto_profil']) || $_FILES['foto_profil']['error'] !== UPLOAD_ERR_OK) {
            set_flash('error', 'Pilih foto profil terlebih dahulu!');
        } elseif ($_FILES['foto_profil']['size'] > 2 * 1024 * 1024) {
            set_flash('error', 'Ukuran foto profil maksimal 2 MB!');
        } else {
            $allowed_types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($_FILES['foto_profil']['tmp_name']);

            if (!isset($allowed_types[$mime])) {
                set_flash('error', 'Format foto harus JPG, PNG, atau WebP!');
            } else {
                $upload_dir = __DIR__ . '/../uploads/foto_profil';
                if (!is_dir($upload_dir)) mkdir($upload_dir, 0775, true);

                $filename = 'profil_' . $user_id . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowed_types[$mime];
                $target = $upload_dir . '/' . $filename;

                if (move_uploaded_file($_FILES['foto_profil']['tmp_name'], $target)) {
                    $foto_path = 'uploads/foto_profil/' . $filename;
                    $pdo->prepare("UPDATE users SET foto_profil = :foto WHERE id_user = :uid")
                        ->execute(['foto' => $foto_path, 'uid' => $user_id]);

                    if (!empty($user['foto_profil']) && str_starts_with($user['foto_profil'], 'uploads/foto_profil/')) {
                        $old_file = __DIR__ . '/../' . $user['foto_profil'];
                        if (is_file($old_file)) unlink($old_file);
                    }
                    set_flash('success', 'Foto profil berhasil diperbarui!');
                } else {
                    set_flash('error', 'Foto profil gagal diunggah. Silakan coba lagi!');
                }
            }
        }
        header('Location: profil.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Saya - Admin RPS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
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
                    boxShadow: { glow: '0 12px 32px rgba(15, 41, 74, 0.16)' }
                }
            }
        }
    </script>
    <script src="<?= BASE_URL; ?>assets/js/table-enhancer.js" defer></script>
</head>
<body class="min-h-screen flex flex-col font-sans text-black" style="background:linear-gradient(180deg,#ffffff 0%,#eff6ff 55%,#dbeafe 100%);">

    <!-- Topbar -->
    <nav class="border-b-2 border-blue-300 px-4 sm:px-6 py-3.5 flex items-center justify-between sticky top-0 z-30 shadow-lg" style="background:linear-gradient(135deg,#0b2447 0%,#19376d 55%,#1d4ed8 100%);">
        <div class="flex items-center gap-3 min-w-0">
            <div class="w-11 h-11 rounded-2xl bg-white flex items-center justify-center shadow-md ring-2 ring-blue-300 shrink-0">
                <img src="<?= BASE_URL; ?>assets/img/logo_smk.jpg" alt="Logo SMK" class="w-8 h-8 object-contain rounded-xl">
            </div>
            <div class="min-w-0">
                <h1 class="text-sm sm:text-base font-bold text-white leading-tight truncate">Profil Admin &amp; Petugas</h1>
                <p class="text-[11px] text-white truncate">RPS - SMK Informatika Sumedang</p>
            </div>
        </div>
        <div class="flex items-center gap-3">
            <a href="<?= BASE_URL; ?>auth/logout.php" class="px-3 py-2 bg-white hover:bg-blue-100 text-black rounded-xl text-[11px] font-semibold border border-blue-200 transition duration-150">
                Keluar
            </a>
        </div>
    </nav>

    <div class="flex flex-1">
        <?php $current_page = 'profil'; $admin_base = ''; include __DIR__ . '/components/sidebar.php'; ?>

        <main class="flex-1 p-4 sm:p-6 md:p-8 pb-24 md:pb-8 space-y-6">
            <div class="max-w-4xl mx-auto space-y-6">

                <?php if (isset($_SESSION['success'])): ?>
                    <div class="p-4 bg-emerald-50 border-2 border-emerald-400 text-emerald-900 rounded-2xl text-sm flex items-center gap-3 shadow-sm">
                        <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        <?= htmlspecialchars($_SESSION['success']); ?>
                    </div>
                    <?php unset($_SESSION['success']); ?>
                <?php endif; ?>

                <?php if (isset($_SESSION['error'])): ?>
                    <div class="p-4 bg-red-50 border-2 border-red-400 text-red-900 rounded-2xl text-sm flex items-center gap-3 shadow-sm">
                        <svg class="w-5 h-5 text-red-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        <?= htmlspecialchars($_SESSION['error']); ?>
                    </div>
                    <?php unset($_SESSION['error']); ?>
                <?php endif; ?>

                <!-- Kartu Ringkasan Akun dengan Logo Profil -->
                <div class="bg-white border border-blue-200 rounded-3xl p-5 sm:p-6 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div class="flex items-center gap-4">
                        <?php if (!empty($user['foto_profil'])): ?>
                            <img src="<?= BASE_URL . htmlspecialchars($user['foto_profil']); ?>" alt="Foto Profil <?= htmlspecialchars($user['nama']); ?>" class="w-16 h-16 rounded-2xl object-cover shadow-md ring-2 ring-blue-300 shrink-0 bg-white">
                        <?php else: ?>
                            <div class="w-16 h-16 rounded-2xl bg-brand-900 text-white flex items-center justify-center shadow-md ring-2 ring-blue-300 shrink-0">
                                <svg class="w-9 h-9 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            </div>
                        <?php endif; ?>
                        <div>
                            <div class="flex items-center gap-2 flex-wrap mb-1">
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-brand-900 text-white uppercase">
                                    <?= htmlspecialchars($user['role']); ?>
                                </span>
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-black border border-blue-300">
                                    Status: <?= strtoupper($user['status_akun']); ?>
                                </span>
                            </div>
                            <h2 class="text-lg sm:text-xl font-extrabold text-black"><?= htmlspecialchars($user['nama']); ?></h2>
                            <p class="text-xs text-black mt-0.5 font-mono">Identitas / Username: <?= htmlspecialchars($user['identitas']); ?> • <?= htmlspecialchars($user['email']); ?></p>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Form Edit Data Diri -->
                    <div class="bg-white border border-blue-200 rounded-3xl shadow-glow overflow-hidden h-fit">
                        <div class="px-6 py-4 bg-blue-100 border-b border-blue-200 flex items-center gap-3">
                            <div class="w-9 h-9 rounded-xl bg-brand-900 text-white flex items-center justify-center shrink-0">
                                <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-black">Edit Data Diri</h3>
                                <p class="text-xs text-black mt-0.5">Perbarui nama lengkap dan email Anda</p>
                            </div>
                        </div>

                        <form action="profil.php" method="POST" class="p-6 space-y-4">
                            <?= csrf_field(); ?>
                            <input type="hidden" name="action" value="update_profil">

                            <div>
                                <label class="block text-xs font-bold text-black uppercase tracking-wider mb-1.5">Identitas / Username</label>
                                <input type="text" value="<?= htmlspecialchars($user['identitas']); ?>" disabled
                                       class="w-full bg-blue-50 border border-blue-200 rounded-xl px-4 py-2.5 text-sm font-mono text-black cursor-not-allowed">
                            </div>

                            <div>
                                <label for="nama" class="block text-xs font-bold text-black uppercase tracking-wider mb-1.5">Nama Lengkap</label>
                                <input type="text" id="nama" name="nama" required value="<?= htmlspecialchars($user['nama']); ?>"
                                       class="w-full bg-white border border-blue-300 rounded-xl px-4 py-2.5 text-sm text-black focus:bg-blue-50/40 focus:outline-none focus:ring-2 focus:ring-blue-600">
                            </div>

                            <div>
                                <label for="email" class="block text-xs font-bold text-black uppercase tracking-wider mb-1.5">Alamat Email</label>
                                <input type="email" id="email" name="email" required value="<?= htmlspecialchars($user['email']); ?>"
                                       class="w-full bg-white border border-blue-300 rounded-xl px-4 py-2.5 text-sm text-black focus:bg-blue-50/40 focus:outline-none focus:ring-2 focus:ring-blue-600">
                            </div>

                            <button type="submit" class="w-full bg-brand-800 hover:bg-brand-900 text-white font-semibold py-2.5 px-4 rounded-xl text-sm shadow-md transition">
                                Simpan Data Diri
                            </button>
                        </form>
                    </div>

                    <!-- Form Ganti Password Mandiri -->
                    <div class="bg-white border border-blue-200 rounded-3xl shadow-glow overflow-hidden h-fit">
                        <div class="px-6 py-4 bg-brand-900 border-b border-blue-800 flex items-center gap-3">
                            <div class="w-9 h-9 rounded-xl bg-white text-black flex items-center justify-center shrink-0">
                                <svg class="w-5 h-5 text-black" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-white">Ganti Password</h3>
                                <p class="text-xs text-white mt-0.5">Minimal 6 karakter demi keamanan akun</p>
                            </div>
                        </div>

                        <form action="profil.php" method="POST" class="p-6 space-y-4">
                            <?= csrf_field(); ?>
                            <input type="hidden" name="action" value="ubah_password">

                            <div>
                                <label for="password_lama" class="block text-xs font-bold text-black uppercase tracking-wider mb-1.5">Password Lama</label>
                                <input type="password" id="password_lama" name="password_lama" required placeholder="Masukkan password saat ini"
                                       class="w-full bg-white border border-blue-300 rounded-xl px-4 py-2.5 text-sm text-black placeholder-black/50 focus:bg-blue-50/40 focus:outline-none focus:ring-2 focus:ring-blue-600">
                            </div>

                            <div>
                                <label for="password_baru" class="block text-xs font-bold text-black uppercase tracking-wider mb-1.5">Password Baru</label>
                                <input type="password" id="password_baru" name="password_baru" required minlength="6" placeholder="Minimal 6 karakter"
                                       class="w-full bg-white border border-blue-300 rounded-xl px-4 py-2.5 text-sm text-black placeholder-black/50 focus:bg-blue-50/40 focus:outline-none focus:ring-2 focus:ring-blue-600">
                            </div>

                            <div>
                                <label for="konfirmasi_password" class="block text-xs font-bold text-black uppercase tracking-wider mb-1.5">Konfirmasi Password Baru</label>
                                <input type="password" id="konfirmasi_password" name="konfirmasi_password" required minlength="6" placeholder="Ulangi password baru"
                                       class="w-full bg-white border border-blue-300 rounded-xl px-4 py-2.5 text-sm text-black placeholder-black/50 focus:bg-blue-50/40 focus:outline-none focus:ring-2 focus:ring-blue-600">
                            </div>

                            <button type="submit" class="w-full bg-brand-900 hover:bg-brand-950 text-white font-semibold py-2.5 px-4 rounded-xl text-sm shadow-md transition">
                                Perbarui Password
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Form Ganti Foto Profil -->
                <div class="bg-white border border-blue-200 rounded-3xl shadow-glow overflow-hidden">
                    <div class="px-6 py-4 bg-blue-100 border-b border-blue-200">
                        <h3 class="text-base font-bold text-black">Ganti Foto Profil</h3>
                        <p class="text-xs text-black mt-0.5">Format JPG, PNG, atau WebP. Maksimal 2 MB.</p>
                    </div>
                    <form action="profil.php" method="POST" enctype="multipart/form-data" class="p-6 flex flex-col sm:flex-row items-center gap-5">
                        <?= csrf_field(); ?>
                        <input type="hidden" name="action" value="ubah_foto">
                        <?php if (!empty($user['foto_profil'])): ?>
                            <img id="admin-foto-preview" src="<?= BASE_URL . htmlspecialchars($user['foto_profil']); ?>" alt="Preview Foto Profil" class="w-20 h-20 rounded-2xl object-cover ring-2 ring-blue-300 bg-white shrink-0">
                        <?php else: ?>
                            <div id="admin-foto-preview" class="w-20 h-20 rounded-2xl bg-brand-900 text-white flex items-center justify-center ring-2 ring-blue-300 shrink-0">
                                <svg class="w-10 h-10" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            </div>
                        <?php endif; ?>
                        <div class="flex-1 w-full space-y-3">
                            <input type="file" id="admin-foto-input" name="foto_profil" accept="image/jpeg,image/png,image/webp" required
                                   class="w-full text-sm text-slate-600 file:mr-3 file:px-4 file:py-2 file:rounded-lg file:border-0 file:bg-blue-100 file:text-brand-800 file:font-bold hover:file:bg-blue-200">
                            <button type="submit" class="px-5 py-2.5 bg-brand-800 hover:bg-brand-900 text-white rounded-xl text-sm font-bold shadow-md transition">Perbarui Foto Profil</button>
                        </div>
                    </form>
                </div>

                <script>
                    document.getElementById('admin-foto-input')?.addEventListener('change', function (event) {
                        const file = event.target.files[0];
                        if (!file) return;
                        const preview = document.getElementById('admin-foto-preview');
                        if (preview) {
                            const url = URL.createObjectURL(file);
                            if (preview.tagName === 'IMG') {
                                preview.src = url;
                            } else {
                                const img = document.createElement('img');
                                img.id = 'admin-foto-preview';
                                img.src = url;
                                img.alt = 'Preview Foto Profil';
                                img.className = 'w-20 h-20 rounded-2xl object-cover ring-2 ring-blue-300 bg-white shrink-0';
                                preview.replaceWith(img);
                            }
                        }
                    });
                </script>
            </div>
        </main>
    </div>

</body>
</html>
