<?php
/**
 * Sidebar Navigation Component (Reusable Include)
 * Semua halaman admin meng-include file ini agar sidebar konsisten.
 * 
 * Sebelum include, set variable: $current_page = 'dashboard' / 'kategori' / 'sarana' / dst.
 */

// Tentukan base path relatif dari file pemanggil ke folder admin
if (!isset($admin_base)) {
    $admin_base = ''; // default: sudah di folder admin (dashboard.php)
}

// Pastikan badge jumlah pending dan denda selalu tersedia di semua halaman admin
if (!isset($total_pending) && isset($pdo)) {
    try {
        $total_pending = (int)$pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status = 'Pending'")->fetchColumn();
    } catch (PDOException $e) {
        $total_pending = 0;
    }
}

if (!isset($total_denda_count) && isset($pdo)) {
    try {
        $total_denda_count = (int)$pdo->query("SELECT COUNT(*) FROM detail_peminjaman WHERE status_denda = 'Belum Lunas'")->fetchColumn();
    } catch (PDOException $e) {
        $total_denda_count = 0;
    }
}

$is_admin_role = ($_SESSION['role'] ?? '') === 'admin';
?>
<!-- Sidebar Navigation (Desktop) -->
<aside class="w-64 p-4 space-y-1.5 hidden md:flex md:flex-col border-r border-blue-300 shrink-0 shadow-sm md:sticky md:top-[69px] md:h-[calc(100vh-69px)] md:overflow-y-auto md:self-start" style="background:linear-gradient(180deg,#dbeafe 0%,#eff6ff 55%,#bfdbfe 100%);">
    <div class="text-[10px] font-bold text-black uppercase tracking-wider px-3 pt-1 pb-1.5 border-b border-blue-300/70 mb-2">Menu Utama</div>
    
    <a href="<?= $admin_base; ?>dashboard.php" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl <?= ($current_page === 'dashboard') ? 'bg-gradient-to-r from-brand-900 to-brand-700 text-white font-semibold shadow-md' : 'text-black hover:bg-blue-200/80 font-medium'; ?> text-sm transition">
        <svg class="w-4 h-4 <?= ($current_page === 'dashboard') ? 'text-white' : 'text-black'; ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 00-1-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path></svg>
        Dashboard
    </a>
    <a href="<?= $admin_base; ?>kategori/index.php" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl <?= ($current_page === 'kategori') ? 'bg-gradient-to-r from-brand-900 to-brand-700 text-white font-semibold shadow-md' : 'text-black hover:bg-blue-200/80 font-medium'; ?> text-sm transition">
        <svg class="w-4 h-4 <?= ($current_page === 'kategori') ? 'text-white' : 'text-black'; ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
        Kelola Kategori
    </a>
    <a href="<?= $admin_base; ?>sarana/index.php" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl <?= ($current_page === 'sarana') ? 'bg-gradient-to-r from-brand-900 to-brand-700 text-white font-semibold shadow-md' : 'text-black hover:bg-blue-200/80 font-medium'; ?> text-sm transition">
        <svg class="w-4 h-4 <?= ($current_page === 'sarana') ? 'text-white' : 'text-black'; ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
        Kelola Sarana RPS
    </a>
    <?php if ($is_admin_role): ?>
    <a href="<?= $admin_base; ?>users/index.php" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl <?= ($current_page === 'users') ? 'bg-gradient-to-r from-brand-900 to-brand-700 text-white font-semibold shadow-md' : 'text-black hover:bg-blue-200/80 font-medium'; ?> text-sm transition">
        <svg class="w-4 h-4 <?= ($current_page === 'users') ? 'text-white' : 'text-black'; ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
        Kelola Pengguna
    </a>
    <?php endif; ?>

    <div class="text-[10px] font-bold text-black uppercase tracking-wider px-3 pt-5 pb-1.5 border-b border-blue-300/70 mb-2">Transaksi</div>
    <a href="<?= $admin_base; ?>peminjaman/index.php" class="flex items-center justify-between px-3.5 py-2.5 rounded-xl <?= ($current_page === 'peminjaman') ? 'bg-gradient-to-r from-brand-900 to-brand-700 text-white font-semibold shadow-md' : 'text-black hover:bg-blue-200/80 font-medium'; ?> text-sm transition">
        <div class="flex items-center gap-3">
            <svg class="w-4 h-4 <?= ($current_page === 'peminjaman') ? 'text-white' : 'text-black'; ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            <span>Persetujuan Pinjam</span>
        </div>
        <?php if (isset($total_pending) && $total_pending > 0): ?>
            <span class="<?= ($current_page === 'peminjaman') ? 'bg-amber-400 text-black' : 'bg-amber-100 text-amber-800 border border-amber-300'; ?> text-xs px-2 py-0.5 rounded-full font-bold"><?= (int)$total_pending; ?></span>
        <?php endif; ?>
    </a>
    <a href="<?= $admin_base; ?>pengembalian/index.php" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl <?= ($current_page === 'pengembalian') ? 'bg-gradient-to-r from-brand-900 to-brand-700 text-white font-semibold shadow-md' : 'text-black hover:bg-blue-200/80 font-medium'; ?> text-sm transition">
        <svg class="w-4 h-4 <?= ($current_page === 'pengembalian') ? 'text-white' : 'text-black'; ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></svg>
        Pengembalian Sarana
    </a>
    <a href="<?= $admin_base; ?>denda/index.php" class="flex items-center justify-between px-3.5 py-2.5 rounded-xl <?= ($current_page === 'denda') ? 'bg-gradient-to-r from-brand-900 to-brand-700 text-white font-semibold shadow-md' : 'text-black hover:bg-blue-200/80 font-medium'; ?> text-sm transition">
        <div class="flex items-center gap-3">
            <svg class="w-4 h-4 <?= ($current_page === 'denda') ? 'text-white' : 'text-black'; ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <span>Kelola Denda</span>
        </div>
        <?php if (isset($total_denda_count) && $total_denda_count > 0): ?>
            <span class="<?= ($current_page === 'denda') ? 'bg-white text-red-600' : 'bg-red-100 text-red-700'; ?> min-w-5 h-5 px-1.5 inline-flex items-center justify-center rounded-full text-[10px] font-bold"><?= (int)$total_denda_count; ?></span>
        <?php endif; ?>
    </a>

    <div class="text-[10px] font-bold text-black uppercase tracking-wider px-3 pt-5 pb-1.5 border-b border-blue-300/70 mb-2">Laporan &amp; Akun</div>
    <a href="<?= $admin_base; ?>laporan/index.php" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl <?= ($current_page === 'laporan') ? 'bg-gradient-to-r from-brand-900 to-brand-700 text-white font-semibold shadow-md' : 'text-black hover:bg-blue-200/80 font-medium'; ?> text-sm transition">
        <svg class="w-4 h-4 <?= ($current_page === 'laporan') ? 'text-white' : 'text-black'; ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v2h10z"></path></svg>
        Cetak Laporan
    </a>
    <a href="<?= $admin_base; ?>profil.php" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl <?= ($current_page === 'profil') ? 'bg-gradient-to-r from-brand-900 to-brand-700 text-white font-semibold shadow-md' : 'text-black hover:bg-blue-200/80 font-medium'; ?> text-sm transition">
        <svg class="w-4 h-4 <?= ($current_page === 'profil') ? 'text-white' : 'text-black'; ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
        Profil Saya
    </a>
</aside>

<!-- Bottom Navigation (Mobile) -->
<nav class="md:hidden fixed bottom-0 left-0 right-0 z-40 border-t-2 border-blue-300 shadow-lg no-print" style="background:linear-gradient(135deg,#0b2447 0%,#19376d 100%);">
    <div class="flex items-center gap-1.5 px-2.5 py-2 overflow-x-auto">
        <a href="<?= $admin_base; ?>dashboard.php" class="px-3 py-2 rounded-xl text-[11px] font-semibold whitespace-nowrap <?= ($current_page === 'dashboard') ? 'bg-white text-black' : 'text-white hover:bg-blue-800'; ?>">Dashboard</a>
        <a href="<?= $admin_base; ?>peminjaman/index.php" class="px-3 py-2 rounded-xl text-[11px] font-semibold whitespace-nowrap inline-flex items-center gap-1.5 <?= ($current_page === 'peminjaman') ? 'bg-white text-black' : 'text-white hover:bg-blue-800'; ?>">
            Pinjam
            <?php if (isset($total_pending) && $total_pending > 0): ?>
                <span class="<?= ($current_page === 'peminjaman') ? 'bg-amber-500 text-white' : 'bg-amber-400 text-black'; ?> text-[10px] px-1.5 py-0.5 rounded-full font-bold"><?= (int)$total_pending; ?></span>
            <?php endif; ?>
        </a>
        <a href="<?= $admin_base; ?>pengembalian/index.php" class="px-3 py-2 rounded-xl text-[11px] font-semibold whitespace-nowrap <?= ($current_page === 'pengembalian') ? 'bg-white text-black' : 'text-white hover:bg-blue-800'; ?>">Kembali</a>
        <a href="<?= $admin_base; ?>denda/index.php" class="px-3 py-2 rounded-xl text-[11px] font-semibold whitespace-nowrap inline-flex items-center gap-1.5 <?= ($current_page === 'denda') ? 'bg-white text-black' : 'text-white hover:bg-blue-800'; ?>">
            Denda
            <?php if (isset($total_denda_count) && $total_denda_count > 0): ?>
                <span class="<?= ($current_page === 'denda') ? 'bg-red-600 text-white' : 'bg-red-100 text-red-700'; ?> text-[10px] px-1.5 py-0.5 rounded-full font-bold"><?= (int)$total_denda_count; ?></span>
            <?php endif; ?>
        </a>
        <a href="<?= $admin_base; ?>sarana/index.php" class="px-3 py-2 rounded-xl text-[11px] font-semibold whitespace-nowrap <?= ($current_page === 'sarana') ? 'bg-white text-black' : 'text-white hover:bg-blue-800'; ?>">Sarana</a>
        <a href="<?= $admin_base; ?>kategori/index.php" class="px-3 py-2 rounded-xl text-[11px] font-semibold whitespace-nowrap <?= ($current_page === 'kategori') ? 'bg-white text-black' : 'text-white hover:bg-blue-800'; ?>">Kategori</a>
        <?php if ($is_admin_role): ?>
        <a href="<?= $admin_base; ?>users/index.php" class="px-3 py-2 rounded-xl text-[11px] font-semibold whitespace-nowrap <?= ($current_page === 'users') ? 'bg-white text-black' : 'text-white hover:bg-blue-800'; ?>">Users</a>
        <?php endif; ?>
        <a href="<?= $admin_base; ?>laporan/index.php" class="px-3 py-2 rounded-xl text-[11px] font-semibold whitespace-nowrap <?= ($current_page === 'laporan') ? 'bg-white text-black' : 'text-white hover:bg-blue-800'; ?>">Laporan</a>
        <a href="<?= $admin_base; ?>profil.php" class="px-3 py-2 rounded-xl text-[11px] font-semibold whitespace-nowrap inline-flex items-center gap-1 <?= ($current_page === 'profil') ? 'bg-white text-black' : 'text-white hover:bg-blue-800'; ?>">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            Profil
        </a>
    </div>
</nav>
