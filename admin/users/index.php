<?php
/**
 * Kelola Pengguna (Users Management)
 * Admin & Petugas Panel
 */

require_once __DIR__ . '/../../config/koneksi.php';
check_role(['admin']);
ensure_banned_enum($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('index.php');
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'tambah') {
            $nama        = sanitize($_POST['nama'] ?? '');
            $identitas   = sanitize($_POST['identitas'] ?? '');
            $email       = sanitize($_POST['email'] ?? '');
            $kelas       = sanitize($_POST['kelas'] ?? '');
            $mapel       = sanitize($_POST['mapel'] ?? '');
            $password    = $_POST['password'] ?? '';
            $role          = $_POST['role'] ?? 'peminjam';
            $tipe_peminjam = $role === 'peminjam' ? ($_POST['tipe_peminjam'] ?? 'siswa') : null;
            $status_akun   = $_POST['status_akun'] ?? 'aktif';

            if ($role === 'peminjam' && $tipe_peminjam === 'siswa' && empty($kelas)) {
                set_flash('error', 'Kelas wajib diisi untuk siswa!');
                header('Location: index.php');
                exit;
            }

            if ($role === 'peminjam' && $tipe_peminjam === 'guru' && empty($mapel)) {
                set_flash('error', 'Mata pelajaran wajib diisi untuk guru!');
                header('Location: index.php');
                exit;
            }

            if (!empty($nama) && !empty($identitas) && !empty($email) && !empty($password)) {
                $hashed_pw = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("
                    INSERT INTO users (nama, identitas, email, password, role, tipe_peminjam, kelas, mapel, poin_pelanggaran, status_sp, status_akun) 
                    VALUES (:nama, :identitas, :email, :password, :role, :tipe, :kelas, :mapel, 0, 'Aman', :status)
                ");
                $stmt->execute([
                    'nama'      => $nama,
                    'identitas' => $identitas,
                    'email'     => $email,
                    'password'  => $hashed_pw,
                    'role'      => $role,
                    'tipe'      => $tipe_peminjam,
                    'kelas'     => $role === 'peminjam' && $tipe_peminjam === 'siswa' ? $kelas : null,
                    'mapel'     => $role === 'peminjam' && $tipe_peminjam === 'guru' ? $mapel : null,
                    'status'    => $status_akun
                ]);
                set_flash('success', 'Pengguna baru berhasil ditambahkan!');
            }
        } elseif ($action === 'edit') {
            $id_user     = (int)($_POST['id_user'] ?? 0);
            $nama        = sanitize($_POST['nama'] ?? '');
            $identitas   = sanitize($_POST['identitas'] ?? '');
            $email       = sanitize($_POST['email'] ?? '');
            $kelas       = sanitize($_POST['kelas'] ?? '');
            $mapel       = sanitize($_POST['mapel'] ?? '');
            $role          = $_POST['role'] ?? 'peminjam';
            $tipe_peminjam = $role === 'peminjam' ? ($_POST['tipe_peminjam'] ?? 'siswa') : null;
            $status_akun   = $_POST['status_akun'] ?? 'aktif';
            $password      = $_POST['password'] ?? '';

            if ($role === 'peminjam' && $tipe_peminjam === 'siswa' && empty($kelas)) {
                set_flash('error', 'Kelas wajib diisi untuk siswa!');
                header('Location: index.php');
                exit;
            }

            if ($role === 'peminjam' && $tipe_peminjam === 'guru' && empty($mapel)) {
                set_flash('error', 'Mata pelajaran wajib diisi untuk guru!');
                header('Location: index.php');
                exit;
            }

            if ($id_user > 0 && !empty($nama)) {
                if (!empty($password)) {
                    $hashed_pw = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("
                        UPDATE users 
                        SET nama = :nama, identitas = :identitas, email = :email, password = :password, role = :role, tipe_peminjam = :tipe, kelas = :kelas, mapel = :mapel, status_akun = :status 
                        WHERE id_user = :id
                    ");
                    $stmt->execute([
                        'nama'      => $nama,
                        'identitas' => $identitas,
                        'email'     => $email,
                        'password'  => $hashed_pw,
                        'role'      => $role,
                        'tipe'      => $tipe_peminjam,
                        'kelas'     => $role === 'peminjam' && $tipe_peminjam === 'siswa' ? $kelas : null,
                        'mapel'     => $role === 'peminjam' && $tipe_peminjam === 'guru' ? $mapel : null,
                        'status'    => $status_akun,
                        'id'        => $id_user
                    ]);
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE users 
                        SET nama = :nama, identitas = :identitas, email = :email, role = :role, tipe_peminjam = :tipe, kelas = :kelas, mapel = :mapel, status_akun = :status 
                        WHERE id_user = :id
                    ");
                    $stmt->execute([
                        'nama'      => $nama,
                        'identitas' => $identitas,
                        'email'     => $email,
                        'role'      => $role,
                        'tipe'      => $tipe_peminjam,
                        'kelas'     => $role === 'peminjam' && $tipe_peminjam === 'siswa' ? $kelas : null,
                        'mapel'     => $role === 'peminjam' && $tipe_peminjam === 'guru' ? $mapel : null,
                        'status'    => $status_akun,
                        'id'        => $id_user
                    ]);
                }
                set_flash('success', 'Data pengguna berhasil diperbarui!');
            }
        } elseif ($action === 'reset_sp') {
            $id_user = (int)($_POST['id_user'] ?? 0);
            if ($id_user > 0) {
                $stmt = $pdo->prepare("UPDATE users SET poin_pelanggaran = 0, status_sp = 'Aman', status_akun = 'aktif' WHERE id_user = :id");
                $stmt->execute(['id' => $id_user]);
                set_flash('success', 'Poin pelanggaran berhasil direset dan akun dipulihkan (Pasca BK)!');
            }
        } elseif ($action === 'hapus') {
            $id_user = (int)($_POST['id_user'] ?? 0);
            if ($id_user > 0 && $id_user !== $_SESSION['user_id']) {
                $stmt = $pdo->prepare("DELETE FROM users WHERE id_user = :id");
                $stmt->execute(['id' => $id_user]);
                set_flash('success', 'Pengguna berhasil dihapus!');
            }
        }
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) {
            set_flash('error', 'Identitas (NISN/NIP/Username) atau Email sudah digunakan oleh akun lain!');
        } else {
            set_flash('error', 'Gagal memproses data pengguna: ' . $e->getMessage());
        }
    }
    header('Location: index.php');
    exit;
}

// Fetch Users List
$users_list = $pdo->query("SELECT * FROM users ORDER BY id_user DESC")->fetchAll();

$edit_data = null;
if (isset($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id_user = :id");
    $stmt->execute(['id' => $edit_id]);
    $edit_data = $stmt->fetch();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Pengguna - RPS</title>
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
</head>
<body class="min-h-screen flex flex-col font-sans text-black" style="background:linear-gradient(180deg,#ffffff 0%,#eff6ff 55%,#dbeafe 100%);">

    <!-- Topbar -->
    <nav class="border-b-2 border-blue-300 px-4 sm:px-6 py-3.5 flex items-center justify-between sticky top-0 z-30 shadow-lg" style="background:linear-gradient(135deg,#0b2447 0%,#19376d 55%,#1d4ed8 100%);">
        <div class="flex items-center gap-3 min-w-0">
            <div class="w-11 h-11 rounded-2xl bg-white flex items-center justify-center shadow-md ring-2 ring-blue-300 shrink-0">
                <img src="<?= BASE_URL; ?>assets/img/logo_smk.jpg" alt="Logo SMK" class="w-8 h-8 object-contain rounded-xl">
            </div>
            <div class="min-w-0">
                <h1 class="text-sm sm:text-base font-bold text-white leading-tight truncate">Kelola Pengguna RPS</h1>
                <p class="text-[11px] text-white truncate">Admin & Petugas SMK Informatika Sumedang</p>
            </div>
        </div>
        <div class="flex items-center gap-3">
            <a href="<?= BASE_URL; ?>auth/logout.php" class="px-3 py-2 rounded-xl text-[11px] font-semibold border border-blue-200 transition duration-150 bg-white text-black hover:bg-blue-100">
                Keluar
            </a>
        </div>
    </nav>

    <div class="flex flex-1 relative" style="z-index:1;">
        <?php $current_page = 'users'; $admin_base = '../'; include __DIR__ . '/../components/sidebar.php'; ?>


        <!-- Content -->
        <main class="flex-1 p-6 md:p-8 pb-24 md:pb-8 space-y-6 relative" style="z-index:1;">
            <?php if (isset($_SESSION['success'])): ?>
                <div class="p-4 bg-emerald-50 border-2 border-emerald-400 text-emerald-900 rounded-2xl text-sm flex items-center gap-3">
                    <?= htmlspecialchars($_SESSION['success']); ?>
                </div>
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>

            <?php if (isset($_SESSION['error'])): ?>
                <div class="p-4 bg-red-50 border-2 border-red-400 text-red-900 rounded-2xl text-sm flex items-center gap-3">
                    <?= htmlspecialchars($_SESSION['error']); ?>
                </div>
                <?php unset($_SESSION['error']); ?>
            <?php endif; ?>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Form Tambah / Edit -->
                <div class="bg-white border border-blue-200 rounded-2xl h-fit shadow-sm overflow-hidden">
                    <div class="px-6 py-4 bg-blue-100 border-b border-blue-200">
                        <h3 class="text-base font-bold text-black">
                            <?= $edit_data ? 'Edit Akun Pengguna' : 'Tambah Akun Pengguna'; ?>
                        </h3>
                    </div>
                    <form action="index.php" method="POST" class="p-6 space-y-4">
                        <?= csrf_field(); ?>
                        <input type="hidden" name="action" value="<?= $edit_data ? 'edit' : 'tambah'; ?>">
                        <?php if ($edit_data): ?>
                            <input type="hidden" name="id_user" value="<?= $edit_data['id_user']; ?>">
                        <?php endif; ?>

                        <div>
                            <label for="nama" class="block text-xs font-bold text-black uppercase tracking-wider mb-1">Nama Lengkap</label>
                            <input type="text" 
                                   id="nama" 
                                   name="nama" 
                                   required 
                                   value="<?= htmlspecialchars($edit_data['nama'] ?? ''); ?>"
                                   placeholder="Contoh: Raka Pratama"
                                   class="w-full bg-white border border-blue-300 rounded-xl px-4 py-2 text-sm text-black focus:outline-none focus:ring-2 focus:ring-blue-600 placeholder-black/50">
                        </div>

                        <div>
                            <label for="identitas" class="block text-xs font-bold text-black uppercase tracking-wider mb-1">Identitas / NISN / NIP / Username</label>
                            <input type="text" 
                                   id="identitas" 
                                   name="identitas" 
                                   required 
                                   value="<?= htmlspecialchars($edit_data['identitas'] ?? ''); ?>"
                                   placeholder="Contoh: 0054321001 / petugaslab"
                                   class="w-full bg-white border border-blue-300 rounded-xl px-4 py-2 text-sm text-black font-mono focus:outline-none focus:ring-2 focus:ring-blue-600 placeholder-black/50">
                        </div>

                        <div>
                            <label for="email" class="block text-xs font-bold text-black uppercase tracking-wider mb-1">Alamat Email</label>
                            <input type="email" 
                                   id="email" 
                                   name="email" 
                                   required 
                                   value="<?= htmlspecialchars($edit_data['email'] ?? ''); ?>"
                                   placeholder="Contoh: nama@smkinformatikasmd.sch.id"
                                   class="w-full bg-white border border-blue-300 rounded-xl px-4 py-2 text-sm text-black focus:outline-none focus:ring-2 focus:ring-blue-600 placeholder-black/50">
                        </div>

                        <div>
                            <label for="password" class="block text-xs font-bold text-black uppercase tracking-wider mb-1">
                                <?= $edit_data ? 'Password Baru (Kosongkan jika tidak diganti)' : 'Password'; ?>
                            </label>
                            <input type="password" 
                                   id="password" 
                                   name="password" 
                                   <?= $edit_data ? '' : 'required'; ?>
                                   placeholder="••••••••"
                                   class="w-full bg-white border border-blue-300 rounded-xl px-4 py-2 text-sm text-black focus:outline-none focus:ring-2 focus:ring-blue-600 placeholder-black/50">
                        </div>

                        <?php
                            $form_role = $edit_data['role'] ?? 'admin';
                            $form_tipe = ($edit_data['tipe_peminjam'] ?? '') === 'guru' ? 'guru' : 'siswa';
                        ?>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div id="kelas-field" class="<?= ($form_role === 'peminjam' && $form_tipe === 'siswa') ? '' : 'hidden'; ?>">
                                <label for="kelas" class="block text-xs font-bold text-black uppercase tracking-wider mb-1">Kelas Siswa</label>
                                <input type="text" 
                                       id="kelas" 
                                       name="kelas" 
                                       value="<?= htmlspecialchars($edit_data['kelas'] ?? ''); ?>"
                                       placeholder="Contoh: XII RPL 1"
                                       class="w-full bg-white border border-blue-300 rounded-xl px-4 py-2 text-sm text-black focus:outline-none focus:ring-2 focus:ring-blue-600 placeholder-black/50">
                            </div>
                            <div id="mapel-field" class="<?= ($form_role === 'peminjam' && $form_tipe === 'guru') ? '' : 'hidden'; ?>">
                                <label for="mapel" class="block text-xs font-bold text-black uppercase tracking-wider mb-1">Mata Pelajaran</label>
                                <input type="text" 
                                       id="mapel" 
                                       name="mapel" 
                                       value="<?= htmlspecialchars($edit_data['mapel'] ?? ''); ?>"
                                       placeholder="Contoh: Pemrograman Web"
                                       class="w-full bg-white border border-blue-300 rounded-xl px-4 py-2 text-sm text-black focus:outline-none focus:ring-2 focus:ring-blue-600 placeholder-black/50">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label for="role" class="block text-xs font-bold text-black uppercase tracking-wider mb-1">Hak Akses / Role</label>
                                <select id="role" name="role" class="w-full bg-white border border-blue-300 rounded-xl px-3 py-2 text-sm text-black focus:outline-none focus:ring-2 focus:ring-blue-600" onchange="toggleTipePeminjam(this.value)">
                                    <option value="admin" class="bg-white text-black" <?= $form_role === 'admin' ? 'selected' : ''; ?>>Admin</option>
                                    <option value="petugas" class="bg-white text-black" <?= $form_role === 'petugas' ? 'selected' : ''; ?>>Petugas</option>
                                    <option value="peminjam" class="bg-white text-black" <?= $form_role === 'peminjam' ? 'selected' : ''; ?>>Peminjam</option>
                                </select>
                            </div>
                            <div>
                                <label for="status_akun" class="block text-xs font-bold text-black uppercase tracking-wider mb-1">Status Akun</label>
                                <select id="status_akun" name="status_akun" class="w-full bg-white border border-blue-300 rounded-xl px-3 py-2 text-sm text-black focus:outline-none focus:ring-2 focus:ring-blue-600">
                                    <option value="aktif" class="bg-white text-black" <?= ($edit_data['status_akun'] ?? '') === 'aktif' ? 'selected' : ''; ?>>Aktif</option>
                                    <option value="suspended" class="bg-white text-black" <?= ($edit_data['status_akun'] ?? '') === 'suspended' ? 'selected' : ''; ?>>Suspended</option>
                                    <option value="banned" class="bg-white text-black" <?= ($edit_data['status_akun'] ?? '') === 'banned' ? 'selected' : ''; ?>>Banned</option>
                                </select>
                            </div>
                        </div>

                        <div id="tipe-peminjam-group" class="<?= $form_role === 'peminjam' ? '' : 'hidden'; ?>">
                            <label for="tipe_peminjam" class="block text-xs font-bold text-black uppercase tracking-wider mb-1">Kategori Peminjam</label>
                            <select id="tipe_peminjam" name="tipe_peminjam" class="w-full bg-white border border-blue-300 rounded-xl px-3 py-2 text-sm text-black focus:outline-none focus:ring-2 focus:ring-blue-600" onchange="toggleKelasMapel(this.value)">
                                <option value="siswa" class="bg-white text-black" <?= $form_tipe === 'siswa' ? 'selected' : ''; ?>>Siswa (Dikenakan Tata Tertib SP)</option>
                                <option value="guru" class="bg-white text-black" <?= $form_tipe === 'guru' ? 'selected' : ''; ?>>Dewan Guru (Administrasi Sarpras)</option>
                            </select>
                        </div>

                        <div class="flex items-center gap-2 pt-2">
                            <button type="submit" class="w-full bg-brand-800 hover:bg-brand-900 text-white font-semibold py-2.5 px-4 rounded-xl text-sm shadow-md transition">
                                <?= $edit_data ? 'Simpan Perubahan' : 'Tambah Akun'; ?>
                            </button>
                            <?php if ($edit_data): ?>
                                <a href="index.php" class="px-4 py-2.5 rounded-xl text-sm font-semibold transition border border-blue-300 bg-blue-100 text-black hover:bg-blue-200">
                                    Batal
                                </a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <!-- Table Data Pengguna -->
                <div class="lg:col-span-2 bg-white border border-blue-200 rounded-2xl shadow-sm overflow-hidden">
                    <div class="px-6 py-4 bg-blue-100 border-b border-blue-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <h3 class="text-base font-bold text-black">Daftar Pengguna Sistem</h3>
                            <span class="text-xs text-black font-semibold">Total: <?= count($users_list); ?> Akun</span>
                        </div>
                        <input type="text" id="cari-user" oninput="filterUsers(this.value)" placeholder="Cari nama, NISN/NIP, email, kelas..."
                               class="w-full sm:w-64 bg-white border border-blue-300 rounded-xl px-3.5 py-2 text-xs text-black placeholder-black/50 focus:outline-none focus:ring-2 focus:ring-blue-600">
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-black">
                            <thead class="text-xs uppercase text-white bg-brand-900">
                                <tr>
                                    <th class="px-4 py-3.5">Nama User</th>
                                    <th class="px-4 py-3.5">Identitas</th>
                                    <th class="px-4 py-3.5">Kelas / Mapel</th>
                                    <th class="px-4 py-3.5">Role</th>
                                    <th class="px-4 py-3.5">Status</th>
                                    <th class="px-4 py-3.5 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-blue-100 bg-white">
                                <?php foreach ($users_list as $row): ?>
                                    <tr class="user-row hover:bg-blue-50 transition" data-search="<?= strtolower(htmlspecialchars($row['nama'] . ' ' . $row['email'] . ' ' . $row['identitas'] . ' ' . ($row['kelas'] ?? '') . ' ' . ($row['mapel'] ?? '') . ' ' . $row['role'] . ' ' . ($row['tipe_peminjam'] ?? '') . ' ' . $row['status_akun'] . ' ' . ($row['status_sp'] ?? ''))); ?>">
                                        <td class="px-4 py-4">
                                            <span class="font-bold text-black block"><?= htmlspecialchars($row['nama']); ?></span>
                                            <span class="text-xs text-black"><?= htmlspecialchars($row['email']); ?></span>
                                        </td>
                                        <td class="px-4 py-4 text-xs font-mono font-semibold text-black"><?= htmlspecialchars($row['identitas']); ?></td>
                                        <td class="px-4 py-4 text-xs">
                                            <?php
                                                $label = (($row['tipe_peminjam'] ?? '') === 'guru') ? 'Mapel' : 'Kelas';
                                                $value = (($row['tipe_peminjam'] ?? '') === 'guru') ? ($row['mapel'] ?? '-') : ($row['kelas'] ?? '-');
                                            ?>
                                            <span class="inline-flex px-2.5 py-1 rounded-md bg-blue-50 text-black border border-blue-200 font-semibold">
                                                <?= htmlspecialchars($label . ': ' . $value); ?>
                                            </span>
                                        </td>
                                        <td class="px-4 py-4 text-xs">
                                            <?php if ($row['role'] === 'admin'): ?>
                                                <span class="px-2.5 py-1 rounded-md font-semibold bg-brand-900 text-white border border-brand-950">Admin</span>
                                            <?php elseif ($row['role'] === 'petugas'): ?>
                                                <span class="px-2.5 py-1 rounded-md font-semibold bg-brand-700 text-white border border-brand-800">Petugas</span>
                                            <?php elseif (($row['tipe_peminjam'] ?? '') === 'guru'): ?>
                                                <span class="px-2.5 py-1 rounded-md font-semibold bg-blue-200 text-black border border-blue-400">Guru</span>
                                            <?php else: ?>
                                                <div class="flex flex-col gap-0.5">
                                                    <span class="px-2.5 py-1 rounded-md font-semibold bg-sky-100 text-sky-800 border border-sky-300 inline-block w-fit">Siswa</span>
                                                    <?php
                                                        $sp_user = $row['status_sp'] ?? 'Aman';
                                                        $poin_user = (int)($row['poin_pelanggaran'] ?? 0);
                                                        $is_row_banned = ($row['status_akun'] === 'banned' || $sp_user === 'SP 3' || $poin_user >= 75);
                                                        $sp_badge_cls = match($sp_user) {
                                                            'SP 3'         => 'bg-red-100 text-red-800 border-red-300',
                                                            'SP 1', 'SP 2' => 'bg-amber-100 text-amber-800 border-amber-300',
                                                            default        => 'bg-emerald-100 text-emerald-800 border-emerald-300',
                                                        };
                                                    ?>
                                                    <span class="inline-block w-fit px-2 py-0.5 rounded-full text-[10px] font-bold border <?= $sp_badge_cls; ?>">
                                                        <?= htmlspecialchars($sp_user); ?> (<?= $poin_user; ?>/75 Poin)
                                                    </span>
                                                    <?php if ($is_row_banned): ?>
                                                        <span class="text-[10px] font-extrabold text-red-700">Banned (SP 3 • Wajib BK)</span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-4 text-xs">
                                            <?php
                                                $akun_badge = match($row['status_akun']) {
                                                    'aktif'     => 'bg-emerald-100 text-emerald-800 border-emerald-300',
                                                    'suspended' => 'bg-amber-100 text-amber-800 border-amber-300',
                                                    'banned'    => 'bg-red-600 text-white border-red-700',
                                                    default     => 'bg-slate-100 text-slate-700 border-slate-300',
                                                };
                                            ?>
                                            <span class="px-2.5 py-1 rounded-full font-semibold border <?= $akun_badge; ?>">
                                                <?= strtoupper($row['status_akun']); ?>
                                            </span>
                                        </td>
                                        <td class="px-4 py-4 text-center">
                                            <div class="flex items-center justify-center gap-1.5 flex-wrap">
                                                <a href="index.php?edit=<?= $row['id_user']; ?>" class="px-2.5 py-1.5 bg-blue-600 text-white hover:bg-blue-700 rounded-lg text-xs font-semibold shadow-sm transition">
                                                    Edit
                                                </a>
                                                <?php if ($row['role'] === 'peminjam' && (($row['tipe_peminjam'] ?? 'siswa') === 'siswa') && ((int)($row['poin_pelanggaran'] ?? 0) > 0 || ($row['status_sp'] ?? 'Aman') !== 'Aman' || $row['status_akun'] === 'banned')): ?>
                                                    <form action="index.php" method="POST" onsubmit="return confirm('Reset poin pelanggaran siswa ini ke 0, ubah SP menjadi Aman, dan pulihkan status akun menjadi Aktif (Pasca BK)?');" class="inline">
                                                        <?= csrf_field(); ?>
                                                        <input type="hidden" name="action" value="reset_sp">
                                                        <input type="hidden" name="id_user" value="<?= $row['id_user']; ?>">
                                                        <button type="submit" class="px-2.5 py-1.5 bg-emerald-600 text-white hover:bg-emerald-700 rounded-lg text-xs font-semibold shadow-sm transition">
                                                            Reset Poin &amp; Pulihkan Akun (Pasca BK)
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                                <?php if ($row['id_user'] !== $_SESSION['user_id']): ?>
                                                    <form action="index.php" method="POST" onsubmit="return confirm('Hapus akun ini?');" class="inline">
                                                        <?= csrf_field(); ?>
                                                        <input type="hidden" name="action" value="hapus">
                                                        <input type="hidden" name="id_user" value="<?= $row['id_user']; ?>">
                                                        <button type="submit" class="px-2.5 py-1.5 bg-red-600 text-white hover:bg-red-700 rounded-lg text-xs font-semibold shadow-sm transition">
                                                            Hapus
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
    function toggleTipePeminjam(val) {
        const group = document.getElementById('tipe-peminjam-group');
        if (val === 'peminjam') {
            group.classList.remove('hidden');
            toggleKelasMapel(document.getElementById('tipe_peminjam').value);
        } else {
            group.classList.add('hidden');
            document.getElementById('kelas-field').classList.add('hidden');
            document.getElementById('mapel-field').classList.add('hidden');
        }
    }

    function toggleKelasMapel(val) {
        const kelasField = document.getElementById('kelas-field');
        const mapelField = document.getElementById('mapel-field');

        if (val === 'guru') {
            kelasField.classList.add('hidden');
            mapelField.classList.remove('hidden');
        } else {
            mapelField.classList.add('hidden');
            kelasField.classList.remove('hidden');
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        const roleSelect = document.getElementById('role');
        if (roleSelect) {
            toggleTipePeminjam(roleSelect.value);
        }
    });

    function filterUsers(q) {
        const kw = (q || '').trim().toLowerCase();
        document.querySelectorAll('.user-row').forEach(tr => {
            const txt = tr.getAttribute('data-search') || '';
            tr.classList.toggle('hidden', kw !== '' && !txt.includes(kw));
        });
    }
    </script>
    <script src="<?= BASE_URL; ?>assets/js/table-enhancer.js" defer></script>
</body>
</html>








