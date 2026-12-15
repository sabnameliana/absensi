<?php
session_start();
include "../config/koneksi.php";

if (!isset($_SESSION['id_user']) || $_SESSION['role'] != 'admin') {
    header("Location: ../index.php");
    exit;
}

$nama_admin = $_SESSION['nama_lengkap'] ?? 'Admin';
$pesan = "";
$tipe_pesan = "success";

$total_izin_pending = 0;
$q_pending = @mysqli_query($koneksi, "SELECT COUNT(*) AS jml FROM perizinan WHERE status='pending'");
if ($q_pending && $row_pending = mysqli_fetch_assoc($q_pending)) {
    $total_izin_pending = (int) $row_pending['jml'];
}

$q_pengaturan = mysqli_query($koneksi, "SELECT * FROM pengaturan ORDER BY id_pengaturan ASC LIMIT 1");
$data_pengaturan = $q_pengaturan ? mysqli_fetch_assoc($q_pengaturan) : null;

if (isset($_POST['simpan_pengaturan'])) {
    $jam_masuk_raw    = trim($_POST['jam_masuk_baku']);
    $jam_keluar_raw   = trim($_POST['jam_keluar_baku']);
    $latitude_kantor  = mysqli_real_escape_string($koneksi, trim($_POST['latitude_kantor']));
    $longitude_kantor = mysqli_real_escape_string($koneksi, trim($_POST['longitude_kantor']));
    $radius_meter     = (int) $_POST['radius_meter'];

    // Pastikan format TIME MySQL (HH:MM:SS)
    if (strlen($jam_masuk_raw) === 5) {
        $jam_masuk_raw .= ":00";
    }
    if (strlen($jam_keluar_raw) === 5) {
        $jam_keluar_raw .= ":00";
    }

    $jam_masuk_baku  = mysqli_real_escape_string($koneksi, $jam_masuk_raw);
    $jam_keluar_baku = mysqli_real_escape_string($koneksi, $jam_keluar_raw);

    $lat_valid = is_numeric($latitude_kantor) && (float)$latitude_kantor >= -90 && (float)$latitude_kantor <= 90;
    $lng_valid = is_numeric($longitude_kantor) && (float)$longitude_kantor >= -180 && (float)$longitude_kantor <= 180;

    if ($radius_meter <= 0) {
        $pesan = "Radius meter harus lebih dari 0.";
        $tipe_pesan = "warning";
    } elseif (!$lat_valid || !$lng_valid) {
        $pesan = "Latitude harus berupa angka antara -90 s/d 90, dan Longitude antara -180 s/d 180.";
        $tipe_pesan = "warning";
    } else {
        if ($data_pengaturan) {
            $id_pengaturan = (int) $data_pengaturan['id_pengaturan'];
            $sql = "UPDATE pengaturan SET
                        jam_masuk_baku = '$jam_masuk_baku',
                        jam_keluar_baku = '$jam_keluar_baku',
                        latitude_kantor = '$latitude_kantor',
                        longitude_kantor = '$longitude_kantor',
                        radius_meter = $radius_meter
                    WHERE id_pengaturan = $id_pengaturan";
        } else {
            $sql = "INSERT INTO pengaturan (jam_masuk_baku, jam_keluar_baku, latitude_kantor, longitude_kantor, radius_meter)
                    VALUES ('$jam_masuk_baku', '$jam_keluar_baku', '$latitude_kantor', '$longitude_kantor', $radius_meter)";
        }

        if (mysqli_query($koneksi, $sql)) {
            $pesan = "Pengaturan presensi berhasil disimpan.";
            $tipe_pesan = "success";
            $q_pengaturan = mysqli_query($koneksi, "SELECT * FROM pengaturan ORDER BY id_pengaturan ASC LIMIT 1");
            $data_pengaturan = mysqli_fetch_assoc($q_pengaturan);
        } else {
            $pesan = "Gagal menyimpan pengaturan ke database.";
            $tipe_pesan = "danger";
        }
    }
}

$jam_masuk_val  = $data_pengaturan['jam_masuk_baku'] ?? '08:00:00';
$jam_keluar_val = $data_pengaturan['jam_keluar_baku'] ?? '16:00:00';
$latitude_val   = $data_pengaturan['latitude_kantor'] ?? '';
$longitude_val  = $data_pengaturan['longitude_kantor'] ?? '';
$radius_val     = $data_pengaturan['radius_meter'] ?? 100;
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan Presensi - Admin</title>
    <link rel="stylesheet" href="../asset/css/bootstrap.min.css">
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
            <!-- Sidebar Murni Bootstrap -->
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
                            <a href="kelola_izin.php" class="nav-link text-dark d-flex align-items-center justify-content-between">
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
                            <a href="pengaturan.php" class="nav-link active d-flex align-items-center gap-2">
                                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <circle cx="12" cy="12" r="3" />
                                    <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l-.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z" />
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
                <header class="bg-white border-bottom px-3 px-md-4 py-3 d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="fw-bold mb-0">Pengaturan Presensi</h6>
                        <small class="text-muted">Atur jam kerja baku & lokasi radius kantor</small>
                    </div>
                    <div>
                        <span class="badge bg-light text-dark border px-3 py-2 fw-normal">
                            Admin: <strong><?= htmlspecialchars($nama_admin); ?></strong>
                        </span>
                    </div>
                </header>

                <!-- Isi Halaman -->
                <main class="p-3 p-md-4">
                    <?php if ($pesan != "") : ?>
                        <div class="alert alert-<?= $tipe_pesan; ?> alert-dismissible fade show" role="alert">
                            <?= htmlspecialchars($pesan); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>

                    <div class="row g-3 g-md-4">
                        <!-- Form Pengaturan -->
                        <div class="col-12 col-lg-7">
                            <div class="card rounded-2">
                                <div class="card-header bg-white py-3">
                                    <span class="fw-bold">Konfigurasi Waktu & Lokasi</span>
                                </div>
                                <div class="card-body p-3 p-md-4">
                                    <form method="POST">
                                        <div class="row g-3 mb-3">
                                            <div class="col-12 col-sm-6">
                                                <label class="form-label small fw-medium">Jam Masuk Baku</label>
                                                <input type="time" name="jam_masuk_baku" class="form-control"
                                                    value="<?= htmlspecialchars(substr($jam_masuk_val, 0, 5)); ?>" required>
                                                <div class="form-text">Klik angka jam/menit untuk mengubah.</div>
                                            </div>
                                            <div class="col-12 col-sm-6">
                                                <label class="form-label small fw-medium">Jam Keluar Baku</label>
                                                <input type="time" name="jam_keluar_baku" class="form-control"
                                                    value="<?= htmlspecialchars(substr($jam_keluar_val, 0, 5)); ?>" required>
                                                <div class="form-text">Klik angka jam/menit untuk mengubah.</div>
                                            </div>
                                        </div>

                                        <div class="row g-3 mb-3">
                                            <div class="col-12 col-sm-6">
                                                <label class="form-label small fw-medium">Latitude Kantor</label>
                                                <input type="text" name="latitude_kantor" class="form-control"
                                                    inputmode="decimal"
                                                    pattern="^-?[0-9]+(\.[0-9]+)?$"
                                                    title="Hanya angka desimal, contoh: -6.912345"
                                                    oninput="this.value = this.value.replace(/[^0-9.-]/g, '').replace(/(?!^)-/g, '').replace(/(\..*)\./g, '$1');"
                                                    placeholder="Contoh: -6.912345"
                                                    value="<?= htmlspecialchars($latitude_val); ?>" required>
                                            </div>
                                            <div class="col-12 col-sm-6">
                                                <label class="form-label small fw-medium">Longitude Kantor</label>
                                                <input type="text" name="longitude_kantor" class="form-control"
                                                    inputmode="decimal"
                                                    pattern="^-?[0-9]+(\.[0-9]+)?$"
                                                    title="Hanya angka desimal, contoh: 110.145678"
                                                    oninput="this.value = this.value.replace(/[^0-9.-]/g, '').replace(/(?!^)-/g, '').replace(/(\..*)\./g, '$1');"
                                                    placeholder="Contoh: 110.145678"
                                                    value="<?= htmlspecialchars($longitude_val); ?>" required>
                                            </div>
                                        </div>

                                        <div class="mb-4">
                                            <label class="form-label small fw-medium">Radius Toleransi (Meter)</label>
                                            <input type="number" name="radius_meter" class="form-control" min="1"
                                                value="<?= (int) $radius_val; ?>" required>
                                            <div class="form-text">Batas jarak maksimal dari titik koordinat kantor untuk presensi.</div>
                                        </div>

                                        <button type="submit" name="simpan_pengaturan" class="btn btn-primary">
                                            Simpan Pengaturan
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- Ringkasan Aktif -->
                        <div class="col-12 col-lg-5">
                            <div class="card rounded-2">
                                <div class="card-header bg-white py-3">
                                    <span class="fw-bold">Pengaturan Aktif Saat Ini</span>
                                </div>
                                <div class="card-body p-3 p-md-4">
                                    <ul class="list-group list-group-flush small">
                                        <li class="list-group-item px-0 d-flex justify-content-between">
                                            <span class="text-muted">Jam Masuk Baku</span>
                                            <strong class="text-success"><?= htmlspecialchars($jam_masuk_val); ?></strong>
                                        </li>
                                        <li class="list-group-item px-0 d-flex justify-content-between">
                                            <span class="text-muted">Jam Keluar Baku</span>
                                            <strong><?= htmlspecialchars($jam_keluar_val); ?></strong>
                                        </li>
                                        <li class="list-group-item px-0 d-flex justify-content-between">
                                            <span class="text-muted">Latitude</span>
                                            <span><?= $latitude_val !== '' ? htmlspecialchars($latitude_val) : '<span class="text-muted">Belum diatur</span>'; ?></span>
                                        </li>
                                        <li class="list-group-item px-0 d-flex justify-content-between">
                                            <span class="text-muted">Longitude</span>
                                            <span><?= $longitude_val !== '' ? htmlspecialchars($longitude_val) : '<span class="text-muted">Belum diatur</span>'; ?></span>
                                        </li>
                                        <li class="list-group-item px-0 d-flex justify-content-between">
                                            <span class="text-muted">Radius Meter</span>
                                            <strong><?= (int) $radius_val; ?> m</strong>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </main>
            </div>
        </div>
    </div>

    <script src="../asset/js/bootstrap.bundle.min.js"></script>
</body>

</html>