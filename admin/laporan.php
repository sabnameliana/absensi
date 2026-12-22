<?php
session_start();
date_default_timezone_set('Asia/Jakarta');
include '../config/koneksi.php';

if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

// Pastikan kolom status_akun tersedia
$cek_kolom = mysqli_query($koneksi, "SHOW COLUMNS FROM user LIKE 'status_akun'");
if ($cek_kolom && mysqli_num_rows($cek_kolom) === 0) {
    mysqli_query($koneksi, "ALTER TABLE user ADD COLUMN status_akun ENUM('aktif', 'nonaktif') NOT NULL DEFAULT 'aktif'");
}

$hari_ini = date('Y-m-d');
$jam_now  = date('H:i:s');

// Hitung Izin Pending untuk Badge Sidebar
$q_izin_pending = mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM perizinan WHERE status = 'pending'");
$total_izin_pending = $q_izin_pending ? (int) mysqli_fetch_assoc($q_izin_pending)['total'] : 0;

// Filter Periode Bulan & Tahun (Mulai dari Desember 2026)
$periode = (isset($_GET['periode']) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $_GET['periode']) && $_GET['periode'] >= '2026-12')
    ? $_GET['periode']
    : date('Y-m');

$pecah_periode = explode('-', $periode);
$tahun = (int) $pecah_periode[0];
$bulan = (int) $pecah_periode[1];

$nama_bulan = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];

// Ambil Pengaturan Kantor (jam keluar baku & hari kerja)
$q_set = mysqli_query($koneksi, "SELECT * FROM pengaturan ORDER BY id_pengaturan ASC LIMIT 1");
$set   = $q_set ? mysqli_fetch_assoc($q_set) : null;
$jam_keluar_baku = $set['jam_keluar_baku'] ?? '16:00:00';

$hari_kerja = array_values(array_filter(
    array_map('intval', explode(',', $set['hari_kerja'] ?? '1,2,3,4,5')),
    function ($n) {
        return $n >= 1 && $n <= 7;
    }
));
if (empty($hari_kerja)) {
    $hari_kerja = [1, 2, 3, 4, 5];
}

$awal_bulan        = sprintf('%04d-%02d-01', $tahun, $bulan);
$jumlah_hari_bulan = (int) date('t', strtotime($awal_bulan));
$akhir_bulan       = sprintf('%04d-%02d-%02d', $tahun, $bulan, $jumlah_hari_bulan);

// 1. Ambil daftar hari libur khusus (jika tabel hari_libur tersedia)
$libur_map = [];
$cek_tbl_libur = mysqli_query($koneksi, "SHOW TABLES LIKE 'hari_libur'");
if ($cek_tbl_libur && mysqli_num_rows($cek_tbl_libur) > 0) {
    $sl = $koneksi->prepare("SELECT tanggal FROM hari_libur WHERE tanggal BETWEEN ? AND ?");
    if ($sl) {
        $sl->bind_param("ss", $awal_bulan, $akhir_bulan);
        $sl->execute();
        $res_l = $sl->get_result();
        while ($lb = $res_l->fetch_assoc()) {
            $libur_map[$lb['tanggal']] = true;
        }
    }
}

// 2. Ambil semua data presensi pada bulan terpilih (dikelompokkan per pegawai & tanggal)
$presensi_map = [];
$sp = $koneksi->prepare("SELECT id_user, tanggal, status FROM presensi WHERE tanggal BETWEEN ? AND ?");
if ($sp) {
    $sp->bind_param("ss", $awal_bulan, $akhir_bulan);
    $sp->execute();
    $res_p = $sp->get_result();
    while ($p = $res_p->fetch_assoc()) {
        $presensi_map[(int) $p['id_user']][$p['tanggal']] = $p['status'];
    }
}

// 3. Ambil semua izin/sakit approved yang bersinggungan dengan bulan terpilih
$izin_map = [];
$si = $koneksi->prepare("SELECT id_user, tanggal_mulai, tanggal_selesai FROM perizinan
                         WHERE status = 'approved' AND tanggal_mulai <= ? AND tanggal_selesai >= ?");
if ($si) {
    $si->bind_param("ss", $akhir_bulan, $awal_bulan);
    $si->execute();
    $res_i = $si->get_result();
    while ($iz = $res_i->fetch_assoc()) {
        $izin_map[(int) $iz['id_user']][] = [
            'tanggal_mulai'   => $iz['tanggal_mulai'],
            'tanggal_selesai' => $iz['tanggal_selesai'],
        ];
    }
}

// 4. Hitung Rekapitulasi per Pegawai (Khusus Role 'user', Admin tidak ditampilkan)
$q_users = mysqli_query($koneksi, "SELECT * FROM user WHERE role = 'user' ORDER BY nama_lengkap ASC");
$data_rekap = [];

if ($q_users) {
    while ($u = mysqli_fetch_assoc($q_users)) {
        $id_u           = (int) $u['id_user'];
        $status_akun    = $u['status_akun'] ?? 'aktif';
        $tgl_mulai_akun = !empty($u['created_at']) ? date('Y-m-d', strtotime($u['created_at'])) : null;
        $tgl_nonaktif   = !empty($u['tgl_nonaktif']) ? date('Y-m-d', strtotime($u['tgl_nonaktif'])) : null;

        $total_hadir = 0;
        $total_telat = 0;
        $total_izin  = 0;
        $total_alpha = 0;

        for ($d = 1; $d <= $jumlah_hari_bulan; $d++) {
            $tgl = sprintf('%04d-%02d-%02d', $tahun, $bulan, $d);

            // Jika sudah ada catatan di tabel presensi pada tanggal ini
            if (isset($presensi_map[$id_u][$tgl])) {
                $st = $presensi_map[$id_u][$tgl];
                if ($st === 'hadir') {
                    $total_hadir++;
                } elseif ($st === 'telat') {
                    $total_telat++;
                } else {
                    $total_alpha++;
                }
                continue;
            }

            // Lewati hari libur khusus & hari di luar hari_kerja
            $is_libur = isset($libur_map[$tgl]) || !in_array((int) date('N', strtotime($tgl)), $hari_kerja, true);
            if ($is_libur) {
                continue;
            }

            // Cek apakah tanggal masuk rentang izin/sakit yang disetujui
            $ada_izin = false;
            if (!empty($izin_map[$id_u])) {
                foreach ($izin_map[$id_u] as $iz) {
                    if ($tgl >= $iz['tanggal_mulai'] && $tgl <= $iz['tanggal_selesai']) {
                        $ada_izin = true;
                        break;
                    }
                }
            }

            if ($ada_izin) {
                $total_izin++;
            } else {
                // Dihitung alpha otomatis jika hari kerja sudah lewat (atau hari ini sudah lewat jam keluar baku)
                $sudah_lewat     = ($tgl < $hari_ini) || ($tgl === $hari_ini && $jam_now > $jam_keluar_baku);
                $sudah_terdaftar = ($tgl_mulai_akun === null || $tgl >= $tgl_mulai_akun);
                $masih_aktif     = ($status_akun === 'aktif') || ($tgl_nonaktif !== null && $tgl <= $tgl_nonaktif);

                if ($sudah_lewat && $sudah_terdaftar && $masih_aktif) {
                    $total_alpha++;
                }
            }
        }

        if ($status_akun === 'aktif' || ($total_hadir + $total_telat + $total_alpha + $total_izin) > 0) {
            $data_rekap[] = [
                'id_user'      => $id_u,
                'nama_lengkap' => $u['nama_lengkap'],
                'divisi'       => $u['divisi'] ?? null,
                'status_akun'  => $status_akun,
                'total_hadir'  => $total_hadir,
                'total_telat'  => $total_telat,
                'total_izin'   => $total_izin,
                'total_alpha'  => $total_alpha,
            ];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekap Laporan - Presensi</title>
    <link href="../asset/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light text-dark">

<!-- ================= TAMPILAN LAYAR WEB ================= -->
<div class="d-print-none">
    <!-- Navbar Khusus HP -->
    <nav class="navbar navbar-light bg-white border-bottom d-md-none px-3 py-2 sticky-top">
    <span class="navbar-brand mb-0 d-flex align-items-center">
        <img src="../asset/img/logo-rsdi.png" alt="Logo Rumah Sakit"
             style="height: 32px; width: auto; object-fit: contain;">
    </span>
    <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebarMenu">
        Menu
    </button>
</nav>

    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 offcanvas-md offcanvas-start bg-white border-end min-vh-100 p-0" tabindex="-1" id="sidebarMenu">
                <div class="offcanvas-header border-bottom d-md-none">
                    <h6 class="offcanvas-title fw-bold mb-0">PRESENSI</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#sidebarMenu"></button>
                </div>

                 <div class="px-3 py-2 border-bottom d-none d-md-flex align-items-center justify-content-center" style="min-height: 72px;">
                    <img src="../asset/img/logo-rsdi.png" alt="Logo Rumah Sakit"
                        style="max-height: 50px; max-width: 100%; width: auto; object-fit: contain;">
                </div>

                <div class="p-3">
                    <ul class="nav nav-pills flex-column gap-1">
                        <li class="nav-item">
                            <a href="dashboard.php" class="nav-link text-dark d-flex align-items-center gap-2">
                                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
                                Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="kelolauser.php" class="nav-link text-dark d-flex align-items-center gap-2">
                                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                                Data Pegawai
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="kelola_izin.php" class="nav-link text-dark d-flex justify-content-between align-items-center">
                                <span class="d-flex align-items-center gap-2">
                                    <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                                    Perizinan
                                </span>
                                <?php if ($total_izin_pending > 0): ?>
                                    <span class="badge bg-danger"><?= $total_izin_pending; ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="laporan.php" class="nav-link active d-flex align-items-center gap-2">
                                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                                Rekap Laporan
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="pengaturan.php" class="nav-link text-dark d-flex align-items-center gap-2">
                                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                                Pengaturan
                            </a>
                        </li>
                        <li class="nav-item mt-3 pt-3 border-top">
                            <a href="../logout.php"
                                class="nav-link text-danger d-flex align-items-center gap-2"
                                onclick="return confirm('Yakin ingin keluar dari akun?');">
                                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                                Keluar
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Area Konten -->
            <div class="col-md-9 col-lg-10 p-0">
                <!-- Topbar -->
                <header class="bg-white border-bottom px-4 py-3 d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="fw-bold mb-0">Rekap Laporan Presensi</h6>
                        <small class="text-muted">Periode: <?= $nama_bulan[$bulan] . ' ' . $tahun; ?></small>
                    </div>
                    <div>
                        <span class="badge bg-light text-dark border px-3 py-2 fw-normal">
                            Admin: <strong><?= htmlspecialchars($_SESSION['nama_lengkap']); ?></strong>
                        </span>
                    </div>
                </header>

                <main class="p-3 p-md-4">
                    <!-- Filter Periode & Tombol Cetak -->
                    <div class="card rounded-2 mb-4">
                        <div class="card-body p-3">
                            <form method="GET" class="row g-2 align-items-end">
                                <div class="col-12 col-sm-6 col-md-4">
                                    <label class="form-label small fw-semibold mb-1">Pilih Bulan & Tahun</label>
                                    <input type="month" name="periode" class="form-control form-control-sm" min="2026-12" value="<?= htmlspecialchars($periode); ?>" required>
                                </div>
                                <div class="col-12 col-sm-6 col-md-8 d-flex flex-wrap gap-2 justify-content-md-end mt-3 mt-md-0">
                                    <button type="submit" class="btn btn-sm btn-primary">Tampilkan</button>
                                    <a href="laporan.php" class="btn btn-sm btn-outline-secondary">Bulan Ini</a>
                                    <button type="button" onclick="window.print()" class="btn btn-sm btn-dark">Cetak / PDF</button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Tabel Rekapitulasi Total per Pegawai (Tinggi dibatasi ~10 baris + scroll) -->
                    <div class="card rounded-2">
                        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                            <span class="fw-bold">Rekapitulasi Kehadiran Pegawai (<?= $nama_bulan[$bulan] . ' ' . $tahun; ?>)</span>
                            <small class="text-muted">Total: <?= count($data_rekap); ?> Pegawai</small>
                        </div>
                        <div class="table-responsive" style="max-height: 480px; overflow-y: auto;">
                            <table class="table table-hover align-middle text-nowrap mb-0">
                                <thead class="table-light sticky-top">
                                    <tr>
                                        <th class="ps-3">No</th>
                                        <th>Nama Pegawai</th>
                                        <th>Divisi</th>
                                        <th class="text-center">Hadir</th>
                                        <th class="text-center">Terlambat</th>
                                        <th class="text-center">Izin / Sakit</th>
                                        <th class="text-center">Alpha</th>
                                        <th class="text-center">Total Masuk</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($data_rekap) > 0): ?>
                                        <?php $no = 1; foreach ($data_rekap as $row): ?>
                                        <?php $total_masuk = (int)$row['total_hadir'] + (int)$row['total_telat']; ?>
                                        <tr>
                                            <td class="ps-3 text-muted"><?= $no++; ?></td>
                                            <td class="fw-medium">
                                                <?= htmlspecialchars($row['nama_lengkap']); ?>
                                                <?php if ($row['status_akun'] === 'nonaktif'): ?>
                                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle ms-1">Nonaktif</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= htmlspecialchars($row['divisi'] ?? '-'); ?></td>
                                            <td class="text-center">
                                                <span class="badge bg-success-subtle text-success border border-success-subtle"><?= $row['total_hadir']; ?></span>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle"><?= $row['total_telat']; ?></span>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle"><?= $row['total_izin']; ?></span>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle"><?= $row['total_alpha']; ?></span>
                                            </td>
                                            <td class="text-center fw-bold"><?= $total_masuk; ?> hari</td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="8" class="text-center text-muted py-4">
                                                Belum ada data pegawai.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </main>
            </div>
        </div>
    </div>
</div>

<!-- ================= TAMPILAN KERTAS CETAK / PDF (FORMAT LAPORAN RESMI) ================= -->
<div class="d-none d-print-block bg-white p-4">
    <div class="text-center border-bottom border-dark pb-3 mb-4">
        <h5 class="fw-bold mb-1">LAPORAN REKAPITULASI PRESENSI PEGAWAI</h5>
        <div>Periode: <?= $nama_bulan[$bulan] . ' ' . $tahun; ?></div>
    </div>

    <table class="table table-bordered table-sm align-middle mb-5">
        <thead class="table-light">
            <tr>
                <th class="text-center" width="40">No</th>
                <th>Nama Pegawai</th>
                <th>Divisi</th>
                <th class="text-center">Hadir</th>
                <th class="text-center">Telat</th>
                <th class="text-center">Izin</th>
                <th class="text-center">Alpha</th>
                <th class="text-center">Total Masuk</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($data_rekap) > 0): ?>
                <?php $no = 1; foreach ($data_rekap as $row): ?>
                <?php $total_masuk = (int)$row['total_hadir'] + (int)$row['total_telat']; ?>
                <tr>
                    <td class="text-center"><?= $no++; ?></td>
                    <td>
                        <?= htmlspecialchars($row['nama_lengkap']); ?>
                        <?= $row['status_akun'] === 'nonaktif' ? ' (Nonaktif)' : ''; ?>
                    </td>
                    <td><?= htmlspecialchars($row['divisi'] ?? '-'); ?></td>
                    <td class="text-center"><?= $row['total_hadir']; ?></td>
                    <td class="text-center"><?= $row['total_telat']; ?></td>
                    <td class="text-center"><?= $row['total_izin']; ?></td>
                    <td class="text-center"><?= $row['total_alpha']; ?></td>
                    <td class="text-center fw-bold"><?= $total_masuk; ?> hari</td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="8" class="text-center">Belum ada data pegawai.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <!-- Kolom Tanda Tangan -->
    <div class="row mt-4">
        <div class="col-6 offset-6 text-center">
            <div>Dicetak pada: <?= date('d/m/Y'); ?></div>
            <div class="mb-5">Mengetahui, Administrator</div>
            <div class="fw-bold text-decoration-underline"><?= htmlspecialchars($_SESSION['nama_lengkap']); ?></div>
        </div>
    </div>
</div>

<script src="../asset/js/bootstrap.bundle.min.js"></script>
</body>
</html>