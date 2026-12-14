<?php
/**
 * Dashboard Peminjam (Siswa / Guru)
 * Sistem Informasi Peminjaman Sarana dan Lab Komputer
 */

require_once __DIR__ . '/../config/koneksi.php';

// Proteksi Hak Akses (Hanya Peminjam)
check_role(['peminjam']);

$user_id = (int)$_SESSION['user_id'];

try {
    // Ringkasan Total Peminjaman
    $stmt_cnt = $pdo->prepare("SELECT COUNT(*) FROM peminjaman WHERE id_user = :user_id");
    $stmt_cnt->execute(['user_id' => $user_id]);
    $total_peminjaman = (int)$stmt_cnt->fetchColumn();

    // Ambil Data Profil User Terbaru
    $stmt_user = $pdo->prepare("SELECT status_akun, nama, email, identitas, tipe_peminjam, poin_pelanggaran, status_sp FROM users WHERE id_user = :user_id");
    $stmt_user->execute(['user_id' => $user_id]);
    $user_profile = $stmt_user->fetch();
    $status_akun   = $user_profile['status_akun'] ?? 'aktif';
    $tipe_peminjam = $user_profile['tipe_peminjam'] ?? 'siswa';
    $poin_siswa    = (int)($user_profile['poin_pelanggaran'] ?? 0);
    $status_sp     = $user_profile['status_sp'] ?? 'Aman';
    $is_banned     = ($status_akun === 'banned') || ($tipe_peminjam === 'siswa' && ($status_sp === 'SP 3' || $poin_siswa >= 75));

    // Ambil Riwayat Pelanggaran Khusus Siswa
    $riwayat_pelanggaran = [];
    if ($tipe_peminjam === 'siswa') {
        $stmt_pel = $pdo->prepare("
            SELECT rp.*, p.kode_peminjaman
            FROM riwayat_pelanggaran rp
            LEFT JOIN peminjaman p ON rp.id_peminjaman = p.id_peminjaman
            WHERE rp.id_user = :uid
            ORDER BY rp.created_at DESC
        ");
        $stmt_pel->execute(['uid' => $user_id]);
        $riwayat_pelanggaran = $stmt_pel->fetchAll();
    }

    // Ambil Peminjaman yang Sedang Dipinjam & Sudah Jatuh Tempo / Terlambat (tgl_selesai <= hari ini)
    $stmt_jt = $pdo->prepare("
        SELECT p.id_peminjaman, p.kode_peminjaman, p.tgl_mulai, p.tgl_selesai,
               COUNT(d.id_detail) AS total_item,
               DATEDIFF(CURDATE(), p.tgl_selesai) AS hari_terlambat
        FROM peminjaman p
        LEFT JOIN detail_peminjaman d ON p.id_peminjaman = d.id_peminjaman
        WHERE p.id_user = :user_id
          AND p.status = 'Dipinjam'
          AND p.tgl_selesai <= CURDATE()
        GROUP BY p.id_peminjaman
        ORDER BY p.tgl_selesai ASC
    ");
    $stmt_jt->execute(['user_id' => $user_id]);
    $jatuh_tempo_list = $stmt_jt->fetchAll();

    // Ambil Denda yang Belum Lunas milik user ini
    $stmt_denda = $pdo->prepare("
        SELECT d.id_detail, d.denda, d.kondisi_kembali, d.status_penggantian_fisik, s.nama_sarana, s.kode_sarana,
               (SELECT COUNT(*) FROM pembayaran_denda pb WHERE pb.id_detail = d.id_detail AND pb.status_verifikasi IN ('Menunggu','Diverifikasi')) as ada_pengajuan,
               (SELECT pb.status_verifikasi FROM pembayaran_denda pb WHERE pb.id_detail = d.id_detail ORDER BY pb.id_pembayaran DESC LIMIT 1) as status_pengajuan
        FROM detail_peminjaman d
        JOIN peminjaman p ON d.id_peminjaman = p.id_peminjaman
        JOIN sarana_lab s ON d.id_sarana = s.id_sarana
        WHERE p.id_user = :user_id AND d.status_denda = 'Belum Lunas'
    ");
    $stmt_denda->execute(['user_id' => $user_id]);
    $denda_belum_lunas = $stmt_denda->fetchAll();

    // Cek apakah ada barang hilang yang wajib diganti fisik
    $stmt_ganti_fisik = $pdo->prepare("
        SELECT d.id_detail, s.nama_sarana, s.kode_sarana, p.kode_peminjaman
        FROM detail_peminjaman d
        JOIN peminjaman p ON d.id_peminjaman = p.id_peminjaman
        JOIN sarana_lab s ON d.id_sarana = s.id_sarana
        WHERE p.id_user = :user_id AND d.status_penggantian_fisik = 'Wajib Mengganti'
    ");
    $stmt_ganti_fisik->execute(['user_id' => $user_id]);
    $barang_hilang_list = $stmt_ganti_fisik->fetchAll();

    $total_denda_amount = 0;
    foreach ($denda_belum_lunas as $d) {
        $total_denda_amount += (float)$d['denda'];
    }

    // Kontak Resmi Admin / Petugas Lab untuk Pembayaran Denda
    $admin_contact = [
        'nama'    => 'Petugas Pengelola Lab Komputer',
        'wa_raw'  => '6287709280434',
        'no_telp' => '0877-0928-0434',
        'jam'     => 'Senin - Jumat, 08:00 - 15:30 WIB',
        'lokasi'  => 'Ruang Teknisi Lab Komputer Lt. 2'
    ];

    // Ambil daftar ringkas peminjaman aktif dan terakhir
    $stmt_riwayat_ringkas = $pdo->prepare("
        SELECT p.id_peminjaman, p.kode_peminjaman, p.tgl_selesai, p.status,
               GROUP_CONCAT(DISTINCT s.nama_sarana SEPARATOR ', ') AS daftar_barang
        FROM peminjaman p
        LEFT JOIN detail_peminjaman d ON p.id_peminjaman = d.id_peminjaman
        LEFT JOIN sarana_lab s ON d.id_sarana = s.id_sarana
        WHERE p.id_user = :user_id
        GROUP BY p.id_peminjaman
        ORDER BY p.tgl_pengajuan DESC
        LIMIT 5
    ");
    $stmt_riwayat_ringkas->execute(['user_id' => $user_id]);
    $riwayat_ringkas = $stmt_riwayat_ringkas->fetchAll();
} catch (PDOException $e) {
    $error_msg = $e->getMessage();
    $total_peminjaman = 0;
    $jatuh_tempo_list = [];
    $denda_belum_lunas = [];
    $barang_hilang_list = [];
    $total_denda_amount = 0;
    $status_akun = 'aktif';
    $tipe_peminjam = 'siswa';
    $poin_siswa = 0;
    $status_sp = 'Aman';
    $is_banned = false;
    $riwayat_ringkas = [];
    $riwayat_pelanggaran = [];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Peminjam - RPS</title>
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

    <!-- Topbar -->
    <nav class="border-b-2 border-blue-300 px-4 sm:px-6 py-3.5 flex items-center justify-between sticky top-0 z-30 shadow-lg" style="background:linear-gradient(135deg,#0b2447 0%,#19376d 55%,#1d4ed8 100%);">
        <div class="flex items-center gap-3 min-w-0">
            <div class="w-11 h-11 rounded-2xl bg-white flex items-center justify-center shadow-md ring-2 ring-blue-300 shrink-0">
                <img src="<?= BASE_URL; ?>assets/img/logo_smk.jpg" alt="Logo SMK" class="w-8 h-8 object-contain rounded-xl">
            </div>
            <div class="min-w-0">
                <h1 class="text-sm sm:text-base font-bold text-white leading-tight truncate">Portal Peminjam RPS</h1>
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

    <!-- Content Wrapper dengan Sidebar -->
    <div class="flex flex-1">
        <?php $current_page = 'dashboard'; include __DIR__ . '/components/sidebar.php'; ?>

        <!-- Main Container -->
        <main class="flex-1 p-4 sm:p-6 md:p-8 space-y-6 pb-24 md:pb-8 relative" style="z-index:1;">

            <!-- Flash Messages -->
            <?php if (isset($_SESSION['success'])): ?>
                <div class="p-4 bg-emerald-50 border-2 border-emerald-400 text-emerald-900 rounded-2xl text-sm flex items-center gap-3 shadow-sm">
                    <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                    <?= htmlspecialchars($_SESSION['success']); ?>
                </div>
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>

            <?php if (isset($_SESSION['warning'])): ?>
                <div class="p-4 bg-amber-50 border-2 border-amber-400 text-amber-900 rounded-2xl text-sm flex items-center gap-3 shadow-sm">
                    <svg class="w-5 h-5 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <?= htmlspecialchars($_SESSION['warning']); ?>
                </div>
                <?php unset($_SESSION['warning']); ?>
            <?php endif; ?>

            <?php if (isset($_SESSION['error'])): ?>
                <div class="p-4 bg-red-600 border-2 border-red-700 text-white rounded-2xl text-sm flex items-center gap-3 shadow-sm">
                    <svg class="w-5 h-5 text-white shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <?= htmlspecialchars($_SESSION['error']); ?>
                </div>
                <?php unset($_SESSION['error']); ?>
            <?php endif; ?>

            <!-- Banner Sambutan Peminjam -->
            <div class="bg-gradient-to-r from-brand-900 via-brand-800 to-brand-700 border border-brand-700 rounded-3xl p-5 sm:p-6 shadow-glow text-white flex items-center gap-4">
                <div class="w-12 h-12 rounded-2xl bg-white/15 border border-white/30 flex items-center justify-center shrink-0">
                    <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v4M19 3v4M3 9h18M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                </div>
                <div class="min-w-0">
                    <p class="text-xs font-semibold text-blue-100">Selamat datang kembali, <?= htmlspecialchars($_SESSION['nama'] ?? 'Peminjam'); ?></p>
                    <h2 class="text-base sm:text-xl font-extrabold text-white mt-1">Pinjam sarana sesuai kebutuhan melalui RPS dengan aman dan tepat waktu.</h2>
                </div>
            </div>

            <!-- Banner Pengingat Jatuh Tempo Pengembalian -->
            <?php if (!empty($jatuh_tempo_list)): ?>
                <div class="bg-brand-900 border-2 border-brand-950 text-white rounded-3xl p-5 shadow-glow space-y-3">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-blue-400/40 pb-3">
                        <div class="flex items-center gap-2.5">
                            <span class="w-2.5 h-2.5 rounded-full bg-white animate-pulse shrink-0"></span>
                            <h3 class="font-extrabold text-white text-sm sm:text-base">Pengingat Jatuh Tempo Pengembalian Barang</h3>
                        </div>
                        <span class="px-3 py-1 rounded-full bg-white text-black text-[11px] font-bold w-fit">
                            <?= count($jatuh_tempo_list); ?> Peminjaman Perlu Segera Dikembalikan
                        </span>
                    </div>
                    <div class="space-y-2">
                        <?php foreach ($jatuh_tempo_list as $jt): ?>
                            <?php $hari_telat = (int)$jt['hari_terlambat']; ?>
                            <div class="bg-white text-black rounded-2xl p-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div>
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="font-mono font-bold text-xs text-black"><?= htmlspecialchars($jt['kode_peminjaman']); ?></span>
                                        <?php if ($hari_telat > 0): ?>
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-red-600 text-white">Terlambat <?= $hari_telat; ?> Hari</span>
                                        <?php else: ?>
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-300">Jatuh Tempo Hari Ini</span>
                                        <?php endif; ?>
                                    </div>
                                    <p class="text-xs text-black mt-1">
                                        Batas Kembali: <strong><?= date('d/m/Y', strtotime($jt['tgl_selesai'])); ?></strong> • <?= (int)$jt['total_item']; ?> item
                                        <?php if ($tipe_peminjam === 'siswa' && $hari_telat > 0): ?>
                                            • Estimasi denda keterlambatan: <strong class="text-red-700"><?= format_rupiah($hari_telat * 5000); ?></strong> (+10 poin SP saat dikembalikan)
                                        <?php endif; ?>
                                    </p>
                                </div>
                                <a href="detail.php?id=<?= (int)$jt['id_peminjaman']; ?>" class="px-3.5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold text-center shrink-0 transition">
                                    Lihat Detail
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Pemberitahuan Khusus Akun Banned (SP 3 / Poin >= 75) -->
            <?php if ($is_banned): ?>
                <div class="p-5 bg-red-600 border-2 border-red-700 text-white rounded-3xl shadow-glow space-y-2">
                    <div class="flex items-center gap-3 flex-wrap">
                        <span class="px-3 py-1 rounded-full bg-white text-red-700 text-xs font-extrabold uppercase tracking-wider">Akun Banned • SP 3</span>
                        <span class="text-xs font-bold text-red-100"><?= $poin_siswa; ?> / 75 Poin Pelanggaran</span>
                    </div>
                    <p class="text-sm font-bold text-white">
                        Akun Anda dibanned karena mencapai status SP 3 (≥ 75 poin pelanggaran). Fitur peminjaman sarana lab terkunci.
                    </p>
                    <p class="text-xs text-red-50 leading-relaxed">
                        Anda <strong>WAJIB menghadap Guru BK</strong> untuk pembinaan kedisiplinan. Akun hanya dapat dipulihkan oleh Admin setelah proses pembinaan bersama Guru BK selesai.
                    </p>
                </div>
            <?php endif; ?>

            <!-- Grid Top: Informasi Peminjam & Button Ajukan Peminjaman -->
            <div class="flex flex-col md:flex-row justify-between items-start md:items-center bg-white border border-blue-200 p-5 sm:p-6 rounded-3xl gap-4 shadow-glow">
                <div>
                    <div class="flex items-center gap-2 mb-2 flex-wrap">
                        <span class="text-[10px] font-bold text-black uppercase tracking-wider">Informasi Akun</span>
                        <?php if ($tipe_peminjam === 'guru'): ?>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-sky-100 text-sky-800 border border-sky-300 inline-flex items-center gap-1">Guru</span>
                        <?php else: ?>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-800 border border-blue-300 inline-flex items-center gap-1">Siswa</span>
                        <?php endif; ?>

                        <?php if ($is_banned): ?>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-red-600 text-white border border-red-700">
                                <span class="w-2 h-2 rounded-full bg-white animate-pulse"></span> Banned (SP 3 • Wajib Guru BK)
                            </span>
                        <?php elseif ($status_akun === 'suspended' || !empty($denda_belum_lunas) || !empty($barang_hilang_list)): ?>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-300">
                                <span class="w-2 h-2 rounded-full bg-amber-600 animate-pulse"></span> Ditangguhkan (Suspended)
                            </span>
                        <?php else: ?>
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-300">
                                <span class="w-2 h-2 rounded-full bg-emerald-600"></span> Aktif
                            </span>
                        <?php endif; ?>
                    </div>
                    <h2 class="text-xl sm:text-2xl font-extrabold text-black"><?= htmlspecialchars($_SESSION['nama']); ?></h2>
                    <p class="text-xs text-black mt-1"><?= $tipe_peminjam === 'guru' ? 'NIP / NUPTK' : 'NISN'; ?>: <span class="font-mono text-black font-semibold"><?= htmlspecialchars($_SESSION['identitas']); ?></span> | Email: <?= htmlspecialchars($_SESSION['email']); ?></p>
                    <div class="mt-2">
                        <a href="profil.php" class="inline-flex items-center gap-1.5 text-xs font-bold text-blue-700 underline hover:text-blue-900">
                            <svg class="w-3.5 h-3.5 text-blue-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            Edit Data Diri &amp; Ganti Password
                        </a>
                    </div>
                </div>

                <?php if ($is_banned): ?>
                    <div class="flex flex-col items-start md:items-end gap-1">
                        <button type="button" disabled class="bg-red-600 text-white font-semibold px-5 py-3 rounded-2xl cursor-not-allowed inline-flex items-center gap-2 border border-red-700">
                            <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                            Akun Dibanned (SP 3)
                        </button>
                        <span class="text-[11px] text-red-700 font-semibold">Poin ≥ 75 (SP 3): wajib menghadap Guru BK untuk pemulihan</span>
                    </div>
                <?php elseif ($status_akun === 'suspended' || !empty($denda_belum_lunas) || !empty($barang_hilang_list)): ?>
                    <div class="flex flex-col items-start md:items-end gap-1">
                        <button type="button" disabled class="bg-amber-100 text-amber-900 font-semibold px-5 py-3 rounded-2xl cursor-not-allowed inline-flex items-center gap-2 border border-amber-300">
                            <svg class="w-5 h-5 text-amber-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                            Peminjaman Baru Terkunci
                        </button>
                        <span class="text-[11px] text-amber-800 font-medium">Selesaikan kewajiban denda / penggantian fisik</span>
                    </div>
                <?php else: ?>
                    <a href="ajukan.php" class="bg-gradient-to-r from-brand-900 via-brand-800 to-brand-700 hover:from-brand-950 hover:to-brand-800 text-white font-semibold px-5 py-3 rounded-2xl shadow-md transition duration-150 inline-flex items-center gap-2">
                        <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                        Ajukan Peminjaman
                    </a>
                <?php endif; ?>
            </div>

            <?php if ($tipe_peminjam === 'siswa'): ?>
                <?php
                    $persen_poin = min(100, (int)round(($poin_siswa / 75) * 100));
                    $bar_color = $is_banned ? 'bg-red-600' : ($poin_siswa >= 25 ? 'bg-amber-500' : 'bg-emerald-500');
                    $poin_pill = $is_banned ? 'bg-red-600 text-white' : ($poin_siswa >= 25 ? 'bg-amber-100 text-amber-800 border border-amber-300' : 'bg-emerald-100 text-emerald-800 border border-emerald-300');
                ?>
                <div class="bg-white border border-blue-300 rounded-3xl p-5 shadow-sm space-y-3">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-bold text-black">Pemberitahuan Aturan Poin SP &amp; Sanksi Guru BK</h3>
                            <p class="text-xs text-black mt-0.5">
                                SP 1 (25 poin) • SP 2 (50 poin) • <strong class="text-red-700">SP 3 = BANNED &amp; Wajib Menghadap Guru BK (75 poin)</strong>
                            </p>
                        </div>
                        <span class="px-3 py-1 rounded-full text-xs font-bold <?= $poin_pill; ?> w-fit">
                            Poin Anda: <?= $poin_siswa; ?> / 75
                        </span>
                    </div>
                    <div class="w-full h-3 bg-blue-100 rounded-full overflow-hidden border border-blue-200">
                        <div class="h-full <?= $bar_color; ?>" style="width: <?= $persen_poin; ?>%;"></div>
                    </div>
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <p class="text-xs text-black">
                            Jika poin pelanggaran mencapai <strong>75 poin (SP 3)</strong>, akun otomatis <strong>dibanned</strong> dan siswa <strong>wajib menghadap Guru BK</strong> untuk pembinaan serta pemulihan akun.
                        </p>
                        <a href="kedisiplinan.php" class="text-xs font-bold text-blue-700 underline shrink-0">Lihat Catatan Kedisiplinan →</a>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Ringkasan Statistik Peminjam -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                <a href="riwayat.php" class="relative bg-white p-5 rounded-2xl transition border border-blue-200 hover:border-brand-500 hover:-translate-y-1 hover:shadow-lg shadow-sm block group">
                    <div class="absolute right-4 top-4 w-10 h-10 rounded-xl bg-blue-100 text-brand-700 flex items-center justify-center group-hover:bg-brand-600 group-hover:text-white transition">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                    </div>
                    <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider pr-12">Total Peminjaman</p>
                    <p class="text-4xl font-extrabold text-brand-950 mt-3"><?= $total_peminjaman; ?></p>
                    <p class="text-xs text-brand-700 mt-2 font-semibold group-hover:underline">Lihat Riwayat Peminjaman →</p>
                </a>

                <?php
                    $denda_card_href = 'riwayat.php';
                    if (count($denda_belum_lunas) === 1) {
                        $denda_card_href = 'bayar_denda.php?id=' . (int)$denda_belum_lunas[0]['id_detail'];
                    } elseif (count($denda_belum_lunas) > 1) {
                        $denda_card_href = '#tunggakan-denda';
                    }
                ?>
                <a href="<?= $denda_card_href; ?>" class="relative bg-blue-50 p-5 rounded-2xl transition border <?= $total_denda_amount > 0 ? 'border-red-200 hover:border-red-400' : 'border-emerald-200 hover:border-emerald-400'; ?> hover:-translate-y-1 hover:shadow-lg shadow-sm block group">
                    <div class="absolute right-4 top-4 w-10 h-10 rounded-xl <?= $total_denda_amount > 0 ? 'bg-red-100 text-red-600' : 'bg-emerald-100 text-emerald-600'; ?> flex items-center justify-center transition">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <p class="text-[10px] font-bold <?= $total_denda_amount > 0 ? 'text-red-600' : 'text-emerald-700'; ?> uppercase tracking-wider pr-12">Denda Belum Lunas</p>
                    <p class="text-2xl sm:text-3xl font-extrabold <?= $total_denda_amount > 0 ? 'text-red-700' : 'text-emerald-700'; ?> mt-3"><?= format_rupiah($total_denda_amount); ?></p>
                    <p class="text-xs mt-2 font-bold <?= $total_denda_amount > 0 ? 'text-red-600' : 'text-emerald-600'; ?>"><?= $total_denda_amount > 0 ? 'Segera selesaikan' : 'Bebas denda / Aman'; ?></p>
                </a>

                <a href="<?= $tipe_peminjam === 'siswa' ? 'kedisiplinan.php' : 'katalog.php'; ?>" class="relative bg-brand-900 p-5 rounded-2xl transition border border-brand-950 hover:-translate-y-1 hover:shadow-lg shadow-sm text-white block group">
                    <div class="absolute right-4 top-4 w-10 h-10 rounded-xl bg-white/15 text-white flex items-center justify-center border border-white/20 group-hover:bg-white group-hover:text-brand-800 transition">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    </div>
                    <p class="text-[10px] font-bold text-blue-100 uppercase tracking-wider pr-12"><?= $tipe_peminjam === 'siswa' ? 'Status Peringatan' : 'Katalog Lab'; ?></p>
                    <p class="text-xl font-extrabold text-white mt-3"><?= $tipe_peminjam === 'siswa' ? htmlspecialchars($status_sp) : 'Lihat Sarana'; ?></p>
                    <p class="text-xs text-blue-100 mt-2 group-hover:underline"><?= $tipe_peminjam === 'siswa' ? "Akumulasi: {$poin_siswa} / 75 poin →" : 'Cek stok barang tersedia →'; ?></p>
                </a>
            </div>

            <!-- Peminjaman Aktif & Terakhir -->
            <div class="bg-white border border-blue-200 rounded-3xl overflow-hidden shadow-sm">
                <div class="px-5 py-4 border-b border-blue-100 flex items-center justify-between gap-3">
                    <div>
                        <h3 class="text-base font-extrabold text-brand-950">Peminjaman Aktif &amp; Terakhir</h3>
                        <p class="text-xs text-slate-500 mt-0.5">Ringkasan transaksi peminjaman terbaru Anda</p>
                    </div>
                    <a href="riwayat.php" class="text-xs font-bold text-brand-700 hover:text-brand-900 whitespace-nowrap">Lihat Semua →</a>
                </div>

                <?php if (empty($riwayat_ringkas)): ?>
                    <div class="p-6 text-center text-sm text-slate-500">Belum ada riwayat peminjaman.</div>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-blue-50 text-slate-600 border-b border-blue-100">
                                <tr>
                                    <th class="px-5 py-3 font-bold">Nama Barang</th>
                                    <th class="px-5 py-3 font-bold">Batas Tanggal Kembali</th>
                                    <th class="px-5 py-3 font-bold text-right">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-blue-100">
                                <?php foreach ($riwayat_ringkas as $riwayat): ?>
                                    <?php
                                        $status_riwayat = $riwayat['status'] ?? 'Pending';
                                        $status_badge = match($status_riwayat) {
                                            'Pending'    => 'bg-amber-100 text-amber-800 border border-amber-300',
                                            'Disetujui'  => 'bg-sky-100 text-sky-800 border border-sky-300',
                                            'Dipinjam'   => 'bg-blue-600 text-white border border-blue-700',
                                            'Selesai'    => 'bg-emerald-100 text-emerald-800 border border-emerald-300',
                                            'Ditolak'    => 'bg-red-100 text-red-800 border border-red-300',
                                            'Dibatalkan' => 'bg-red-50 text-red-700 border border-red-200',
                                            default      => 'bg-slate-100 text-slate-600 border border-slate-200',
                                        };
                                    ?>
                                    <tr class="hover:bg-blue-50/50 transition">
                                        <td class="px-5 py-4">
                                            <a href="detail.php?id=<?= (int)$riwayat['id_peminjaman']; ?>" class="font-bold text-brand-950 hover:text-brand-700">
                                                <?= htmlspecialchars($riwayat['daftar_barang'] ?: '-'); ?>
                                            </a>
                                            <span class="block text-[10px] text-slate-400 font-mono mt-0.5"><?= htmlspecialchars($riwayat['kode_peminjaman']); ?></span>
                                        </td>
                                        <td class="px-5 py-4 font-semibold text-slate-700">
                                            <?= !empty($riwayat['tgl_selesai']) ? date('d/m/Y', strtotime($riwayat['tgl_selesai'])) : '-'; ?>
                                        </td>
                                        <td class="px-5 py-4 text-right">
                                            <span class="inline-flex px-2.5 py-1 rounded-full text-[10px] font-bold <?= $status_badge; ?>"><?= htmlspecialchars($status_riwayat); ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <?php if (!empty($denda_belum_lunas)): ?>
                <div id="tunggakan-denda" class="bg-white border-2 border-red-400 rounded-3xl overflow-hidden shadow-sm">
                    <div class="px-5 py-4 bg-red-600 border-b border-red-700 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div>
                            <h3 class="font-bold text-white flex items-center gap-2">
                                <span class="w-2 h-2 rounded-full bg-white animate-pulse"></span>
                                Tunggakan Denda
                            </h3>
                            <p class="text-xs text-red-100 mt-1">Pilih denda untuk melihat metode pembayaran dan mengunggah bukti.</p>
                        </div>
                        <a href="https://wa.me/<?= htmlspecialchars($admin_contact['wa_raw']); ?>?text=<?= urlencode('Halo Petugas Lab Komputer, saya ' . ($_SESSION['nama'] ?? 'Peminjam') . ' ingin menanyakan pembayaran denda peminjaman.'); ?>" target="_blank" rel="noopener noreferrer" class="px-4 py-2 bg-white hover:bg-red-50 text-red-700 rounded-xl text-xs font-bold inline-flex items-center justify-center gap-2 transition border border-red-200">
                            WhatsApp <?= htmlspecialchars($admin_contact['no_telp']); ?>
                        </a>
                    </div>

                    <div class="divide-y divide-blue-100 bg-white">
                        <?php foreach ($denda_belum_lunas as $denda): ?>
                            <div class="p-5 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                                <div class="min-w-0">
                                    <p class="font-bold text-black"><?= htmlspecialchars($denda['nama_sarana']); ?> <span class="text-black font-mono text-xs">(<?= htmlspecialchars($denda['kode_sarana']); ?>)</span></p>
                                    <div class="flex flex-wrap items-center gap-2 mt-1">
                                        <p class="text-xs text-black">Kondisi kembali: <?= htmlspecialchars($denda['kondisi_kembali'] ?: '-'); ?></p>
                                        <?php if (($denda['status_penggantian_fisik'] ?? '') === 'Wajib Mengganti'): ?>
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-red-100 text-red-800 border border-red-300">+ Wajib Ganti Barang Baru</span>
                                        <?php endif; ?>
                                    </div>
                                    <p class="text-lg font-extrabold text-red-700 mt-2"><?= format_rupiah($denda['denda']); ?></p>
                                </div>

                                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 shrink-0">
                                    <?php if (!empty($denda['ada_pengajuan'])): ?>
                                        <span class="px-3 py-2 rounded-xl text-xs font-bold border text-center <?= $denda['status_pengajuan'] === 'Diverifikasi' ? 'bg-emerald-100 text-emerald-800 border-emerald-300' : 'bg-amber-100 text-amber-800 border-amber-300'; ?>">
                                            <?= htmlspecialchars($denda['status_pengajuan'] ?: 'Menunggu'); ?>
                                        </span>
                                        <a href="bayar_denda.php?id=<?= (int)$denda['id_detail']; ?>" class="px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold text-center transition">
                                            Lihat Pengajuan
                                        </a>
                                    <?php else: ?>
                                        <a href="bayar_denda.php?id=<?= (int)$denda['id_detail']; ?>" class="px-5 py-3 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-md inline-flex items-center justify-center gap-2 transition">
                                            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                                            Bayar Sekarang
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($barang_hilang_list)): ?>
                <div class="bg-white border-2 border-red-400 rounded-3xl overflow-hidden shadow-sm">
                    <div class="px-5 py-4 bg-red-50 border-b border-red-200">
                        <h3 class="font-bold text-red-900 flex items-center gap-2">
                            Kewajiban Penggantian Barang Baru (Barang Hilang)
                        </h3>
                        <p class="text-xs text-red-800 mt-1">Selain melunasi denda uang, Anda wajib mengganti unit barang baru yang sama/setara ke Petugas Lab Komputer.</p>
                    </div>
                    <div class="divide-y divide-red-100 bg-white">
                        <?php foreach ($barang_hilang_list as $bh): ?>
                            <div class="p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                                <div>
                                    <p class="font-bold text-black"><?= htmlspecialchars($bh['nama_sarana']); ?> <span class="text-black font-mono text-xs">(<?= htmlspecialchars($bh['kode_sarana']); ?>)</span></p>
                                    <p class="text-xs text-black mt-1">Kode Peminjaman: <span class="font-mono font-semibold"><?= htmlspecialchars($bh['kode_peminjaman']); ?></span></p>
                                </div>
                                <span class="px-3 py-1.5 rounded-xl text-xs font-bold bg-red-600 text-white border border-red-700 w-fit">
                                    Wajib Ganti Unit Baru
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Riwayat Pelanggaran & Poin Kedisiplinan (Khusus Siswa) -->
            <?php if ($tipe_peminjam === 'siswa'): ?>
                <div class="bg-white border border-blue-200 rounded-3xl overflow-hidden shadow-sm">
                    <div class="px-5 py-4 bg-blue-50 border-b border-blue-200 flex items-center justify-between gap-3">
                        <div>
                            <h3 class="text-base font-extrabold text-brand-950">Riwayat Pelanggaran &amp; Poin Kedisiplinan</h3>
                            <p class="text-xs text-slate-600 mt-0.5">Catatan keterlambatan, kerusakan, atau kehilangan sarana lab</p>
                        </div>
                        <a href="kedisiplinan.php" class="text-xs font-bold text-blue-700 hover:text-blue-900 whitespace-nowrap">Lihat Lengkap →</a>
                    </div>

                    <?php if (empty($riwayat_pelanggaran)): ?>
                        <div class="p-6 text-center text-sm text-emerald-700 bg-emerald-50/40 font-medium">
                            Belum ada catatan pelanggaran. Pertahankan kedisiplinan Anda!
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs text-black">
                                <thead class="bg-brand-900 uppercase text-white">
                                    <tr>
                                        <th class="px-5 py-3">Tanggal</th>
                                        <th class="px-5 py-3">Kode Transaksi</th>
                                        <th class="px-5 py-3">Jenis Pelanggaran</th>
                                        <th class="px-5 py-3 text-center">Poin</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-blue-100 bg-white">
                                    <?php foreach ($riwayat_pelanggaran as $pel): ?>
                                        <tr class="hover:bg-blue-50/50 transition">
                                            <td class="px-5 py-3.5 text-black whitespace-nowrap"><?= date('d/m/Y H:i', strtotime($pel['created_at'])); ?></td>
                                            <td class="px-5 py-3.5 font-mono font-bold text-black whitespace-nowrap"><?= htmlspecialchars($pel['kode_peminjaman'] ?: '-'); ?></td>
                                            <td class="px-5 py-3.5 font-semibold text-black">
                                                <?= htmlspecialchars($pel['jenis_pelanggaran']); ?>
                                                <?php if (!empty($pel['keterangan'])): ?>
                                                    <span class="block text-[11px] font-normal text-slate-500 mt-0.5"><?= htmlspecialchars($pel['keterangan']); ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="px-5 py-3.5 text-center">
                                                <span class="px-2.5 py-1 rounded-full bg-red-100 text-red-800 border border-red-300 font-bold">+<?= (int)$pel['poin']; ?></span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </main>
    </div>

    <script src="<?= BASE_URL; ?>assets/js/table-enhancer.js" defer></script>
</body>
</html>
