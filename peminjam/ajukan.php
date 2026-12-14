<?php
/**
 * Ajukan Peminjaman Sarana Lab Baru (Mendukung Multi-Barang dalam 1 Transaksi)
 * Portal Peminjam
 */

require_once __DIR__ . '/../config/koneksi.php';
check_role(['peminjam']);

$user_id = (int)$_SESSION['user_id'];
$error = '';

// Check if user is banned (SP 3), suspended, or has unpaid fine / physical replacement obligation
$user_check = $pdo->prepare("SELECT status_akun, status_sp, poin_pelanggaran, tipe_peminjam FROM users WHERE id_user = :uid");
$user_check->execute(['uid' => $user_id]);
$current_user = $user_check->fetch();

$is_banned_user = ($current_user['status_akun'] ?? '') === 'banned' ||
    (($current_user['tipe_peminjam'] ?? 'siswa') === 'siswa' && (($current_user['status_sp'] ?? '') === 'SP 3' || (int)($current_user['poin_pelanggaran'] ?? 0) >= 75));

if ($is_banned_user) {
    $_SESSION['error'] = 'Akun Anda berstatus BANNED (SP 3 • ≥ 75 poin pelanggaran). Peminjaman sarana lab terkunci dan Anda WAJIB menghadap Guru BK untuk pembinaan serta pemulihan akun.';
    header('Location: dashboard.php');
    exit;
}

$tanggungan_check = $pdo->prepare("
    SELECT COUNT(*) FROM detail_peminjaman d
    JOIN peminjaman p ON d.id_peminjaman = p.id_peminjaman
    WHERE p.id_user = :uid AND (d.status_denda = 'Belum Lunas' OR d.status_penggantian_fisik = 'Wajib Mengganti')
");
$tanggungan_check->execute(['uid' => $user_id]);

if (($current_user['status_akun'] ?? '') === 'suspended' || $tanggungan_check->fetchColumn() > 0) {
    $_SESSION['error'] = 'Akun Anda sedang ditangguhkan karena ada kewajiban denda atau penggantian barang fisik yang belum diselesaikan. Silakan selesaikan terlebih dahulu.';
    header('Location: dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('ajukan.php');
    $raw_sarana  = $_POST['id_sarana'] ?? [];
    $raw_jumlah  = $_POST['jumlah_pinjam'] ?? [];
    $tgl_mulai   = sanitize($_POST['tgl_mulai'] ?? '');
    $tgl_selesai = sanitize($_POST['tgl_selesai'] ?? '');
    $today_str   = date('Y-m-d');

    if (!is_array($raw_sarana)) {
        $raw_sarana = [$raw_sarana];
    }
    if (!is_array($raw_jumlah)) {
        $raw_jumlah = [$raw_jumlah];
    }

    // Gabungkan item yang sama apabila dipilih di beberapa baris
    $requested_items = [];
    foreach ($raw_sarana as $idx => $sid) {
        $id_s = (int)$sid;
        $jml  = (int)($raw_jumlah[$idx] ?? 0);
        if ($id_s > 0 && $jml > 0) {
            if (!isset($requested_items[$id_s])) {
                $requested_items[$id_s] = 0;
            }
            $requested_items[$id_s] += $jml;
        }
    }

    if (empty($requested_items) || empty($tgl_mulai) || empty($tgl_selesai)) {
        $error = 'Silakan pilih minimal 1 sarana lab, jumlah pinjam valid, dan tanggal penggunaan!';
    } elseif ($tgl_mulai < $today_str) {
        $error = 'Tanggal pinjam tidak boleh lebih awal dari hari ini!';
    } elseif (strtotime($tgl_selesai) < strtotime($tgl_mulai)) {
        $error = 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai!';
    } else {
        $start = new DateTimeImmutable($tgl_mulai);
        $end = new DateTimeImmutable($tgl_selesai);
        $diffDays = (int)$end->diff($start)->format('%a');

        if ($diffDays > 3) {
            $error = 'Durasi peminjaman maksimal 3 hari. Silakan pilih tanggal kembali dalam rentang 3 hari dari tanggal pinjam.';
        } else {
            try {
                $pdo->beginTransaction();

                $stmt_cek = $pdo->prepare("SELECT stok, nama_sarana, kondisi FROM sarana_lab WHERE id_sarana = :id FOR UPDATE");
                $stok_ok = true;

                foreach ($requested_items as $id_s => $jml_minta) {
                    $stmt_cek->execute(['id' => $id_s]);
                    $item = $stmt_cek->fetch();

                    if (!$item || $item['kondisi'] !== 'Baik') {
                        $stok_ok = false;
                        $error = 'Sarana yang dipilih sedang tidak dalam kondisi baik untuk dipinjam.';
                        break;
                    }
                    if ($item['stok'] < $jml_minta) {
                        $stok_ok = false;
                        $error = 'Stok "' . htmlspecialchars($item['nama_sarana']) . '" tidak mencukupi (Diminta: ' . $jml_minta . ', Tersedia: ' . $item['stok'] . ').';
                        break;
                    }
                }

                if (!$stok_ok) {
                    $pdo->rollBack();
                } else {
                    // Generate Kode Peminjaman: PMJ-YYYYMMDD-XXXX
                    $kode_pmj = 'PMJ-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid(rand(), true)), 0, 4));

                    // Insert Header Peminjaman
                    $ins_pem = $pdo->prepare("
                        INSERT INTO peminjaman (kode_peminjaman, id_user, tgl_mulai, tgl_selesai, status) 
                        VALUES (:kode, :uid, :tm, :ts, 'Pending')
                    ");
                    $ins_pem->execute([
                        'kode' => $kode_pmj,
                        'uid'  => $user_id,
                        'tm'   => $tgl_mulai,
                        'ts'   => $tgl_selesai
                    ]);
                    $id_peminjaman = $pdo->lastInsertId();

                    // Insert Detail Peminjaman & Update Stok untuk setiap barang
                    $ins_det = $pdo->prepare("
                        INSERT INTO detail_peminjaman (id_peminjaman, id_sarana, jumlah_pinjam) 
                        VALUES (:id_pmj, :id_sarana, :jml)
                    ");
                    $upd_stok = $pdo->prepare("UPDATE sarana_lab SET stok = stok - :jml WHERE id_sarana = :id");

                    foreach ($requested_items as $id_s => $jml_minta) {
                        $ins_det->execute([
                            'id_pmj'    => $id_peminjaman,
                            'id_sarana' => $id_s,
                            'jml'       => $jml_minta
                        ]);
                        $upd_stok->execute([
                            'jml' => $jml_minta,
                            'id'  => $id_s
                        ]);
                    }

                    $pdo->commit();
                    $jml_jenis = count($requested_items);
                    $_SESSION['success'] = "Pengajuan peminjaman ($jml_jenis jenis barang) berhasil dikirim (Kode: $kode_pmj). Silakan tunggu persetujuan petugas lab!";
                    header('Location: riwayat.php');
                    exit;
                }
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = 'Gagal mengajukan peminjaman: ' . $e->getMessage();
            }
        }
    }
}

// Fetch Sarana List with Stock > 0 and Kondisi Baik
$sarana_available = $pdo->query("
    SELECT s.*, k.nama_kategori 
    FROM sarana_lab s 
    LEFT JOIN kategori k ON s.id_kategori = k.id_kategori 
    WHERE s.stok > 0 AND s.kondisi = 'Baik'
    ORDER BY s.nama_sarana ASC
")->fetchAll();

$preselect_sarana = (int)($_GET['sarana'] ?? 0);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ajukan Peminjaman - RPS</title>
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
                <h1 class="text-sm sm:text-base font-bold text-white leading-tight truncate">Ajukan Peminjaman RPS</h1>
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
        <?php $current_page = 'ajukan'; include __DIR__ . '/components/sidebar.php'; ?>

        <main class="flex-1 p-4 sm:p-6 md:p-8 pb-24 md:pb-8 space-y-6 relative" style="z-index:1;">
            <div class="max-w-3xl mx-auto bg-white border border-blue-200 rounded-2xl shadow-glow overflow-hidden">
                <div class="px-6 sm:px-8 py-5 bg-blue-100 border-b border-blue-200">
                    <h2 class="text-xl font-bold text-black">Ajukan Peminjaman Sarana / Lab Komputer</h2>
                    <p class="text-xs text-black mt-1">Anda dapat memilih satu atau beberapa barang sekaligus dalam 1 transaksi pengajuan</p>
                </div>

                <div class="p-6 sm:p-8">
                    <?php
                        $ajukan_error = !empty($error) ? $error : ($_SESSION['error'] ?? '');
                        unset($_SESSION['error']);
                    ?>
                    <?php if (!empty($ajukan_error)): ?>
                        <div class="mb-6 p-4 rounded-xl bg-red-50 border-2 border-red-400 text-red-900 text-sm flex items-start gap-3">
                            <svg class="w-5 h-5 text-red-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            <div>
                                <span class="font-bold block mb-0.5 text-red-800">Pengajuan Gagal</span>
                                <?= htmlspecialchars($ajukan_error); ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <form action="ajukan.php" method="POST" class="space-y-5">
                        <?= csrf_field(); ?>

                        <div class="space-y-3">
                            <div class="flex items-center justify-between gap-2">
                                <label class="block text-xs font-bold text-black uppercase tracking-wider">
                                    Daftar Barang yang Dipinjam
                                </label>
                                <button type="button" onclick="tambahBarisBarang()" class="px-3 py-1.5 bg-brand-800 hover:bg-brand-900 text-white rounded-xl text-xs font-bold inline-flex items-center gap-1.5 transition shadow-sm">
                                    <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                                    Tambah Barang
                                </button>
                            </div>

                            <div id="items-container" class="space-y-3">
                                <div class="item-row bg-blue-50/70 border border-blue-200 rounded-2xl p-3.5 grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                                    <div class="sm:col-span-8">
                                        <label class="block text-[11px] font-bold text-black mb-1">Pilih Sarana / Alat Lab</label>
                                        <select name="id_sarana[]" required class="w-full bg-white border border-blue-300 rounded-xl px-3.5 py-2.5 text-sm text-black focus:outline-none focus:ring-2 focus:ring-blue-600">
                                            <option value="" class="bg-white text-black">-- Pilih Barang dari Katalog --</option>
                                            <?php foreach ($sarana_available as $item): ?>
                                                <option value="<?= $item['id_sarana']; ?>" class="bg-white text-black" <?= ($preselect_sarana === (int)$item['id_sarana']) ? 'selected' : ''; ?>>
                                                    <?= htmlspecialchars($item['nama_sarana']); ?> [<?= htmlspecialchars($item['kode_sarana']); ?>] - Stok: <?= $item['stok']; ?><?= !empty($item['keterangan']) ? ' - ' . htmlspecialchars($item['keterangan']) : ''; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="sm:col-span-3">
                                        <label class="block text-[11px] font-bold text-black mb-1">Jumlah</label>
                                        <input type="number" name="jumlah_pinjam[]" required min="1" value="1"
                                               class="w-full bg-white border border-blue-300 rounded-xl px-3.5 py-2.5 text-sm text-black focus:outline-none focus:ring-2 focus:ring-blue-600">
                                    </div>
                                    <div class="sm:col-span-1 flex justify-end">
                                        <button type="button" onclick="hapusBarisBarang(this)" title="Hapus baris" class="remove-btn hidden px-3 py-2.5 bg-red-600 hover:bg-red-700 text-white rounded-xl text-xs font-bold transition">
                                            ✕
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Info keterangan sarana khusus -->
                        <?php $ada_ket = array_filter($sarana_available, fn($i) => !empty($i['keterangan'])); ?>
                        <?php if (!empty($ada_ket)): ?>
                            <div class="rounded-xl bg-blue-50 border border-blue-300 px-4 py-3 text-xs text-black space-y-1">
                                <p class="font-bold text-black mb-1">Catatan Khusus Barang:</p>
                                <?php foreach ($ada_ket as $item): ?>
                                    <p>• <span class="font-semibold"><?= htmlspecialchars($item['nama_sarana']); ?></span> — <?= htmlspecialchars($item['keterangan']); ?></p>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="tgl_mulai" class="block text-xs font-bold text-black uppercase tracking-wider mb-2">
                                    Tanggal Pinjam
                                </label>
                                <input type="date" 
                                       id="tgl_mulai" 
                                       name="tgl_mulai" 
                                       required 
                                       min="<?= date('Y-m-d'); ?>"
                                       value="<?= date('Y-m-d'); ?>"
                                       class="w-full bg-white border border-blue-300 rounded-xl px-4 py-2.5 text-sm text-black focus:outline-none focus:ring-2 focus:ring-blue-600">
                            </div>

                            <div>
                                <label for="tgl_selesai" class="block text-xs font-bold text-black uppercase tracking-wider mb-2">
                                    Tanggal Kembali
                                </label>
                                <input type="date" 
                                       id="tgl_selesai" 
                                       name="tgl_selesai" 
                                       required 
                                       min="<?= date('Y-m-d'); ?>"
                                       value="<?= date('Y-m-d', strtotime('+1 day')); ?>"
                                       class="w-full bg-white border border-blue-300 rounded-xl px-4 py-2.5 text-sm text-black focus:outline-none focus:ring-2 focus:ring-blue-600">
                            </div>
                        </div>

                        <div class="rounded-xl bg-blue-100 border border-blue-300 px-3 py-2 text-xs text-black font-medium">
                            Durasi peminjaman maksimal 3 hari sejak tanggal pinjam.
                        </div>

                        <div class="pt-4 flex items-center justify-end gap-3">
                            <a href="dashboard.php" class="px-5 py-2.5 bg-blue-100 hover:bg-blue-200 text-black rounded-xl text-sm font-semibold transition border border-blue-300">
                                Batal
                            </a>
                            <button type="submit" class="px-6 py-2.5 bg-brand-800 hover:bg-brand-900 text-white rounded-xl text-sm font-semibold shadow-md transition">
                                Kirim Pengajuan
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </main>
    </div>

<script>
function updateRemoveButtons() {
    const rows = document.querySelectorAll('#items-container .item-row');
    rows.forEach(row => {
        const btn = row.querySelector('.remove-btn');
        if (btn) {
            btn.classList.toggle('hidden', rows.length <= 1);
        }
    });
}

function tambahBarisBarang() {
    const container = document.getElementById('items-container');
    const firstRow = container.querySelector('.item-row');
    const clone = firstRow.cloneNode(true);
    clone.querySelector('select').value = '';
    clone.querySelector('input[type="number"]').value = 1;
    container.appendChild(clone);
    updateRemoveButtons();
}

function hapusBarisBarang(btn) {
    const container = document.getElementById('items-container');
    if (container.querySelectorAll('.item-row').length > 1) {
        btn.closest('.item-row').remove();
        updateRemoveButtons();
    }
}
</script>
<script src="<?= BASE_URL; ?>assets/js/table-enhancer.js" defer></script>

</body>
</html>
