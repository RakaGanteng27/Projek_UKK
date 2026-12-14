<?php
/**
 * Detail Transaksi Peminjaman
 * Portal Peminjam
 */

require_once __DIR__ . '/../config/koneksi.php';
check_role(['peminjam']);

$user_id = $_SESSION['user_id'];
$id_peminjaman = (int)($_GET['id'] ?? 0);

if ($id_peminjaman <= 0) {
    header('Location: dashboard.php');
    exit;
}

// Fetch Peminjaman Header (must belong to logged in user)
$stmt = $pdo->prepare("
    SELECT p.*, u.nama AS nama_peminjam, u.identitas, u.email
    FROM peminjaman p
    JOIN users u ON p.id_user = u.id_user
    WHERE p.id_peminjaman = :id AND p.id_user = :uid
");
$stmt->execute(['id' => $id_peminjaman, 'uid' => $user_id]);
$peminjaman = $stmt->fetch();

if (!$peminjaman) {
    header('Location: dashboard.php');
    exit;
}

// Fetch Detail Items
$stmt_detail = $pdo->prepare("
    SELECT d.*, s.nama_sarana, s.kode_sarana, k.nama_kategori
    FROM detail_peminjaman d
    JOIN sarana_lab s ON d.id_sarana = s.id_sarana
    LEFT JOIN kategori k ON s.id_kategori = k.id_kategori
    WHERE d.id_peminjaman = :id
");
$stmt_detail->execute(['id' => $id_peminjaman]);
$detail_items = $stmt_detail->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Peminjaman - RPS</title>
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
                <h1 class="text-sm sm:text-base font-bold text-white leading-tight truncate">Detail Peminjaman RPS</h1>
                <p class="text-[11px] text-white truncate">SMK Informatika Sumedang</p>
            </div>
        </div>
        <div class="flex items-center gap-2.5">
            <a href="profil.php" class="inline-flex items-center gap-1.5 px-3 py-2 bg-blue-100 hover:bg-white text-black rounded-xl text-[11px] font-semibold border border-blue-200 transition duration-150">
                <svg class="w-4 h-4 text-black" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <span class="hidden sm:inline">Profil</span>
            </a>
            <a href="riwayat.php" class="px-3 py-2 bg-white hover:bg-blue-100 text-black rounded-xl text-[11px] font-semibold border border-blue-200 transition duration-150">
                Kembali
            </a>
        </div>
    </nav>

    <div class="flex flex-1">
        <?php $current_page = 'riwayat'; include __DIR__ . '/components/sidebar.php'; ?>

        <main class="flex-1 p-4 sm:p-6 md:p-8 pb-24 md:pb-8 space-y-6">
            <div class="max-w-4xl mx-auto bg-white border border-blue-200 p-6 sm:p-8 rounded-2xl shadow-glow space-y-6">
            
            <!-- Header Status -->
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center border-b border-blue-200 pb-4 gap-4">
                <div>
                    <span class="text-xs font-mono text-black font-bold block"><?= htmlspecialchars($peminjaman['kode_peminjaman']); ?></span>
                    <h2 class="text-xl font-bold text-black mt-0.5">Pengajuan Peminjaman Lab</h2>
                    <p class="text-xs text-black mt-1">Tanggal Pengajuan: <?= date('d F Y H:i', strtotime($peminjaman['tgl_pengajuan'])); ?></p>
                </div>
                <div class="flex items-center gap-2 flex-wrap">
                    <?php
                        $badge = match($peminjaman['status']) {
                            'Pending'    => 'bg-amber-100 text-amber-800 border-amber-300',
                            'Disetujui'  => 'bg-sky-100 text-sky-800 border-sky-300',
                            'Dipinjam'   => 'bg-blue-600 text-white border-blue-700',
                            'Selesai'    => 'bg-emerald-100 text-emerald-800 border-emerald-300',
                            'Ditolak'    => 'bg-red-100 text-red-800 border-red-300',
                            'Dibatalkan' => 'bg-red-50 text-red-700 border-red-200',
                            default      => 'bg-slate-100 text-slate-700 border-slate-300',
                        };
                    ?>
                    <span class="px-3.5 py-1.5 rounded-full text-xs font-bold border <?= $badge; ?>">
                        Status: <?= htmlspecialchars($peminjaman['status']); ?>
                    </span>
                    <?php if ($peminjaman['status'] === 'Pending'): ?>
                        <form action="riwayat.php" method="POST" onsubmit="return confirm('Yakin ingin membatalkan pengajuan peminjaman ini?');" class="inline">
                            <?= csrf_field(); ?>
                            <input type="hidden" name="action" value="batalkan">
                            <input type="hidden" name="id_peminjaman" value="<?= (int)$peminjaman['id_peminjaman']; ?>">
                            <button type="submit" class="px-3.5 py-1.5 bg-red-600 hover:bg-red-700 text-white rounded-full text-xs font-bold border border-red-700 transition">
                                Batalkan Pengajuan
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Details Grid -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs bg-blue-50 p-4 rounded-xl border border-blue-200">
                <div>
                    <span class="text-black font-medium block">Nama Peminjam</span>
                    <span class="font-bold text-black text-sm"><?= htmlspecialchars($peminjaman['nama_peminjam']); ?></span>
                </div>
                <div>
                    <span class="text-black font-medium block">Identitas / No Induk</span>
                    <span class="font-bold text-black text-sm font-mono"><?= htmlspecialchars($peminjaman['identitas']); ?></span>
                </div>
                <div>
                    <span class="text-black font-medium block">Tanggal Mulai Pinjam</span>
                    <span class="font-semibold text-black text-sm"><?= date('d F Y', strtotime($peminjaman['tgl_mulai'])); ?></span>
                </div>
                <div>
                    <span class="text-black font-medium block">Tanggal Rencana Kembali</span>
                    <span class="font-semibold text-black text-sm"><?= date('d F Y', strtotime($peminjaman['tgl_selesai'])); ?></span>
                </div>
            </div>

            <?php if (!empty($peminjaman['catatan_petugas'])): ?>
                <div class="p-4 bg-blue-100 border border-blue-300 text-black rounded-xl text-xs">
                    <span class="font-bold block mb-0.5">Catatan dari Petugas Lab:</span>
                    <?= htmlspecialchars($peminjaman['catatan_petugas']); ?>
                </div>
            <?php endif; ?>

            <!-- Table Daftar Barang Dipinjam -->
            <div class="space-y-3">
                <h3 class="text-sm font-bold text-black">Rincian Barang yang Dipinjam</h3>
                <div class="border border-blue-200 rounded-xl overflow-hidden bg-white">
                    <table class="w-full text-left text-xs text-black">
                        <thead class="bg-brand-900 uppercase text-white">
                            <tr>
                                <th class="px-4 py-3">Kode Barang</th>
                                <th class="px-4 py-3">Nama Sarana</th>
                                <th class="px-4 py-3">Kategori</th>
                                <th class="px-4 py-3 text-center">Jumlah</th>
                                <th class="px-4 py-3">Kondisi Kembali</th>
                                <th class="px-4 py-3 text-right">Denda</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-blue-100 bg-white">
                            <?php foreach ($detail_items as $item): ?>
                                <tr class="hover:bg-blue-50 transition">
                                    <td class="px-4 py-3 font-mono font-bold text-black"><?= htmlspecialchars($item['kode_sarana']); ?></td>
                                    <td class="px-4 py-3 font-bold text-black"><?= htmlspecialchars($item['nama_sarana']); ?></td>
                                    <td class="px-4 py-3 text-black"><?= htmlspecialchars($item['nama_kategori'] ?: 'Umum'); ?></td>
                                    <td class="px-4 py-3 text-center font-bold text-black"><?= $item['jumlah_pinjam']; ?> unit</td>
                                    <td class="px-4 py-3 text-black">
                                        <?= htmlspecialchars($item['kondisi_kembali'] ?: 'Belum Dikembalikan'); ?>
                                        <?php if (($item['status_penggantian_fisik'] ?? 'Tidak Perlu') !== 'Tidak Perlu'): ?>
                                            <span class="inline-block mt-1 px-2 py-0.5 rounded-full text-[10px] font-bold border <?= $item['status_penggantian_fisik'] === 'Sudah Diganti' ? 'bg-emerald-100 text-emerald-800 border-emerald-300' : 'bg-red-100 text-red-800 border-red-300'; ?>">
                                                <?= $item['status_penggantian_fisik'] === 'Sudah Diganti' ? 'Unit Pengganti Diterima' : 'Wajib Ganti Barang Baru'; ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3 text-right font-bold text-black">
                                        <?= format_rupiah($item['denda']); ?>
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

    <script src="<?= BASE_URL; ?>assets/js/table-enhancer.js" defer></script>
</body>
</html>








