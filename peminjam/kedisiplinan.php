<?php
/**
 * Catatan Kedisiplinan & Poin SP Siswa
 * Portal Peminjam
 */

require_once __DIR__ . '/../config/koneksi.php';
check_role(['peminjam']);

$user_id = (int)$_SESSION['user_id'];

$stmt_u = $pdo->prepare("SELECT nama, identitas, kelas, tipe_peminjam, poin_pelanggaran, status_sp, status_akun FROM users WHERE id_user = :uid");
$stmt_u->execute(['uid' => $user_id]);
$u = $stmt_u->fetch();

$tipe_peminjam = $u['tipe_peminjam'] ?? 'siswa';
$poin_siswa    = (int)($u['poin_pelanggaran'] ?? 0);
$status_sp     = $u['status_sp'] ?? 'Aman';
$status_akun   = $u['status_akun'] ?? 'aktif';
$is_banned     = ($status_akun === 'banned') || ($tipe_peminjam === 'siswa' && ($status_sp === 'SP 3' || $poin_siswa >= 75));

$riwayat_pelanggaran = [];
if ($tipe_peminjam === 'siswa') {
    $st_p = $pdo->prepare("
        SELECT rp.*, p.kode_peminjaman
        FROM riwayat_pelanggaran rp
        LEFT JOIN peminjaman p ON rp.id_peminjaman = p.id_peminjaman
        WHERE rp.id_user = :uid
        ORDER BY rp.created_at DESC
    ");
    $st_p->execute(['uid' => $user_id]);
    $riwayat_pelanggaran = $st_p->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Catatan Kedisiplinan - RPS</title>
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
                <h1 class="text-sm sm:text-base font-bold text-white leading-tight truncate">Catatan Kedisiplinan RPS</h1>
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
        <?php $current_page = 'kedisiplinan'; include __DIR__ . '/components/sidebar.php'; ?>

        <main class="flex-1 p-4 sm:p-6 md:p-8 pb-24 md:pb-8 space-y-6">
            <?php if ($tipe_peminjam !== 'siswa'): ?>
                <div class="bg-white border border-blue-200 rounded-3xl p-6 shadow-sm">
                    <h2 class="text-lg font-bold text-black mb-1">Kebijakan Kedisiplinan Dewan Guru</h2>
                    <p class="text-sm text-black">Akun Dewan Guru tidak dikenakan poin pelanggaran atau Surat Peringatan (SP). Pengelolaan kerusakan atau kehilangan sarana ditangani melalui administrasi sarpras.</p>
                </div>
            <?php else: ?>
                <?php if ($is_banned): ?>
                    <div class="p-5 bg-red-600 border-2 border-red-700 text-white rounded-3xl shadow-glow space-y-2">
                        <span class="px-3 py-1 rounded-full bg-white text-red-700 text-xs font-extrabold uppercase tracking-wider inline-block">Status: Banned • SP 3 (≥ 75 Poin)</span>
                        <p class="text-sm font-bold text-white">Akun Anda telah dibanned karena mencapai <?= $poin_siswa; ?> poin pelanggaran (SP 3).</p>
                        <p class="text-xs text-red-50">Peminjaman sarana lab terkunci dan Anda WAJIB menghadap Guru BK untuk pembinaan serta pemulihan akun.</p>
                    </div>
                <?php endif; ?>

                <!-- Ringkasan Poin & Aturan -->
                <?php
                    $persen_poin = min(100, (int)round(($poin_siswa / 75) * 100));
                    $bar_ked = $is_banned ? 'bg-red-600' : ($poin_siswa >= 25 ? 'bg-amber-500' : 'bg-emerald-500');
                ?>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                    <div class="bg-white border border-blue-200 rounded-2xl p-5 shadow-sm">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-black">Akumulasi Poin</span>
                        <p class="text-3xl font-extrabold text-black mt-2"><?= $poin_siswa; ?> <span class="text-base font-bold">/ 75</span></p>
                        <div class="w-full h-2.5 bg-blue-100 rounded-full overflow-hidden border border-blue-200 mt-3">
                            <div class="h-full <?= $bar_ked; ?>" style="width: <?= $persen_poin; ?>%;"></div>
                        </div>
                    </div>
                    <div class="bg-blue-50 border border-blue-300 rounded-2xl p-5 shadow-sm">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-black">Status Surat Peringatan</span>
                        <p class="text-2xl font-extrabold <?= $status_sp === 'SP 3' ? 'text-red-700' : ($status_sp === 'Aman' ? 'text-emerald-700' : 'text-amber-700'); ?> mt-2"><?= htmlspecialchars($status_sp); ?></p>
                        <p class="text-xs text-black mt-2">Kelas: <?= htmlspecialchars($u['kelas'] ?: '-'); ?></p>
                    </div>
                    <div class="bg-red-600 border border-red-700 rounded-2xl p-5 shadow-sm text-white">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-red-100">Batas SP 3 &amp; Banned</span>
                        <p class="text-xl font-extrabold text-white mt-2">75 Poin (SP 3)</p>
                        <p class="text-xs text-red-50 mt-2">Mencapai 75 poin = SP 3, akun otomatis Banned &amp; wajib menghadap Guru BK.</p>
                    </div>
                </div>

                <!-- Ketentuan Poin -->
                <div class="bg-white border border-blue-200 rounded-3xl overflow-hidden shadow-sm">
                    <div class="px-6 py-4 bg-blue-100 border-b border-blue-200">
                        <h3 class="text-sm font-bold text-black">Ketentuan Poin Pelanggaran &amp; Sanksi</h3>
                    </div>
                    <div class="p-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
                        <div class="bg-amber-50 border border-amber-200 rounded-xl p-3">
                            <p class="font-bold text-amber-900">Terlambat Mengembalikan</p>
                            <p class="text-amber-800 mt-1">+10 Poin &amp; Denda Rp 5.000/hari</p>
                        </div>
                        <div class="bg-amber-50 border border-amber-200 rounded-xl p-3">
                            <p class="font-bold text-amber-900">Barang Kondisi Rusak</p>
                            <p class="text-amber-800 mt-1">+25 Poin &amp; Denda Rp 50.000/unit</p>
                        </div>
                        <div class="bg-red-50 border border-red-200 rounded-xl p-3">
                            <p class="font-bold text-red-900">Barang Hilang</p>
                            <p class="text-red-800 mt-1">+50 Poin, Denda Rp 25.000/unit &amp; Wajib Ganti Unit Baru</p>
                        </div>
                        <div class="bg-red-600 text-white border border-red-700 rounded-xl p-3">
                            <p class="font-bold text-white">Tingkat Sanksi</p>
                            <p class="text-red-50 mt-1">25: SP 1 • 50: SP 2 • 75: SP 3 (Banned &amp; Wajib Menghadap Guru BK)</p>
                        </div>
                    </div>
                </div>

                <!-- Riwayat Pelanggaran -->
                <div class="bg-white border border-blue-200 rounded-3xl overflow-hidden shadow-sm">
                    <div class="px-6 py-4 bg-blue-100 border-b border-blue-200 flex items-center justify-between">
                        <h3 class="text-base font-bold text-black">Riwayat Pelanggaran Saya</h3>
                        <span class="text-xs font-bold text-black">Total: <?= count($riwayat_pelanggaran); ?> Catatan</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-left text-xs text-black">
                            <thead class="bg-brand-900 uppercase text-white">
                                <tr>
                                    <th class="px-5 py-3.5">Tanggal</th>
                                    <th class="px-5 py-3.5">Kode Peminjaman</th>
                                    <th class="px-5 py-3.5">Jenis Pelanggaran</th>
                                    <th class="px-5 py-3.5">Keterangan</th>
                                    <th class="px-5 py-3.5 text-center">Poin</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-blue-100 bg-white">
                                <?php if (empty($riwayat_pelanggaran)): ?>
                                    <tr><td colspan="5" class="px-6 py-8 text-center text-black">Belum ada catatan pelanggaran. Pertahankan kedisiplinan Anda!</td></tr>
                                <?php else: ?>
                                    <?php foreach ($riwayat_pelanggaran as $pel): ?>
                                        <tr class="hover:bg-blue-50 transition">
                                            <td class="px-5 py-4 text-black"><?= date('d/m/Y H:i', strtotime($pel['created_at'])); ?></td>
                                            <td class="px-5 py-4 font-mono font-bold text-black"><?= htmlspecialchars($pel['kode_peminjaman'] ?: '-'); ?></td>
                                            <td class="px-5 py-4 font-bold text-black"><?= htmlspecialchars($pel['jenis_pelanggaran']); ?></td>
                                            <td class="px-5 py-4 text-black"><?= htmlspecialchars($pel['keterangan'] ?: '-'); ?></td>
                                            <td class="px-5 py-4 text-center">
                                                <span class="px-2.5 py-1 rounded-full bg-red-100 text-red-800 border border-red-300 font-bold">+<?= (int)$pel['poin']; ?></span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </main>
    </div>

    <script src="<?= BASE_URL; ?>assets/js/table-enhancer.js" defer></script>
</body>
</html>
