<?php
/**
 * Katalog Barang / Sarana Lab Komputer
 * Portal Peminjam
 */

require_once __DIR__ . '/../config/koneksi.php';
check_role(['peminjam']);

$user_id = (int)$_SESSION['user_id'];

$stmt_u = $pdo->prepare("SELECT status_akun, status_sp, tipe_peminjam, poin_pelanggaran FROM users WHERE id_user = :uid");
$stmt_u->execute(['uid' => $user_id]);
$u_row = $stmt_u->fetch();

$cek_tanggungan = $pdo->prepare("
    SELECT COUNT(*) FROM detail_peminjaman d
    JOIN peminjaman p ON d.id_peminjaman = p.id_peminjaman
    WHERE p.id_user = :uid AND (d.status_denda = 'Belum Lunas' OR d.status_penggantian_fisik = 'Wajib Mengganti')
");
$cek_tanggungan->execute(['uid' => $user_id]);

$is_banned = ($u_row['status_akun'] ?? '') === 'banned' ||
    (($u_row['tipe_peminjam'] ?? 'siswa') === 'siswa' && (($u_row['status_sp'] ?? '') === 'SP 3' || (int)($u_row['poin_pelanggaran'] ?? 0) >= 75));
$can_borrow = !$is_banned && ($u_row['status_akun'] ?? 'aktif') === 'aktif' && $cek_tanggungan->fetchColumn() == 0;

$kategori_list = $pdo->query("SELECT * FROM kategori ORDER BY nama_kategori ASC")->fetchAll();
$sarana_list = $pdo->query("
    SELECT s.*, k.nama_kategori
    FROM sarana_lab s
    LEFT JOIN kategori k ON s.id_kategori = k.id_kategori
    ORDER BY s.nama_sarana ASC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Katalog Barang - RPS</title>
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
                <h1 class="text-sm sm:text-base font-bold text-white leading-tight truncate">Katalog Barang RPS</h1>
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
        <?php $current_page = 'katalog'; include __DIR__ . '/components/sidebar.php'; ?>

        <main class="flex-1 p-4 sm:p-6 md:p-8 pb-24 md:pb-8 space-y-6">
            <div class="bg-white border border-blue-200 rounded-3xl overflow-hidden shadow-sm">
                <div class="px-6 py-5 bg-blue-100 border-b border-blue-200 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                    <div>
                        <h2 class="text-base font-bold text-black">Katalog Sarana &amp; Alat Lab Komputer</h2>
                        <p class="text-xs text-black mt-0.5">Cek stok, kondisi, dan keterangan barang sebelum meminjam</p>
                    </div>
                    <div class="flex flex-col sm:flex-row gap-2.5">
                        <select id="filter-kategori" onchange="filterKatalog()" class="bg-white border border-blue-300 rounded-xl px-3.5 py-2 text-xs text-black focus:outline-none focus:ring-2 focus:ring-blue-600">
                            <option value="" class="bg-white text-black">Semua Kategori</option>
                            <?php foreach ($kategori_list as $kat): ?>
                                <option value="<?= (int)$kat['id_kategori']; ?>" class="bg-white text-black"><?= htmlspecialchars($kat['nama_kategori']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" id="cari-katalog" oninput="filterKatalog()" placeholder="Cari nama atau kode alat..."
                               class="w-full sm:w-64 bg-white border border-blue-300 rounded-xl px-3.5 py-2 text-xs text-black placeholder-black/50 focus:outline-none focus:ring-2 focus:ring-blue-600">
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-xs text-black">
                        <thead class="bg-brand-900 uppercase text-white">
                            <tr>
                                <th class="px-5 py-3.5">Kode</th>
                                <th class="px-5 py-3.5">Nama Sarana</th>
                                <th class="px-5 py-3.5">Kategori &amp; Jenis</th>
                                <th class="px-5 py-3.5 text-center">Stok</th>
                                <th class="px-5 py-3.5">Kondisi</th>
                                <th class="px-5 py-3.5">Keterangan</th>
                                <th class="px-5 py-3.5 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-blue-100 bg-white">
                            <?php if (empty($sarana_list)): ?>
                                <tr><td colspan="7" class="px-6 py-8 text-center text-black">Belum ada data sarana lab.</td></tr>
                            <?php else: ?>
                                <?php foreach ($sarana_list as $sr): ?>
                                    <tr class="katalog-row hover:bg-blue-50 transition"
                                        data-kategori="<?= (int)($sr['id_kategori'] ?? 0); ?>"
                                        data-search="<?= strtolower(htmlspecialchars($sr['kode_sarana'] . ' ' . $sr['nama_sarana'] . ' ' . ($sr['nama_kategori'] ?? ''))); ?>">
                                        <td class="px-5 py-4 font-mono font-bold text-black"><?= htmlspecialchars($sr['kode_sarana']); ?></td>
                                        <td class="px-5 py-4 font-bold text-black text-sm"><?= htmlspecialchars($sr['nama_sarana']); ?></td>
                                        <td class="px-5 py-4 text-black">
                                            <span class="font-semibold block"><?= htmlspecialchars($sr['nama_kategori'] ?: 'Umum'); ?></span>
                                            <span class="text-[10px] px-2 py-0.5 rounded bg-blue-50 border border-blue-200 inline-block mt-0.5"><?= htmlspecialchars($sr['jenis_barang']); ?></span>
                                        </td>
                                        <td class="px-5 py-4 text-center font-extrabold text-sm text-black"><?= (int)$sr['stok']; ?></td>
                                        <td class="px-5 py-4">
                                            <?php
                                                $kat_kondisi_cls = match($sr['kondisi']) {
                                                    'Baik'   => 'bg-emerald-100 text-emerald-800 border-emerald-300',
                                                    'Rusak'  => 'bg-amber-100 text-amber-800 border-amber-300',
                                                    'Hilang' => 'bg-red-100 text-red-800 border-red-300',
                                                    default  => 'bg-slate-100 text-slate-700 border-slate-300',
                                                };
                                            ?>
                                            <span class="px-2.5 py-0.5 rounded-full font-bold border <?= $kat_kondisi_cls; ?>">
                                                <?= htmlspecialchars($sr['kondisi']); ?>
                                            </span>
                                        </td>
                                        <td class="px-5 py-4 text-black"><?= htmlspecialchars($sr['keterangan'] ?: '—'); ?></td>
                                        <td class="px-5 py-4 text-center">
                                            <?php if ($can_borrow && (int)$sr['stok'] > 0 && $sr['kondisi'] === 'Baik'): ?>
                                                <a href="ajukan.php?sarana=<?= (int)$sr['id_sarana']; ?>" class="px-3.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-bold transition inline-block shadow-sm">
                                                    Pinjam
                                                </a>
                                            <?php else: ?>
                                                <span class="px-3 py-1 <?= !$can_borrow ? 'bg-red-50 text-red-700 border-red-200' : 'bg-amber-50 text-amber-800 border-amber-200'; ?> border rounded-lg text-[11px] font-semibold inline-block">
                                                    <?= !$can_borrow ? 'Terkunci' : ((int)$sr['stok'] <= 0 ? 'Stok Habis' : 'Tidak Tersedia'); ?>
                                                </span>
                                            <?php endif; ?>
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

<script>
function filterKatalog() {
    const q = (document.getElementById('cari-katalog').value || '').trim().toLowerCase();
    const kat = document.getElementById('filter-kategori').value;
    document.querySelectorAll('.katalog-row').forEach(row => {
        const text = row.getAttribute('data-search') || '';
        const rowKat = row.getAttribute('data-kategori') || '';
        const matchText = q === '' || text.includes(q);
        const matchKat = kat === '' || rowKat === kat;
        row.classList.toggle('hidden', !(matchText && matchKat));
    });
}
</script>
<script src="<?= BASE_URL; ?>assets/js/table-enhancer.js" defer></script>

</body>
</html>
