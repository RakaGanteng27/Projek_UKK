<?php
/**
 * Dashboard Admin & Petugas
 * Sistem Informasi Peminjaman Sarana dan Lab Komputer
 */

require_once __DIR__ . '/../config/koneksi.php';

// Proteksi Hak Akses (Hanya Admin & Petugas)
check_role(['admin', 'petugas']);

// Ambil Ringkasan Data Statistik & Peminjaman Jatuh Tempo / Terlambat
$jatuh_tempo_list = [];
try {
    $total_sarana    = $pdo->query("SELECT COUNT(*) FROM sarana_lab")->fetchColumn();
    $total_pending   = $pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status = 'Pending'")->fetchColumn();
    $total_dipinjam  = $pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status = 'Dipinjam'")->fetchColumn();
    $total_denda_pending = $pdo->query("SELECT SUM(denda) FROM detail_peminjaman WHERE status_denda = 'Belum Lunas'")->fetchColumn() ?: 0;
    $total_denda_count = $pdo->query("SELECT COUNT(*) FROM detail_peminjaman WHERE status_denda = 'Belum Lunas'")->fetchColumn() ?: 0;

    $jatuh_tempo_list = $pdo->query("
        SELECT p.id_peminjaman, p.kode_peminjaman, p.tgl_mulai, p.tgl_selesai,
               u.nama AS nama_peminjam, u.identitas, u.tipe_peminjam, u.kelas,
               DATEDIFF(CURDATE(), p.tgl_selesai) AS hari_terlambat,
               COUNT(d.id_detail) AS total_item
        FROM peminjaman p
        JOIN users u ON p.id_user = u.id_user
        LEFT JOIN detail_peminjaman d ON p.id_peminjaman = d.id_peminjaman
        WHERE p.status = 'Dipinjam' AND p.tgl_selesai <= CURDATE()
        GROUP BY p.id_peminjaman
        ORDER BY p.tgl_selesai ASC
    ")->fetchAll();
} catch (PDOException $e) {
    $error_msg = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin - RPS</title>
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
<body class="text-black min-h-screen flex flex-col font-sans" style="background:linear-gradient(180deg,#ffffff 0%,#eff6ff 55%,#dbeafe 100%);">

    <!-- Dekorasi latar belakang disamakan dengan tema halaman lain -->
    <div class="fixed inset-0 pointer-events-none overflow-hidden" style="z-index:0;"></div>
    <div class="relative flex flex-col flex-1" style="z-index:1;">

    <!-- Top Navigation Bar -->
    <nav class="border-b-2 border-blue-300 px-4 sm:px-6 py-3.5 flex items-center justify-between sticky top-0 z-30 shadow-lg" style="background:linear-gradient(135deg,#0b2447 0%,#19376d 55%,#1d4ed8 100%);">
        <div class="flex items-center gap-3 min-w-0">
            <div class="w-11 h-11 rounded-2xl bg-white flex items-center justify-center shadow-md ring-2 ring-blue-300 shrink-0">
                <img src="<?= BASE_URL; ?>assets/img/logo_smk.jpg" alt="Logo SMK" class="w-8 h-8 object-contain rounded-xl">
            </div>
            <div class="min-w-0">
                <h1 class="text-sm sm:text-base font-bold text-white leading-tight truncate">Admin & Petugas Lab</h1>
                <p class="text-[11px] text-white truncate">RPS - SMK Informatika Sumedang</p>
            </div>
        </div>
        <div class="flex items-center gap-2.5">
            <div class="hidden sm:block text-right mr-1">
                <span class="block text-sm font-bold text-white"><?= htmlspecialchars($_SESSION['nama']); ?></span>
                <span class="text-[10px] text-black capitalize font-semibold px-2 py-0.5 rounded-full bg-blue-100 border border-blue-300"><?= htmlspecialchars($_SESSION['role']); ?></span>
            </div>
            <a href="profil.php" class="inline-flex items-center gap-1.5 px-3 py-2 bg-blue-100 hover:bg-white text-black rounded-xl text-[11px] font-semibold border border-blue-200 transition duration-150">
                <svg class="w-4 h-4 text-black" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <span class="hidden sm:inline">Profil</span>
            </a>
            <a href="<?= BASE_URL; ?>auth/logout.php" class="px-3 py-2 bg-white hover:bg-blue-100 text-black rounded-xl text-[11px] font-semibold border border-blue-200 transition duration-150">
                Keluar
            </a>
        </div>
    </nav>

    <!-- Content Wrapper -->
    <div class="flex flex-1">
        <?php $current_page = 'dashboard'; $admin_base = ''; include __DIR__ . '/components/sidebar.php'; ?>


        <!-- Main Content Area -->
        <main class="flex-1 p-4 sm:p-6 md:p-8 space-y-6 pb-24 md:pb-8 relative" style="z-index:1;">
            
            <!-- Alert Messages -->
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


            <!-- Page Header -->
            <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
                <div>
                    <h2 class="text-2xl sm:text-3xl font-extrabold text-brand-950 tracking-tight">Ringkasan Dashboard</h2>
                    <p class="text-sm text-slate-600 mt-1">Selamat datang kembali, Administrator Utama</p>
                </div>
                <div class="hidden sm:flex items-center gap-2 px-3 py-2 rounded-xl bg-white border border-blue-200 text-xs font-semibold text-slate-600 shadow-sm">
                    <svg class="w-4 h-4 text-brand-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    <?= date('d F Y'); ?>
                </div>
            </div>

            <!-- Stats Grid -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                <a href="sarana/index.php" class="relative bg-white p-5 rounded-2xl transition border border-blue-200 hover:border-brand-500 hover:-translate-y-1 hover:shadow-lg shadow-sm group">
                    <div class="absolute right-4 top-4 w-10 h-10 rounded-xl bg-blue-50 text-brand-700 flex items-center justify-center group-hover:bg-brand-600 group-hover:text-white transition">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                    </div>
                    <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider pr-12">Total Sarana</span>
                    <div class="text-4xl font-extrabold text-brand-950 mt-3"><?= (int)$total_sarana; ?></div>
                    <span class="text-xs text-slate-500 mt-1 block">Barang / Aset Terdaftar</span>
                </a>

                <a href="peminjaman/index.php" class="relative bg-blue-50 p-5 rounded-2xl transition border border-blue-300 hover:border-brand-500 hover:-translate-y-1 hover:shadow-lg shadow-sm group">
                    <div class="absolute right-4 top-4 w-10 h-10 rounded-xl bg-white text-amber-600 flex items-center justify-center border border-amber-200 group-hover:bg-amber-500 group-hover:text-white group-hover:border-amber-500 transition">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <span class="text-[10px] font-bold text-amber-700 uppercase tracking-wider pr-12">Pengajuan Pending</span>
                    <div class="text-4xl font-extrabold text-brand-950 mt-3"><?= (int)$total_pending; ?></div>
                    <span class="text-xs text-slate-500 mt-1 block">Menunggu Persetujuan</span>
                </a>

                <a href="pengembalian/index.php" class="relative bg-blue-100 p-5 rounded-2xl transition border border-blue-300 hover:border-brand-500 hover:-translate-y-1 hover:shadow-lg shadow-sm group">
                    <div class="absolute right-4 top-4 w-10 h-10 rounded-xl bg-white text-brand-700 flex items-center justify-center border border-blue-200 group-hover:bg-brand-600 group-hover:text-white transition">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                    </div>
                    <span class="text-[10px] font-bold text-brand-800 uppercase tracking-wider pr-12">Sedang Dipinjam</span>
                    <div class="text-4xl font-extrabold text-brand-950 mt-3"><?= (int)$total_dipinjam; ?></div>
                    <span class="text-xs text-slate-500 mt-1 block">Aktif Penggunaan</span>
                </a>

                <a href="denda/index.php" class="relative bg-red-50 p-5 rounded-2xl transition border border-red-200 hover:border-red-400 hover:-translate-y-1 hover:shadow-lg shadow-sm group">
                    <div class="absolute right-4 top-4 w-10 h-10 rounded-xl bg-white text-red-600 flex items-center justify-center border border-red-200 group-hover:bg-red-500 group-hover:text-white transition">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <span class="text-[10px] font-bold text-red-700 uppercase tracking-wider pr-12">Denda Belum Lunas</span>
                    <div class="text-2xl sm:text-3xl font-extrabold text-red-700 mt-3 break-words"><?= format_rupiah($total_denda_pending); ?></div>
                    <span class="text-xs text-red-600/80 mt-1 block">Tunggakan Akun</span>
                </a>
            </div>

            <!-- Daftar Jatuh Tempo & Terlambat -->
            <div class="bg-white border-2 <?= !empty($jatuh_tempo_list) ? 'border-brand-800' : 'border-blue-200'; ?> rounded-3xl overflow-hidden shadow-sm">
                <div class="px-6 py-4 <?= !empty($jatuh_tempo_list) ? 'bg-brand-900 text-white border-b border-blue-800' : 'bg-blue-100 text-black border-b border-blue-200'; ?> flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <?php if (!empty($jatuh_tempo_list)): ?>
                            <span class="w-2.5 h-2.5 rounded-full bg-white animate-pulse shrink-0"></span>
                        <?php endif; ?>
                        <div>
                            <h3 class="text-base font-bold <?= !empty($jatuh_tempo_list) ? 'text-white' : 'text-black'; ?>">Daftar Jatuh Tempo &amp; Terlambat</h3>
                            <p class="text-xs <?= !empty($jatuh_tempo_list) ? 'text-white' : 'text-black'; ?>">Daftar peminjaman aktif yang jatuh tempo hari ini atau sudah melewati batas kembali</p>
                        </div>
                    </div>
                    <span class="px-3 py-1 rounded-full text-xs font-bold <?= !empty($jatuh_tempo_list) ? 'bg-white text-black' : 'bg-brand-900 text-white'; ?> w-fit">
                        <?= count($jatuh_tempo_list); ?> Transaksi
                    </span>
                </div>

                <?php if (empty($jatuh_tempo_list)): ?>
                    <div class="p-6 flex items-center justify-center gap-2.5 text-sm text-slate-600 font-medium bg-white">
                        <span class="w-8 h-8 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                        </span>
                        Tidak ada peminjaman yang jatuh tempo atau terlambat hari ini.
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs text-black">
                            <thead class="bg-blue-100 uppercase text-black border-b border-blue-200">
                                <tr>
                                    <th class="px-5 py-3">Kode</th>
                                    <th class="px-5 py-3">Peminjam</th>
                                    <th class="px-5 py-3">Batas Kembali</th>
                                    <th class="px-5 py-3">Status Waktu</th>
                                    <th class="px-5 py-3 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-blue-100 bg-white">
                                <?php foreach ($jatuh_tempo_list as $jt): ?>
                                    <?php
                                        $hari_telat = (int)$jt['hari_terlambat'];
                                        $is_guru_jt = ($jt['tipe_peminjam'] ?? 'siswa') === 'guru';
                                    ?>
                                    <tr class="hover:bg-blue-50 transition">
                                        <td class="px-5 py-3.5 font-mono font-bold text-black"><?= htmlspecialchars($jt['kode_peminjaman']); ?></td>
                                        <td class="px-5 py-3.5">
                                            <span class="font-bold text-black block"><?= htmlspecialchars($jt['nama_peminjam']); ?></span>
                                            <span class="text-[11px] text-black">
                                                <?= $is_guru_jt ? 'Guru' : 'Siswa (' . htmlspecialchars($jt['kelas'] ?: '-') . ')'; ?> • <?= (int)$jt['total_item']; ?> item
                                            </span>
                                        </td>
                                        <td class="px-5 py-3.5 font-semibold text-black"><?= date('d/m/Y', strtotime($jt['tgl_selesai'])); ?></td>
                                        <td class="px-5 py-3.5">
                                            <?php if ($hari_telat > 0): ?>
                                                <span class="px-2.5 py-0.5 rounded-full bg-red-600 text-white font-bold text-[10px]">
                                                    Terlambat <?= $hari_telat; ?> Hari
                                                </span>
                                                <?php if (!$is_guru_jt): ?>
                                                    <span class="block text-[10px] font-semibold text-red-700 mt-1">
                                                        Est. Denda: <?= format_rupiah($hari_telat * 5000); ?>
                                                    </span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-300 font-bold text-[10px]">
                                                    Jatuh Tempo Hari Ini
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-5 py-3.5 text-center">
                                            <a href="pengembalian/index.php" class="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-[11px] font-bold transition inline-block shadow-sm">
                                                Proses Kembali
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Quick Action Cards -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                <a href="peminjaman/index.php" class="bg-white border border-blue-200 hover:border-brand-400 p-5 rounded-3xl shadow-sm hover:shadow-lg hover:-translate-y-1 transition-all group">
                    <div class="flex items-start gap-4">
                        <div class="w-11 h-11 rounded-2xl bg-blue-100 text-brand-700 flex items-center justify-center shrink-0 group-hover:bg-brand-600 group-hover:text-white transition">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </div>
                        <div class="flex-1 min-w-0">
                            <h4 class="font-bold text-brand-950 mb-1 flex items-center justify-between">
                                <span>Verifikasi Peminjaman</span>
                                <svg class="w-4 h-4 text-slate-400 group-hover:text-brand-600 group-hover:translate-x-0.5 transition-all" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                            </h4>
                            <p class="text-xs text-slate-500">Setujui atau tolak pengajuan peminjaman sarana lab dari siswa/guru.</p>
                        </div>
                    </div>
                </a>
                <a href="pengembalian/index.php" class="bg-white border border-blue-200 hover:border-emerald-400 p-5 rounded-3xl shadow-sm hover:shadow-lg hover:-translate-y-1 transition-all group">
                    <div class="flex items-start gap-4">
                        <div class="w-11 h-11 rounded-2xl bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0 group-hover:bg-emerald-600 group-hover:text-white transition">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        </div>
                        <div class="flex-1 min-w-0">
                            <h4 class="font-bold text-brand-950 mb-1 flex items-center justify-between">
                                <span>Konfirmasi Pengembalian</span>
                                <svg class="w-4 h-4 text-slate-400 group-hover:text-emerald-600 group-hover:translate-x-0.5 transition-all" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                            </h4>
                            <p class="text-xs text-slate-500">Cek kondisi barang saat kembali dan hitung denda.</p>
                        </div>
                    </div>
                </a>
                <a href="laporan/index.php" class="bg-white border border-blue-200 hover:border-amber-400 p-5 rounded-3xl shadow-sm hover:shadow-lg hover:-translate-y-1 transition-all group">
                    <div class="flex items-start gap-4">
                        <div class="w-11 h-11 rounded-2xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0 group-hover:bg-amber-500 group-hover:text-white transition">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v2h10z"/></svg>
                        </div>
                        <div class="flex-1 min-w-0">
                            <h4 class="font-bold text-brand-950 mb-1 flex items-center justify-between">
                                <span>Cetak Laporan</span>
                                <svg class="w-4 h-4 text-slate-400 group-hover:text-amber-600 group-hover:translate-x-0.5 transition-all" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                            </h4>
                            <p class="text-xs text-slate-500">Cetak laporan peminjaman, pengembalian, dan denda.</p>
                        </div>
                    </div>
                </a>
            </div>
        </main>
    </div><!-- end content wrapper -->
    </div><!-- end z-index wrapper -->

    <script src="<?= BASE_URL; ?>assets/js/table-enhancer.js" defer></script>
</body>
</html>






