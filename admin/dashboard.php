<?php
session_start();
require_once '../config/koneksi.php'; // Ubah jadi '../koneksi.php' jika file ada di luar folder config

if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$hari_ini = date('Y-m-d');

// 1. Hitung Total Pegawai
$q_pegawai = mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM user WHERE role = 'user'");
$total_pegawai = mysqli_fetch_assoc($q_pegawai)['total'];

// 2. Hitung Hadir Tepat Waktu Hari Ini
$q_hadir = mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM presensi WHERE tanggal = '$hari_ini' AND status = 'hadir'");
$total_hadir = mysqli_fetch_assoc($q_hadir)['total'];

// 3. Hitung Telat Hari Ini
$q_telat = mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM presensi WHERE tanggal = '$hari_ini' AND status = 'telat'");
$total_telat = mysqli_fetch_assoc($q_telat)['total'];

// 4. Hitung Pengajuan Izin Pending
$q_izin = mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM perizinan WHERE status = 'pending'");
$total_izin_pending = mysqli_fetch_assoc($q_izin)['total'];

// 5. Ambil Daftar Absensi Hari Ini
$q_absen_hari_ini = mysqli_query($koneksi, "
    SELECT p.*, u.nama_lengkap, u.divisi 
    FROM presensi p 
    JOIN user u ON p.id_user = u.id_user 
    WHERE p.tanggal = '$hari_ini' 
    ORDER BY p.jam_masuk ASC
");
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin - E-Presensi</title>
    <link href="../asset/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f8f9fa;
            color: #212529;
            font-size: 0.925rem;
        }
        .sidebar {
            background-color: #ffffff;
            border-right: 1px solid #dee2e6;
        }
        @media (min-width: 768px) {
            .sidebar {
                width: 240px;
                min-height: 100vh;
                flex-shrink: 0;
            }
        }
        .brand-box {
            padding: 1.15rem 1.25rem;
            border-bottom: 1px solid #dee2e6;
        }
        .sidebar .nav-link {
            color: #495057;
            padding: 0.6rem 0.9rem;
            border-radius: 6px;
            margin-bottom: 4px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .sidebar .nav-link:hover {
            background-color: #f1f3f5;
            color: #0d6efd;
        }
        .sidebar .nav-link.active {
            background-color: #e7f1ff;
            color: #0d6efd;
        }
        .topbar {
            background-color: #ffffff;
            border-bottom: 1px solid #dee2e6;
        }
        .stat-card {
            background: #ffffff;
            border: 1px solid #dee2e6;
            border-radius: 6px;
        }
        .stat-label {
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #6c757d;
            font-weight: 600;
        }
        .table-card {
            background: #ffffff;
            border: 1px solid #dee2e6;
            border-radius: 6px;
        }
    </style>
</head>
<body>

<!-- Navbar Khusus HP -->
<nav class="navbar navbar-light bg-white border-bottom d-md-none px-3 py-2 sticky-top">
    <span class="navbar-brand fw-bold mb-0 fs-6">PRESENSI</span>
    <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebarMenu">
        Menu
    </button>
</nav>

<div class="d-md-flex">
    <!-- Sidebar Bersih -->
    <div class="offcanvas-md offcanvas-start sidebar" tabindex="-1" id="sidebarMenu">
        <div class="offcanvas-header border-bottom d-md-none">
            <h6 class="offcanvas-title fw-bold mb-0">PRESENSI</h6>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#sidebarMenu"></button>
        </div>

        <div class="brand-box d-none d-md-block">
            <div class="fw-bold text-dark fs-6">PRESENSI</div>
            <div class="text-muted" style="font-size: 0.78rem;">Panel Administrator</div>
        </div>

        <div class="p-3">
            <ul class="nav flex-column">
                <li class="nav-item">
                    <a href="dashboard.php" class="nav-link active">
                        <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
                        Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a href="kelola_user.php" class="nav-link">
                        <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        Data Pegawai
                    </a>
                </li>
                <li class="nav-item">
                    <a href="kelola_izin.php" class="nav-link justify-content-between">
                        <span class="d-flex align-items-center" style="gap: 10px;">
                            <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                            Perizinan
                        </span>
                        <?php if ($total_izin_pending > 0): ?>
                            <span class="badge bg-danger"><?= $total_izin_pending; ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="laporan.php" class="nav-link">
                        <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                        Rekap Laporan
                    </a>
                </li>
                <li class="nav-item">
                    <a href="pengaturan.php" class="nav-link">
                        <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                        Pengaturan
                    </a>
                </li>
                <li class="nav-item mt-3 pt-3 border-top">
                    <a href="../logout.php" class="nav-link text-danger">
                        <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                        Keluar
                    </a>
                </li>
            </ul>
        </div>
    </div>

    <!-- Area Konten -->
    <div class="flex-grow-1">
        <!-- Topbar Desktop -->
        <header class="topbar px-4 py-3 d-flex justify-content-between align-items-center">
            <div>
                <h6 class="fw-bold mb-0">Ringkasan Hari Ini</h6>
                <small class="text-muted"><?= date('l, d F Y'); ?></small>
            </div>
            <div class="text-end">
                <span class="badge bg-light text-dark border px-3 py-2 fw-normal">
                    Admin: <strong><?= htmlspecialchars($_SESSION['nama_lengkap']); ?></strong>
                </span>
            </div>
        </header>

        <main class="p-3 p-md-4">
            <!-- 4 Kartu Statistik dengan Aksen Garis Kiri -->
            <div class="row g-3 mb-4">
                <div class="col-6 col-xl-3">
                    <div class="stat-card border-start border-4 border-primary p-3 h-100">
                        <div class="stat-label mb-1">Total Pegawai</div>
                        <div class="fs-3 fw-bold"><?= $total_pegawai; ?></div>
                    </div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="stat-card border-start border-4 border-success p-3 h-100">
                        <div class="stat-label mb-1">Hadir Tepat Waktu</div>
                        <div class="fs-3 fw-bold text-success"><?= $total_hadir; ?></div>
                    </div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="stat-card border-start border-4 border-warning p-3 h-100">
                        <div class="stat-label mb-1">Terlambat</div>
                        <div class="fs-3 fw-bold text-warning"><?= $total_telat; ?></div>
                    </div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="stat-card border-start border-4 border-danger p-3 h-100">
                        <div class="stat-label mb-1">Izin Pending</div>
                        <div class="fs-3 fw-bold text-danger"><?= $total_izin_pending; ?></div>
                    </div>
                </div>
            </div>

            <!-- Tabel Kehadiran -->
            <div class="table-card">
                <div class="px-3 py-3 border-bottom d-flex justify-content-between align-items-center">
                    <span class="fw-bold">Log Kehadiran Pegawai</span>
                    <a href="laporan.php" class="btn btn-sm btn-primary">Rekap Bulanan</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle text-nowrap mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3" width="50">No</th>
                                <th>Nama Pegawai</th>
                                <th>Divisi</th>
                                <th>Jam Masuk</th>
                                <th>Jam Keluar</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($q_absen_hari_ini) > 0): ?>
                                <?php $no = 1; while ($row = mysqli_fetch_assoc($q_absen_hari_ini)): ?>
                                <tr>
                                    <td class="ps-3 text-muted"><?= $no++; ?></td>
                                    <td class="fw-medium"><?= htmlspecialchars($row['nama_lengkap']); ?></td>
                                    <td><?= htmlspecialchars($row['divisi'] ?? '-'); ?></td>
                                    <td><?= $row['jam_masuk']; ?></td>
                                    <td><?= $row['jam_keluar'] ?? '<span class="text-muted">-</span>'; ?></td>
                                    <td>
                                        <?php if ($row['status'] === 'hadir'): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle">Hadir</span>
                                        <?php elseif ($row['status'] === 'telat'): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Telat</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Alpha</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">
                                        Belum ada data presensi hari ini.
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

<script src="../asset/js/bootstrap.bundle.min.js"></script>
</body>
</html>