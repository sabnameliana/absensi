<?php
session_start();
date_default_timezone_set('Asia/Jakarta');
include "../config/koneksi.php";

if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'admin') {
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
    $jam_masuk_raw  = trim($_POST['jam_masuk_baku'] ?? '');
    $jam_keluar_raw = trim($_POST['jam_keluar_baku'] ?? '');
    $latitude_raw   = trim($_POST['latitude_kantor'] ?? '');
    $longitude_raw  = trim($_POST['longitude_kantor'] ?? '');
    $radius_meter   = (int) ($_POST['radius_meter'] ?? 0);

    // Hari kerja (1=Senin ... 7=Minggu)
    $hk = array_unique(array_filter(array_map('intval', $_POST['hari_kerja'] ?? []), function ($d) {
        return $d >= 1 && $d <= 7;
    }));
    sort($hk);
    $hari_kerja_str = implode(',', $hk);

    // Pastikan format TIME MySQL (HH:MM:SS)
    if (strlen($jam_masuk_raw) === 5) {
        $jam_masuk_raw .= ":00";
    }
    if (strlen($jam_keluar_raw) === 5) {
        $jam_keluar_raw .= ":00";
    }

    $pola_jam   = '/^(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/';
    $jam_valid  = preg_match($pola_jam, $jam_masuk_raw) && preg_match($pola_jam, $jam_keluar_raw);
    $lat_valid  = is_numeric($latitude_raw) && (float) $latitude_raw >= -90 && (float) $latitude_raw <= 90;
    $lng_valid  = is_numeric($longitude_raw) && (float) $longitude_raw >= -180 && (float) $longitude_raw <= 180;

    if (!$jam_valid) {
        $pesan = "Format jam masuk atau jam keluar tidak valid.";
        $tipe_pesan = "warning";
    } elseif (strtotime($jam_keluar_raw) <= strtotime($jam_masuk_raw)) {
        $pesan = "Jam keluar baku harus lebih besar dari jam masuk baku.";
        $tipe_pesan = "warning";
    } elseif ($radius_meter <= 0) {
        $pesan = "Radius meter harus lebih dari 0.";
        $tipe_pesan = "warning";
    } elseif ($hari_kerja_str === '') {
        $pesan = "Pilih minimal satu hari kerja.";
        $tipe_pesan = "warning";
    } elseif (!$lat_valid || !$lng_valid) {
        $pesan = "Latitude harus berupa angka antara -90 s/d 90, dan Longitude antara -180 s/d 180.";
        $tipe_pesan = "warning";
    } else {
        if ($data_pengaturan) {
            $id_pengaturan = (int) $data_pengaturan['id_pengaturan'];
            $st = mysqli_prepare($koneksi, "UPDATE pengaturan SET
                        jam_masuk_baku = ?,
                        jam_keluar_baku = ?,
                        latitude_kantor = ?,
                        longitude_kantor = ?,
                        radius_meter = ?,
                        hari_kerja = ?
                    WHERE id_pengaturan = ?");
            mysqli_stmt_bind_param($st, "ssssisi", $jam_masuk_raw, $jam_keluar_raw, $latitude_raw, $longitude_raw, $radius_meter, $hari_kerja_str, $id_pengaturan);
        } else {
            $st = mysqli_prepare($koneksi, "INSERT INTO pengaturan (jam_masuk_baku, jam_keluar_baku, latitude_kantor, longitude_kantor, radius_meter, hari_kerja)
                    VALUES (?, ?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($st, "ssssis", $jam_masuk_raw, $jam_keluar_raw, $latitude_raw, $longitude_raw, $radius_meter, $hari_kerja_str);
        }

        if ($st && mysqli_stmt_execute($st)) {
            $pesan = "Pengaturan presensi berhasil disimpan.";
            $tipe_pesan = "success";
            $q_pengaturan = mysqli_query($koneksi, "SELECT * FROM pengaturan ORDER BY id_pengaturan ASC LIMIT 1");
            $data_pengaturan = $q_pengaturan ? mysqli_fetch_assoc($q_pengaturan) : null;
        } else {
            $pesan = "Gagal menyimpan pengaturan ke database.";
            $tipe_pesan = "danger";
        }
    }
}

// Tambah / hapus tanggal libur khusus (tanggal merah, cuti bersama, dll)
if (isset($_POST['tambah_libur'])) {
    $tgl = $_POST['tanggal_libur'] ?? '';
    $ket = trim($_POST['keterangan_libur'] ?? '');
    $d = DateTime::createFromFormat('Y-m-d', $tgl);
    if (!$d || $d->format('Y-m-d') !== $tgl) {
        $pesan = "Tanggal libur tidak valid.";
        $tipe_pesan = "warning";
    } elseif ($ket === '') {
        $pesan = "Isi keterangan libur (misal: Hari Natal).";
        $tipe_pesan = "warning";
    } else {
        $st = mysqli_prepare($koneksi, "INSERT INTO hari_libur (tanggal, keterangan) VALUES (?, ?)
                                        ON DUPLICATE KEY UPDATE keterangan = VALUES(keterangan)");
        mysqli_stmt_bind_param($st, "ss", $tgl, $ket);
        if ($st && mysqli_stmt_execute($st)) {
            $pesan = "Tanggal libur disimpan.";
            $tipe_pesan = "success";
        } else {
            $pesan = "Gagal menyimpan tanggal libur.";
            $tipe_pesan = "danger";
        }
    }
}
if (isset($_POST['hapus_libur'])) {
    $id_libur = (int) ($_POST['id_libur'] ?? 0);
    if ($id_libur > 0) {
        $st = mysqli_prepare($koneksi, "DELETE FROM hari_libur WHERE id_libur = ?");
        mysqli_stmt_bind_param($st, "i", $id_libur);
        if ($st && mysqli_stmt_execute($st)) {
            $pesan = "Tanggal libur dihapus.";
            $tipe_pesan = "success";
        } else {
            $pesan = "Gagal menghapus tanggal libur.";
            $tipe_pesan = "danger";
        }
    }
}

$daftar_libur = mysqli_query($koneksi, "SELECT * FROM hari_libur WHERE tanggal >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) ORDER BY tanggal ASC");
$nama_hari_n = [1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
$hari_kerja_val = array_values(array_filter(
    array_map('intval', explode(',', $data_pengaturan['hari_kerja'] ?? '1,2,3,4,5')),
    function ($n) {
        return $n >= 1 && $n <= 7;
    }
));
if (empty($hari_kerja_val)) {
    $hari_kerja_val = [1, 2, 3, 4, 5];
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

    <!-- Toast Notifikasi Otomatis Hilang (Tengah Atas, 2 Detik) -->
    <?php if ($pesan !== "") : ?>
        <?php
        $toast_bg  = 'bg-success text-white';
        $close_cls = 'btn-close-white';
        if ($tipe_pesan === 'danger') {
            $toast_bg = 'bg-danger text-white';
        } elseif ($tipe_pesan === 'warning') {
            $toast_bg  = 'bg-warning text-dark';
            $close_cls = '';
        } elseif ($tipe_pesan === 'info') {
            $toast_bg  = 'bg-info text-dark';
            $close_cls = '';
        }
        ?>
        <div class="toast-container position-fixed top-0 start-50 translate-middle-x p-3" style="z-index: 1080;">
            <div id="notifToast" class="toast align-items-center <?= $toast_bg; ?> border-0 shadow" role="alert" aria-live="assertive" aria-atomic="true">
                <div class="d-flex">
                    <div class="toast-body fw-medium">
                        <?= htmlspecialchars($pesan); ?>
                    </div>
                    <button type="button" class="btn-close <?= $close_cls; ?> me-2 m-auto" data-bs-dismiss="toast" aria-label="Tutup"></button>
                </div>
            </div>
        </div>
    <?php endif; ?>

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
            <!-- Sidebar Murni Bootstrap -->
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
                        <h6 class="fw-bold mb-0">Pengaturan Presensi</h6>
                        <small class="text-muted">Atur jam kerja baku, lokasi radius kantor & hari libur</small>
                    </div>
                    <span class="badge bg-light text-dark border px-3 py-2 fw-normal">
                        Admin: <strong><?= htmlspecialchars($nama_admin); ?></strong>
                    </span>
                </header>

                <!-- Isi Halaman -->
                <main class="p-3 p-md-4">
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
                                            </div>
                                            <div class="col-12 col-sm-6">
                                                <label class="form-label small fw-medium">Jam Keluar Baku</label>
                                                <input type="time" name="jam_keluar_baku" class="form-control"
                                                    value="<?= htmlspecialchars(substr($jam_keluar_val, 0, 5)); ?>" required>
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

                                        <div class="mb-3">
                                            <label class="form-label small fw-medium">Radius Toleransi (Meter)</label>
                                            <input type="number" name="radius_meter" class="form-control" min="1"
                                                value="<?= (int) $radius_val; ?>" required>
                                        </div>

                                        <div class="mb-4">
                                            <label class="form-label small fw-medium d-block">Hari Kerja</label>
                                            <div class="d-flex flex-wrap gap-2">
                                                <?php foreach ($nama_hari_n as $n => $nm) : ?>
                                                    <input type="checkbox" class="btn-check" name="hari_kerja[]" id="hk<?= $n; ?>"
                                                        value="<?= $n; ?>" <?= in_array($n, $hari_kerja_val, true) ? 'checked' : ''; ?>>
                                                    <label class="btn btn-outline-primary btn-sm" for="hk<?= $n; ?>"><?= $nm; ?></label>
                                                <?php endforeach; ?>
                                            </div>
                                            <div class="form-text">Hari yang tidak dipilih dianggap libur mingguan.</div>
                                        </div>

                                        <div class="d-grid d-sm-block">
                                            <button type="submit" name="simpan_pengaturan" class="btn btn-primary">
                                                Simpan Pengaturan
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- Kolom Kanan: Ringkasan Aktif + Tanggal Libur Khusus -->
                        <div class="col-12 col-lg-5 d-flex flex-column gap-3 gap-md-4">
                            <!-- Ringkasan Aktif -->
                            <div class="card rounded-2">
                                <div class="card-header bg-white py-3">
                                    <span class="fw-bold">Pengaturan Aktif</span>
                                </div>
                                <div class="card-body p-3">
                                    <ul class="list-group list-group-flush small">
                                        <li class="list-group-item px-0 py-2 d-flex justify-content-between">
                                            <span class="text-muted">Jam Masuk Baku</span>
                                            <strong class="text-success"><?= htmlspecialchars(substr($jam_masuk_val, 0, 5)); ?></strong>
                                        </li>
                                        <li class="list-group-item px-0 py-2 d-flex justify-content-between">
                                            <span class="text-muted">Jam Keluar Baku</span>
                                            <strong><?= htmlspecialchars(substr($jam_keluar_val, 0, 5)); ?></strong>
                                        </li>
                                        <li class="list-group-item px-0 py-2 d-flex justify-content-between gap-2">
                                            <span class="text-muted">Koordinat</span>
                                            <span class="text-end">
                                                <?= ($latitude_val !== '' && $longitude_val !== '')
                                                    ? htmlspecialchars($latitude_val . ', ' . $longitude_val)
                                                    : '<span class="text-muted">Belum diatur</span>'; ?>
                                            </span>
                                        </li>
                                        <li class="list-group-item px-0 py-2 d-flex justify-content-between">
                                            <span class="text-muted">Radius</span>
                                            <strong><?= (int) $radius_val; ?> m</strong>
                                        </li>
                                        <li class="list-group-item px-0 py-2 d-flex justify-content-between gap-2">
                                            <span class="text-muted">Hari Kerja</span>
                                            <strong class="text-end"><?= htmlspecialchars(implode(', ', array_map(function ($n) use ($nama_hari_n) { return $nama_hari_n[$n] ?? ''; }, $hari_kerja_val))); ?></strong>
                                        </li>
                                    </ul>
                                </div>
                            </div>

                            <!-- Tanggal Libur Khusus -->
                            <div class="card rounded-2">
                                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                                    <div>
                                        <span class="fw-bold">Tanggal Libur Khusus</span>
                                        <div class="small text-muted">Tanggal merah / cuti bersama</div>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-primary fw-semibold px-3"
                                        data-bs-toggle="collapse" data-bs-target="#formTambahLibur"
                                        aria-expanded="false" aria-controls="formTambahLibur">
                                        Tambah
                                    </button>
                                </div>

                                <div class="collapse border-bottom bg-light" id="formTambahLibur">
                                    <form method="POST" class="p-3">
                                        <div class="row g-2 align-items-end">
                                            <div class="col-12 col-sm-5">
                                                <label class="form-label small fw-medium mb-1">Tanggal</label>
                                                <input type="date" name="tanggal_libur" class="form-control form-control-sm" required>
                                            </div>
                                            <div class="col-12 col-sm-7">
                                                <label class="form-label small fw-medium mb-1">Keterangan</label>
                                                <div class="input-group input-group-sm">
                                                    <input type="text" name="keterangan_libur" class="form-control" maxlength="100" placeholder="Misal: Hari Natal" required>
                                                    <button type="submit" name="tambah_libur" class="btn btn-primary">Simpan</button>
                                                </div>
                                            </div>
                                        </div>
                                    </form>
                                </div>

                                <div class="table-responsive" style="max-height: 220px; overflow-y: auto;">
                                    <table class="table table-sm table-hover align-middle mb-0">
                                        <thead class="table-light sticky-top">
                                            <tr>
                                                <th class="ps-3 py-2">Tanggal</th>
                                                <th class="py-2">Keterangan</th>
                                                <th class="pe-3 py-2 text-end" style="width:1%;">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if ($daftar_libur && mysqli_num_rows($daftar_libur) > 0) :
                                                while ($lb = mysqli_fetch_assoc($daftar_libur)) : ?>
                                                    <tr>
                                                        <td class="ps-3 text-nowrap small">
                                                            <?= $nama_hari_n[(int) date('N', strtotime($lb['tanggal']))] . ', ' . date('d/m/Y', strtotime($lb['tanggal'])); ?>
                                                        </td>
                                                        <td class="small"><?= htmlspecialchars($lb['keterangan']); ?></td>
                                                        <td class="pe-3 text-end">
                                                            <form method="POST" class="m-0 d-inline" onsubmit="return confirm('Hapus tanggal libur ini?')">
                                                                <input type="hidden" name="id_libur" value="<?= (int) $lb['id_libur']; ?>">
                                                                <button type="submit" name="hapus_libur" class="btn btn-sm btn-outline-danger py-0 px-2">Hapus</button>
                                                            </form>
                                                        </td>
                                                    </tr>
                                            <?php endwhile;
                                            else : ?>
                                                <tr>
                                                    <td colspan="3" class="text-center text-muted small py-3">Belum ada tanggal libur khusus.</td>
                                                </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </main>
            </div>
        </div>
    </div>

    <script src="../asset/js/bootstrap.bundle.min.js"></script>
    <script>
        const notifToastEl = document.getElementById('notifToast');
        if (notifToastEl) {
            const notifToast = new bootstrap.Toast(notifToastEl, {
                autohide: true,
                delay: 2000
            });
            notifToast.show();
        }
    </script>
</body>

</html>