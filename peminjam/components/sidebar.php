<?php
/**
 * Sidebar Navigation Component untuk Portal Peminjam
 * Sebelum include, set variable: $current_page = 'dashboard' / 'ajukan' / 'riwayat' / 'katalog' / 'kedisiplinan' / 'profil'
 */

if (!isset($current_page)) {
    $current_page = 'dashboard';
}

$sidebar_tipe = $tipe_peminjam ?? null;
$sidebar_poin = $poin_siswa ?? null;
$sidebar_denda_count = isset($denda_belum_lunas) ? count($denda_belum_lunas) : null;

if (isset($pdo) && isset($_SESSION['user_id']) && ($sidebar_tipe === null || $sidebar_poin === null)) {
    try {
        $st_sb = $pdo->prepare("SELECT tipe_peminjam, poin_pelanggaran FROM users WHERE id_user = :uid LIMIT 1");
        $st_sb->execute(['uid' => $_SESSION['user_id']]);
        $row_sb = $st_sb->fetch();
        if ($row_sb) {
            $sidebar_tipe = $row_sb['tipe_peminjam'] ?? 'siswa';
            $sidebar_poin = (int)($row_sb['poin_pelanggaran'] ?? 0);
        }
    } catch (PDOException $e) {
        $sidebar_tipe = $sidebar_tipe ?? 'siswa';
        $sidebar_poin = $sidebar_poin ?? 0;
    }
}
$sidebar_tipe = $sidebar_tipe ?? 'siswa';
$sidebar_poin = (int)($sidebar_poin ?? 0);
?>
<!-- Sidebar Navigation (Desktop) -->
<aside class="w-64 p-4 space-y-1.5 hidden md:flex md:flex-col border-r border-blue-300 shrink-0 shadow-sm md:sticky md:top-[69px] md:h-[calc(100vh-69px)] md:overflow-y-auto md:self-start" style="background:linear-gradient(180deg,#dbeafe 0%,#eff6ff 55%,#bfdbfe 100%);">
    <div class="text-[10px] font-bold text-black uppercase tracking-wider px-3 pt-1 pb-1.5 border-b border-blue-300/70 mb-2">Menu Peminjam</div>

    <a href="dashboard.php" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl <?= ($current_page === 'dashboard') ? 'bg-gradient-to-r from-brand-900 to-brand-700 text-white font-semibold shadow-md' : 'text-black hover:bg-blue-200/80 font-medium'; ?> text-sm transition">
        <svg class="w-4 h-4 <?= ($current_page === 'dashboard') ? 'text-white' : 'text-black'; ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 00-1-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path></svg>
        Dashboard
    </a>

    <a href="ajukan.php" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl <?= ($current_page === 'ajukan') ? 'bg-gradient-to-r from-brand-900 to-brand-700 text-white font-semibold shadow-md' : 'text-black hover:bg-blue-200/80 font-medium'; ?> text-sm transition">
        <svg class="w-4 h-4 <?= ($current_page === 'ajukan') ? 'text-white' : 'text-black'; ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
        Ajukan Peminjaman
    </a>

    <a href="riwayat.php" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl <?= ($current_page === 'riwayat') ? 'bg-gradient-to-r from-brand-900 to-brand-700 text-white font-semibold shadow-md' : 'text-black hover:bg-blue-200/80 font-medium'; ?> text-sm transition">
        <svg class="w-4 h-4 <?= ($current_page === 'riwayat') ? 'text-white' : 'text-black'; ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path></svg>
        Riwayat Peminjaman
    </a>

    <a href="katalog.php" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl <?= ($current_page === 'katalog') ? 'bg-gradient-to-r from-brand-900 to-brand-700 text-white font-semibold shadow-md' : 'text-black hover:bg-blue-200/80 font-medium'; ?> text-sm transition">
        <svg class="w-4 h-4 <?= ($current_page === 'katalog') ? 'text-white' : 'text-black'; ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
        Katalog Barang
    </a>

    <div class="text-[10px] font-bold text-black uppercase tracking-wider px-3 pt-5 pb-1.5 border-b border-blue-300/70 mb-2">Pengaturan Akun</div>

    <?php if ($sidebar_tipe === 'siswa'): ?>
    <a href="kedisiplinan.php" class="flex items-center justify-between px-3.5 py-2.5 rounded-xl <?= ($current_page === 'kedisiplinan') ? 'bg-gradient-to-r from-brand-900 to-brand-700 text-white font-semibold shadow-md' : 'text-black hover:bg-blue-200/80 font-medium'; ?> text-sm transition">
        <div class="flex items-center gap-3">
            <svg class="w-4 h-4 <?= ($current_page === 'kedisiplinan') ? 'text-white' : 'text-black'; ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
            <span>Catatan Kedisiplinan</span>
        </div>
        <?php if ($sidebar_poin > 0): ?>
            <span class="<?= ($current_page === 'kedisiplinan') ? 'bg-white text-black' : 'bg-brand-900 text-white'; ?> text-[10px] px-2 py-0.5 rounded-full font-bold"><?= $sidebar_poin; ?></span>
        <?php endif; ?>
    </a>
    <?php endif; ?>

    <a href="profil.php" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl <?= ($current_page === 'profil') ? 'bg-gradient-to-r from-brand-900 to-brand-700 text-white font-semibold shadow-md' : 'text-black hover:bg-blue-200/80 font-medium'; ?> text-sm transition">
        <svg class="w-4 h-4 <?= ($current_page === 'profil') ? 'text-white' : 'text-black'; ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
        Profil Saya
    </a>
</aside>

<!-- Bottom Navigation (Mobile) -->
<nav class="md:hidden fixed bottom-0 left-0 right-0 z-40 border-t-2 border-blue-300 shadow-lg" style="background:linear-gradient(135deg,#0b2447 0%,#19376d 100%);">
    <div class="flex items-center gap-1.5 px-2.5 py-2 overflow-x-auto">
        <a href="dashboard.php" class="px-3 py-2 rounded-xl text-[11px] font-semibold whitespace-nowrap <?= ($current_page === 'dashboard') ? 'bg-white text-black' : 'text-white hover:bg-blue-800'; ?>">Dashboard</a>
        <a href="ajukan.php" class="px-3 py-2 rounded-xl text-[11px] font-semibold whitespace-nowrap <?= ($current_page === 'ajukan') ? 'bg-white text-black' : 'text-white hover:bg-blue-800'; ?>">Ajukan</a>
        <a href="riwayat.php" class="px-3 py-2 rounded-xl text-[11px] font-semibold whitespace-nowrap <?= ($current_page === 'riwayat') ? 'bg-white text-black' : 'text-white hover:bg-blue-800'; ?>">Riwayat</a>
        <a href="katalog.php" class="px-3 py-2 rounded-xl text-[11px] font-semibold whitespace-nowrap <?= ($current_page === 'katalog') ? 'bg-white text-black' : 'text-white hover:bg-blue-800'; ?>">Katalog</a>
        <?php if ($sidebar_tipe === 'siswa'): ?>
        <a href="kedisiplinan.php" class="px-3 py-2 rounded-xl text-[11px] font-semibold whitespace-nowrap <?= ($current_page === 'kedisiplinan') ? 'bg-white text-black' : 'text-white hover:bg-blue-800'; ?>">Kedisiplinan</a>
        <?php endif; ?>
        <a href="profil.php" class="px-3 py-2 rounded-xl text-[11px] font-semibold whitespace-nowrap <?= ($current_page === 'profil') ? 'bg-white text-black' : 'text-white hover:bg-blue-800'; ?>">Profil</a>
    </div>
</nav>
