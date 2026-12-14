<?php
/**
 * Kelola & Pelunasan Denda
 * Admin & Petugas Panel - Dengan verifikasi pembayaran transfer
 */

require_once __DIR__ . '/../../config/koneksi.php';
check_role(['admin', 'petugas']);

// ── Process POST ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('index.php');
    $action = $_POST['action'] ?? '';

    // Verifikasi / Tolak pembayaran yang diupload peminjam
    if ($action === 'verifikasi' || $action === 'tolak') {
        $id_pembayaran  = (int)($_POST['id_pembayaran'] ?? 0);
        $catatan_admin  = sanitize($_POST['catatan_admin'] ?? '');

        if ($id_pembayaran > 0) {
            try {
                $pdo->beginTransaction();

                // Ambil id_detail dari pembayaran dengan lock
                $pay = $pdo->prepare("SELECT pb.*, d.id_peminjaman FROM pembayaran_denda pb JOIN detail_peminjaman d ON pb.id_detail = d.id_detail WHERE pb.id_pembayaran = :id FOR UPDATE");
                $pay->execute(['id' => $id_pembayaran]);
                $pay_data = $pay->fetch();

                if ($pay_data && $pay_data['status_verifikasi'] === 'Menunggu') {
                    if ($action === 'verifikasi') {
                        // Tandai pembayaran terverifikasi
                        $pdo->prepare("UPDATE pembayaran_denda SET status_verifikasi = 'Diverifikasi', catatan_admin = :cat, tgl_verifikasi = NOW() WHERE id_pembayaran = :id")
                            ->execute(['cat' => $catatan_admin ?: null, 'id' => $id_pembayaran]);

                        // Lunasin denda
                        $pdo->prepare("UPDATE detail_peminjaman SET status_denda = 'Lunas' WHERE id_detail = :id")
                            ->execute(['id' => $pay_data['id_detail']]);

                        // Cek apakah user masih punya denda belum lunas
                        $uid_stmt = $pdo->prepare("SELECT p.id_user FROM peminjaman p JOIN detail_peminjaman d ON d.id_peminjaman = p.id_peminjaman WHERE d.id_detail = :id");
                        $uid_stmt->execute(['id' => $pay_data['id_detail']]);
                        $uid_row = $uid_stmt->fetch();

                        if ($uid_row) {
                            $cek = $pdo->prepare("SELECT COUNT(*) FROM detail_peminjaman d JOIN peminjaman p ON d.id_peminjaman = p.id_peminjaman WHERE p.id_user = :uid AND (d.status_denda = 'Belum Lunas' OR d.status_penggantian_fisik = 'Wajib Mengganti')");
                            $cek->execute(['uid' => $uid_row['id_user']]);
                            if ($cek->fetchColumn() == 0) {
                                $pdo->prepare("UPDATE users SET status_akun = 'aktif' WHERE id_user = :uid AND status_akun != 'banned' AND status_sp != 'SP 3' AND poin_pelanggaran < 75")
                                    ->execute(['uid' => $uid_row['id_user']]);
                            }
                        }
                        set_flash('success', 'Pembayaran diverifikasi! Denda telah lunas (akun otomatis aktif kembali kecuali berstatus SP 3 / Banned).');
                    } else {
                        // Tolak pembayaran
                        $pdo->prepare("UPDATE pembayaran_denda SET status_verifikasi = 'Ditolak', catatan_admin = :cat, tgl_verifikasi = NOW() WHERE id_pembayaran = :id")
                            ->execute(['cat' => $catatan_admin ?: null, 'id' => $id_pembayaran]);
                        set_flash('success', 'Pembayaran ditolak. Peminjam dapat mengajukan ulang.');
                    }
                    $pdo->commit();
                } else {
                    $pdo->rollBack();
                    set_flash('error', 'Data pembayaran tidak ditemukan atau sudah diverifikasi sebelumnya.');
                }
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                set_flash('error', 'Gagal memproses: ' . $e->getMessage());
            }
        }
    }

    // Konfirmasi manual oleh admin (tanpa bukti peminjam)
    if ($action === 'manual_lunas') {
        $id_detail      = (int)($_POST['id_detail'] ?? 0);
        $metode_manual  = $_POST['metode_manual'] ?? 'Tunai';
        $catatan_admin  = sanitize($_POST['catatan_admin_manual'] ?? '');

        if ($id_detail > 0) {
            try {
                $pdo->beginTransaction();

                $cek_det = $pdo->prepare("SELECT status_denda FROM detail_peminjaman WHERE id_detail = :id FOR UPDATE");
                $cek_det->execute(['id' => $id_detail]);
                $det_row = $cek_det->fetch();

                if ($det_row && $det_row['status_denda'] === 'Belum Lunas') {
                    // Insert record pembayaran manual
                    $pdo->prepare("
                        INSERT INTO pembayaran_denda (id_detail, metode_bayar, no_referensi, catatan_peminjam, status_verifikasi, catatan_admin, tgl_verifikasi)
                        VALUES (:id_detail, :metode, 'MANUAL-ADMIN', :catatan, 'Diverifikasi', :cat_admin, NOW())
                    ")->execute([
                        'id_detail' => $id_detail,
                        'metode'    => $metode_manual,
                        'catatan'   => 'Dikonfirmasi manual oleh admin/petugas.',
                        'cat_admin' => $catatan_admin ?: 'Pembayaran dikonfirmasi manual.',
                    ]);

                    $pdo->prepare("UPDATE detail_peminjaman SET status_denda = 'Lunas' WHERE id_detail = :id")
                        ->execute(['id' => $id_detail]);

                    $uid_stmt = $pdo->prepare("SELECT p.id_user FROM peminjaman p JOIN detail_peminjaman d ON d.id_peminjaman = p.id_peminjaman WHERE d.id_detail = :id");
                    $uid_stmt->execute(['id' => $id_detail]);
                    $uid_row = $uid_stmt->fetch();

                    if ($uid_row) {
                        $cek = $pdo->prepare("SELECT COUNT(*) FROM detail_peminjaman d JOIN peminjaman p ON d.id_peminjaman = p.id_peminjaman WHERE p.id_user = :uid AND (d.status_denda = 'Belum Lunas' OR d.status_penggantian_fisik = 'Wajib Mengganti')");
                        $cek->execute(['uid' => $uid_row['id_user']]);
                        if ($cek->fetchColumn() == 0) {
                            $pdo->prepare("UPDATE users SET status_akun = 'aktif' WHERE id_user = :uid AND status_akun != 'banned' AND status_sp != 'SP 3' AND poin_pelanggaran < 75")
                                ->execute(['uid' => $uid_row['id_user']]);
                        }
                    }
                    $pdo->commit();
                    set_flash('success', 'Pelunasan manual berhasil! Denda telah lunas (akun SP 3 / Banned tetap menunggu pemulihan pasca BK).');
                } else {
                    $pdo->rollBack();
                    set_flash('error', 'Tagihan denda ini sudah lunas atau tidak ditemukan.');
                }
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                set_flash('error', 'Gagal: ' . $e->getMessage());
            }
        }
    }

    header('Location: index.php');
    exit;
}

// ── Fetch Data ────────────────────────────────────────────────────────────────

// Denda belum lunas (belum ada pengajuan pembayaran aktif)
$denda_list = $pdo->query("
    SELECT d.*, p.kode_peminjaman, u.nama AS nama_peminjam, u.identitas, u.status_akun, s.nama_sarana,
           (SELECT COUNT(*) FROM pembayaran_denda pb WHERE pb.id_detail = d.id_detail AND pb.status_verifikasi = 'Menunggu') as ada_pengajuan
    FROM detail_peminjaman d
    JOIN peminjaman p ON d.id_peminjaman = p.id_peminjaman
    JOIN users u ON p.id_user = u.id_user
    JOIN sarana_lab s ON d.id_sarana = s.id_sarana
    WHERE d.status_denda = 'Belum Lunas'
    ORDER BY d.id_detail DESC
")->fetchAll();

// Pembayaran yang menunggu verifikasi
$pending_list = $pdo->query("
    SELECT pb.*, d.denda, d.kondisi_kembali, d.id_detail,
           p.kode_peminjaman, u.nama AS nama_peminjam, u.identitas, s.nama_sarana
    FROM pembayaran_denda pb
    JOIN detail_peminjaman d ON pb.id_detail = d.id_detail
    JOIN peminjaman p ON d.id_peminjaman = p.id_peminjaman
    JOIN users u ON p.id_user = u.id_user
    JOIN sarana_lab s ON d.id_sarana = s.id_sarana
    WHERE pb.status_verifikasi = 'Menunggu'
    ORDER BY pb.tgl_pembayaran ASC
")->fetchAll();

// Riwayat verifikasi (30 terbaru)
$history_list = $pdo->query("
    SELECT pb.*, d.denda, p.kode_peminjaman, u.nama AS nama_peminjam, s.nama_sarana
    FROM pembayaran_denda pb
    JOIN detail_peminjaman d ON pb.id_detail = d.id_detail
    JOIN peminjaman p ON d.id_peminjaman = p.id_peminjaman
    JOIN users u ON p.id_user = u.id_user
    JOIN sarana_lab s ON d.id_sarana = s.id_sarana
    WHERE pb.status_verifikasi IN ('Diverifikasi', 'Ditolak')
    ORDER BY pb.tgl_verifikasi DESC
    LIMIT 30
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Denda - RPS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config = { theme: { extend: { fontFamily: { sans: ['Inter','sans-serif'] }, colors: { brand: { 50: '#eff6ff', 100: '#dbeafe', 200: '#bfdbfe', 300: '#93c5fd', 400: '#60a5fa', 500: '#3b82f6', 600: '#2563eb', 700: '#1d4ed8', 800: '#1e40af', 900: '#0f294a', 950: '#0a1c36' } }, boxShadow: { glow: '0 12px 32px rgba(15,41,74,0.16)' } } } }</script>
    <style>
        .tab-btn.active { background: #0f294a; color: #ffffff; box-shadow: 0 4px 12px rgba(15,41,74,0.22); }
        .tab-btn { transition: all .2s; }
        .tab-content { display: none; }
        .tab-content.active { display: block; }
    </style>
</head>
<body class="min-h-screen flex flex-col font-sans text-black" style="background:linear-gradient(180deg,#ffffff 0%,#eff6ff 55%,#dbeafe 100%);">

    <!-- Topbar -->
    <nav class="border-b-2 border-blue-300 px-4 sm:px-6 py-3.5 flex items-center justify-between sticky top-0 z-30 shadow-lg" style="background:linear-gradient(135deg,#0b2447 0%,#19376d 55%,#1d4ed8 100%);">
        <div class="flex items-center gap-3 min-w-0">
            <div class="w-11 h-11 rounded-2xl bg-white flex items-center justify-center shadow-md ring-2 ring-blue-300 shrink-0">
                <img src="<?= BASE_URL; ?>assets/img/logo_smk.jpg" alt="Logo SMK" class="w-8 h-8 object-contain rounded-xl">
            </div>
            <div class="min-w-0">
                <h1 class="text-sm sm:text-base font-bold text-white leading-tight truncate">Kelola Denda RPS</h1>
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
        <?php $current_page = 'denda'; $admin_base = '../'; include __DIR__ . '/../components/sidebar.php'; ?>

        <main class="flex-1 p-6 md:p-8 pb-24 md:pb-8 space-y-6 relative" style="z-index:1;">

            <?php if (isset($_SESSION['success'])): ?>
            <div class="p-4 bg-emerald-50 border-2 border-emerald-400 text-emerald-900 rounded-2xl text-sm flex items-center gap-3">
                <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                <?= htmlspecialchars($_SESSION['success']); ?>
            </div>
            <?php unset($_SESSION['success']); endif; ?>
            <?php if (isset($_SESSION['error'])): ?>
            <div class="p-4 bg-red-50 border-2 border-red-400 text-red-900 rounded-2xl text-sm">
                <?= htmlspecialchars($_SESSION['error']); ?>
            </div>
            <?php unset($_SESSION['error']); endif; ?>

            <!-- Tab Navigation -->
            <div class="flex items-center gap-2 bg-white border border-blue-200 p-1.5 rounded-2xl shadow-sm w-fit flex-wrap">
                <button onclick="switchTab('tunggakan')" id="tab-tunggakan" class="tab-btn active px-5 py-2 rounded-xl text-sm font-semibold text-black flex items-center gap-2">
                    Tunggakan Denda
                    <span class="bg-red-100 text-red-700 border border-red-300 text-xs font-bold px-2 py-0.5 rounded-full"><?= count($denda_list); ?></span>
                </button>
                <button onclick="switchTab('verifikasi')" id="tab-verifikasi" class="tab-btn px-5 py-2 rounded-xl text-sm font-semibold text-black hover:bg-blue-100 flex items-center gap-2">
                    Verifikasi Pembayaran
                    <?php if (count($pending_list) > 0): ?>
                    <span class="bg-amber-100 text-amber-800 border border-amber-300 text-xs font-bold px-2 py-0.5 rounded-full animate-pulse"><?= count($pending_list); ?></span>
                    <?php endif; ?>
                </button>
                <button onclick="switchTab('riwayat')" id="tab-riwayat" class="tab-btn px-5 py-2 rounded-xl text-sm font-semibold text-black hover:bg-blue-100">
                    Riwayat
                </button>
            </div>

            <!-- Tab: Tunggakan Denda -->
            <div id="content-tunggakan" class="tab-content active">
                <div class="bg-white border border-blue-200 rounded-2xl overflow-hidden shadow-sm">
                    <div class="px-6 py-4 bg-blue-100 border-b border-blue-200 flex items-center justify-between">
                        <h3 class="text-base font-bold text-black">Daftar Tunggakan Denda Peminjam</h3>
                        <span class="text-xs text-black font-semibold">Total: <?= count($denda_list); ?> Belum Lunas</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-black">
                            <thead class="text-xs uppercase text-white bg-brand-900">
                                <tr>
                                    <th class="px-5 py-3.5">Peminjam</th>
                                    <th class="px-5 py-3.5">Kode Transaksi</th>
                                    <th class="px-5 py-3.5">Barang & Kondisi</th>
                                    <th class="px-5 py-3.5">Jumlah Denda</th>
                                    <th class="px-5 py-3.5">Status Pengajuan</th>
                                    <th class="px-5 py-3.5 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-blue-100 bg-white">
                                <?php if (empty($denda_list)): ?>
                                <tr><td colspan="6" class="px-6 py-8 text-center text-black">Tidak ada tunggakan denda. Semua akun bersih!</td></tr>
                                <?php else: ?>
                                <?php foreach ($denda_list as $row): ?>
                                <tr class="hover:bg-blue-50 transition">
                                    <td class="px-5 py-4">
                                        <span class="font-bold text-black block"><?= htmlspecialchars($row['nama_peminjam']); ?></span>
                                        <span class="text-xs text-black font-mono">ID: <?= htmlspecialchars($row['identitas']); ?></span>
                                        <?php
                                            $st_cls = match($row['status_akun']) {
                                                'aktif'     => 'bg-emerald-100 text-emerald-800 border border-emerald-300',
                                                'suspended' => 'bg-amber-100 text-amber-800 border border-amber-300',
                                                default     => 'bg-red-600 text-white border border-red-700',
                                            };
                                        ?>
                                        <span class="inline-block mt-0.5 px-2 py-0.5 rounded text-[10px] font-bold <?= $st_cls; ?>">
                                            <?= strtoupper($row['status_akun']); ?>
                                        </span>
                                    </td>
                                    <td class="px-5 py-4 font-mono text-xs font-bold text-black"><?= htmlspecialchars($row['kode_peminjaman']); ?></td>
                                    <td class="px-5 py-4 text-xs">
                                        <span class="font-bold text-black block"><?= htmlspecialchars($row['nama_sarana']); ?></span>
                                        <span class="text-black">Kondisi: <span class="font-semibold"><?= htmlspecialchars($row['kondisi_kembali'] ?: '-'); ?></span></span>
                                    </td>
                                    <td class="px-5 py-4 font-extrabold text-red-700 text-base"><?= format_rupiah($row['denda']); ?></td>
                                    <td class="px-5 py-4">
                                        <?php if ($row['ada_pengajuan']): ?>
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-amber-100 text-amber-800 border border-amber-300 rounded-full text-xs font-bold">
                                            <span class="w-1.5 h-1.5 bg-amber-600 rounded-full animate-pulse inline-block"></span>
                                            Menunggu Verifikasi
                                        </span>
                                        <?php else: ?>
                                        <span class="inline-flex px-2.5 py-1 bg-red-50 text-red-700 border border-red-200 rounded-full text-xs font-semibold">Belum Ada Pengajuan</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-5 py-4 text-center">
                                        <!-- Manual Lunas -->
                                        <button onclick="openManualModal(<?= $row['id_detail']; ?>, '<?= htmlspecialchars($row['nama_peminjam']); ?>', '<?= format_rupiah($row['denda']); ?>')"
                                                class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-semibold shadow-sm transition">
                                            Konfirmasi Manual
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Tab: Verifikasi Pembayaran -->
            <div id="content-verifikasi" class="tab-content">
                <div class="bg-white border border-blue-200 rounded-2xl overflow-hidden shadow-sm">
                    <div class="px-6 py-4 bg-blue-100 border-b border-blue-200 flex items-center justify-between">
                        <h3 class="text-base font-bold text-black">Pengajuan Pembayaran dari Peminjam</h3>
                        <span class="text-xs text-black font-semibold"><?= count($pending_list); ?> Menunggu Verifikasi</span>
                    </div>

                    <?php if (empty($pending_list)): ?>
                    <div class="px-6 py-12 text-center text-black">
                        <svg class="w-12 h-12 text-black mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <p class="text-sm font-medium text-black">Tidak ada pengajuan yang perlu diverifikasi saat ini.</p>
                    </div>
                    <?php else: ?>
                    <div class="divide-y divide-blue-100 bg-white">
                        <?php foreach ($pending_list as $row): ?>
                        <div class="p-5 flex flex-col lg:flex-row gap-5">
                            <!-- Info -->
                            <div class="flex-1 space-y-2">
                                <div class="flex items-start gap-3">
                                    <div class="w-10 h-10 rounded-xl bg-brand-900 flex items-center justify-center text-white font-bold text-sm shrink-0">
                                        <?= strtoupper(substr($row['nama_peminjam'], 0, 2)); ?>
                                    </div>
                                    <div>
                                        <p class="font-bold text-black text-sm"><?= htmlspecialchars($row['nama_peminjam']); ?></p>
                                        <p class="text-xs text-black font-mono">ID: <?= htmlspecialchars($row['identitas']); ?></p>
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 gap-2 text-xs">
                                    <div><span class="text-black font-medium">Barang</span><p class="font-semibold text-black"><?= htmlspecialchars($row['nama_sarana']); ?></p></div>
                                    <div><span class="text-black font-medium">Kode Transaksi</span><p class="font-mono font-bold text-black"><?= htmlspecialchars($row['kode_peminjaman']); ?></p></div>
                                    <div><span class="text-black font-medium">Metode Bayar</span><p class="font-semibold text-black"><?= htmlspecialchars($row['metode_bayar']); ?><?= $row['nama_bank'] ? ' - ' . htmlspecialchars($row['nama_bank']) : ''; ?></p></div>
                                    <div><span class="text-black font-medium">Jumlah Denda</span><p class="font-extrabold text-black"><?= format_rupiah($row['denda']); ?></p></div>
                                    <?php if ($row['no_referensi']): ?>
                                    <div class="col-span-2"><span class="text-black font-medium">No. Referensi</span><p class="font-mono font-bold text-black"><?= htmlspecialchars($row['no_referensi']); ?></p></div>
                                    <?php endif; ?>
                                    <?php if ($row['catatan_peminjam']): ?>
                                    <div class="col-span-2"><span class="text-black font-medium">Catatan Peminjam</span><p class="text-black italic">"<?= htmlspecialchars($row['catatan_peminjam']); ?>"</p></div>
                                    <?php endif; ?>
                                    <div class="col-span-2"><span class="text-black font-medium">Waktu Pengajuan</span><p class="font-semibold text-black"><?= date('d/m/Y H:i', strtotime($row['tgl_pembayaran'])); ?></p></div>
                                </div>
                            </div>

                            <!-- Bukti Transfer -->
                            <?php if ($row['bukti_transfer']): ?>
                            <div class="lg:w-48 shrink-0">
                                <p class="text-xs font-bold text-black uppercase tracking-wider mb-2">Bukti Transfer</p>
                                <a href="<?= BASE_URL; ?>uploads/bukti_transfer/<?= htmlspecialchars($row['bukti_transfer']); ?>" target="_blank">
                                    <img src="<?= BASE_URL; ?>uploads/bukti_transfer/<?= htmlspecialchars($row['bukti_transfer']); ?>"
                                         alt="Bukti Transfer"
                                         class="w-full max-h-44 object-contain rounded-xl border border-blue-200 hover:opacity-80 transition cursor-zoom-in">
                                </a>
                                <p class="text-[10px] text-black mt-1 text-center">Klik untuk perbesar</p>
                            </div>
                            <?php else: ?>
                            <div class="lg:w-48 shrink-0 flex items-center justify-center bg-blue-50 rounded-xl border border-blue-200 p-4">
                                <span class="text-xs text-black text-center">Tidak ada bukti upload<br>(Tunai)</span>
                            </div>
                            <?php endif; ?>

                            <!-- Aksi Verifikasi -->
                            <div class="lg:w-56 shrink-0 space-y-2">
                                <p class="text-xs font-bold text-black uppercase tracking-wider">Aksi Verifikasi</p>

                                <form action="index.php" method="POST" class="space-y-2">
                                    <?= csrf_field(); ?>
                                    <input type="hidden" name="action" value="verifikasi">
                                    <input type="hidden" name="id_pembayaran" value="<?= $row['id_pembayaran']; ?>">
                                    <textarea name="catatan_admin" rows="2" placeholder="Catatan (opsional)..."
                                              class="w-full bg-white border border-blue-300 rounded-xl px-3 py-2 text-xs text-black placeholder-black/50 resize-none focus:bg-blue-50/40 focus:outline-none focus:ring-2 focus:ring-blue-600"></textarea>
                                    <button type="submit" onclick="return confirm('Konfirmasi pembayaran ini sebagai LUNAS?')"
                                            class="w-full px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-sm transition flex items-center justify-center gap-1.5">
                                        <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                        Verifikasi & Lunasin
                                    </button>
                                </form>

                                <form action="index.php" method="POST">
                                    <?= csrf_field(); ?>
                                    <input type="hidden" name="action" value="tolak">
                                    <input type="hidden" name="id_pembayaran" value="<?= $row['id_pembayaran']; ?>">
                                    <input type="text" name="catatan_admin" placeholder="Alasan penolakan..."
                                           class="w-full bg-white border border-blue-300 rounded-xl px-3 py-2 text-xs text-black placeholder-black/50 focus:bg-blue-50/40 focus:outline-none focus:ring-2 focus:ring-blue-600 mb-2">
                                    <button type="submit" onclick="return confirm('Tolak pengajuan pembayaran ini?')"
                                            class="w-full px-4 py-2 bg-red-600 hover:bg-red-700 text-white border border-red-700 rounded-xl text-xs font-bold transition">
                                        Tolak Pembayaran
                                    </button>
                                </form>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Tab: Riwayat -->
            <div id="content-riwayat" class="tab-content">
                <div class="bg-white border border-blue-200 rounded-2xl overflow-hidden shadow-sm">
                    <div class="px-6 py-4 bg-blue-100 border-b border-blue-200">
                        <h3 class="text-base font-bold text-black">Riwayat Verifikasi Pembayaran</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-black">
                            <thead class="text-xs uppercase text-white bg-brand-900">
                                <tr>
                                    <th class="px-5 py-3.5">Peminjam</th>
                                    <th class="px-5 py-3.5">Barang</th>
                                    <th class="px-5 py-3.5">Metode</th>
                                    <th class="px-5 py-3.5">Jumlah</th>
                                    <th class="px-5 py-3.5">Status</th>
                                    <th class="px-5 py-3.5">Tgl Verifikasi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-blue-100 bg-white">
                                <?php if (empty($history_list)): ?>
                                <tr><td colspan="6" class="px-6 py-8 text-center text-black">Belum ada riwayat verifikasi.</td></tr>
                                <?php else: ?>
                                <?php foreach ($history_list as $row): ?>
                                <tr class="hover:bg-blue-50 transition">
                                    <td class="px-5 py-3.5">
                                        <span class="font-bold text-black block text-xs"><?= htmlspecialchars($row['nama_peminjam']); ?></span>
                                        <span class="font-mono text-xs text-black"><?= htmlspecialchars($row['kode_peminjaman']); ?></span>
                                    </td>
                                    <td class="px-5 py-3.5 text-xs text-black"><?= htmlspecialchars($row['nama_sarana']); ?></td>
                                    <td class="px-5 py-3.5 text-xs font-semibold text-black">
                                        <?= htmlspecialchars($row['metode_bayar']); ?>
                                        <?= $row['nama_bank'] ? '<span class="text-black">(' . htmlspecialchars($row['nama_bank']) . ')</span>' : ''; ?>
                                    </td>
                                    <td class="px-5 py-3.5 font-bold text-black text-xs"><?= format_rupiah($row['denda']); ?></td>
                                    <td class="px-5 py-3.5">
                                        <span class="px-2.5 py-1 rounded-full text-[10px] font-bold border <?= $row['status_verifikasi'] === 'Diverifikasi' ? 'bg-emerald-100 text-emerald-800 border-emerald-300' : 'bg-red-100 text-red-800 border-red-300'; ?>">
                                            <?= htmlspecialchars($row['status_verifikasi']); ?>
                                        </span>
                                    </td>
                                    <td class="px-5 py-3.5 text-xs text-black"><?= date('d/m/Y H:i', strtotime($row['tgl_verifikasi'])); ?></td>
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

    <!-- Modal Konfirmasi Manual -->
    <div id="manual-modal" class="fixed inset-0 bg-brand-950/60 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
        <div class="bg-white border border-blue-200 rounded-2xl shadow-2xl w-full max-w-md overflow-hidden text-black">
            <div class="px-6 py-4 bg-brand-900 text-white border-b border-blue-800">
                <h3 class="text-base font-bold text-white mb-0.5">Konfirmasi Pembayaran Manual</h3>
                <p class="text-xs text-white">Gunakan ini jika peminjam bayar langsung tanpa upload bukti.</p>
            </div>

            <div class="p-6">
                <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 mb-5">
                    <p class="text-xs text-black font-medium">Peminjam</p>
                    <p id="modal-nama" class="font-bold text-black text-sm"></p>
                    <p class="text-xs text-black font-medium mt-2">Jumlah Denda</p>
                    <p id="modal-denda" class="font-extrabold text-black text-lg"></p>
                </div>

                <form action="index.php" method="POST" class="space-y-4">
                    <?= csrf_field(); ?>
                    <input type="hidden" name="action" value="manual_lunas">
                    <input type="hidden" name="id_detail" id="modal-id-detail" value="">

                    <div>
                        <label class="block text-xs font-bold text-black mb-1">Metode Pembayaran</label>
                        <select name="metode_manual" class="w-full bg-white border border-blue-300 rounded-xl px-4 py-2.5 text-sm text-black focus:bg-blue-50/40 focus:outline-none focus:ring-2 focus:ring-blue-600">
                            <option value="Tunai" class="bg-white text-black">Tunai / Cash</option>
                            <option value="Transfer Bank" class="bg-white text-black">Transfer Bank</option>
                            <option value="GoPay" class="bg-white text-black">GoPay</option>
                            <option value="Dana" class="bg-white text-black">Dana</option>
                            <option value="QRIS" class="bg-white text-black">QRIS</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-black mb-1">Catatan Admin</label>
                        <input type="text" name="catatan_admin_manual" placeholder="Contoh: Bayar tunai ke petugas RPS jam 10:30"
                               class="w-full bg-white border border-blue-300 rounded-xl px-4 py-2.5 text-sm text-black placeholder-black/50 focus:bg-blue-50/40 focus:outline-none focus:ring-2 focus:ring-blue-600">
                    </div>

                    <div class="flex gap-3 pt-2">
                        <button type="button" onclick="closeManualModal()" class="flex-1 px-4 py-2.5 bg-blue-100 hover:bg-blue-200 text-black border border-blue-300 rounded-xl text-sm font-semibold transition">Batal</button>
                        <button type="submit" onclick="return confirm('Konfirmasi denda ini sebagai LUNAS?')"
                                class="flex-1 px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-sm font-bold shadow-md transition">
                            Lunaskan Sekarang
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

<script>
function switchTab(tab) {
    ['tunggakan','verifikasi','riwayat'].forEach(t => {
        document.getElementById('tab-' + t).classList.remove('active');
        document.getElementById('content-' + t).classList.remove('active');
    });
    document.getElementById('tab-' + tab).classList.add('active');
    document.getElementById('content-' + tab).classList.add('active');
}

function openManualModal(idDetail, nama, denda) {
    document.getElementById('modal-id-detail').value = idDetail;
    document.getElementById('modal-nama').textContent = nama;
    document.getElementById('modal-denda').textContent = denda;
    document.getElementById('manual-modal').classList.remove('hidden');
    document.getElementById('manual-modal').classList.add('flex');
}

function closeManualModal() {
    document.getElementById('manual-modal').classList.add('hidden');
    document.getElementById('manual-modal').classList.remove('flex');
}

document.getElementById('manual-modal').addEventListener('click', function(e) {
    if (e.target === this) closeManualModal();
});

// Auto-switch to verifikasi tab if there are pending items
<?php if (count($pending_list) > 0 && isset($_GET['tab']) && $_GET['tab'] === 'verifikasi'): ?>
switchTab('verifikasi');
<?php endif; ?>
</script>
<script src="<?= BASE_URL; ?>assets/js/table-enhancer.js" defer></script>

</body>
</html>








