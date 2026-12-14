<?php
/**
 * Cetak & Export Laporan UKK RPL
 * Mendukung Laporan Transaksi Peminjaman dan Rekap Poin SP & Siswa Banned (Raport)
 * Admin & Petugas Panel
 */

require_once __DIR__ . '/../../config/koneksi.php';
check_role(['admin', 'petugas']);
ensure_banned_enum($pdo);

$tab           = (($_GET['tab'] ?? 'transaksi') === 'kedisiplinan') ? 'kedisiplinan' : 'transaksi';
$status_filter = sanitize($_GET['status'] ?? 'All');
$tgl_mulai     = sanitize($_GET['tgl_mulai'] ?? '');
$tgl_selesai   = sanitize($_GET['tgl_selesai'] ?? '');
$kelas_filter  = sanitize($_GET['kelas'] ?? 'All');
$sp_filter     = sanitize($_GET['sp_filter'] ?? 'All');
$export_type   = $_GET['export'] ?? '';

function safe_export_cell($val) {
    $str = (string)$val;
    if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $str;
    }
    return $str;
}

$kelas_list = $pdo->query("SELECT DISTINCT kelas FROM users WHERE kelas IS NOT NULL AND kelas <> '' ORDER BY kelas ASC")->fetchAll(PDO::FETCH_COLUMN);

$data_laporan = [];
$data_kedisiplinan = [];

if ($tab === 'transaksi') {
    $where = ["1=1"];
    $params = [];

    if ($status_filter !== 'All') {
        $where[] = "p.status = :status";
        $params['status'] = $status_filter;
    }
    if (!empty($tgl_mulai)) {
        $where[] = "DATE(p.tgl_pengajuan) >= :tgl_mulai";
        $params['tgl_mulai'] = $tgl_mulai;
    }
    if (!empty($tgl_selesai)) {
        $where[] = "DATE(p.tgl_pengajuan) <= :tgl_selesai";
        $params['tgl_selesai'] = $tgl_selesai;
    }
    if ($kelas_filter !== 'All' && $kelas_filter !== '') {
        $where[] = "u.kelas = :kelas";
        $params['kelas'] = $kelas_filter;
    }

    $where_sql = implode(" AND ", $where);

    $laporan_list = $pdo->prepare("
        SELECT p.*, u.nama AS nama_peminjam, u.identitas, u.role AS role_user, u.kelas, u.mapel,
               COALESCE(SUM(d.jumlah_pinjam), 0) AS total_barang,
               COALESCE(SUM(d.denda), 0) AS total_denda
        FROM peminjaman p
        JOIN users u ON p.id_user = u.id_user
        LEFT JOIN detail_peminjaman d ON p.id_peminjaman = d.id_peminjaman
        WHERE $where_sql
        GROUP BY p.id_peminjaman
        ORDER BY p.tgl_pengajuan DESC
    ");
    $laporan_list->execute($params);
    $data_laporan = $laporan_list->fetchAll();
} else {
    $where_sp = ["u.role = 'peminjam'", "u.tipe_peminjam = 'siswa'"];
    $params_sp = [];

    if ($kelas_filter !== 'All' && $kelas_filter !== '') {
        $where_sp[] = "u.kelas = :kelas";
        $params_sp['kelas'] = $kelas_filter;
    }

    if ($sp_filter === 'Bermasalah') {
        $where_sp[] = "(u.poin_pelanggaran > 0 OR u.status_sp != 'Aman' OR u.status_akun = 'banned')";
    } elseif ($sp_filter === 'Banned') {
        $where_sp[] = "(u.poin_pelanggaran >= 75 OR u.status_sp = 'SP 3' OR u.status_akun = 'banned')";
    } elseif (in_array($sp_filter, ['Aman', 'SP 1', 'SP 2', 'SP 3'], true)) {
        $where_sp[] = "u.status_sp = :sp";
        $params_sp['sp'] = $sp_filter;
    }

    $where_sp_sql = implode(" AND ", $where_sp);
    $st_sp = $pdo->prepare("
        SELECT u.id_user, u.nama, u.identitas, u.kelas, u.poin_pelanggaran, u.status_sp, u.status_akun,
               COUNT(rp.id_pelanggaran) AS total_pelanggaran
        FROM users u
        LEFT JOIN riwayat_pelanggaran rp ON u.id_user = rp.id_user
        WHERE $where_sp_sql
        GROUP BY u.id_user
        ORDER BY u.poin_pelanggaran DESC, u.kelas ASC, u.nama ASC
    ");
    $st_sp->execute($params_sp);
    $data_kedisiplinan = $st_sp->fetchAll();
}

// Proses Export CSV / Excel (.xls) sebelum output HTML
if (in_array($export_type, ['csv', 'xls'], true)) {
    $date_suffix = date('Ymd_His');
    $base_name = ($tab === 'kedisiplinan') ? "rekap_poin_sp_raport_$date_suffix" : "laporan_peminjaman_$date_suffix";

    if ($tab === 'transaksi') {
        $headers = ['No', 'Kode Peminjaman', 'Nama Peminjam', 'Identitas', 'Kelas / Mapel', 'Tgl Pengajuan', 'Tgl Mulai', 'Tgl Selesai', 'Jml Barang', 'Status', 'Denda (Rp)'];
        $rows = [];
        $no = 1;
        foreach ($data_laporan as $row) {
            $ket_kls = ($row['role_user'] ?? '') === 'peminjam' && ($row['kelas'] ?? '') !== ''
                ? $row['kelas']
                : (($row['mapel'] ?? '') !== '' ? $row['mapel'] : '-');
            $rows[] = [
                $no++,
                $row['kode_peminjaman'],
                $row['nama_peminjam'],
                $row['identitas'],
                $ket_kls,
                date('d/m/Y H:i', strtotime($row['tgl_pengajuan'])),
                date('d/m/Y', strtotime($row['tgl_mulai'])),
                date('d/m/Y', strtotime($row['tgl_selesai'])),
                (int)$row['total_barang'],
                $row['status'],
                (float)$row['total_denda'],
            ];
        }
    } else {
        $headers = ['No', 'NISN', 'Nama Siswa', 'Kelas', 'Jml Pelanggaran', 'Total Poin', 'Status SP', 'Status Akun', 'Keterangan Penilaian Raport'];
        $rows = [];
        $no = 1;
        foreach ($data_kedisiplinan as $row) {
            $poin = (int)$row['poin_pelanggaran'];
            $is_ban = ($row['status_akun'] === 'banned' || $row['status_sp'] === 'SP 3' || $poin >= 75);
            $ket_raport = $is_ban
                ? 'BANNED (SP 3 / >= 75 Poin) - Wajib Menghadap Guru BK'
                : ($poin > 0 ? 'Perlu Pembinaan (' . $row['status_sp'] . ')' : 'Baik / Aman');
            $rows[] = [
                $no++,
                $row['identitas'],
                $row['nama'],
                $row['kelas'] ?: '-',
                (int)$row['total_pelanggaran'],
                $poin,
                $row['status_sp'],
                strtoupper($row['status_akun']),
                $ket_raport,
            ];
        }
    }

    if ($export_type === 'csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $base_name . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM untuk Excel
        fputcsv($out, $headers);
        foreach ($rows as $r) {
            fputcsv($out, array_map('safe_export_cell', $r));
        }
        fclose($out);
        exit;
    } else {
        header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $base_name . '.xls"');
        echo "<html><head><meta charset='UTF-8'></head><body>";
        echo "<table border='1' cellpadding='6' cellspacing='0'>";
        echo "<thead><tr>";
        foreach ($headers as $h) {
            echo "<th style='background:#0f294a;color:#ffffff;font-weight:bold;'>" . htmlspecialchars($h) . "</th>";
        }
        echo "</tr></thead><tbody>";
        foreach ($rows as $r) {
            echo "<tr>";
            foreach ($r as $idx => $cell) {
                $safe = htmlspecialchars(safe_export_cell($cell));
                // Paksa kolom identitas/NISN tetap teks di Excel agar nol di depan tidak hilang
                $style = ($idx === 1 || $idx === 3) ? " style='mso-number-format:\"\\@\";'" : "";
                echo "<td$style>$safe</td>";
            }
            echo "</tr>";
        }
        echo "</tbody></table></body></html>";
        exit;
    }
}

$export_query_base = http_build_query([
    'tab'         => $tab,
    'status'      => $status_filter,
    'kelas'       => $kelas_filter,
    'tgl_mulai'   => $tgl_mulai,
    'tgl_selesai' => $tgl_selesai,
    'sp_filter'   => $sp_filter,
]);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Peminjaman &amp; Kedisiplinan - RPS</title>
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
    <style>
        @media print {
            @page {
                size: A4 landscape;
                margin: 12mm;
            }
            html, body {
                background: #ffffff !important;
                background-image: none !important;
                color: #000000 !important;
                height: auto !important;
                min-height: 0 !important;
                display: block !important;
                overflow: visible !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            nav, aside, .no-print {
                display: none !important;
            }
            .print-wrapper {
                display: block !important;
                overflow: visible !important;
            }
            .print-container {
                display: block !important;
                padding: 0 !important;
                margin: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
                overflow: visible !important;
                border: none !important;
                box-shadow: none !important;
            }
            .print-container,
            .print-container * {
                color: #000000 !important;
            }
            .print-header {
                border-bottom: 2px solid #000000 !important;
                padding-bottom: 10px !important;
                margin-bottom: 14px !important;
            }
            .print-table-card,
            .print-table-card * {
                background: transparent !important;
                background-color: transparent !important;
                box-shadow: none !important;
            }
            .print-table-card {
                border: 1px solid #000000 !important;
                border-radius: 0 !important;
                overflow: visible !important;
            }
            .print-table-scroll {
                overflow: visible !important;
            }
            table.print-table {
                width: 100% !important;
                border-collapse: collapse !important;
                table-layout: auto !important;
            }
            table.print-table thead {
                display: table-header-group !important;
            }
            table.print-table thead th {
                background-color: #e2e8f0 !important;
                color: #000000 !important;
                border: 1px solid #000000 !important;
                padding: 6px 8px !important;
                font-size: 10px !important;
                font-weight: 700 !important;
            }
            table.print-table tbody tr {
                break-inside: avoid !important;
                page-break-inside: avoid !important;
            }
            table.print-table tbody td {
                color: #000000 !important;
                border: 1px solid #64748b !important;
                padding: 6px 8px !important;
                font-size: 10px !important;
                white-space: normal !important;
                word-break: break-word !important;
            }
            .print-total-row td {
                background-color: #f1f5f9 !important;
                font-weight: 700 !important;
                border-top: 2px solid #000000 !important;
            }
            .print-badge {
                border: 1px solid #475569 !important;
                padding: 1px 6px !important;
            }
            .print-sign {
                display: grid !important;
                grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
                margin-top: 28px !important;
                break-inside: avoid !important;
                page-break-inside: avoid !important;
            }
        }
    </style>
</head>
<body class="min-h-screen flex flex-col font-sans text-black" style="background:linear-gradient(180deg,#ffffff 0%,#eff6ff 55%,#dbeafe 100%);">

    <!-- Topbar -->
    <nav class="border-b-2 border-blue-300 px-4 sm:px-6 py-3.5 flex items-center justify-between sticky top-0 z-30 shadow-lg no-print" style="background:linear-gradient(135deg,#0b2447 0%,#19376d 55%,#1d4ed8 100%);">
        <div class="flex items-center gap-3 min-w-0">
            <div class="w-11 h-11 rounded-2xl bg-white flex items-center justify-center shadow-md ring-2 ring-blue-300 shrink-0">
                <img src="<?= BASE_URL; ?>assets/img/logo_smk.jpg" alt="Logo SMK" class="w-8 h-8 object-contain rounded-xl">
            </div>
            <div class="min-w-0">
                <h1 class="text-sm sm:text-base font-bold text-white leading-tight truncate">Laporan RPS</h1>
                <p class="text-[11px] text-white truncate">Admin &amp; Petugas SMK Informatika Sumedang</p>
            </div>
        </div>
        <div class="flex items-center gap-2 flex-wrap justify-end">
            <a href="index.php?<?= htmlspecialchars($export_query_base . '&export=xls'); ?>" class="px-3 py-2 bg-white hover:bg-blue-100 text-black rounded-xl text-[11px] font-semibold border border-blue-200 shadow-sm transition">
                Export Excel
            </a>
            <a href="index.php?<?= htmlspecialchars($export_query_base . '&export=csv'); ?>" class="px-3 py-2 bg-blue-100 hover:bg-white text-black rounded-xl text-[11px] font-semibold border border-blue-200 shadow-sm transition">
                Export CSV
            </a>
            <button type="button" onclick="cetakLaporan()" class="px-3.5 py-2 bg-brand-700 hover:bg-brand-800 text-white rounded-xl text-[11px] font-semibold border border-blue-300 shadow-sm transition flex items-center gap-1.5">
                Cetak Laporan
            </button>
            <a href="<?= BASE_URL; ?>auth/logout.php" class="px-3 py-2 rounded-xl text-[11px] font-semibold border border-blue-200 transition duration-150 bg-white text-black hover:bg-blue-100">
                Keluar
            </a>
        </div>
    </nav>

    <div class="flex flex-1 relative print-wrapper" style="z-index:1;">
        <?php $current_page = 'laporan'; $admin_base = '../'; include __DIR__ . '/../components/sidebar.php'; ?>

        <!-- Content -->
        <main class="flex-1 p-6 md:p-8 pb-24 md:pb-8 space-y-6 print-container">

            <!-- Tab Jenis Laporan -->
            <div class="flex items-center gap-2 bg-white border border-blue-200 p-1.5 rounded-2xl shadow-sm w-fit flex-wrap no-print">
                <a href="index.php?tab=transaksi" class="px-5 py-2 rounded-xl text-xs sm:text-sm font-bold transition <?= $tab === 'transaksi' ? 'bg-brand-900 text-white shadow-sm' : 'text-black hover:bg-blue-100'; ?>">
                    Laporan Transaksi Peminjaman
                </a>
                <a href="index.php?tab=kedisiplinan" class="px-5 py-2 rounded-xl text-xs sm:text-sm font-bold transition <?= $tab === 'kedisiplinan' ? 'bg-brand-900 text-white shadow-sm' : 'text-black hover:bg-blue-100'; ?>">
                    Rekap Poin SP &amp; Siswa Banned (Raport)
                </a>
            </div>

            <?php if ($tab === 'transaksi'): ?>
                <!-- Filter Card: Transaksi -->
                <div class="bg-white border border-blue-200 rounded-2xl shadow-sm overflow-hidden no-print">
                    <div class="px-5 py-3.5 bg-blue-100 border-b border-blue-200">
                        <h3 class="text-sm font-bold text-black">Filter Laporan Transaksi</h3>
                    </div>
                    <form action="index.php" method="GET" class="p-5 grid grid-cols-1 sm:grid-cols-5 gap-4">
                        <input type="hidden" name="tab" value="transaksi">
                        <div>
                            <label class="block text-xs font-bold text-black mb-1">Status Transaksi</label>
                            <select name="status" class="w-full bg-white border border-blue-300 rounded-xl px-3 py-2 text-xs text-black focus:outline-none focus:ring-2 focus:ring-blue-600">
                                <option value="All" class="bg-white text-black" <?= $status_filter === 'All' ? 'selected' : ''; ?>>Semua Status</option>
                                <option value="Pending" class="bg-white text-black" <?= $status_filter === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="Disetujui" class="bg-white text-black" <?= $status_filter === 'Disetujui' ? 'selected' : ''; ?>>Disetujui</option>
                                <option value="Dipinjam" class="bg-white text-black" <?= $status_filter === 'Dipinjam' ? 'selected' : ''; ?>>Dipinjam</option>
                                <option value="Selesai" class="bg-white text-black" <?= $status_filter === 'Selesai' ? 'selected' : ''; ?>>Selesai</option>
                                <option value="Ditolak" class="bg-white text-black" <?= $status_filter === 'Ditolak' ? 'selected' : ''; ?>>Ditolak</option>
                                <option value="Dibatalkan" class="bg-white text-black" <?= $status_filter === 'Dibatalkan' ? 'selected' : ''; ?>>Dibatalkan</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-black mb-1">Kelas</label>
                            <select name="kelas" class="w-full bg-white border border-blue-300 rounded-xl px-3 py-2 text-xs text-black focus:outline-none focus:ring-2 focus:ring-blue-600">
                                <option value="All" class="bg-white text-black" <?= $kelas_filter === 'All' ? 'selected' : ''; ?>>Semua Kelas</option>
                                <?php foreach ($kelas_list as $kelas_item): ?>
                                    <option value="<?= htmlspecialchars($kelas_item); ?>" class="bg-white text-black" <?= $kelas_filter === $kelas_item ? 'selected' : ''; ?>>
                                        <?= htmlspecialchars($kelas_item); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-black mb-1">Tgl Mulai</label>
                            <input type="date" name="tgl_mulai" value="<?= htmlspecialchars($tgl_mulai); ?>" class="w-full bg-white border border-blue-300 rounded-xl px-3 py-2 text-xs text-black focus:outline-none focus:ring-2 focus:ring-blue-600">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-black mb-1">Tgl Selesai</label>
                            <input type="date" name="tgl_selesai" value="<?= htmlspecialchars($tgl_selesai); ?>" class="w-full bg-white border border-blue-300 rounded-xl px-3 py-2 text-xs text-black focus:outline-none focus:ring-2 focus:ring-blue-600">
                        </div>
                        <div class="flex items-end gap-2">
                            <button type="submit" class="w-full bg-brand-800 hover:bg-brand-900 text-white font-semibold py-2 px-4 rounded-xl text-xs shadow-sm transition">
                                Terapkan Filter
                            </button>
                            <a href="index.php?tab=transaksi" class="px-3 py-2 bg-blue-100 hover:bg-blue-200 text-black rounded-xl text-xs font-semibold border border-blue-300">
                                Reset
                            </a>
                        </div>
                    </form>
                </div>

                <!-- Print Header Document -->
                <div class="text-center border-b-2 border-blue-800 pb-4 mb-4 print-header">
                    <h2 class="text-xl font-bold uppercase text-black">Laporan Rekapitulasi Peminjaman Sarana &amp; Lab Komputer</h2>
                    <p class="text-xs text-black">Sistem Informasi Peminjaman Sarana Lab - Uji Kompetensi Keahlian (UKK) RPL</p>
                    <p class="text-xs text-black mt-1">Dicetak Tanggal: <span id="realtime-cetak" class="font-semibold"><?= date('d F Y H:i:s'); ?></span></p>
                </div>

                <!-- Printable Table -->
                <div class="bg-white border border-blue-200 rounded-2xl overflow-hidden shadow-sm print-table-card">
                    <div class="overflow-x-auto print-table-scroll">
                        <table class="w-full text-left text-xs text-black print-table">
                            <thead class="bg-brand-900 uppercase text-white">
                                <tr>
                                    <th class="px-4 py-3">No</th>
                                    <th class="px-4 py-3">Kode Peminjaman</th>
                                    <th class="px-4 py-3">Nama Peminjam</th>
                                    <th class="px-4 py-3">Kelas / Mapel</th>
                                    <th class="px-4 py-3">Tgl Pengajuan</th>
                                    <th class="px-4 py-3">Periode Pinjam</th>
                                    <th class="px-4 py-3 text-center">Jml Barang</th>
                                    <th class="px-4 py-3">Status</th>
                                    <th class="px-4 py-3 text-right">Denda</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-blue-100 bg-white">
                                <?php if (empty($data_laporan)): ?>
                                    <tr>
                                        <td colspan="9" class="px-4 py-6 text-center text-black">Tidak ada data laporan yang sesuai filter.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php 
                                        $no = 1; 
                                        $total_semua_denda = 0;
                                        foreach ($data_laporan as $row): 
                                            $total_semua_denda += $row['total_denda'];
                                    ?>
                                        <tr class="hover:bg-blue-50 transition">
                                            <td class="px-4 py-3 font-semibold text-black"><?= $no++; ?></td>
                                            <td class="px-4 py-3 font-mono font-bold text-black"><?= htmlspecialchars($row['kode_peminjaman']); ?></td>
                                            <td class="px-4 py-3">
                                                <span class="font-bold text-black block"><?= htmlspecialchars($row['nama_peminjam']); ?></span>
                                                <span class="text-[10px] text-black font-mono">ID: <?= htmlspecialchars($row['identitas']); ?></span>
                                            </td>
                                            <td class="px-4 py-3">
                                                <?php
                                                    $keterangan_kelas = ($row['role_user'] ?? '') === 'peminjam' && ($row['kelas'] ?? '') !== ''
                                                        ? htmlspecialchars($row['kelas'])
                                                        : (($row['mapel'] ?? '') !== '' ? htmlspecialchars($row['mapel']) : '-');
                                                ?>
                                                <span class="inline-flex px-2 py-1 rounded-md bg-blue-100 text-black border border-blue-300 font-semibold text-[10px] print-badge">
                                                    <?= $keterangan_kelas; ?>
                                                </span>
                                            </td>
                                            <td class="px-4 py-3 text-black"><?= date('d/m/Y H:i', strtotime($row['tgl_pengajuan'])); ?></td>
                                            <td class="px-4 py-3 font-medium text-black"><?= date('d/m/Y', strtotime($row['tgl_mulai'])); ?> - <?= date('d/m/Y', strtotime($row['tgl_selesai'])); ?></td>
                                            <td class="px-4 py-3 text-center font-bold text-black"><?= number_format($row['total_barang']); ?> item</td>
                                            <td class="px-4 py-3 font-bold text-black"><?= htmlspecialchars($row['status']); ?></td>
                                            <td class="px-4 py-3 text-right font-bold text-black"><?= format_rupiah($row['total_denda']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr class="bg-blue-100 font-bold border-t-2 border-blue-300 print-total-row">
                                        <td colspan="8" class="px-4 py-3 text-right uppercase text-black">Total Seluruh Denda:</td>
                                        <td class="px-4 py-3 text-right text-black"><?= format_rupiah($total_semua_denda); ?></td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            <?php else: ?>
                <!-- Tab 2: Rekap Poin SP & Siswa Banned (Untuk Wali Kelas / Raport) -->
                <?php
                    $cnt_siswa_total = count($data_kedisiplinan);
                    $cnt_aman = 0;
                    $cnt_sp = 0;
                    $cnt_banned = 0;
                    foreach ($data_kedisiplinan as $dk) {
                        $p = (int)$dk['poin_pelanggaran'];
                        if ($dk['status_akun'] === 'banned' || $dk['status_sp'] === 'SP 3' || $p >= 75) {
                            $cnt_banned++;
                        } elseif ($p > 0 || $dk['status_sp'] !== 'Aman') {
                            $cnt_sp++;
                        } else {
                            $cnt_aman++;
                        }
                    }
                ?>

                <!-- Filter Card: Kedisiplinan -->
                <div class="bg-white border border-blue-200 rounded-2xl shadow-sm overflow-hidden no-print">
                    <div class="px-5 py-3.5 bg-blue-100 border-b border-blue-200">
                        <h3 class="text-sm font-bold text-black">Filter Rekap Poin SP &amp; Siswa Banned (Wali Kelas / Raport)</h3>
                    </div>
                    <form action="index.php" method="GET" class="p-5 grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <input type="hidden" name="tab" value="kedisiplinan">
                        <div>
                            <label class="block text-xs font-bold text-black mb-1">Kelas Siswa</label>
                            <select name="kelas" class="w-full bg-white border border-blue-300 rounded-xl px-3 py-2 text-xs text-black focus:outline-none focus:ring-2 focus:ring-blue-600">
                                <option value="All" class="bg-white text-black" <?= $kelas_filter === 'All' ? 'selected' : ''; ?>>Semua Kelas</option>
                                <?php foreach ($kelas_list as $kelas_item): ?>
                                    <option value="<?= htmlspecialchars($kelas_item); ?>" class="bg-white text-black" <?= $kelas_filter === $kelas_item ? 'selected' : ''; ?>>
                                        <?= htmlspecialchars($kelas_item); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-black mb-1">Kategori Kedisiplinan</label>
                            <select name="sp_filter" class="w-full bg-white border border-blue-300 rounded-xl px-3 py-2 text-xs text-black focus:outline-none focus:ring-2 focus:ring-blue-600">
                                <option value="All" class="bg-white text-black" <?= $sp_filter === 'All' ? 'selected' : ''; ?>>Semua Siswa</option>
                                <option value="Bermasalah" class="bg-white text-black" <?= $sp_filter === 'Bermasalah' ? 'selected' : ''; ?>>Semua Siswa Bermasalah (Poin &gt; 0)</option>
                                <option value="Banned" class="bg-white text-black" <?= $sp_filter === 'Banned' ? 'selected' : ''; ?>>Siswa Banned (SP 3 / ≥ 75 Poin • Wajib BK)</option>
                                <option value="SP 3" class="bg-white text-black" <?= $sp_filter === 'SP 3' ? 'selected' : ''; ?>>SP 3</option>
                                <option value="SP 2" class="bg-white text-black" <?= $sp_filter === 'SP 2' ? 'selected' : ''; ?>>SP 2</option>
                                <option value="SP 1" class="bg-white text-black" <?= $sp_filter === 'SP 1' ? 'selected' : ''; ?>>SP 1</option>
                                <option value="Aman" class="bg-white text-black" <?= $sp_filter === 'Aman' ? 'selected' : ''; ?>>Aman</option>
                            </select>
                        </div>
                        <div class="flex items-end gap-2">
                            <button type="submit" class="w-full bg-brand-800 hover:bg-brand-900 text-white font-semibold py-2 px-4 rounded-xl text-xs shadow-sm transition">
                                Terapkan Filter
                            </button>
                            <a href="index.php?tab=kedisiplinan" class="px-3 py-2 bg-blue-100 hover:bg-blue-200 text-black rounded-xl text-xs font-semibold border border-blue-300">
                                Reset
                            </a>
                        </div>
                    </form>
                </div>

                <!-- Summary Stats Kedisiplinan -->
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 no-print">
                    <div class="bg-white border border-blue-200 rounded-2xl p-4 shadow-sm">
                        <span class="text-[10px] font-bold uppercase text-black">Total Siswa</span>
                        <p class="text-2xl font-extrabold text-black mt-1"><?= $cnt_siswa_total; ?></p>
                    </div>
                    <div class="bg-emerald-50 border border-emerald-200 rounded-2xl p-4 shadow-sm">
                        <span class="text-[10px] font-bold uppercase text-emerald-800">Status Aman</span>
                        <p class="text-2xl font-extrabold text-emerald-700 mt-1"><?= $cnt_aman; ?></p>
                    </div>
                    <div class="bg-amber-50 border border-amber-300 rounded-2xl p-4 shadow-sm">
                        <span class="text-[10px] font-bold uppercase text-amber-800">Dalam Pembinaan (SP 1–2)</span>
                        <p class="text-2xl font-extrabold text-amber-700 mt-1"><?= $cnt_sp; ?></p>
                    </div>
                    <div class="bg-red-600 border border-red-700 rounded-2xl p-4 shadow-sm text-white">
                        <span class="text-[10px] font-bold uppercase text-red-100">SP 3 / Banned (Wajib BK)</span>
                        <p class="text-2xl font-extrabold text-white mt-1"><?= $cnt_banned; ?></p>
                    </div>
                </div>

                <!-- Print Header Document: Kedisiplinan -->
                <div class="text-center border-b-2 border-blue-800 pb-4 mb-4 print-header">
                    <h2 class="text-xl font-bold uppercase text-black">Laporan Rekapitulasi Poin SP &amp; Siswa Banned Laboratorium</h2>
                    <p class="text-xs text-black">Dokumen Pendukung Penilaian Kedisiplinan Raport untuk Wali Kelas / Guru BK</p>
                    <p class="text-xs text-black mt-1">Dicetak Tanggal: <span id="realtime-cetak" class="font-semibold"><?= date('d F Y H:i:s'); ?></span></p>
                </div>

                <!-- Printable Table: Kedisiplinan -->
                <div class="bg-white border border-blue-200 rounded-2xl overflow-hidden shadow-sm print-table-card">
                    <div class="overflow-x-auto print-table-scroll">
                        <table class="w-full text-left text-xs text-black print-table">
                            <thead class="bg-brand-900 uppercase text-white">
                                <tr>
                                    <th class="px-4 py-3">No</th>
                                    <th class="px-4 py-3">NISN</th>
                                    <th class="px-4 py-3">Nama Siswa</th>
                                    <th class="px-4 py-3">Kelas</th>
                                    <th class="px-4 py-3 text-center">Jml Pelanggaran</th>
                                    <th class="px-4 py-3 text-center">Total Poin</th>
                                    <th class="px-4 py-3">Status SP</th>
                                    <th class="px-4 py-3">Status Akun</th>
                                    <th class="px-4 py-3">Keterangan Penilaian Raport</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-blue-100 bg-white">
                                <?php if (empty($data_kedisiplinan)): ?>
                                    <tr>
                                        <td colspan="9" class="px-4 py-6 text-center text-black">Tidak ada data siswa yang sesuai filter.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php $no = 1; foreach ($data_kedisiplinan as $dk): ?>
                                        <?php
                                            $poin = (int)$dk['poin_pelanggaran'];
                                            $is_ban = ($dk['status_akun'] === 'banned' || $dk['status_sp'] === 'SP 3' || $poin >= 75);
                                            $ket_raport = $is_ban
                                                ? 'BANNED (SP 3 / ≥ 75 Poin) - Wajib Menghadap Guru BK'
                                                : ($poin > 0 ? 'Perlu Pembinaan (' . $dk['status_sp'] . ')' : 'Baik / Aman');
                                            $sp_badge_lap = match($dk['status_sp']) {
                                                'SP 3'         => 'bg-red-100 text-red-800 border-red-300',
                                                'SP 1', 'SP 2' => 'bg-amber-100 text-amber-800 border-amber-300',
                                                default        => 'bg-emerald-100 text-emerald-800 border-emerald-300',
                                            };
                                            $akun_badge_lap = match($dk['status_akun']) {
                                                'aktif'     => 'bg-emerald-100 text-emerald-800 border-emerald-300',
                                                'suspended' => 'bg-amber-100 text-amber-800 border-amber-300',
                                                default     => 'bg-red-600 text-white border-red-700',
                                            };
                                        ?>
                                        <tr class="hover:bg-blue-50 transition">
                                            <td class="px-4 py-3 font-semibold text-black"><?= $no++; ?></td>
                                            <td class="px-4 py-3 font-mono font-bold text-black"><?= htmlspecialchars($dk['identitas']); ?></td>
                                            <td class="px-4 py-3 font-bold text-black"><?= htmlspecialchars($dk['nama']); ?></td>
                                            <td class="px-4 py-3 text-black"><?= htmlspecialchars($dk['kelas'] ?: '-'); ?></td>
                                            <td class="px-4 py-3 text-center font-bold text-black"><?= (int)$dk['total_pelanggaran']; ?>x</td>
                                            <td class="px-4 py-3 text-center font-extrabold text-black"><?= $poin; ?> / 75</td>
                                            <td class="px-4 py-3">
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border print-badge <?= $sp_badge_lap; ?>">
                                                    <?= htmlspecialchars($dk['status_sp']); ?>
                                                </span>
                                            </td>
                                            <td class="px-4 py-3">
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border print-badge <?= $akun_badge_lap; ?>">
                                                    <?= strtoupper($dk['status_akun']); ?>
                                                </span>
                                            </td>
                                            <td class="px-4 py-3 font-semibold text-black"><?= htmlspecialchars($ket_raport); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Sign Area for Printed PDF -->
            <div class="mt-12 hidden print:grid grid-cols-2 text-center text-xs print-sign">
                <div>
                    <p class="mb-16">Mengetahui,<br><?= $tab === 'kedisiplinan' ? 'Wali Kelas / Guru BK' : 'Kepala Laboratorium Komputer'; ?></p>
                    <p class="font-bold underline">( ______________________ )</p>
                </div>
                <div>
                    <p class="mb-16">Petugas Lab Komputer,<br>Penanggung Jawab</p>
                    <p class="font-bold underline"><?= htmlspecialchars($_SESSION['nama']); ?></p>
                </div>
            </div>

        </main>
    </div>

<script src="<?= BASE_URL; ?>assets/js/table-enhancer.js" defer></script>
<script>
function updatePrintClock() {
    const el = document.getElementById('realtime-cetak');
    if (!el) return;
    const now = new Date();
    const bulan = [
        'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    const pad = (n) => String(n).padStart(2, '0');
    const tgl = `${pad(now.getDate())} ${bulan[now.getMonth()]} ${now.getFullYear()}`;
    const jam = `${pad(now.getHours())}:${pad(now.getMinutes())}:${pad(now.getSeconds())}`;
    el.textContent = `${tgl} ${jam}`;
}

function cetakLaporan() {
    updatePrintClock();
    window.print();
}

updatePrintClock();
setInterval(updatePrintClock, 1000);
window.addEventListener('beforeprint', updatePrintClock);
</script>
</body>
</html>
