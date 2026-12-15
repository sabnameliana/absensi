<?php
session_start();
include '../config/koneksi.php'; // Ubah jadi '../koneksi.php' jika file ada di luar folder config

if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Hitung Izin Pending untuk Badge Sidebar
$q_izin_pending = mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM perizinan WHERE status = 'pending'");
$total_izin_pending = mysqli_fetch_assoc($q_izin_pending)['total'];

// Filter Periode Bulan & Tahun (Mulai dari Desember 2026)
$periode = (isset($_GET['periode']) && preg_match('/^\d{4}-\d{2}$/', $_GET['periode']) && $_GET['periode'] >= '2026-12') 
    ? $_GET['periode'] 
    : date('Y-m');

$pecah_periode = explode('-', $periode);
$tahun = (int) $pecah_periode[0];
$bulan = (int) $pecah_periode[1];

if ($bulan < 1 || $bulan > 12) {
    $tahun = (int) date('Y');
    $bulan = (int) date('m');
    $periode = date('Y-m');
}

$nama_bulan = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];

// 1. Ambil Data Rekapitulasi per Pegawai dalam 1 Bulan (Semua Role)
$q_rekap = mysqli_query($koneksi, "
    SELECT 
        u.id_user,
        u.nama_lengkap,
        u.divisi,
        u.role,
        SUM(CASE WHEN p.status = 'hadir' THEN 1 ELSE 0 END) AS total_hadir,
        SUM(CASE WHEN p.status = 'telat' THEN 1 ELSE 0 END) AS total_telat,
        SUM(CASE WHEN p.status = 'alpha' THEN 1 ELSE 0 END) AS total_alpha,
        (
            SELECT COUNT(*) 
            FROM perizinan iz 
            WHERE iz.id_user = u.id_user 
              AND iz.status = 'approved' 
              AND MONTH(iz.tanggal_mulai) = '$bulan' 
              AND YEAR(iz.tanggal_mulai) = '$tahun'
        ) AS total_izin
    FROM user u
    LEFT JOIN presensi p 
        ON u.id_user = p.id_user 
        AND MONTH(p.tanggal) = '$bulan' 
        AND YEAR(p.tanggal) = '$tahun'
    GROUP BY u.id_user, u.nama_lengkap, u.divisi, u.role
    ORDER BY u.nama_lengkap ASC
");

$data_rekap = [];
while ($r = mysqli_fetch_assoc($q_rekap)) {
    $data_rekap[] = $r;
}

// 2. Ambil Data Rincian Log Harian dalam Bulan Terpilih
$q_detail = mysqli_query($koneksi, "
    SELECT p.*, u.nama_lengkap, u.divisi 
    FROM presensi p
    JOIN user u ON p.id_user = u.id_user
    WHERE MONTH(p.tanggal) = '$bulan' AND YEAR(p.tanggal) = '$tahun'
    ORDER BY p.tanggal DESC, p.jam_masuk ASC
");

$data_detail = [];
while ($d = mysqli_fetch_assoc($q_detail)) {
    $data_detail[] = $d;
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

<!-- ================= TAMPILAN LAYAR WEB (SEPERTI SEBELUMNYA) ================= -->
<div class="d-print-none">
    <!-- Navbar Khusus HP -->
    <nav class="navbar navbar-light bg-white border-bottom d-md-none px-3 py-2 sticky-top">
        <span class="navbar-brand fw-bold mb-0 fs-6">PRESENSI</span>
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

                <div class="p-3 border-bottom d-none d-md-block">
                    <div class="fw-bold text-dark fs-6">PRESENSI</div>
                    <small class="text-muted">Panel Administrator</small>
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
                            <a href="../logout.php" class="nav-link text-danger d-flex align-items-center gap-2">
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

                    <!-- Tabel 1: Rekapitulasi Total per Pegawai (Tampilan Web) -->
                    <div class="card rounded-2 mb-4">
                        <div class="card-header bg-white py-3">
                            <span class="fw-bold">Rekapitulasi Kehadiran Pegawai (<?= $nama_bulan[$bulan] . ' ' . $tahun; ?>)</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle text-nowrap mb-0">
                                <thead class="table-light">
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
                                                <?php if ($row['role'] === 'admin'): ?>
                                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle ms-1">Admin</span>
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

                    <!-- Tabel 2: Rincian Log Harian (Tampilan Web) -->
                    <div class="card rounded-2">
                        <div class="card-header bg-white py-3">
                            <span class="fw-bold">Rincian Log Presensi Harian</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle text-nowrap mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th class="ps-3">No</th>
                                        <th>Tanggal</th>
                                        <th>Nama Pegawai</th>
                                        <th>Divisi</th>
                                        <th>Jam Masuk</th>
                                        <th>Jam Keluar</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($data_detail) > 0): ?>
                                        <?php $no = 1; foreach ($data_detail as $log): ?>
                                        <tr>
                                            <td class="ps-3 text-muted"><?= $no++; ?></td>
                                            <td><?= date('d/m/Y', strtotime($log['tanggal'])); ?></td>
                                            <td class="fw-medium"><?= htmlspecialchars($log['nama_lengkap']); ?></td>
                                            <td><?= htmlspecialchars($log['divisi'] ?? '-'); ?></td>
                                            <td><?= $log['jam_masuk']; ?></td>
                                            <td><?= $log['jam_keluar'] ?? '<span class="text-muted">-</span>'; ?></td>
                                            <td>
                                                <?php if ($log['status'] === 'hadir'): ?>
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle">Hadir</span>
                                                <?php elseif ($log['status'] === 'telat'): ?>
                                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Telat</span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Alpha</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="7" class="text-center text-muted py-4">
                                                Tidak ada riwayat presensi pada bulan <?= $nama_bulan[$bulan] . ' ' . $tahun; ?>.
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

    <h6 class="fw-bold mb-2">A. Rekapitulasi Bulanan</h6>
    <table class="table table-bordered table-sm align-middle mb-4">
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
                    <td><?= htmlspecialchars($row['nama_lengkap']); ?></td>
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

    <h6 class="fw-bold mb-2">B. Rincian Log Harian</h6>
    <table class="table table-bordered table-sm align-middle mb-5">
        <thead class="table-light">
            <tr>
                <th class="text-center" width="40">No</th>
                <th>Tanggal</th>
                <th>Nama Pegawai</th>
                <th>Divisi</th>
                <th class="text-center">Jam Masuk</th>
                <th class="text-center">Jam Keluar</th>
                <th class="text-center">Status</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($data_detail) > 0): ?>
                <?php $no = 1; foreach ($data_detail as $log): ?>
                <tr>
                    <td class="text-center"><?= $no++; ?></td>
                    <td><?= date('d/m/Y', strtotime($log['tanggal'])); ?></td>
                    <td><?= htmlspecialchars($log['nama_lengkap']); ?></td>
                    <td><?= htmlspecialchars($log['divisi'] ?? '-'); ?></td>
                    <td class="text-center"><?= $log['jam_masuk']; ?></td>
                    <td class="text-center"><?= $log['jam_keluar'] ?? '-'; ?></td>
                    <td class="text-center text-capitalize"><?= htmlspecialchars($log['status']); ?></td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="7" class="text-center">Tidak ada riwayat presensi pada periode ini.</td></tr>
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