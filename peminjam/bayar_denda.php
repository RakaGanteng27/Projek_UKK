<?php
/**
 * Pembayaran Denda - Sisi Peminjam
 * Peminjam dapat memilih metode bayar & upload bukti transfer
 */

require_once __DIR__ . '/../config/koneksi.php';
check_role(['peminjam']);

$user_id = $_SESSION['user_id'];
$id_detail = (int)($_GET['id'] ?? 0);

if ($id_detail <= 0) {
    header('Location: dashboard.php');
    exit;
}

// Ambil data denda milik user ini
$stmt = $pdo->prepare("
    SELECT d.*, p.kode_peminjaman, p.tgl_mulai, p.tgl_selesai, s.nama_sarana, s.kode_sarana,
           pb.id_pembayaran, pb.status_verifikasi, pb.metode_bayar, pb.tgl_pembayaran
    FROM detail_peminjaman d
    JOIN peminjaman p ON d.id_peminjaman = p.id_peminjaman
    JOIN sarana_lab s ON d.id_sarana = s.id_sarana
    LEFT JOIN pembayaran_denda pb ON pb.id_detail = d.id_detail AND pb.status_verifikasi IN ('Menunggu', 'Diverifikasi')
    WHERE d.id_detail = :id AND p.id_user = :uid
    LIMIT 1
");
$stmt->execute(['id' => $id_detail, 'uid' => $user_id]);
$denda = $stmt->fetch();

if (!$denda || $denda['status_denda'] !== 'Belum Lunas') {
    header('Location: dashboard.php');
    exit;
}

// Ambil catatan penolakan terakhir jika pengajuan sebelumnya pernah ditolak
$stmt_tolak = $pdo->prepare("
    SELECT metode_bayar, catatan_admin, tgl_verifikasi
    FROM pembayaran_denda
    WHERE id_detail = :id AND status_verifikasi = 'Ditolak'
    ORDER BY id_pembayaran DESC
    LIMIT 1
");
$stmt_tolak->execute(['id' => $id_detail]);
$riwayat_ditolak = $stmt_tolak->fetch();

$error = '';

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('bayar_denda.php?id=' . $id_detail);
    $metode   = $_POST['metode_bayar'] ?? '';
    $bank     = sanitize($_POST['nama_bank'] ?? '');
    $noref    = sanitize($_POST['no_referensi'] ?? '');
    $catatan  = sanitize($_POST['catatan_peminjam'] ?? '');
    $valid_metode = ['Transfer Bank', 'GoPay', 'Dana', 'QRIS', 'Tunai'];

    if (!in_array($metode, $valid_metode)) {
        $error = 'Pilih metode pembayaran yang valid.';
    } elseif ($metode === 'Transfer Bank' && $bank === '') {
        $error = 'Pilih bank tujuan untuk pembayaran transfer.';
    } elseif ($metode === 'Transfer Bank' && $noref === '') {
        $error = 'Nomor referensi transfer wajib diisi.';
    } else {
        // Cek apakah sudah ada pembayaran yang menunggu/diverifikasi
        $cek = $pdo->prepare("SELECT id_pembayaran FROM pembayaran_denda WHERE id_detail = :id AND status_verifikasi IN ('Menunggu', 'Diverifikasi')");
        $cek->execute(['id' => $id_detail]);
        if ($cek->fetch()) {
            $error = 'Pembayaran sudah diajukan dan sedang menunggu verifikasi admin.';
        } else {
            $bukti_path = null;

            if ($metode !== 'Tunai') {
                if (!isset($_FILES['bukti_transfer']) || $_FILES['bukti_transfer']['error'] !== UPLOAD_ERR_OK) {
                    $error = 'Bukti transfer wajib diupload untuk metode ' . htmlspecialchars($metode) . '.';
                } else {
                    $file       = $_FILES['bukti_transfer'];
                    $ext        = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                    $allowed    = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
                    $max_size   = 5 * 1024 * 1024;
                    $img_info   = @getimagesize($file['tmp_name']);
                    $valid_type = $img_info && in_array($img_info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF]);

                    if (!in_array($ext, $allowed) || !$valid_type) {
                        $error = 'File harus berupa gambar valid (JPG, PNG, WEBP, atau GIF).';
                    } elseif ($file['size'] > $max_size) {
                        $error = 'Ukuran file maksimal 5MB.';
                    } else {
                        $filename   = 'BKT-' . $id_detail . '-' . time() . '.' . $ext;
                        $upload_dir = __DIR__ . '/../uploads/bukti_transfer/';
                        if (!is_dir($upload_dir)) {
                            mkdir($upload_dir, 0755, true);
                        }
                        if (move_uploaded_file($file['tmp_name'], $upload_dir . $filename)) {
                            $bukti_path = $filename;
                        } else {
                            $error = 'Gagal mengupload file. Silakan coba lagi.';
                        }
                    }
                }
            }

            if (!$error) {
                $ins = $pdo->prepare("
                    INSERT INTO pembayaran_denda (id_detail, metode_bayar, nama_bank, no_referensi, bukti_transfer, catatan_peminjam)
                    VALUES (:id_detail, :metode, :bank, :noref, :bukti, :catatan)
                ");
                $ins->execute([
                    'id_detail' => $id_detail,
                    'metode'    => $metode,
                    'bank'      => $bank ?: null,
                    'noref'     => $noref ?: null,
                    'bukti'     => $bukti_path,
                    'catatan'   => $catatan ?: null,
                ]);
                header('Location: bayar_denda.php?id=' . $id_detail . '&sent=1');
                exit;
            }
        }
    }
}

$sent = isset($_GET['sent']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bayar Denda - RPS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config = { theme: { extend: { fontFamily: { sans: ['Inter','sans-serif'] }, colors: { brand: { 50: '#eff6ff', 100: '#dbeafe', 200: '#bfdbfe', 300: '#93c5fd', 400: '#60a5fa', 500: '#3b82f6', 600: '#2563eb', 700: '#1d4ed8', 800: '#1e40af', 900: '#0f294a', 950: '#0a1c36' } }, boxShadow: { glow: '0 12px 32px rgba(15,41,74,0.16)' } } } }</script>
    <style>
        .method-card input[type="radio"]:checked + label {
            border-color: #1e40af; background: #dbeafe;
            box-shadow: 0 0 0 2px rgba(30,64,175,0.2);
        }
        .method-card input[type="radio"]:checked + label .method-icon {
            background: #ffffff; border-color: #1e40af;
        }
        .method-card label .method-icon { background: #ffffff; }
        .upload-zone { transition: all .2s; }
        .upload-zone.drag-over { border-color: #1d4ed8; background-color: #dbeafe; }
    </style>
</head>
<body class="min-h-screen font-sans text-black" style="background:linear-gradient(180deg,#ffffff 0%,#eff6ff 55%,#dbeafe 100%);">

    <nav class="border-b-2 border-blue-300 px-4 sm:px-6 py-3.5 flex items-center justify-between sticky top-0 z-30 shadow-lg" style="background:linear-gradient(135deg,#0b2447 0%,#19376d 55%,#1d4ed8 100%);">
        <div class="flex items-center gap-3 min-w-0">
            <div class="w-11 h-11 rounded-2xl bg-white flex items-center justify-center shadow-md ring-2 ring-blue-300 shrink-0">
                <img src="<?= BASE_URL; ?>assets/img/logo_smk.jpg" alt="Logo SMK" class="w-8 h-8 object-contain rounded-xl">
            </div>
            <div class="min-w-0">
                <h1 class="text-sm sm:text-base font-bold text-white leading-tight truncate">Pembayaran Denda RPS</h1>
                <p class="text-[11px] text-white truncate">SMK Informatika Sumedang</p>
            </div>
        </div>
        <a href="dashboard.php" class="flex items-center gap-1.5 px-3 py-2 bg-white hover:bg-blue-100 text-black rounded-xl text-[11px] font-semibold border border-blue-200 transition duration-150">
            Kembali
        </a>
    </nav>

    <div class="flex flex-1">
        <?php $current_page = 'dashboard'; include __DIR__ . '/components/sidebar.php'; ?>

        <div class="flex-1 px-4 py-8 pb-24 md:pb-8">
            <div class="max-w-2xl mx-auto space-y-6">

        <?php if ($sent): ?>
        <div class="bg-white border border-blue-300 rounded-2xl p-8 text-center shadow-sm">
            <div class="w-16 h-16 bg-blue-100 rounded-full flex items-center justify-center mx-auto mb-4 border border-blue-300">
                <svg class="w-8 h-8 text-black" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
            <h2 class="text-xl font-bold text-black mb-2">Pembayaran Diajukan!</h2>
            <p class="text-sm text-black mb-6">Bukti transfer kamu sudah diterima dan sedang menunggu verifikasi dari admin/petugas. Akun kamu akan diaktifkan kembali setelah denda dikonfirmasi lunas.</p>
            <a href="dashboard.php" class="inline-flex items-center gap-2 px-6 py-2.5 bg-brand-800 hover:bg-brand-900 text-white rounded-xl text-sm font-semibold shadow-md transition">
                Kembali ke Dashboard
            </a>
        </div>

        <?php elseif ($denda['id_pembayaran']): ?>
        <div class="bg-white border border-blue-300 rounded-2xl p-8 text-center shadow-sm">
            <div class="w-16 h-16 bg-blue-100 rounded-full flex items-center justify-center mx-auto mb-4 border border-blue-300">
                <svg class="w-8 h-8 text-black" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
            <h2 class="text-xl font-bold text-black mb-2">Pembayaran Sedang Diproses</h2>
            <p class="text-sm text-black mb-2">Kamu sudah mengajukan pembayaran via <strong><?= htmlspecialchars($denda['metode_bayar']); ?></strong>.</p>
            <span class="inline-block px-3 py-1 rounded-full text-xs font-bold <?= $denda['status_verifikasi'] === 'Menunggu' ? 'bg-amber-100 text-amber-800 border border-amber-300' : 'bg-emerald-100 text-emerald-800 border border-emerald-300'; ?>">
                Status: <?= htmlspecialchars($denda['status_verifikasi']); ?>
            </span>
            <p class="text-xs text-black mt-4">Diajukan pada: <?= date('d/m/Y H:i', strtotime($denda['tgl_pembayaran'])); ?></p>
        </div>

        <?php else: ?>

        <!-- Info Tagihan -->
        <div class="bg-white border border-blue-200 rounded-2xl p-5 shadow-sm">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-xs text-black uppercase tracking-wider font-bold mb-1">Tagihan Denda</p>
                    <p class="text-3xl font-extrabold text-black"><?= format_rupiah($denda['denda']); ?></p>
                </div>
                <span class="px-3 py-1 bg-red-600 text-white border border-red-700 rounded-xl text-xs font-bold">Belum Lunas</span>
            </div>
            <div class="mt-4 pt-4 border-t border-blue-200 grid grid-cols-2 gap-3 text-xs">
                <div><span class="text-black font-medium block">Barang</span><span class="font-semibold text-black"><?= htmlspecialchars($denda['nama_sarana']); ?></span></div>
                <div><span class="text-black font-medium block">Kode Transaksi</span><span class="font-mono font-bold text-black"><?= htmlspecialchars($denda['kode_peminjaman']); ?></span></div>
                <div><span class="text-black font-medium block">Kondisi Kembali</span><span class="font-semibold text-black"><?= htmlspecialchars($denda['kondisi_kembali'] ?: '-'); ?></span></div>
                <div><span class="text-black font-medium block">Batas Kembali</span><span class="font-semibold text-black"><?= date('d/m/Y', strtotime($denda['tgl_selesai'])); ?></span></div>
            </div>
            <?php if (($denda['status_penggantian_fisik'] ?? '') === 'Wajib Mengganti'): ?>
            <div class="mt-4 p-3 rounded-xl bg-blue-100 border border-blue-300 text-black text-xs flex items-start gap-2">
                <span><strong>Catatan Penggantian Fisik:</strong> Selain membayar denda ini, Anda wajib menyerahkan unit barang baru yang sama/setara ke Petugas Lab Komputer.</span>
            </div>
            <?php endif; ?>
        </div>

        <?php if ($riwayat_ditolak): ?>
        <div class="bg-red-50 border-2 border-red-400 rounded-2xl p-4 shadow-sm text-red-900 space-y-1.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-red-600 text-white">Pengajuan Sebelumnya Ditolak</span>
                <?php if (!empty($riwayat_ditolak['tgl_verifikasi'])): ?>
                <span class="text-xs font-medium text-red-800">Diverifikasi: <?= date('d/m/Y H:i', strtotime($riwayat_ditolak['tgl_verifikasi'])); ?></span>
                <?php endif; ?>
            </div>
            <p class="text-xs text-red-900">
                Metode sebelumnya: <strong><?= htmlspecialchars($riwayat_ditolak['metode_bayar']); ?></strong>.
                Alasan penolakan admin: <strong><?= htmlspecialchars($riwayat_ditolak['catatan_admin'] ?: 'Bukti pembayaran tidak valid atau nominal belum sesuai.'); ?></strong>
            </p>
            <p class="text-[11px] text-red-800 font-medium">Silakan perbaiki dan unggah ulang bukti pembayaran yang valid di bawah ini.</p>
        </div>
        <?php endif; ?>

        <?php
            $bayar_error = !empty($error) ? $error : ($_SESSION['error'] ?? '');
            unset($_SESSION['error']);
        ?>
        <?php if ($bayar_error): ?>
        <div class="p-4 bg-red-50 border-2 border-red-400 text-red-900 rounded-2xl text-sm flex items-center gap-3">
            <svg class="w-5 h-5 text-red-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <?= htmlspecialchars($bayar_error); ?>
        </div>
        <?php endif; ?>

        <form action="bayar_denda.php?id=<?= $id_detail; ?>" method="POST" enctype="multipart/form-data" class="space-y-5">
            <?= csrf_field(); ?>

            <!-- Pilih Metode -->
            <div class="bg-white border border-blue-200 rounded-2xl p-5 shadow-sm">
                <h3 class="text-sm font-bold text-black mb-4">1. Pilih Metode Pembayaran</h3>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    <?php
                    $metodes = [
                        ['value' => 'Transfer Bank', 'label' => 'Transfer Bank', 'icon' => 'bank.svg', 'desc' => 'BCA, BRI, BNI, Mandiri'],
                        ['value' => 'GoPay',         'label' => 'GoPay',         'icon' => 'Gopay.webp', 'desc' => 'Dompet Digital'],
                        ['value' => 'Dana',          'label' => 'DANA',          'icon' => 'Dana.webp', 'desc' => 'Dompet Digital'],
                        ['value' => 'QRIS',          'label' => 'QRIS',          'icon' => 'qris.svg', 'desc' => 'Scan QR Code'],
                        ['value' => 'Tunai',         'label' => 'Tunai / Cash',  'icon' => 'cash.svg', 'desc' => 'Bayar ke petugas'],
                    ];
                    foreach ($metodes as $m):
                        $sel = ($_POST['metode_bayar'] ?? '') === $m['value'];
                    ?>
                    <div class="method-card">
                        <input type="radio" name="metode_bayar" id="m_<?= $m['value']; ?>" value="<?= $m['value']; ?>" class="sr-only" <?= $sel ? 'checked' : ''; ?> required onchange="onMetodeChange(this.value)">
                        <label for="m_<?= $m['value']; ?>" class="flex flex-col items-center gap-2 p-3 bg-white border-2 border-blue-200 rounded-xl cursor-pointer transition text-center hover:border-blue-500">
                            <span class="method-icon w-12 h-12 rounded-xl border border-blue-200 flex items-center justify-center overflow-hidden transition shrink-0">
                                <img src="<?= BASE_URL; ?>assets/img/payment/<?= htmlspecialchars($m['icon']); ?>" alt="<?= htmlspecialchars($m['label']); ?>" class="w-10 h-10 object-contain">
                            </span>
                            <span class="text-xs font-bold text-black"><?= $m['label']; ?></span>
                            <span class="text-[10px] text-black leading-tight"><?= $m['desc']; ?></span>
                        </label>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Info Rekening -->
            <div id="rekening-info" class="hidden bg-blue-50 border border-blue-300 rounded-2xl p-4">
                <p class="font-bold text-black text-xs uppercase tracking-wider mb-2">Informasi Pembayaran</p>
                <div id="rekening-content" class="text-black text-xs leading-relaxed"></div>
            </div>

            <!-- Pilih Bank -->
            <div id="bank-section" class="hidden bg-white border border-blue-200 rounded-2xl p-5 shadow-sm">
                <h3 class="text-sm font-bold text-black mb-3">2. Pilih Bank Tujuan</h3>
                <div class="grid grid-cols-2 gap-3">
                    <?php
                    $banks = [
                        'BCA'     => 'Bca.webp',
                        'BRI'     => 'Bri.webp',
                        'BNI'     => 'Bni.webp',
                        'Mandiri' => 'mandiri.webp',
                    ];
                    foreach ($banks as $bk => $bk_icon):
                    ?>
                    <label class="flex items-center gap-3 p-3 bg-white border-2 border-blue-200 rounded-xl cursor-pointer hover:border-blue-500 transition has-[:checked]:border-brand-800 has-[:checked]:bg-blue-100">
                        <input type="radio" name="nama_bank" value="<?= $bk; ?>" class="accent-brand-800 shrink-0" onchange="updateRekeningBank('<?= $bk; ?>')" <?= ($_POST['nama_bank'] ?? '') === $bk ? 'checked' : ''; ?>>
                        <img src="<?= BASE_URL; ?>assets/img/payment/<?= $bk_icon; ?>" alt="<?= $bk; ?>" class="w-9 h-9 rounded-lg object-contain bg-white p-0.5 border border-blue-100">
                        <span class="text-sm font-bold text-black"><?= $bk; ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- No Referensi -->
            <div id="noref-section" class="hidden bg-white border border-blue-200 rounded-2xl p-5 shadow-sm">
                <h3 class="text-sm font-bold text-black mb-3" id="noref-label">3. Nomor Referensi Transaksi</h3>
                <input type="text" name="no_referensi" placeholder="Contoh: 123456789012"
                       value="<?= htmlspecialchars($_POST['no_referensi'] ?? ''); ?>"
                       class="w-full bg-white border border-blue-300 rounded-xl px-4 py-2.5 text-sm font-mono text-black placeholder-black/50 focus:bg-blue-50/40 focus:outline-none focus:ring-2 focus:ring-blue-600">
                <p class="text-xs text-black mt-1.5">Nomor referensi / ID transaksi yang tertera di struk atau notifikasi.</p>
            </div>

            <!-- Upload -->
            <div id="upload-section" class="hidden bg-white border border-blue-200 rounded-2xl p-5 shadow-sm">
                <h3 class="text-sm font-bold text-black mb-3" id="upload-label">4. Upload Bukti Transfer</h3>
                <div class="upload-zone border-2 border-dashed border-blue-400 bg-blue-50/50 rounded-xl p-6 text-center cursor-pointer" id="upload-zone" onclick="document.getElementById('bukti_file').click()">
                    <input type="file" name="bukti_transfer" id="bukti_file" accept="image/*" class="sr-only" onchange="previewFile(this)">
                    <div id="upload-placeholder">
                        <svg class="w-10 h-10 text-black mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        <p class="text-sm font-semibold text-black">Klik atau seret gambar ke sini</p>
                        <p class="text-xs text-black mt-1">JPG, PNG, WEBP — Maks. 5MB</p>
                    </div>
                    <div id="upload-preview" class="hidden">
                        <img id="preview-img" src="" alt="Preview" class="max-h-40 mx-auto rounded-lg object-contain">
                        <p id="preview-name" class="text-xs text-black mt-2"></p>
                        <p class="text-xs text-black mt-1 font-bold underline">Klik untuk ganti gambar</p>
                    </div>
                </div>
            </div>

            <!-- Info Tunai -->
            <div id="tunai-info" class="hidden bg-blue-100 border border-blue-300 rounded-2xl p-4">
                <p class="font-bold text-black text-xs uppercase tracking-wider mb-1">Pembayaran Tunai</p>
                <p class="text-black text-xs">Datangi petugas lab dan serahkan uang denda secara langsung. Petugas akan mengkonfirmasi pembayaran di sistem.</p>
            </div>

            <!-- Catatan -->
            <div class="bg-white border border-blue-200 rounded-2xl p-5 shadow-sm">
                <h3 class="text-sm font-bold text-black mb-3">Catatan (Opsional)</h3>
                <textarea name="catatan_peminjam" rows="2" placeholder="Contoh: Sudah transfer jam 14:00, mohon segera diverifikasi."
                          class="w-full bg-white border border-blue-300 rounded-xl px-4 py-2.5 text-sm text-black placeholder-black/50 resize-none focus:bg-blue-50/40 focus:outline-none focus:ring-2 focus:ring-blue-600"><?= htmlspecialchars($_POST['catatan_peminjam'] ?? ''); ?></textarea>
            </div>

            <button type="submit" id="submit-btn" class="w-full bg-brand-800 hover:bg-brand-900 text-white font-bold py-3.5 px-6 rounded-2xl text-sm shadow-md transition flex items-center justify-center gap-2">
                <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                Ajukan Pembayaran
            </button>
        </form>
        <?php endif; ?>

        <!-- Kontak Admin / Bantuan -->
        <?php 
        $wa_msg = urlencode("Halo Petugas Lab Komputer, saya " . ($_SESSION['nama'] ?? 'Peminjam') . " ingin konfirmasi perihal denda peminjaman sarana lab.");
        ?>
        <div class="bg-blue-100 border border-blue-300 rounded-2xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
            <div>
                <p class="font-bold text-black flex items-center gap-1.5">
                    Butuh konfirmasi atau bantuan pembayaran?
                </p>
                <p class="text-black mt-0.5">Hubungi Admin/Petugas Lab: <strong class="font-mono text-black">0877-0928-0434</strong> (Senin - Jumat 08:00 - 15:30 WIB)</p>
            </div>
            <a href="https://wa.me/6287709280434?text=<?= $wa_msg; ?>" target="_blank" rel="noopener noreferrer" class="px-4 py-2 bg-brand-800 hover:bg-brand-900 text-white font-bold rounded-xl shadow-sm transition inline-flex items-center justify-center gap-1.5 shrink-0">
                Chat WhatsApp Admin
            </a>
        </div>
            </div>
        </div>
    </div>

<script>
const rekeningData = {
    'Transfer Bank': {
        'BCA':     'Konfirmasi nomor rekening BCA melalui WhatsApp 0877-0928-0434',
        'BRI':     'Konfirmasi nomor rekening BRI melalui WhatsApp 0877-0928-0434',
        'BNI':     'Konfirmasi nomor rekening BNI melalui WhatsApp 0877-0928-0434',
        'Mandiri': 'Konfirmasi nomor rekening Mandiri melalui WhatsApp 0877-0928-0434',
    },
    'GoPay': '0877-0928-0434 (Lab Komputer SMK)',
    'Dana':  '0877-0928-0434 (Lab Komputer SMK)',
    'QRIS':  'Scan QR Code yang tersedia di meja petugas lab.',
};

function onMetodeChange(val) {
    const ids = ['bank-section','noref-section','upload-section','tunai-info','rekening-info'];
    ids.forEach(id => document.getElementById(id).classList.add('hidden'));
    document.getElementById('bukti_file').removeAttribute('required');

    const norefLabel  = document.getElementById('noref-label');
    const uploadLabel = document.getElementById('upload-label');
    const rekeningContent = document.getElementById('rekening-content');

    if (val === 'Transfer Bank') {
        ['bank-section','noref-section','upload-section','rekening-info'].forEach(id => document.getElementById(id).classList.remove('hidden'));
        norefLabel.textContent = '3. Nomor Referensi Transaksi';
        uploadLabel.textContent = '4. Upload Bukti Transfer';
        rekeningContent.innerHTML = 'Pilih bank tujuan di bawah untuk melihat nomor rekening.';
        document.getElementById('bukti_file').setAttribute('required','required');
    } else if (val === 'GoPay' || val === 'Dana') {
        ['noref-section','upload-section','rekening-info'].forEach(id => document.getElementById(id).classList.remove('hidden'));
        norefLabel.textContent = '2. ID Transaksi ' + val;
        uploadLabel.textContent = '3. Upload Screenshot ' + val;
        rekeningContent.innerHTML = '<strong>Nomor ' + val + ':</strong> ' + rekeningData[val];
        document.getElementById('bukti_file').setAttribute('required','required');
    } else if (val === 'QRIS') {
        ['upload-section','rekening-info'].forEach(id => document.getElementById(id).classList.remove('hidden'));
        uploadLabel.textContent = '2. Upload Screenshot Pembayaran QRIS';
        rekeningContent.innerHTML = rekeningData['QRIS'];
        document.getElementById('bukti_file').setAttribute('required','required');
    } else if (val === 'Tunai') {
        document.getElementById('tunai-info').classList.remove('hidden');
    }
}

function updateRekeningBank(bank) {
    const data = rekeningData['Transfer Bank'][bank];
    document.getElementById('rekening-content').innerHTML =
        '<strong>Bank ' + bank + ':</strong> ' + data +
        '<br><span class="text-black mt-1 block">Nominal: <strong class="text-black"><?= format_rupiah($denda['denda']); ?></strong></span>';
}

function previewFile(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = (e) => {
            document.getElementById('preview-img').src = e.target.result;
            document.getElementById('preview-name').textContent = input.files[0].name;
            document.getElementById('upload-placeholder').classList.add('hidden');
            document.getElementById('upload-preview').classList.remove('hidden');
        };
        reader.readAsDataURL(input.files[0]);
    }
}

const zone = document.getElementById('upload-zone');
if (zone) {
    zone.addEventListener('dragover', e => { e.preventDefault(); zone.classList.add('drag-over'); });
    zone.addEventListener('dragleave', () => zone.classList.remove('drag-over'));
    zone.addEventListener('drop', e => {
        e.preventDefault(); zone.classList.remove('drag-over');
        const fi = document.getElementById('bukti_file');
        fi.files = e.dataTransfer.files;
        previewFile(fi);
    });
}

<?php if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['metode_bayar'])): ?>
onMetodeChange('<?= htmlspecialchars($_POST['metode_bayar']); ?>');
<?php if (!empty($_POST['nama_bank'])): ?>
updateRekeningBank('<?= htmlspecialchars($_POST['nama_bank']); ?>');
<?php endif; ?>
<?php endif; ?>
</script>
<script src="<?= BASE_URL; ?>assets/js/table-enhancer.js" defer></script>
</body>
</html>








