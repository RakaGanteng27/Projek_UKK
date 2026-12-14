<?php
/**
 * Persetujuan & Status Peminjaman
 * Admin & Petugas Panel
 */

require_once __DIR__ . '/../../config/koneksi.php';
check_role(['admin', 'petugas']);

// Process Action Update Status
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('index.php');
    $id_peminjaman   = (int)($_POST['id_peminjaman'] ?? 0);
    $status_baru     = $_POST['status'] ?? '';
    $catatan_petugas = sanitize($_POST['catatan_petugas'] ?? '');

    if ($id_peminjaman > 0 && in_array($status_baru, ['Disetujui', 'Ditolak', 'Dipinjam', 'Selesai'])) {
        try {
            $pdo->beginTransaction();

            $cek_pem = $pdo->prepare("SELECT status FROM peminjaman WHERE id_peminjaman = :id FOR UPDATE");
            $cek_pem->execute(['id' => $id_peminjaman]);
            $pem_lama = $cek_pem->fetch();

            if ($pem_lama) {
                $status_lama = $pem_lama['status'];
                $transisi_valid = (
                    ($status_lama === 'Pending' && in_array($status_baru, ['Disetujui', 'Ditolak'])) ||
                    ($status_lama === 'Disetujui' && in_array($status_baru, ['Dipinjam', 'Ditolak']))
                );

                if (!$transisi_valid) {
                    $pdo->rollBack();
                    set_flash('error', "Status transaksi sudah berubah ($status_lama) dan tidak dapat diubah ke '$status_baru'.");
                } else {
                    // Jika ditolak dari Pending/Disetujui, kembalikan stok sarana
                    if ($status_baru === 'Ditolak' && in_array($status_lama, ['Pending', 'Disetujui'])) {
                        $stmt_items = $pdo->prepare("SELECT id_sarana, jumlah_pinjam FROM detail_peminjaman WHERE id_peminjaman = :id");
                        $stmt_items->execute(['id' => $id_peminjaman]);
                        foreach ($stmt_items->fetchAll() as $it) {
                            $pdo->prepare("UPDATE sarana_lab SET stok = stok + :jml WHERE id_sarana = :id_sarana")
                                ->execute(['jml' => $it['jumlah_pinjam'], 'id_sarana' => $it['id_sarana']]);
                        }
                    }

                    $stmt = $pdo->prepare("
                        UPDATE peminjaman 
                        SET status = :status, catatan_petugas = :catatan 
                        WHERE id_peminjaman = :id
                    ");
                    $stmt->execute([
                        'status'  => $status_baru,
                        'catatan' => $catatan_petugas,
                        'id'      => $id_peminjaman
                    ]);

                    $pdo->commit();
                    $msg = "Status transaksi peminjaman berhasil diperbarui menjadi '$status_baru'!";
                    if ($status_baru === 'Ditolak') {
                        $msg .= ' Stok sarana telah dikembalikan ke inventaris.';
                    }
                    set_flash('success', $msg);
                }
            } else {
                $pdo->rollBack();
                set_flash('error', 'Data peminjaman tidak ditemukan.');
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('error', 'Gagal memperbarui status: ' . $e->getMessage());
        }
    }
    header('Location: index.php');
    exit;
}

$allowed_filters = ['All', 'Pending', 'Disetujui', 'Dipinjam', 'Selesai', 'Ditolak', 'Dibatalkan'];
$raw_status = $_GET['status'] ?? 'All';
$status_filter = (is_string($raw_status) && in_array($raw_status, $allowed_filters, true)) ? $raw_status : 'All';

$sql_pem = "
    SELECT p.*, u.nama AS nama_peminjam, u.identitas, u.email,
           COUNT(d.id_detail) AS total_item
    FROM peminjaman p
    JOIN users u ON p.id_user = u.id_user
    LEFT JOIN detail_peminjaman d ON p.id_peminjaman = d.id_peminjaman
";
$params_pem = [];
if ($status_filter !== 'All') {
    $sql_pem .= " WHERE p.status = :status";
    $params_pem['status'] = $status_filter;
}
$sql_pem .= " GROUP BY p.id_peminjaman ORDER BY FIELD(p.status, 'Pending', 'Disetujui', 'Dipinjam', 'Selesai', 'Ditolak', 'Dibatalkan'), p.tgl_pengajuan DESC";

$stmt_pem = $pdo->prepare($sql_pem);
$stmt_pem->execute($params_pem);
$peminjaman_list = $stmt_pem->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Persetujuan Peminjaman - RPS</title>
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
                <h1 class="text-sm sm:text-base font-bold text-white leading-tight truncate">Persetujuan Peminjaman RPS</h1>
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
        <?php $current_page = 'peminjaman'; $admin_base = '../'; include __DIR__ . '/../components/sidebar.php'; ?>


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

            <!-- Filter Status Badges -->
            <div class="flex items-center gap-2 overflow-x-auto pb-2">
                <?php
                    $filters = ['All', 'Pending', 'Disetujui', 'Dipinjam', 'Selesai', 'Ditolak', 'Dibatalkan'];
                    foreach ($filters as $f):
                        $active = $status_filter === $f;
                ?>
                    <a href="index.php?status=<?= $f; ?>" class="px-4 py-2 rounded-xl text-xs font-bold transition whitespace-nowrap <?= $active ? 'bg-brand-900 text-white shadow-md' : 'bg-white border border-blue-300 text-black hover:bg-blue-100'; ?>">
                        <?= $f === 'All' ? 'Semua Status' : $f; ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <!-- Table Transaksi -->
            <div class="bg-white border border-blue-200 rounded-2xl overflow-hidden shadow-sm">
                <div class="px-6 py-4 bg-blue-100 border-b border-blue-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <h3 class="text-base font-bold text-black">Pengajuan Peminjaman Lab</h3>
                        <span class="text-xs text-black font-semibold">Total: <?= count($peminjaman_list); ?> Transaksi</span>
                    </div>
                    <input type="text" id="cari-peminjaman" oninput="filterPeminjaman(this.value)" placeholder="Cari kode, nama peminjam, atau barang..."
                           class="w-full sm:w-64 bg-white border border-blue-300 rounded-xl px-3.5 py-2 text-xs text-black placeholder-black/50 focus:outline-none focus:ring-2 focus:ring-blue-600">
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-black">
                        <thead class="text-xs uppercase text-white bg-brand-900">
                            <tr>
                                <th class="px-5 py-3.5">Kode / Peminjam</th>
                                <th class="px-5 py-3.5">Tgl Pakai</th>
                                <th class="px-5 py-3.5">Detail Barang</th>
                                <th class="px-5 py-3.5">Status</th>
                                <th class="px-5 py-3.5 text-center">Aksi Petugas</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-blue-100 bg-white">
                            <?php if (empty($peminjaman_list)): ?>
                                <tr>
                                    <td colspan="5" class="px-6 py-8 text-center text-black">Tidak ada transaksi peminjaman dalam kategori ini.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($peminjaman_list as $row): ?>
                                    <!-- Ambil barang dipinjam -->
                                    <?php
                                        $stmt_item = $pdo->prepare("
                                            SELECT d.*, s.nama_sarana, s.kode_sarana 
                                            FROM detail_peminjaman d 
                                            JOIN sarana_lab s ON d.id_sarana = s.id_sarana 
                                            WHERE d.id_peminjaman = :id
                                        ");
                                        $stmt_item->execute(['id' => $row['id_peminjaman']]);
                                        $items = $stmt_item->fetchAll();
                                        $search_items = implode(' ', array_column($items, 'nama_sarana'));
                                    ?>
                                    <tr class="peminjaman-row hover:bg-blue-50 transition" data-search="<?= strtolower(htmlspecialchars($row['kode_peminjaman'] . ' ' . $row['nama_peminjam'] . ' ' . $row['identitas'] . ' ' . $search_items)); ?>">
                                        <td class="px-5 py-4">
                                            <span class="font-mono text-xs font-bold text-black block"><?= htmlspecialchars($row['kode_peminjaman']); ?></span>
                                            <span class="font-bold text-black text-sm block mt-0.5"><?= htmlspecialchars($row['nama_peminjam']); ?></span>
                                            <span class="text-xs text-black font-mono">ID: <?= htmlspecialchars($row['identitas']); ?></span>
                                        </td>
                                        <td class="px-5 py-4 text-xs font-medium">
                                            <span class="block text-black"><?= date('d/m/Y', strtotime($row['tgl_mulai'])); ?> s.d <?= date('d/m/Y', strtotime($row['tgl_selesai'])); ?></span>
                                            <span class="text-[11px] text-black">Diajukan: <?= date('d/m/Y H:i', strtotime($row['tgl_pengajuan'])); ?></span>
                                        </td>
                                        <td class="px-5 py-4 text-xs">
                                            <ul class="space-y-1">
                                                <?php foreach ($items as $it): ?>
                                                    <li class="font-medium text-black">
                                                        • <?= htmlspecialchars($it['nama_sarana']); ?> <span class="text-black font-bold">(x<?= $it['jumlah_pinjam']; ?>)</span>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </td>
                                        <td class="px-5 py-4">
                                            <?php
                                                $badge = match($row['status']) {
                                                    'Pending'    => 'bg-amber-100 text-amber-800 border-amber-300',
                                                    'Disetujui'  => 'bg-sky-100 text-sky-800 border-sky-300',
                                                    'Dipinjam'   => 'bg-blue-600 text-white border-blue-700',
                                                    'Selesai'    => 'bg-emerald-100 text-emerald-800 border-emerald-300',
                                                    'Ditolak'    => 'bg-red-100 text-red-800 border-red-300',
                                                    'Dibatalkan' => 'bg-red-50 text-red-700 border-red-200',
                                                    default      => 'bg-slate-100 text-slate-700 border-slate-300',
                                                };
                                            ?>
                                            <span class="px-2.5 py-1 rounded-full text-xs font-semibold border <?= $badge; ?>">
                                                <?= htmlspecialchars($row['status']); ?>
                                            </span>
                                        </td>
                                        <td class="px-5 py-4 text-center">
                                            <?php if ($row['status'] === 'Pending'): ?>
                                                <form action="index.php" method="POST" class="space-y-2">
                                                    <?= csrf_field(); ?>
                                                    <input type="hidden" name="id_peminjaman" value="<?= $row['id_peminjaman']; ?>">
                                                    <input type="text" name="catatan_petugas" placeholder="Catatan petugas (opsional)..." class="w-full bg-white border border-blue-300 rounded-lg px-2.5 py-1 text-xs text-black placeholder-black/50 focus:bg-blue-50/40 focus:outline-none focus:ring-2 focus:ring-blue-600">
                                                    <div class="flex items-center justify-center gap-1.5">
                                                        <button type="submit" name="status" value="Disetujui" class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-semibold shadow-sm transition">
                                                            Setujui
                                                        </button>
                                                        <button type="submit" name="status" value="Ditolak" class="px-3 py-1.5 bg-red-600 hover:bg-red-700 text-white rounded-lg text-xs font-semibold shadow-sm transition">
                                                            Tolak
                                                        </button>
                                                    </div>
                                                </form>
                                            <?php elseif ($row['status'] === 'Disetujui'): ?>
                                                <form action="index.php" method="POST">
                                                    <?= csrf_field(); ?>
                                                    <input type="hidden" name="id_peminjaman" value="<?= $row['id_peminjaman']; ?>">
                                                    <button type="submit" name="status" value="Dipinjam" class="px-3.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-semibold shadow-sm transition">
                                                        Tandai Barang Diberikan (Dipinjam)
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <span class="text-xs text-black italic">Proses Selesai</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        </table>
                    </div>
                </div>
        </main>
    </div>

<script>
function filterPeminjaman(q) {
    const kw = (q || '').trim().toLowerCase();
    document.querySelectorAll('.peminjaman-row').forEach(tr => {
        const txt = tr.getAttribute('data-search') || '';
        tr.classList.toggle('hidden', kw !== '' && !txt.includes(kw));
    });
}
</script>
<script src="<?= BASE_URL; ?>assets/js/table-enhancer.js" defer></script>
</body>
</html>








