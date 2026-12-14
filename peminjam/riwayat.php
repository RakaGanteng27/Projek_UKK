<?php
/**
 * Riwayat Peminjaman Peminjam
 * Termasuk fitur pembatalan pengajuan selama status masih Pending
 */

require_once __DIR__ . '/../config/koneksi.php';
check_role(['peminjam']);
ensure_banned_enum($pdo);

$user_id = (int)$_SESSION['user_id'];

// Proses Batalkan Pengajuan (Selama Masih Pending)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('riwayat.php');
    $action        = $_POST['action'] ?? '';
    $id_peminjaman = (int)($_POST['id_peminjaman'] ?? 0);

    if ($action === 'batalkan' && $id_peminjaman > 0) {
        try {
            $pdo->beginTransaction();

            $stmt_cek = $pdo->prepare("SELECT id_peminjaman, kode_peminjaman, status FROM peminjaman WHERE id_peminjaman = :id AND id_user = :uid FOR UPDATE");
            $stmt_cek->execute(['id' => $id_peminjaman, 'uid' => $user_id]);
            $pem = $stmt_cek->fetch();

            if (!$pem) {
                $pdo->rollBack();
                set_flash('error', 'Data peminjaman tidak ditemukan.');
            } elseif ($pem['status'] !== 'Pending') {
                $pdo->rollBack();
                set_flash('error', 'Pengajuan tidak dapat dibatalkan karena statusnya sudah "' . $pem['status'] . '".');
            } else {
                // Kembalikan stok seluruh barang pada transaksi ini
                $stmt_det = $pdo->prepare("SELECT id_sarana, jumlah_pinjam FROM detail_peminjaman WHERE id_peminjaman = :id");
                $stmt_det->execute(['id' => $id_peminjaman]);
                foreach ($stmt_det->fetchAll() as $it) {
                    $pdo->prepare("UPDATE sarana_lab SET stok = stok + :jml WHERE id_sarana = :id_sarana")
                        ->execute(['jml' => $it['jumlah_pinjam'], 'id_sarana' => $it['id_sarana']]);
                }

                // Ubah status menjadi Dibatalkan
                $pdo->prepare("UPDATE peminjaman SET status = 'Dibatalkan', catatan_petugas = 'Dibatalkan oleh peminjam' WHERE id_peminjaman = :id")
                    ->execute(['id' => $id_peminjaman]);

                $pdo->commit();
                set_flash('success', 'Pengajuan peminjaman (' . htmlspecialchars($pem['kode_peminjaman']) . ') berhasil dibatalkan dan stok barang telah dikembalikan.');
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('error', 'Gagal membatalkan pengajuan: ' . $e->getMessage());
        }
    }
    header('Location: riwayat.php');
    exit;
}

$allowed_filters = ['All', 'Pending', 'Disetujui', 'Dipinjam', 'Selesai', 'Ditolak', 'Dibatalkan'];
$raw_status = $_GET['status'] ?? 'All';
$status_filter = (is_string($raw_status) && in_array($raw_status, $allowed_filters, true)) ? $raw_status : 'All';

$sql = "
    SELECT p.*,
           COUNT(d.id_detail) AS total_jenis,
           COALESCE(SUM(d.jumlah_pinjam), 0) AS total_unit,
           COALESCE(SUM(d.denda), 0) AS total_denda
    FROM peminjaman p
    LEFT JOIN detail_peminjaman d ON p.id_peminjaman = d.id_peminjaman
    WHERE p.id_user = :uid
";
$params = ['uid' => $user_id];
if ($status_filter !== 'All') {
    $sql .= " AND p.status = :status";
    $params['status'] = $status_filter;
}
$sql .= " GROUP BY p.id_peminjaman ORDER BY p.tgl_pengajuan DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$riwayat_list = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Peminjaman - RPS</title>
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
                <h1 class="text-sm sm:text-base font-bold text-white leading-tight truncate">Riwayat Peminjaman RPS</h1>
                <p class="text-[11px] text-white truncate">SMK Informatika Sumedang</p>
            </div>
        </div>
        <div class="flex items-center gap-2.5">
            <a href="profil.php" class="inline-flex items-center gap-1.5 px-3 py-2 bg-blue-100 hover:bg-white text-black rounded-xl text-[11px] font-semibold border border-blue-200 transition duration-150">
                <svg class="w-4 h-4 text-black" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <span class="hidden sm:inline">Profil</span>
            </a>
            <a href="<?= BASE_URL; ?>auth/logout.php" class="px-3 py-2 bg-white hover:bg-blue-100 text-black rounded-xl text-[11px] font-semibold border border-blue-200 transition duration-150">
                Keluar
            </a>
        </div>
    </nav>

    <div class="flex flex-1">
        <?php $current_page = 'riwayat'; include __DIR__ . '/components/sidebar.php'; ?>

        <main class="flex-1 p-4 sm:p-6 md:p-8 pb-24 md:pb-8 space-y-6">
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

            <!-- Filter Status -->
            <div class="flex items-center gap-2 overflow-x-auto pb-1">
                <?php foreach ($allowed_filters as $f): ?>
                    <?php $active = $status_filter === $f; ?>
                    <a href="riwayat.php?status=<?= $f; ?>" class="px-4 py-2 rounded-xl text-xs font-bold transition whitespace-nowrap <?= $active ? 'bg-brand-900 text-white shadow-md' : 'bg-white border border-blue-300 text-black hover:bg-blue-100'; ?>">
                        <?= $f === 'All' ? 'Semua Status' : $f; ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <!-- Tabel Riwayat Lengkap -->
            <div class="bg-white border border-blue-200 rounded-3xl overflow-hidden shadow-sm">
                <div class="px-6 py-4 bg-blue-100 border-b border-blue-200 flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-bold text-black">Daftar Riwayat Peminjaman Saya</h2>
                        <p class="text-xs text-black mt-0.5">Pengajuan berstatus Pending masih dapat dibatalkan</p>
                    </div>
                    <span class="text-xs font-bold text-black">Total: <?= count($riwayat_list); ?> Transaksi</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-sm text-black">
                        <thead class="bg-brand-900 text-xs uppercase text-white">
                            <tr>
                                <th class="px-5 py-3.5">Kode &amp; Tgl Ajuan</th>
                                <th class="px-5 py-3.5">Periode Pinjam</th>
                                <th class="px-5 py-3.5">Barang Dipinjam</th>
                                <th class="px-5 py-3.5">Status</th>
                                <th class="px-5 py-3.5 text-right">Denda</th>
                                <th class="px-5 py-3.5 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-blue-100 bg-white">
                            <?php if (empty($riwayat_list)): ?>
                                <tr>
                                    <td colspan="6" class="px-6 py-10 text-center text-black">Belum ada riwayat peminjaman pada kategori ini.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($riwayat_list as $row): ?>
                                    <?php
                                        $st_it = $pdo->prepare("
                                            SELECT d.jumlah_pinjam, s.nama_sarana
                                            FROM detail_peminjaman d
                                            JOIN sarana_lab s ON d.id_sarana = s.id_sarana
                                            WHERE d.id_peminjaman = :id
                                        ");
                                        $st_it->execute(['id' => $row['id_peminjaman']]);
                                        $items = $st_it->fetchAll();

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
                                    <tr class="hover:bg-blue-50 transition">
                                        <td class="px-5 py-4">
                                            <span class="font-mono font-bold text-xs text-black block"><?= htmlspecialchars($row['kode_peminjaman']); ?></span>
                                            <span class="text-[11px] text-black"><?= date('d/m/Y H:i', strtotime($row['tgl_pengajuan'])); ?></span>
                                        </td>
                                        <td class="px-5 py-4 text-xs font-medium text-black">
                                            <?= date('d/m/Y', strtotime($row['tgl_mulai'])); ?> - <?= date('d/m/Y', strtotime($row['tgl_selesai'])); ?>
                                        </td>
                                        <td class="px-5 py-4 text-xs text-black">
                                            <ul class="space-y-0.5">
                                                <?php foreach ($items as $it): ?>
                                                    <li>• <?= htmlspecialchars($it['nama_sarana']); ?> <strong>(x<?= (int)$it['jumlah_pinjam']; ?>)</strong></li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </td>
                                        <td class="px-5 py-4">
                                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold border <?= $badge; ?>">
                                                <?= htmlspecialchars($row['status']); ?>
                                            </span>
                                        </td>
                                        <td class="px-5 py-4 text-right text-xs font-bold text-black">
                                            <?= format_rupiah($row['total_denda']); ?>
                                        </td>
                                        <td class="px-5 py-4 text-center">
                                            <div class="flex items-center justify-center gap-2 flex-wrap">
                                                <a href="detail.php?id=<?= (int)$row['id_peminjaman']; ?>" class="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-semibold shadow-sm transition">
                                                    Detail
                                                </a>
                                                <?php if ($row['status'] === 'Pending'): ?>
                                                    <form action="riwayat.php" method="POST" onsubmit="return confirm('Yakin ingin membatalkan pengajuan peminjaman ini?');" class="inline">
                                                        <?= csrf_field(); ?>
                                                        <input type="hidden" name="action" value="batalkan">
                                                        <input type="hidden" name="id_peminjaman" value="<?= (int)$row['id_peminjaman']; ?>">
                                                        <button type="submit" class="px-3 py-1.5 bg-red-600 hover:bg-red-700 text-white rounded-lg text-xs font-semibold shadow-sm transition">
                                                            Batalkan
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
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

    <script src="<?= BASE_URL; ?>assets/js/table-enhancer.js" defer></script>
</body>
</html>
