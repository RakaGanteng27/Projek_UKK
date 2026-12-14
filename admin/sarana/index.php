<?php
/**
 * Kelola Sarana & Lab Komputer
 * Admin & Petugas Panel
 */

require_once __DIR__ . '/../../config/koneksi.php';
check_role(['admin', 'petugas']);

// Handle Process Tambah / Edit / Hapus
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('index.php');
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'tambah' || $action === 'edit') {
            $id_sarana    = (int)($_POST['id_sarana'] ?? 0);
            $id_kategori  = (int)($_POST['id_kategori'] ?? 0);
            $kode_sarana  = sanitize($_POST['kode_sarana'] ?? '');
            $nama_sarana  = sanitize($_POST['nama_sarana'] ?? '');
            $jenis_barang = $_POST['jenis_barang'] ?? 'Aset';
            $stok         = max(0, (int)($_POST['stok'] ?? 0));
            $kondisi      = $_POST['kondisi'] ?? 'Baik';
            $keterangan   = sanitize($_POST['keterangan'] ?? '');

            if (!empty($kode_sarana) && !empty($nama_sarana)) {
                if ($action === 'tambah') {
                    $stmt = $pdo->prepare("
                        INSERT INTO sarana_lab (id_kategori, kode_sarana, nama_sarana, jenis_barang, stok, kondisi, keterangan) 
                        VALUES (:id_kategori, :kode, :nama, :jenis, :stok, :kondisi, :ket)
                    ");
                    $stmt->execute([
                        'id_kategori' => $id_kategori ?: null,
                        'kode'        => $kode_sarana,
                        'nama'        => $nama_sarana,
                        'jenis'       => $jenis_barang,
                        'stok'        => $stok,
                        'kondisi'     => $kondisi,
                        'ket'         => $keterangan ?: null
                    ]);
                    set_flash('success', 'Sarana lab berhasil ditambahkan!');
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE sarana_lab 
                        SET id_kategori = :id_kategori, kode_sarana = :kode, nama_sarana = :nama, 
                            jenis_barang = :jenis, stok = :stok, kondisi = :kondisi, keterangan = :ket
                        WHERE id_sarana = :id
                    ");
                    $stmt->execute([
                        'id_kategori' => $id_kategori ?: null,
                        'kode'        => $kode_sarana,
                        'nama'        => $nama_sarana,
                        'jenis'       => $jenis_barang,
                        'stok'        => $stok,
                        'kondisi'     => $kondisi,
                        'ket'         => $keterangan ?: null,
                        'id'          => $id_sarana
                    ]);
                    set_flash('success', 'Data sarana berhasil diperbarui!');
                }
            }
        } elseif ($action === 'hapus') {
            $id_sarana = (int)($_POST['id_sarana'] ?? 0);
            if ($id_sarana > 0) {
                $stmt = $pdo->prepare("DELETE FROM sarana_lab WHERE id_sarana = :id");
                $stmt->execute(['id' => $id_sarana]);
                set_flash('success', 'Sarana lab berhasil dihapus!');
            }
        }
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) {
            set_flash('error', 'Kode sarana sudah digunakan oleh barang lain atau masih terikat transaksi!');
        } else {
            set_flash('error', 'Gagal memproses data sarana: ' . $e->getMessage());
        }
    }
    header('Location: index.php');
    exit;
}

// Fetch Kategori for Dropdown
$kategori_list = $pdo->query("SELECT * FROM kategori ORDER BY nama_kategori ASC")->fetchAll();

// Fetch Sarana List
$sarana_list = $pdo->query("
    SELECT s.*, k.nama_kategori 
    FROM sarana_lab s 
    LEFT JOIN kategori k ON s.id_kategori = k.id_kategori 
    ORDER BY s.id_sarana DESC
")->fetchAll();

$edit_data = null;
if (isset($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM sarana_lab WHERE id_sarana = :id");
    $stmt->execute(['id' => $edit_id]);
    $edit_data = $stmt->fetch();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Sarana & Lab - RPS</title>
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
                <h1 class="text-sm sm:text-base font-bold text-white leading-tight truncate">Kelola Sarana RPS</h1>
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
        <?php $current_page = 'sarana'; $admin_base = '../'; include __DIR__ . '/../components/sidebar.php'; ?>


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
                            <?= $edit_data ? 'Edit Sarana Lab' : 'Tambah Sarana Lab Baru'; ?>
                        </h3>
                    </div>
                    <form action="index.php" method="POST" class="p-6 space-y-4">
                        <?= csrf_field(); ?>
                        <input type="hidden" name="action" value="<?= $edit_data ? 'edit' : 'tambah'; ?>">
                        <?php if ($edit_data): ?>
                            <input type="hidden" name="id_sarana" value="<?= $edit_data['id_sarana']; ?>">
                        <?php endif; ?>

                        <div>
                            <label for="kode_sarana" class="block text-xs font-bold text-black uppercase tracking-wider mb-1">Kode Sarana</label>
                            <input type="text" 
                                   id="kode_sarana" 
                                   name="kode_sarana" 
                                   required
                                   readonly
                                   value="<?= htmlspecialchars($edit_data['kode_sarana'] ?? 'SRN-' . strtoupper(substr(md5(time()), 0, 6))); ?>"
                                   class="w-full bg-slate-100 border border-slate-300 rounded-xl px-4 py-2 text-sm text-slate-600 font-mono cursor-not-allowed focus:outline-none">
                        </div>

                        <div>
                            <label for="nama_sarana" class="block text-xs font-bold text-black uppercase tracking-wider mb-1">Nama Barang / Sarana</label>
                            <input type="text" 
                                   id="nama_sarana" 
                                   name="nama_sarana" 
                                   required 
                                   value="<?= htmlspecialchars($edit_data['nama_sarana'] ?? ''); ?>"
                                   placeholder="Contoh: Komputer Desktop Lab RPL"
                                   class="w-full bg-white border border-blue-300 rounded-xl px-4 py-2 text-sm text-black focus:outline-none focus:ring-2 focus:ring-blue-600 placeholder-black/50">
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label for="id_kategori" class="block text-xs font-bold text-black uppercase tracking-wider mb-1">Kategori</label>
                                <select id="id_kategori" name="id_kategori" class="w-full bg-white border border-blue-300 rounded-xl px-3 py-2 text-sm text-black focus:outline-none focus:ring-2 focus:ring-blue-600">
                                    <option value="" class="bg-white text-black">-- Tanpa Kategori --</option>
                                    <?php foreach ($kategori_list as $kat): ?>
                                        <option value="<?= $kat['id_kategori']; ?>" class="bg-white text-black" <?= ($edit_data['id_kategori'] ?? '') == $kat['id_kategori'] ? 'selected' : ''; ?>>
                                            <?= htmlspecialchars($kat['nama_kategori']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label for="jenis_barang" class="block text-xs font-bold text-black uppercase tracking-wider mb-1">Jenis Barang</label>
                                <select id="jenis_barang" name="jenis_barang" class="w-full bg-white border border-blue-300 rounded-xl px-3 py-2 text-sm text-black focus:outline-none focus:ring-2 focus:ring-blue-600">
                                    <option value="Aset" class="bg-white text-black" <?= ($edit_data['jenis_barang'] ?? '') === 'Aset' ? 'selected' : ''; ?>>Aset</option>
                                    <option value="Habis Pakai" class="bg-white text-black" <?= ($edit_data['jenis_barang'] ?? '') === 'Habis Pakai' ? 'selected' : ''; ?>>Habis Pakai</option>
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label for="stok" class="block text-xs font-bold text-black uppercase tracking-wider mb-1">Jumlah Stok</label>
                                <input type="number" 
                                       id="stok" 
                                       name="stok" 
                                       required 
                                       min="0"
                                       value="<?= htmlspecialchars($edit_data['stok'] ?? 1); ?>"
                                       class="w-full bg-white border border-blue-300 rounded-xl px-4 py-2 text-sm text-black focus:outline-none focus:ring-2 focus:ring-blue-600">
                            </div>
                            <div>
                                <label for="kondisi" class="block text-xs font-bold text-black uppercase tracking-wider mb-1">Kondisi Barang</label>
                                <select id="kondisi" name="kondisi" class="w-full bg-white border border-blue-300 rounded-xl px-3 py-2 text-sm text-black focus:outline-none focus:ring-2 focus:ring-blue-600">
                                    <option value="Baik" class="bg-white text-black" <?= ($edit_data['kondisi'] ?? '') === 'Baik' ? 'selected' : ''; ?>>Baik</option>
                                    <option value="Rusak" class="bg-white text-black" <?= ($edit_data['kondisi'] ?? '') === 'Rusak' ? 'selected' : ''; ?>>Rusak</option>
                                    <option value="Hilang" class="bg-white text-black" <?= ($edit_data['kondisi'] ?? '') === 'Hilang' ? 'selected' : ''; ?>>Hilang</option>
                                </select>
                            </div>
                        </div>

                        <div>
                            <label for="keterangan" class="block text-xs font-bold text-black uppercase tracking-wider mb-1">Keterangan <span class="font-normal text-black normal-case">(opsional)</span></label>
                            <input type="text"
                                   id="keterangan"
                                   name="keterangan"
                                   value="<?= htmlspecialchars($edit_data['keterangan'] ?? ''); ?>"
                                   placeholder="Contoh: Hanya digunakan di dalam RPS SMK Informatika Sumedang"
                                   class="w-full bg-white border border-blue-300 rounded-xl px-4 py-2 text-sm text-black focus:outline-none focus:ring-2 focus:ring-blue-600 placeholder-black/50">
                        </div>

                        <div class="flex items-center gap-2 pt-2">
                            <button type="submit" class="w-full bg-brand-800 hover:bg-brand-900 text-white font-semibold py-2.5 px-4 rounded-xl text-sm shadow-md transition">
                                <?= $edit_data ? 'Simpan Perubahan' : 'Tambah Sarana'; ?>
                            </button>
                            <?php if ($edit_data): ?>
                                <a href="index.php" class="px-4 py-2.5 rounded-xl text-sm font-semibold transition border border-blue-300 bg-blue-100 text-black hover:bg-blue-200">
                                    Batal
                                </a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <!-- Table Data Sarana -->
                <div class="lg:col-span-2 bg-white border border-blue-200 rounded-2xl shadow-sm overflow-hidden">
                    <div class="px-6 py-4 bg-blue-100 border-b border-blue-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <h3 class="text-base font-bold text-black">Daftar Inventaris Sarana Lab</h3>
                            <span class="text-xs text-black font-semibold">Total: <?= count($sarana_list); ?> Barang</span>
                        </div>
                        <input type="text" id="cari-sarana" oninput="filterSarana(this.value)" placeholder="Cari kode, nama, atau kategori..."
                               class="w-full sm:w-64 bg-white border border-blue-300 rounded-xl px-3.5 py-2 text-xs text-black placeholder-black/50 focus:outline-none focus:ring-2 focus:ring-blue-600">
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-black">
                            <thead class="text-xs uppercase text-white bg-brand-900">
                                <tr>
                                    <th class="px-4 py-3.5">Kode Sarana</th>
                                    <th class="px-4 py-3.5">Nama Sarana</th>
                                    <th class="px-4 py-3.5">Kategori</th>
                                    <th class="px-4 py-3.5 text-center">Stok</th>
                                    <th class="px-4 py-3.5">Kondisi</th>
                                    <th class="px-4 py-3.5">Keterangan</th>
                                    <th class="px-4 py-3.5 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-blue-100 bg-white">
                                <?php if (empty($sarana_list)): ?>
                                    <tr>
                                        <td colspan="7" class="px-6 py-8 text-center text-black">Belum ada inventaris sarana lab.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($sarana_list as $row): ?>
                                        <tr class="sarana-row hover:bg-blue-50 transition" data-search="<?= strtolower(htmlspecialchars($row['kode_sarana'] . ' ' . $row['nama_sarana'] . ' ' . ($row['nama_kategori'] ?: 'Umum') . ' ' . $row['kondisi'] . ' ' . ($row['keterangan'] ?? ''))); ?>">
                                            <td class="px-4 py-4 text-xs font-mono font-bold text-black"><?= htmlspecialchars($row['kode_sarana']); ?></td>
                                            <td class="px-4 py-4 font-bold text-black"><?= htmlspecialchars($row['nama_sarana']); ?></td>
                                            <td class="px-4 py-4 text-xs text-black"><?= htmlspecialchars($row['nama_kategori'] ?: 'Umum'); ?></td>
                                            <td class="px-4 py-4 text-center font-extrabold text-black"><?= number_format($row['stok']); ?></td>
                                            <td class="px-4 py-4 text-xs">
                                                <?php
                                                    $kondisi_cls = match($row['kondisi']) {
                                                        'Baik'   => 'bg-emerald-100 text-emerald-800 border-emerald-300',
                                                        'Rusak'  => 'bg-amber-100 text-amber-800 border-amber-300',
                                                        'Hilang' => 'bg-red-100 text-red-800 border-red-300',
                                                        default  => 'bg-slate-100 text-slate-700 border-slate-300',
                                                    };
                                                ?>
                                                <span class="px-2.5 py-1 rounded-full font-semibold border <?= $kondisi_cls; ?>">
                                                    <?= htmlspecialchars($row['kondisi']); ?>
                                                </span>
                                            </td>
                                            <td class="px-4 py-4 text-xs text-black">
                                                <?php if (!empty($row['keterangan'])): ?>
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-blue-50 text-black border border-blue-300 font-semibold">
                                                        <?= htmlspecialchars($row['keterangan']); ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="text-black">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="px-4 py-4 text-center">
                                                <div class="flex items-center justify-center gap-1.5">
                                                    <a href="index.php?edit=<?= $row['id_sarana']; ?>" class="px-2.5 py-1.5 bg-blue-600 text-white hover:bg-blue-700 rounded-lg text-xs font-semibold shadow-sm transition">
                                                        Edit
                                                    </a>
                                                    <form action="index.php" method="POST" onsubmit="return confirm('Hapus barang ini dari inventaris?');" class="inline">
                                                        <?= csrf_field(); ?>
                                                        <input type="hidden" name="action" value="hapus">
                                                        <input type="hidden" name="id_sarana" value="<?= $row['id_sarana']; ?>">
                                                        <button type="submit" class="px-2.5 py-1.5 bg-red-600 text-white hover:bg-red-700 rounded-lg text-xs font-semibold shadow-sm transition">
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
function filterSarana(q) {
    const kw = (q || '').trim().toLowerCase();
    document.querySelectorAll('.sarana-row').forEach(tr => {
        const txt = tr.getAttribute('data-search') || '';
        tr.classList.toggle('hidden', kw !== '' && !txt.includes(kw));
    });
}
</script>
<script src="<?= BASE_URL; ?>assets/js/table-enhancer.js" defer></script>
</body>
</html>








