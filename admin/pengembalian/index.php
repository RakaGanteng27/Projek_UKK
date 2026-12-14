<?php
/**
 * Pengembalian Sarana Lab
 * Admin & Petugas Panel
 * Mendukung pemisahan kebijakan Siswa (Poin Pelanggaran & SP) vs Guru (Berita Acara Sarpras)
 */

require_once __DIR__ . '/../../config/koneksi.php';
check_role(['admin', 'petugas']);
ensure_banned_enum($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('index.php');
    $action = $_POST['action'] ?? 'kembalikan';

    // Aksi 1: Konfirmasi Barang Pengganti Fisik Diterima
    if ($action === 'terima_pengganti') {
        $id_detail = (int)($_POST['id_detail'] ?? 0);
        if ($id_detail > 0) {
            $pdo->beginTransaction();
            try {
                $st = $pdo->prepare("
                    SELECT d.*, p.id_user, s.nama_sarana, s.id_sarana 
                    FROM detail_peminjaman d
                    JOIN peminjaman p ON d.id_peminjaman = p.id_peminjaman
                    JOIN sarana_lab s ON d.id_sarana = s.id_sarana
                    WHERE d.id_detail = :id
                    FOR UPDATE
                ");
                $st->execute(['id' => $id_detail]);
                $item = $st->fetch();

                if ($item && $item['status_penggantian_fisik'] === 'Wajib Mengganti') {
                    // Update status penggantian fisik
                    $pdo->prepare("UPDATE detail_peminjaman SET status_penggantian_fisik = 'Sudah Diganti' WHERE id_detail = :id")
                        ->execute(['id' => $id_detail]);

                    // Tambahkan kembali stok sarana
                    $pdo->prepare("UPDATE sarana_lab SET stok = stok + :jml WHERE id_sarana = :idsarana")
                        ->execute(['jml' => $item['jumlah_pinjam'], 'idsarana' => $item['id_sarana']]);

                    // Cek apakah user masih ada tanggungan denda belum lunas atau barang hilang lain
                    $cek_tanggungan = $pdo->prepare("
                        SELECT COUNT(*) FROM detail_peminjaman d
                        JOIN peminjaman p ON d.id_peminjaman = p.id_peminjaman
                        WHERE p.id_user = :uid AND (d.status_denda = 'Belum Lunas' OR d.status_penggantian_fisik = 'Wajib Mengganti')
                    ");
                    $cek_tanggungan->execute(['uid' => $item['id_user']]);
                    if ($cek_tanggungan->fetchColumn() == 0) {
                        $pdo->prepare("UPDATE users SET status_akun = 'aktif' WHERE id_user = :uid AND status_akun != 'banned' AND status_sp != 'SP 3' AND poin_pelanggaran < 75")->execute(['uid' => $item['id_user']]);
                    }

                    $pdo->commit();
                    set_flash('success', 'Barang fisik pengganti (' . htmlspecialchars($item['nama_sarana']) . ') berhasil diterima! Stok lab telah ditambahkan kembali.');
                } else {
                    $pdo->rollBack();
                    set_flash('error', 'Data penggantian tidak ditemukan atau sudah diproses sebelumnya.');
                }
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                set_flash('error', 'Gagal memproses penggantian: ' . $e->getMessage());
            }
        }
        header('Location: index.php');
        exit;
    }

    // Aksi 2: Proses Pengembalian Sarana (mendukung kondisi per item untuk transaksi multi-barang)
    $id_peminjaman       = (int)($_POST['id_peminjaman'] ?? 0);
    $raw_kondisi_kembali = $_POST['kondisi_kembali'] ?? 'Baik';
    $denda_tambahan      = (float)($_POST['denda_tambahan'] ?? 0);

    if ($id_peminjaman > 0) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("SELECT * FROM peminjaman WHERE id_peminjaman = :id FOR UPDATE");
            $stmt->execute(['id' => $id_peminjaman]);
            $pem = $stmt->fetch();

            if ($pem && in_array($pem['status'], ['Dipinjam', 'Disetujui'])) {
                // Ambil data user peminjam
                $stmt_u = $pdo->prepare("SELECT * FROM users WHERE id_user = :uid");
                $stmt_u->execute(['uid' => $pem['id_user']]);
                $user = $stmt_u->fetch();
                $is_guru = ($user['tipe_peminjam'] ?? 'siswa') === 'guru';

                // Ambil semua detail item dalam transaksi ini
                $stmt_det = $pdo->prepare("
                    SELECT d.id_detail, d.id_sarana, d.jumlah_pinjam, s.nama_sarana, s.jenis_barang
                    FROM detail_peminjaman d
                    JOIN sarana_lab s ON d.id_sarana = s.id_sarana
                    WHERE d.id_peminjaman = :id
                    ORDER BY d.id_detail ASC
                ");
                $stmt_det->execute(['id' => $id_peminjaman]);
                $detail_rows = $stmt_det->fetchAll();

                $today = new DateTime('today');
                $tgl_selesai = new DateTime($pem['tgl_selesai']);
                $is_late = $today > $tgl_selesai;
                $hari_terlambat = $is_late ? $today->diff($tgl_selesai)->days : 0;

                $denda_terlambat = 0;
                $poin_pelanggaran_baru = 0;
                $alasan_pelanggaran = [];

                // Denda & poin keterlambatan dihitung 1x per transaksi (khusus siswa)
                if (!$is_guru && $is_late && $hari_terlambat > 0) {
                    $denda_terlambat = $hari_terlambat * 5000;
                    $poin_pelanggaran_baru += 10;
                    $alasan_pelanggaran[] = "Keterlambatan pengembalian ({$hari_terlambat} hari)";
                }

                $valid_kondisi = ['Baik', 'Rusak', 'Hilang'];
                $update_det_stmt = $pdo->prepare("
                    UPDATE detail_peminjaman
                    SET kondisi_kembali = :kondisi, denda = :denda, status_denda = :sdenda, status_penggantian_fisik = :spf
                    WHERE id_detail = :id_det
                ");
                $restore_stok_stmt = $pdo->prepare("UPDATE sarana_lab SET stok = stok + :jml WHERE id_sarana = :idsarana");

                $total_denda = 0;
                $ada_wajib_mengganti = false;

                foreach ($detail_rows as $idx => $det) {
                    $id_det = (int)$det['id_detail'];
                    $jml_unit = max(1, (int)$det['jumlah_pinjam']);
                    $raw_item = is_array($raw_kondisi_kembali) ? ($raw_kondisi_kembali[$id_det] ?? 'Baik') : $raw_kondisi_kembali;
                    $kondisi_item = in_array($raw_item, $valid_kondisi, true) ? $raw_item : 'Baik';

                    $denda_item = ($idx === 0) ? ($denda_terlambat + $denda_tambahan) : 0;
                    $spf_item   = 'Tidak Perlu';

                    if ($kondisi_item === 'Baik') {
                        // Restore stok HANYA untuk barang jenis Aset yang kembali dalam kondisi Baik (bukan Habis Pakai)
                        if (($det['jenis_barang'] ?? 'Aset') === 'Aset') {
                            $restore_stok_stmt->execute([
                                'jml'      => $jml_unit,
                                'idsarana' => $det['id_sarana'],
                            ]);
                        }
                    } elseif ($kondisi_item === 'Rusak') {
                        // Rusak: Rp 50.000/unit (Siswa +25 poin; Guru tanpa poin)
                        $denda_item += 50000 * $jml_unit;
                        if (!$is_guru) {
                            $poin_pelanggaran_baru += 25;
                            $alasan_pelanggaran[] = "Pengembalian {$det['nama_sarana']} (x{$jml_unit}) dalam kondisi Rusak";
                        }
                    } elseif ($kondisi_item === 'Hilang') {
                        // Hilang: Rp 25.000/unit + Wajib Ganti Fisik (Siswa +50 poin; Guru tanpa poin)
                        $denda_item += 25000 * $jml_unit;
                        $spf_item = 'Wajib Mengganti';
                        $ada_wajib_mengganti = true;
                        if (!$is_guru) {
                            $poin_pelanggaran_baru += 50;
                            $alasan_pelanggaran[] = "{$det['nama_sarana']} (x{$jml_unit}) dilaporkan Hilang (Wajib Ganti Unit Fisik)";
                        }
                    }

                    $status_denda_item = $denda_item > 0 ? 'Belum Lunas' : 'Tidak Ada';
                    $update_det_stmt->execute([
                        'kondisi' => $kondisi_item,
                        'denda'   => $denda_item,
                        'sdenda'  => $status_denda_item,
                        'spf'     => $spf_item,
                        'id_det'  => $id_det,
                    ]);

                    $total_denda += $denda_item;
                }

                $status_penggantian = $ada_wajib_mengganti ? 'Wajib Mengganti' : 'Tidak Perlu';

                // Khusus Siswa: Catat poin & hitung SP (75+ poin = SP 3 & BANNED, wajib menghadap Guru BK)
                $new_sp = $user['status_sp'] ?? 'Aman';
                $total_poin_skrg = (int)($user['poin_pelanggaran'] ?? 0);
                $is_banned_now = ($user['status_akun'] ?? '') === 'banned' || $new_sp === 'SP 3' || (!$is_guru && $total_poin_skrg >= 75);

                if (!$is_guru && $poin_pelanggaran_baru > 0) {
                    $total_poin_skrg = $total_poin_skrg + $poin_pelanggaran_baru;

                    if ($total_poin_skrg >= 75) {
                        $new_sp = 'SP 3';
                        $is_banned_now = true;
                    } elseif ($total_poin_skrg >= 50) {
                        $new_sp = 'SP 2';
                    } elseif ($total_poin_skrg >= 25) {
                        $new_sp = 'SP 1';
                    } else {
                        $new_sp = 'Aman';
                    }

                    // Catat ke riwayat_pelanggaran
                    $ins_p = $pdo->prepare("
                        INSERT INTO riwayat_pelanggaran (id_user, id_peminjaman, jenis_pelanggaran, poin, keterangan)
                        VALUES (:uid, :pid, :jenis, :poin, :ket)
                    ");
                    $ins_p->execute([
                        'uid'   => $user['id_user'],
                        'pid'   => $id_peminjaman,
                        'jenis' => implode(', ', $alasan_pelanggaran),
                        'poin'  => $poin_pelanggaran_baru,
                        'ket'   => "Pelanggaran pada transaksi {$pem['kode_peminjaman']}"
                    ]);

                    // Update user poin & SP
                    $pdo->prepare("UPDATE users SET poin_pelanggaran = :poin, status_sp = :sp WHERE id_user = :uid")
                        ->execute([
                            'poin' => $total_poin_skrg,
                            'sp'   => $new_sp,
                            'uid'  => $user['id_user']
                        ]);
                }

                // Jika poin >= 75 (SP 3) maka akun otomatis dibanned; jika belum banned tapi ada denda/wajib ganti fisik maka suspended
                if (!$is_guru && $is_banned_now) {
                    $pdo->prepare("UPDATE users SET status_akun = 'banned', status_sp = 'SP 3' WHERE id_user = :uid")
                        ->execute(['uid' => $pem['id_user']]);
                } elseif ($total_denda > 0 || $status_penggantian === 'Wajib Mengganti') {
                    $pdo->prepare("UPDATE users SET status_akun = 'suspended' WHERE id_user = :uid AND status_akun != 'banned' AND status_sp != 'SP 3'")
                        ->execute(['uid' => $pem['id_user']]);
                }

                // Update status peminjaman jadi Selesai
                $pdo->prepare("UPDATE peminjaman SET status = 'Selesai' WHERE id_peminjaman = :id")
                    ->execute(['id' => $id_peminjaman]);

                $pdo->commit();

                $msg = 'Pengembalian sarana berhasil dicatat!';
                if (!$is_guru && $poin_pelanggaran_baru > 0) {
                    $msg .= " Siswa dikenakan +{$poin_pelanggaran_baru} Poin Pelanggaran (Total: {$total_poin_skrg} Poin, Status: {$new_sp}).";
                }
                if (!$is_guru && $is_banned_now) {
                    $msg .= " PERHATIAN: Poin siswa mencapai {$total_poin_skrg} (≥ 75 / SP 3), akun otomatis BANNED dan siswa wajib menghadap Guru BK untuk pembinaan & pemulihan akun.";
                }
                if ($total_denda > 0) {
                    $msg .= ' Denda sebesar ' . format_rupiah($total_denda) . ' telah dicatat.';
                }
                if ($status_penggantian === 'Wajib Mengganti') {
                    $msg .= ' Peminjam memiliki kewajiban Mengganti Unit Fisik Baru yang Hilang.';
                }
                set_flash('success', $msg);
            } else {
                $pdo->rollBack();
                set_flash('error', 'Transaksi tidak ditemukan atau sudah diselesaikan sebelumnya.');
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('error', 'Gagal memproses pengembalian: ' . $e->getMessage());
        }
    }
    header('Location: index.php');
    exit;
}

// Fetch active loans
$active_loans = $pdo->query("
    SELECT p.*, u.nama AS nama_peminjam, u.identitas, u.tipe_peminjam, u.poin_pelanggaran, u.status_sp
    FROM peminjaman p
    JOIN users u ON p.id_user = u.id_user
    WHERE p.status IN ('Dipinjam', 'Disetujui')
    ORDER BY p.tgl_selesai ASC
")->fetchAll();

// Fetch items that need physical replacement (Barang Hilang)
$pending_replacements = $pdo->query("
    SELECT d.id_detail, d.denda, d.status_denda, d.status_penggantian_fisik,
           p.kode_peminjaman, p.tgl_pengajuan,
           s.nama_sarana, s.kode_sarana,
           u.nama AS nama_peminjam, u.identitas, u.tipe_peminjam, u.status_sp
    FROM detail_peminjaman d
    JOIN peminjaman p ON d.id_peminjaman = p.id_peminjaman
    JOIN sarana_lab s ON d.id_sarana = s.id_sarana
    JOIN users u ON p.id_user = u.id_user
    WHERE d.status_penggantian_fisik = 'Wajib Mengganti'
    ORDER BY d.id_detail DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengembalian Sarana - RPS</title>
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
                <h1 class="text-sm sm:text-base font-bold text-white leading-tight truncate">Pengembalian Sarana RPS</h1>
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
        <?php $current_page = 'pengembalian'; $admin_base = '../'; include __DIR__ . '/../components/sidebar.php'; ?>

        <!-- Content -->
        <main class="flex-1 p-6 md:p-8 pb-24 md:pb-8 space-y-6 relative" style="z-index:1;">
            <?php if (isset($_SESSION['success'])): ?>
                <div class="p-4 bg-emerald-50 border-2 border-emerald-400 text-emerald-900 rounded-2xl text-sm flex items-center gap-3 shadow-sm">
                    <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <?= htmlspecialchars($_SESSION['success']); ?>
                </div>
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>

            <?php if (isset($_SESSION['error'])): ?>
                <div class="p-4 bg-red-50 border-2 border-red-400 text-red-900 rounded-2xl text-sm flex items-center gap-3 shadow-sm">
                    <svg class="w-5 h-5 text-red-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <?= htmlspecialchars($_SESSION['error']); ?>
                </div>
                <?php unset($_SESSION['error']); ?>
            <?php endif; ?>

            <!-- Section 1: Daftar Sarana Hilang yang Wajib Diganti Fisik -->
            <?php if (!empty($pending_replacements)): ?>
            <div class="bg-white border-2 border-red-400 rounded-2xl shadow-sm overflow-hidden">
                <div class="px-6 py-4 bg-red-600 border-b border-red-700 flex items-center justify-between gap-3 flex-wrap">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-white text-red-600 flex items-center justify-center font-bold shadow-sm shrink-0">
                            <svg class="w-5 h-5 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                        </div>
                        <div>
                            <h3 class="text-base font-bold text-white">Kewajiban Penggantian Unit Fisik (Barang Hilang)</h3>
                            <p class="text-xs text-red-100">Peminjam diwajibkan menyerahkan unit fisik baru yang sama/setara ke Petugas Lab Komputer.</p>
                        </div>
                    </div>
                    <span class="px-3 py-1 bg-white text-red-700 border border-red-200 rounded-full text-xs font-bold"><?= count($pending_replacements); ?> Barang Belum Diganti</span>
                </div>

                <div class="overflow-x-auto bg-white">
                    <table class="w-full text-left text-xs text-black">
                        <thead class="bg-blue-100 text-black font-bold border-b border-blue-200 uppercase">
                            <tr>
                                <th class="px-4 py-3">Kode Transaksi</th>
                                <th class="px-4 py-3">Peminjam</th>
                                <th class="px-4 py-3">Barang Hilang</th>
                                <th class="px-4 py-3">Status Denda Uang</th>
                                <th class="px-4 py-3 text-center">Aksi Petugas</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-blue-100 bg-white">
                            <?php foreach ($pending_replacements as $pr): ?>
                            <tr class="hover:bg-blue-50 transition">
                                <td class="px-4 py-3 font-mono font-bold text-black"><?= htmlspecialchars($pr['kode_peminjaman']); ?></td>
                                <td class="px-4 py-3">
                                    <span class="font-bold text-black block"><?= htmlspecialchars($pr['nama_peminjam']); ?></span>
                                    <span class="text-[11px] font-bold text-black">
                                        <?= $pr['tipe_peminjam'] === 'guru' ? 'Guru' : 'Siswa (' . htmlspecialchars($pr['status_sp']) . ')'; ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="font-bold text-black"><?= htmlspecialchars($pr['nama_sarana']); ?></span>
                                    <span class="text-black font-mono block text-[10px]"><?= htmlspecialchars($pr['kode_sarana']); ?></span>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="font-bold text-black">
                                        <?= format_rupiah($pr['denda']); ?> (<?= $pr['status_denda']; ?>)
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <form action="index.php" method="POST" onsubmit="return confirm('Apakah Anda yakin sudah menerima unit barang fisik pengganti dari peminjam ini? Stok sarana akan ditambahkan kembali.');">
                                        <?= csrf_field(); ?>
                                        <input type="hidden" name="action" value="terima_pengganti">
                                        <input type="hidden" name="id_detail" value="<?= $pr['id_detail']; ?>">
                                        <button type="submit" class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-bold shadow-sm transition inline-flex items-center gap-1.5">
                                            <svg class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                            Terima Barang Pengganti
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

            <!-- Section 2: Daftar Transaksi yang Sedang Dipinjam -->
            <div class="bg-white border border-blue-200 rounded-2xl overflow-hidden shadow-sm">
                <div class="px-6 py-4 bg-blue-100 border-b border-blue-200 flex items-center justify-between">
                    <div>
                        <h3 class="text-base font-bold text-black">Daftar Sarana yang Sedang Dipinjam</h3>
                        <p class="text-xs text-black">Pilih kondisi pengembalian sarana (Sistem otomatis memisahkan perlakuan Siswa vs Guru)</p>
                    </div>
                    <span class="text-xs text-black font-semibold">Total: <?= count($active_loans); ?> Transaksi Aktif</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-black">
                        <thead class="text-xs uppercase text-white bg-brand-900">
                            <tr>
                                <th class="px-5 py-3.5">Kode Transaksi</th>
                                <th class="px-5 py-3.5">Nama Peminjam</th>
                                <th class="px-5 py-3.5">Batas Kembali</th>
                                <th class="px-5 py-3.5">Detail Barang</th>
                                <th class="px-5 py-3.5 text-center">Proses Pengembalian</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-blue-100 bg-white">
                            <?php if (empty($active_loans)): ?>
                                <tr>
                                    <td colspan="5" class="px-6 py-8 text-center text-black">Tidak ada barang yang sedang dipinjam saat ini.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($active_loans as $row): ?>
                                    <?php
                                        $stmt_item = $pdo->prepare("
                                            SELECT d.*, s.nama_sarana 
                                            FROM detail_peminjaman d 
                                            JOIN sarana_lab s ON d.id_sarana = s.id_sarana 
                                            WHERE d.id_peminjaman = :id
                                        ");
                                        $stmt_item->execute(['id' => $row['id_peminjaman']]);
                                        $items = $stmt_item->fetchAll();

                                        $today_date = new DateTime('today');
                                        $due_date = new DateTime($row['tgl_selesai']);
                                        $is_late = $today_date > $due_date;
                                        $late_days = $is_late ? $today_date->diff($due_date)->days : 0;
                                        $is_guru = ($row['tipe_peminjam'] ?? 'siswa') === 'guru';
                                    ?>
                                    <tr class="hover:bg-blue-50 transition">
                                        <td class="px-5 py-4 font-mono text-xs font-bold text-black">
                                            <?= htmlspecialchars($row['kode_peminjaman']); ?>
                                        </td>
                                        <td class="px-5 py-4">
                                            <div class="flex items-center gap-1.5">
                                                <span class="font-bold text-black"><?= htmlspecialchars($row['nama_peminjam']); ?></span>
                                                <?php if ($is_guru): ?>
                                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-100 text-sky-800 border border-sky-300">Guru</span>
                                                <?php else: ?>
                                                    <?php
                                                        $sp_row = $row['status_sp'] ?? 'Aman';
                                                        $sp_cls = match($sp_row) {
                                                            'SP 3'  => 'bg-red-100 text-red-800 border-red-300',
                                                            'SP 1', 'SP 2' => 'bg-amber-100 text-amber-800 border-amber-300',
                                                            default => 'bg-emerald-100 text-emerald-800 border-emerald-300',
                                                        };
                                                    ?>
                                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border <?= $sp_cls; ?>">Siswa (<?= htmlspecialchars($sp_row); ?>)</span>
                                                <?php endif; ?>
                                            </div>
                                            <span class="text-xs text-black font-mono">ID: <?= htmlspecialchars($row['identitas']); ?></span>
                                        </td>
                                        <td class="px-5 py-4 text-xs">
                                            <span class="font-bold text-black block"><?= date('d/m/Y', strtotime($row['tgl_selesai'])); ?></span>
                                            <?php if ($is_late): ?>
                                                <span class="inline-block mt-0.5 px-2 py-0.5 bg-red-600 text-white border border-red-700 text-[10px] font-bold rounded">
                                                    TERLAMBAT (<?= $late_days; ?> hari)
                                                </span>
                                                <?php if (!$is_guru): ?>
                                                    <span class="block mt-0.5 text-[10px] text-red-700 font-semibold">
                                                        Denda: <?= format_rupiah($late_days * 5000); ?> (+10 Poin SP)
                                                    </span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="inline-block mt-0.5 px-2 py-0.5 bg-emerald-100 text-emerald-800 border border-emerald-300 text-[10px] font-bold rounded">Tepat Waktu</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-5 py-4 text-xs">
                                            <ul class="space-y-0.5 text-black">
                                                <?php foreach ($items as $it): ?>
                                                    <li>• <?= htmlspecialchars($it['nama_sarana']); ?> (x<?= $it['jumlah_pinjam']; ?>)</li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </td>
                                        <td class="px-5 py-4 text-center">
                                            <form action="index.php" method="POST" class="flex flex-col gap-2 max-w-xs mx-auto">
                                                <?= csrf_field(); ?>
                                                <input type="hidden" name="action" value="kembalikan">
                                                <input type="hidden" name="id_peminjaman" value="<?= $row['id_peminjaman']; ?>">
                                                
                                                <div class="space-y-2 text-left">
                                                    <?php foreach ($items as $it): ?>
                                                    <div>
                                                        <?php if (count($items) > 1): ?>
                                                        <label class="block text-[11px] font-bold text-black mb-0.5 truncate" title="<?= htmlspecialchars($it['nama_sarana']); ?>">
                                                            <?= htmlspecialchars($it['nama_sarana']); ?> (x<?= $it['jumlah_pinjam']; ?>)
                                                        </label>
                                                        <?php endif; ?>
                                                        <select name="kondisi_kembali[<?= (int)$it['id_detail']; ?>]" class="w-full bg-white border border-blue-300 rounded-lg px-2.5 py-1.5 text-xs text-black focus:outline-none focus:ring-2 focus:ring-blue-600 font-medium">
                                                            <option value="Baik" class="bg-white text-black">Kondisi: Baik (Normal)</option>
                                                            <option value="Rusak" class="bg-white text-black">Kondisi: Rusak <?= $is_guru ? '(Denda Rp 50rb/unit)' : '(Denda Rp 50rb/unit + 25 Poin)'; ?></option>
                                                            <option value="Hilang" class="bg-white text-black">Kondisi: Hilang <?= $is_guru ? '(Denda Rp 25rb/unit + Wajib Ganti Fisik)' : '(Denda Rp 25rb/unit + Wajib Ganti Fisik + 50 Poin)'; ?></option>
                                                        </select>
                                                    </div>
                                                    <?php endforeach; ?>
                                                </div>

                                                <button type="submit" class="w-full px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-semibold shadow-sm transition">
                                                    Proses Kembalikan
                                                </button>
                                            </form>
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








