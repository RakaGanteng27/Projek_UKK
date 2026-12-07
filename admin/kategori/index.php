<?php
/**
 * Kelola Kategori Sarana & Lab Komputer
 * Admin & Petugas Panel
 */

require_once __DIR__ . '/../../config/koneksi.php';
check_role(['admin', 'petugas']);

// Proses Tambah / Edit / Hapus Kategori
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('index.php');
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'tambah') {
            $nama_kategori = sanitize($_POST['nama_kategori'] ?? '');
            if (!empty($nama_kategori)) {
                $stmt = $pdo->prepare("INSERT INTO kategori (nama_kategori) VALUES (:nama)");
                $stmt->execute(['nama' => $nama_kategori]);
                set_flash('success', 'Kategori baru berhasil ditambahkan!');
            }
        } elseif ($action === 'edit') {
            $id_kategori   = (int)($_POST['id_kategori'] ?? 0);
            $nama_kategori = sanitize($_POST['nama_kategori'] ?? '');
            if ($id_kategori > 0 && !empty($nama_kategori)) {
                $stmt = $pdo->prepare("UPDATE kategori SET nama_kategori = :nama WHERE id_kategori = :id");
                $stmt->execute(['nama' => $nama_kategori, 'id' => $id_kategori]);
                set_flash('success', 'Kategori berhasil diperbarui!');
            }
        } elseif ($action === 'hapus') {
            $id_kategori = (int)($_POST['id_kategori'] ?? 0);
            if ($id_kategori > 0) {
                $stmt = $pdo->prepare("DELETE FROM kategori WHERE id_kategori = :id");
                $stmt->execute(['id' => $id_kategori]);
                set_flash('success', 'Kategori berhasil dihapus!');
            }
        }
    } catch (PDOException $e) {
        set_flash('error', 'Gagal memproses kategori: ' . $e->getMessage());
    }
    header('Location: index.php');
    exit;
}

// Data Kategori + Count Sarana
$kategori_list = $pdo->query("
    SELECT k.*, COUNT(s.id_sarana) AS total_sarana 
    FROM kategori k 
    LEFT JOIN sarana_lab s ON k.id_kategori = s.id_kategori 
    GROUP BY k.id_kategori 
    ORDER BY k.id_kategori ASC
")->fetchAll();

$edit_data = null;
if (isset($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM kategori WHERE id_kategori = :id");
    $stmt->execute(['id' => $edit_id]);
    $edit_data = $stmt->fetch();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Kategori - RPS</title>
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
                <h1 class="text-sm sm:text-base font-bold text-white leading-tight truncate">Kelola Kategori RPS</h1>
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
        <?php $current_page = 'kategori'; $admin_base = '../'; include __DIR__ . '/../components/sidebar.php'; ?>


        <!-- Content -->
        <main class="flex-1 p-6 md:p-8 pb-24 md:pb-8 space-y-6 relative" style="z-index:1;">
            <?php if (isset($_SESSION['success'])): ?>
                <div class="p-4 bg-blue-50 border-2 border-blue-400 text-black rounded-2xl text-sm flex items-center gap-3">
                    <?= htmlspecialchars($_SESSION['success']); ?>
                </div>
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>
            <?php if (isset($_SESSION['error'])): ?>
                <div class="p-4 bg-brand-900 border-2 border-brand-950 text-white rounded-2xl text-sm flex items-center gap-3">
                    <?= htmlspecialchars($_SESSION['error']); ?>
                </div>
                <?php unset($_SESSION['error']); ?>
            <?php endif; ?>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <!-- Form Tambah / Edit -->
                <div class="bg-white border border-blue-200 rounded-2xl h-fit shadow-sm overflow-hidden">
                    <div class="px-6 py-4 bg-blue-100 border-b border-blue-200">
                        <h3 class="text-base font-bold text-black">
                            <?= $edit_data ? 'Edit Kategori' : 'Tambah Kategori Baru'; ?>
                        </h3>
                    </div>
                    <form action="index.php" method="POST" class="p-6 space-y-4">
                        <?= csrf_field(); ?>
                        <input type="hidden" name="action" value="<?= $edit_data ? 'edit' : 'tambah'; ?>">
                        <?php if ($edit_data): ?>
                            <input type="hidden" name="id_kategori" value="<?= $edit_data['id_kategori']; ?>">
                        <?php endif; ?>

                        <div>
                            <label for="nama_kategori" class="block text-xs font-bold text-black uppercase tracking-wider mb-1.5">Nama Kategori</label>
                            <input type="text" 
                                   id="nama_kategori" 
                                   name="nama_kategori" 
                                   required 
                                   value="<?= htmlspecialchars($edit_data['nama_kategori'] ?? ''); ?>"
                                   placeholder="Contoh: Perangkat Jaringan"
                                   class="w-full bg-white border border-blue-300 rounded-xl px-4 py-2.5 text-sm text-black focus:outline-none focus:ring-2 focus:ring-blue-600 placeholder-black/50">
                        </div>

                        <div class="flex items-center gap-2 pt-2">
                            <button type="submit" class="w-full bg-brand-800 hover:bg-brand-900 text-white font-semibold py-2.5 px-4 rounded-xl text-sm shadow-md transition">
                                <?= $edit_data ? 'Simpan Perubahan' : 'Tambah Kategori'; ?>
                            </button>
                            <?php if ($edit_data): ?>
                                <a href="index.php" class="px-4 py-2.5 rounded-xl text-sm font-semibold transition border border-blue-300 bg-blue-100 text-black hover:bg-blue-200">
                                    Batal
                                </a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <!-- Table Data Kategori -->
                <div class="md:col-span-2 bg-white border border-blue-200 rounded-2xl shadow-sm overflow-hidden">
                    <div class="px-6 py-4 bg-blue-100 border-b border-blue-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <h3 class="text-base font-bold text-black">Daftar Kategori Sarana</h3>
                            <span class="text-xs text-black font-semibold">Total: <?= count($kategori_list); ?> Kategori</span>
                        </div>
                        <input type="text" id="cari-kategori" oninput="filterKategori(this.value)" placeholder="Cari nama atau ID kategori..."
                               class="w-full sm:w-56 bg-white border border-blue-300 rounded-xl px-3.5 py-2 text-xs text-black placeholder-black/50 focus:outline-none focus:ring-2 focus:ring-blue-600">
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-black">
                            <thead class="text-xs uppercase text-white bg-brand-900">
                                <tr>
                                    <th class="px-6 py-3.5">ID</th>
                                    <th class="px-6 py-3.5">Nama Kategori</th>
                                    <th class="px-6 py-3.5">Total Sarana Terdaftar</th>
                                    <th class="px-6 py-3.5 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-blue-100 bg-white">
                                <?php if (empty($kategori_list)): ?>
                                    <tr>
                                        <td colspan="4" class="px-6 py-8 text-center text-black">Belum ada data kategori.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($kategori_list as $row): ?>
                                        <tr class="kategori-row hover:bg-blue-50 transition" data-search="<?= strtolower(htmlspecialchars('#' . $row['id_kategori'] . ' ' . $row['nama_kategori'])); ?>">
                                            <td class="px-6 py-4 text-xs font-mono font-bold text-black">#<?= $row['id_kategori']; ?></td>
                                            <td class="px-6 py-4 font-bold text-black"><?= htmlspecialchars($row['nama_kategori']); ?></td>
                                            <td class="px-6 py-4 text-xs">
                                                <span class="px-2.5 py-1 bg-blue-100 text-black font-bold rounded-md border border-blue-300">
                                                    <?= $row['total_sarana']; ?> barang
                                                </span>
                                            </td>
                                            <td class="px-6 py-4 text-center">
                                                <div class="flex items-center justify-center gap-2">
                                                    <a href="index.php?edit=<?= $row['id_kategori']; ?>" class="px-3 py-1.5 bg-blue-100 text-black hover:bg-blue-200 rounded-lg text-xs font-semibold transition border border-blue-300">
                                                        Edit
                                                    </a>
                                                    <form action="index.php" method="POST" onsubmit="return confirm('Yakin ingin menghapus kategori ini?');" class="inline">
                                                        <?= csrf_field(); ?>
                                                        <input type="hidden" name="action" value="hapus">
                                                        <input type="hidden" name="id_kategori" value="<?= $row['id_kategori']; ?>">
                                                        <button type="submit" class="px-3 py-1.5 bg-brand-950 text-white hover:bg-brand-800 rounded-lg text-xs font-semibold transition border border-brand-950">
                                                            Hapus
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </main>
    </div>

<script>
function filterKategori(q) {
    const kw = (q || '').trim().toLowerCase();
    document.querySelectorAll('.kategori-row').forEach(tr => {
        const txt = tr.getAttribute('data-search') || '';
        tr.classList.toggle('hidden', kw !== '' && !txt.includes(kw));
    });
}
</script>
<script src="<?= BASE_URL; ?>assets/js/table-enhancer.js" defer></script>
</body>
</html>








