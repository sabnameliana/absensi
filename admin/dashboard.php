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
$nama_hari  = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$nama_bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$tanggal_label = $nama_hari[(int) date('w')] . ', ' . date('d') . ' ' . $nama_bulan[(int) date('n')] . ' ' . date('Y');

// 1. Hitung Total Pegawai Aktif (Hanya role 'user', Admin tidak dihitung)
$q_pegawai = mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM user WHERE role = 'user' AND status_akun = 'aktif'");
$total_pegawai = $q_pegawai ? (int) mysqli_fetch_assoc($q_pegawai)['total'] : 0;

// 2. Hitung Hadir Tepat Waktu Hari Ini (Khusus role 'user')
$st_hadir = $koneksi->prepare("SELECT COUNT(*) AS total FROM presensi p JOIN user u ON p.id_user = u.id_user WHERE p.tanggal = ? AND p.status = 'hadir' AND u.role = 'user'");
$st_hadir->bind_param("s", $hari_ini);
$st_hadir->execute();
$total_hadir = (int) $st_hadir->get_result()->fetch_assoc()['total'];

// 3. Hitung Telat Hari Ini (Khusus role 'user')
$st_telat = $koneksi->prepare("SELECT COUNT(*) AS total FROM presensi p JOIN user u ON p.id_user = u.id_user WHERE p.tanggal = ? AND p.status = 'telat' AND u.role = 'user'");
$st_telat->bind_param("s", $hari_ini);
$st_telat->execute();
$total_telat = (int) $st_telat->get_result()->fetch_assoc()['total'];

// 4. Hitung Pengajuan Izin Pending (Khusus role 'user')
$q_izin = mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM perizinan iz JOIN user u ON iz.id_user = u.id_user WHERE iz.status = 'pending' AND u.role = 'user'");
$total_izin_pending = $q_izin ? (int) mysqli_fetch_assoc($q_izin)['total'] : 0;

// 5. Ambil Daftar Absensi Hari Ini
$st_absen = $koneksi->prepare("
    SELECT p.*, u.nama_lengkap, u.divisi
    FROM presensi p
    JOIN user u ON p.id_user = u.id_user
    WHERE p.tanggal = ? AND u.role = 'user'
    ORDER BY p.jam_masuk ASC
");
$st_absen->bind_param("s", $hari_ini);
$st_absen->execute();
$res_absen_hari_ini = $st_absen->get_result();
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin - Presensi</title>
    <link href="../asset/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light text-dark">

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
                            <a href="dashboard.php" class="nav-link active d-flex align-items-center gap-2">
                                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <rect x="3" y="3" width="7" height="7" />
                                    <rect x="14" y="3" width="7" height="7" />
                                    <rect x="14" y="14" width="7" height="7" />
                                    <rect x="3" y="14" width="7" height="7" />
                                </svg>
                                Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="kelolauser.php" class="nav-link text-dark d-flex align-items-center gap-2">
                                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" />
                                    <circle cx="9" cy="7" r="4" />
                                    <path d="M23 21v-2a4 4 0 0 0-3-3.87" />
                                    <path d="M16 3.13a4 4 0 0 1 0 7.75" />
                                </svg>
                                Data Pegawai
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="kelola_izin.php" class="nav-link text-dark d-flex justify-content-between align-items-center">
                                <span class="d-flex align-items-center gap-2">
                                    <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                        <polyline points="14 2 14 8 20 8" />
                                    </svg>
                                    Perizinan
                                </span>
                                <?php if ($total_izin_pending > 0): ?>
                                    <span class="badge bg-danger"><?= $total_izin_pending; ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="laporan.php" class="nav-link text-dark d-flex align-items-center gap-2">
                                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <line x1="18" y1="20" x2="18" y2="10" />
                                    <line x1="12" y1="20" x2="12" y2="4" />
                                    <line x1="6" y1="20" x2="6" y2="14" />
                                </svg>
                                Rekap Laporan
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="pengaturan.php" class="nav-link text-dark d-flex align-items-center gap-2">
                                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <circle cx="12" cy="12" r="3" />
                                    <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z" />
                                </svg>
                                Pengaturan
                            </a>
                        </li>
                        <li class="nav-item mt-3 pt-3 border-top">
                            <a href="../logout.php"
                                class="nav-link text-danger d-flex align-items-center gap-2"
                                onclick="return confirm('Yakin ingin keluar dari akun?');">
                                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
                                    <polyline points="16 17 21 12 16 7" />
                                    <line x1="21" y1="12" x2="9" y2="12" />
                                </svg>
                                Keluar
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Area Konten -->
            <div class="col-md-9 col-lg-10 p-0">
                <!-- Topbar -->
                <header class="bg-white border-bottom px-3 px-md-4 py-3 d-flex flex-wrap gap-2 justify-content-between align-items-center">
                    <div>
                        <h6 class="fw-bold mb-0">Ringkasan Hari Ini</h6>
                        <small class="text-muted"><?= $tanggal_label; ?></small>
                    </div>
                    <div>
                        <span class="badge bg-light text-dark border px-3 py-2 fw-normal">
                            Admin: <strong><?= htmlspecialchars($_SESSION['nama_lengkap']); ?></strong>
                        </span>
                    </div>
                </header>

                <main class="p-3 p-md-4">
                    <!-- 4 Kartu Statistik -->
                    <div class="row g-3 mb-4">
                        <div class="col-6 col-xl-3">
                            <div class="card border-0 border-start border-4 border-primary rounded-2 h-100">
                                <div class="card-body p-3">
                                    <div class="small text-uppercase text-muted fw-semibold mb-1">Total Pegawai</div>
                                    <div class="fs-3 fw-bold"><?= $total_pegawai; ?></div>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-xl-3">
                            <div class="card border-0 border-start border-4 border-success rounded-2 h-100">
                                <div class="card-body p-3">
                                    <div class="small text-uppercase text-muted fw-semibold mb-1">Hadir Tepat Waktu</div>
                                    <div class="fs-3 fw-bold text-success"><?= $total_hadir; ?></div>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-xl-3">
                            <div class="card border-0 border-start border-4 border-warning rounded-2 h-100">
                                <div class="card-body p-3">
                                    <div class="small text-uppercase text-muted fw-semibold mb-1">Terlambat</div>
                                    <div class="fs-3 fw-bold text-warning"><?= $total_telat; ?></div>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-xl-3">
                            <div class="card border-0 border-start border-4 border-danger rounded-2 h-100">
                                <div class="card-body p-3">
                                    <div class="small text-uppercase text-muted fw-semibold mb-1">Izin Pending</div>
                                    <div class="fs-3 fw-bold text-danger"><?= $total_izin_pending; ?></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tabel Kehadiran -->
                    <div class="card rounded-2">
                        <div class="card-header bg-white py-3">
                            <span class="fw-bold">Log Kehadiran Pegawai</span>
                        </div>
                        <div class="table-responsive" style="max-height: 480px; overflow-y: auto;">
                            <table class="table table-hover align-middle text-nowrap mb-0">
                                <thead class="table-light sticky-top">
                                    <tr>
                                        <th class="ps-3">No</th>
                                        <th>Nama Pegawai</th>
                                        <th>Divisi</th>
                                        <th>Jam Masuk</th>
                                        <th>Jam Keluar</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($res_absen_hari_ini && $res_absen_hari_ini->num_rows > 0): ?>
                                        <?php $no = 1;
                                        while ($row = $res_absen_hari_ini->fetch_assoc()): ?>
                                            <tr>
                                                <td class="ps-3 text-muted"><?= $no++; ?></td>
                                                <td class="fw-medium"><?= htmlspecialchars($row['nama_lengkap']); ?></td>
                                                <td><?= htmlspecialchars($row['divisi'] ?? '-'); ?></td>
                                                <td><?= htmlspecialchars($row['jam_masuk'] ?? '-'); ?></td>
                                                <td><?= !empty($row['jam_keluar']) ? htmlspecialchars($row['jam_keluar']) : '<span class="text-muted">-</span>'; ?></td>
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
    </div>

    <script src="../asset/js/bootstrap.bundle.min.js"></script>
</body>

</html>