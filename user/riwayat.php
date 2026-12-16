<?php
session_start();
date_default_timezone_set('Asia/Jakarta');
include '../config/koneksi.php';

if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'user') {
    header("Location: ../index.php");
    exit;
}

$id_user = (int) $_SESSION['id_user'];

$nama_bulan = [
    1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];

// Data user
$st = $koneksi->prepare("SELECT * FROM user WHERE id_user = ?");
$st->bind_param("i", $id_user);
$st->execute();
$me = $st->get_result()->fetch_assoc();

$status_user = $me['status_akun'] ?? $me['status'] ?? 'aktif';
if (!$me || $status_user !== 'aktif') {
    session_destroy();
    header("Location: ../index.php");
    exit;
}
$nama_user   = $me['nama_lengkap'] ?? 'Pegawai';
$divisi_user = $me['divisi'] ?? '-';

// Ambil jam keluar baku dari pengaturan
$q_set = mysqli_query($koneksi, "SELECT jam_keluar_baku FROM pengaturan ORDER BY id_pengaturan ASC LIMIT 1");
$set = $q_set ? mysqli_fetch_assoc($q_set) : null;
$jam_keluar_baku = $set['jam_keluar_baku'] ?? '16:00:00';
if (strlen($jam_keluar_baku) === 5) {
    $jam_keluar_baku .= ':00';
}

// Badge izin pending
$sp = $koneksi->prepare("SELECT COUNT(*) AS total FROM perizinan WHERE id_user = ? AND status = 'pending'");
$sp->bind_param("i", $id_user);
$sp->execute();
$total_izin_pending = (int) $sp->get_result()->fetch_assoc()['total'];

// Filter bulan (YYYY-MM)
$periode = (isset($_GET['periode']) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $_GET['periode']))
    ? $_GET['periode']
    : date('Y-m');
[$tahun, $bulan] = array_map('intval', explode('-', $periode));

// Ambil riwayat presensi user pada bulan terpilih
$sr = $koneksi->prepare("
    SELECT * FROM presensi
    WHERE id_user = ? AND MONTH(tanggal) = ? AND YEAR(tanggal) = ?
    ORDER BY tanggal DESC
");
$sr->bind_param("iii", $id_user, $bulan, $tahun);
$sr->execute();
$riwayat = $sr->get_result()->fetch_all(MYSQLI_ASSOC);

$hari_ini = date('Y-m-d');
$jam_sekarang = date('H:i:s');
$batas_pulang_ts = strtotime($jam_keluar_baku);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Presensi - Presensi</title>
    <link href="../asset/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light text-dark">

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
                    <small class="text-muted">Panel Pegawai</small>
                </div>

                <div class="p-3">
                    <ul class="nav nav-pills flex-column gap-1">
                        <li class="nav-item">
                            <a href="dashboard.php" class="nav-link text-dark d-flex align-items-center gap-2">
                                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z" />
                                    <circle cx="12" cy="10" r="3" />
                                </svg>
                                Presensi
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="izin.php" class="nav-link text-dark d-flex justify-content-between align-items-center">
                                <span class="d-flex align-items-center gap-2">
                                    <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                        <polyline points="14 2 14 8 20 8" />
                                    </svg>
                                    Pengajuan Izin
                                </span>
                                <?php if ($total_izin_pending > 0): ?>
                                    <span class="badge bg-warning text-dark"><?= $total_izin_pending; ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="riwayat.php" class="nav-link active d-flex align-items-center gap-2">
                                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <circle cx="12" cy="12" r="10" />
                                    <polyline points="12 6 12 12 16 14" />
                                </svg>
                                Riwayat
                            </a>
                        </li>
                        <li class="nav-item mt-3 pt-3 border-top">
                            <a href="../logout.php" class="nav-link text-danger d-flex align-items-center gap-2"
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
                <header class="bg-white border-bottom px-3 px-md-4 py-3 d-flex flex-wrap gap-2 justify-content-between align-items-center">
                    <div>
                        <h6 class="fw-bold mb-0">Riwayat Presensi</h6>
                        <small class="text-muted">Catatan kehadiran <?= htmlspecialchars($nama_user); ?></small>
                    </div>
                    <span class="badge bg-light text-dark border px-3 py-2 fw-normal">
                        Divisi: <strong><?= htmlspecialchars($divisi_user); ?></strong>
                    </span>
                </header>

                <main class="p-3 p-md-4">

                    <!-- Filter Bulan -->
                    <div class="card rounded-2 mb-3">
                        <div class="card-body p-3">
                            <form method="GET" class="row g-2 align-items-end">
                                <div class="col-8 col-sm-6 col-md-4">
                                    <label class="form-label small fw-semibold mb-1">Pilih Bulan</label>
                                    <input type="month" name="periode" class="form-control form-control-sm"
                                        value="<?= htmlspecialchars($periode); ?>" required>
                                </div>
                                <div class="col-4 col-sm-auto d-flex gap-2">
                                    <button type="submit" class="btn btn-sm btn-primary">Tampilkan</button>
                                    <a href="riwayat.php" class="btn btn-sm btn-outline-secondary d-none d-sm-inline-block">Bulan Ini</a>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Tabel Riwayat -->
                    <div class="card rounded-2">
                        <div class="card-header bg-white py-3">
                            <span class="fw-bold">Riwayat <?= $nama_bulan[$bulan] . ' ' . $tahun; ?></span>
                        </div>
                        <div class="table-responsive" style="max-height: 430px; overflow-y: auto;">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light sticky-top">
                                    <tr>
                                        <th>No</th>
                                        <th >Tanggal</th>
                                        <th>Jam Masuk</th>
                                        <th>Jam Keluar</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($riwayat) > 0): ?>
                                        <?php $no = 1; foreach ($riwayat as $row): ?>
                                            <?php
                                            $jam_keluar = $row['jam_keluar'] ?? '';
                                            $tgl_row = $row['tanggal'];

                                            $pulang_awal = false;
                                            if ($jam_keluar !== '') {
                                                $jam_keluar_norm = strlen($jam_keluar) === 5 ? $jam_keluar . ':00' : $jam_keluar;
                                                $pulang_awal = strtotime($jam_keluar_norm) < $batas_pulang_ts;
                                            }

                                            $tidak_absen_pulang = false;
                                            if ($jam_keluar === '' && $row['status'] !== 'alpha') {
                                                if ($tgl_row < $hari_ini) {
                                                    $tidak_absen_pulang = true;
                                                } elseif ($tgl_row === $hari_ini && strtotime($jam_sekarang) > $batas_pulang_ts) {
                                                    $tidak_absen_pulang = true;
                                                }
                                            }
                                            ?>
                                            <tr>
                                                <td class="ps-3 text-center text-muted"><?= $no++; ?></td>
                                                <td class="text-nowrap"><?= date('d/m/Y', strtotime($tgl_row)); ?></td>
                                                <td class="text-nowrap"><?= htmlspecialchars($row['jam_masuk'] ?? '-'); ?></td>
                                                <td class="text-nowrap"><?= htmlspecialchars($jam_keluar !== '' ? $jam_keluar : '-'); ?></td>
                                                <td>
                                                    <div class="d-flex flex-wrap gap-1">
                                                        <?php if ($row['status'] === 'hadir'): ?>
                                                            <span class="badge bg-success-subtle text-success border border-success-subtle">Hadir</span>
                                                        <?php elseif ($row['status'] === 'telat'): ?>
                                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Telat</span>
                                                        <?php else: ?>
                                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Alpha</span>
                                                        <?php endif; ?>

                                                        <?php if ($pulang_awal): ?>
                                                            <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">Pulang Awal</span>
                                                        <?php endif; ?>

                                                        <?php if ($tidak_absen_pulang): ?>
                                                            <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">Tidak Absen Pulang</span>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="5" class="text-center text-muted py-4">
                                                Belum ada riwayat presensi pada bulan ini.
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
