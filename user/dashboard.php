<?php
session_start();
date_default_timezone_set('Asia/Jakarta');
include '../config/koneksi.php'; // Ubah jadi '../koneksi.php' jika file ada di luar folder config

if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'user') {
    header("Location: ../index.php");
    exit;
}

$id_user  = (int) $_SESSION['id_user'];
$hari_ini = date('Y-m-d');
$jam_now  = date('H:i:s');

$nama_hari  = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$nama_bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

// Hitung jarak dua koordinat (meter) - rumus Haversine
function hitung_jarak($lat1, $lng1, $lat2, $lng2)
{
    $r = 6371000;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

// Data user (nama, divisi & status akun)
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
$nama_user      = $me['nama_lengkap'] ?? 'Pegawai';
$divisi_user    = $me['divisi'] ?? '-';
$tgl_mulai_akun = !empty($me['created_at']) ? date('Y-m-d', strtotime($me['created_at'])) : null;

// Pengaturan kantor
$q_set = mysqli_query($koneksi, "SELECT * FROM pengaturan ORDER BY id_pengaturan ASC LIMIT 1");
$set = $q_set ? mysqli_fetch_assoc($q_set) : null;
$jam_masuk_baku  = $set['jam_masuk_baku'] ?? '08:00:00';
$jam_keluar_baku = $set['jam_keluar_baku'] ?? '16:00:00';
$lat_kantor = ($set && is_numeric($set['latitude_kantor'])) ? (float) $set['latitude_kantor'] : null;
$lng_kantor = ($set && is_numeric($set['longitude_kantor'])) ? (float) $set['longitude_kantor'] : null;
$radius     = (int) ($set['radius_meter'] ?? 100);

// Hari kerja (1=Senin ... 7=Minggu) & tanggal libur khusus, diatur admin
$hari_kerja = array_map('intval', explode(',', $set['hari_kerja'] ?? '1,2,3,4,5'));

function cek_libur($koneksi, $tanggal, $hari_kerja)
{
    $n = (int) date('N', strtotime($tanggal));
    $s = $koneksi->prepare("SELECT keterangan FROM hari_libur WHERE tanggal = ? LIMIT 1");
    if ($s) {
        $s->bind_param("s", $tanggal);
        $s->execute();
        $r = $s->get_result()->fetch_assoc();
        if ($r) return $r['keterangan'] ?: 'Hari libur';
    }
    if (!in_array($n, $hari_kerja, true)) return 'Libur akhir pekan';
    return null;
}
$ket_libur = cek_libur($koneksi, $hari_ini, $hari_kerja);

// Hanya izin/sakit berstatus 'approved' yang menandai hari ini sebagai izin
$izin_hari_ini = null;
$si_h = $koneksi->prepare("SELECT jenis, tanggal_selesai FROM perizinan
                           WHERE id_user = ? AND status = 'approved' AND ? BETWEEN tanggal_mulai AND tanggal_selesai
                           LIMIT 1");
$si_h->bind_param("is", $id_user, $hari_ini);
$si_h->execute();
$izin_hari_ini = $si_h->get_result()->fetch_assoc();

// Presensi hari ini
function ambil_presensi_hari_ini($koneksi, $id_user, $hari_ini)
{
    $s = $koneksi->prepare("SELECT * FROM presensi WHERE id_user = ? AND tanggal = ? LIMIT 1");
    $s->bind_param("is", $id_user, $hari_ini);
    $s->execute();
    return $s->get_result()->fetch_assoc();
}

// ================= PROSES ABSEN =================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi'])) {
    $aksi = $_POST['aksi'];
    $lat  = $_POST['lat'] ?? '';
    $lng  = $_POST['lng'] ?? '';
    $flash = ['tipe' => 'danger', 'pesan' => 'Permintaan tidak valid.'];
    $presensi = ambil_presensi_hari_ini($koneksi, $id_user, $hari_ini);

    if ($lat_kantor === null || $lng_kantor === null) {
        $flash['pesan'] = 'Lokasi kantor belum diatur oleh admin. Hubungi administrator.';
    } elseif ($aksi === 'masuk' && $izin_hari_ini && !$presensi) {
        $flash = ['tipe' => 'warning', 'pesan' => 'Pengajuan ' . $izin_hari_ini['jenis'] . ' kamu hari ini sudah disetujui, jadi tidak perlu absen masuk.'];
    } elseif ($aksi === 'masuk' && $ket_libur !== null && !$presensi) {
        $flash = ['tipe' => 'warning', 'pesan' => 'Hari ini libur (' . $ket_libur . '), presensi masuk tidak diperlukan.'];
    } elseif (!is_numeric($lat) || !is_numeric($lng)) {
        $flash['pesan'] = 'Lokasi kamu tidak terbaca. Aktifkan GPS/izin lokasi lalu coba lagi.';
    } else {
        $jarak = hitung_jarak((float) $lat, (float) $lng, $lat_kantor, $lng_kantor);
        $koordinat = $lat . ',' . $lng;

        if ($jarak > $radius) {
            $flash['pesan'] = 'Kamu berada di luar area kantor (jarak ' . round($jarak) . ' m, maksimal ' . $radius . ' m). Presensi ditolak.';
        } elseif ($aksi === 'masuk') {
            if ($presensi) {
                $flash = ['tipe' => 'warning', 'pesan' => 'Kamu sudah absen masuk hari ini.'];
            } else {
                $status = ($jam_now > $jam_masuk_baku) ? 'telat' : 'hadir';
                $ins = $koneksi->prepare("INSERT INTO presensi (id_user, tanggal, jam_masuk, status, koordinat_masuk) VALUES (?, ?, ?, ?, ?)");
                $ins->bind_param("issss", $id_user, $hari_ini, $jam_now, $status, $koordinat);
                if ($ins->execute()) {
                    $flash = ['tipe' => 'success', 'pesan' => 'Absen masuk berhasil pukul ' . substr($jam_now, 0, 5) . ($status === 'telat' ? ' (terlambat).' : '.')];
                } else {
                    $flash['pesan'] = 'Gagal menyimpan absen masuk.';
                }
            }
        } elseif ($aksi === 'keluar') {
            if (!$presensi) {
                $flash = ['tipe' => 'warning', 'pesan' => 'Kamu belum absen masuk hari ini.'];
            } elseif (!empty($presensi['jam_keluar'])) {
                $flash = ['tipe' => 'warning', 'pesan' => 'Kamu sudah absen keluar hari ini.'];
            } else {
                $upd = $koneksi->prepare("UPDATE presensi SET jam_keluar = ?, koordinat_keluar = ? WHERE id_presensi = ?");
                $upd->bind_param("ssi", $jam_now, $koordinat, $presensi['id_presensi']);
                if ($upd->execute()) {
                    $flash = ['tipe' => 'success', 'pesan' => 'Absen keluar berhasil pukul ' . substr($jam_now, 0, 5) . '. Hati-hati di jalan!'];
                } else {
                    $flash['pesan'] = 'Gagal menyimpan absen keluar.';
                }
            }
        }
    }
    $_SESSION['flash'] = $flash;
    header("Location: dashboard.php");
    exit;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$presensi_hari_ini = ambil_presensi_hari_ini($koneksi, $id_user, $hari_ini);

// Prioritas mode:
if ($presensi_hari_ini && empty($presensi_hari_ini['jam_keluar'])) {
    $mode = 'keluar';
    $teks_status = $presensi_hari_ini['status'] === 'telat' ? 'Sudah Masuk (Telat)' : 'Sudah Masuk';
    $warna_status = $presensi_hari_ini['status'] === 'telat' ? 'text-warning' : 'text-success';
    $petunjuk = $izin_hari_ini
        ? 'Izin/sakit hari ini sudah disetujui, namun kamu tetap bisa melakukan absen keluar.'
        : 'Jangan lupa absen keluar saat pulang.';
} elseif ($presensi_hari_ini && !empty($presensi_hari_ini['jam_keluar'])) {
    $mode = 'selesai';
    $teks_status = 'Presensi Selesai';
    $warna_status = 'text-primary';
    $petunjuk = 'Presensi hari ini sudah lengkap. Terima kasih!';
} elseif ($ket_libur !== null) {
    $mode = 'libur';
    $teks_status = 'Hari Libur';
    $warna_status = 'text-secondary';
    $petunjuk = $ket_libur . ' - tidak perlu absen hari ini. Selamat beristirahat!';
} elseif ($izin_hari_ini) {
    $mode = 'izin';
    $teks_status = ucfirst($izin_hari_ini['jenis']) . ' Disetujui';
    $warna_status = 'text-primary';
    $petunjuk = 'Kamu sedang ' . $izin_hari_ini['jenis'] . ' sampai ' . date('d/m/Y', strtotime($izin_hari_ini['tanggal_selesai'])) . '. Tidak perlu absen.';
} else {
    $mode = 'masuk';
    $teks_status = 'Belum Absen';
    $warna_status = 'text-danger';
    $petunjuk = 'Tekan tombol di bawah saat kamu sudah berada di kantor.';
}

// Badge izin pending
$sp = $koneksi->prepare("SELECT COUNT(*) AS total FROM perizinan WHERE id_user = ? AND status = 'pending'");
$sp->bind_param("i", $id_user);
$sp->execute();
$total_izin_pending = (int) $sp->get_result()->fetch_assoc()['total'];

// ================= HITUNG REKAP BULANAN (TERMASUK ALPHA OTOMATIS) =================
$periode = (isset($_GET['periode']) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $_GET['periode'])) ? $_GET['periode'] : date('Y-m');
[$tahun, $bulan] = array_map('intval', explode('-', $periode));

$awal_bulan        = sprintf('%04d-%02d-01', $tahun, $bulan);
$jumlah_hari_bulan = (int) date('t', strtotime($awal_bulan));
$akhir_bulan       = sprintf('%04d-%02d-%02d', $tahun, $bulan, $jumlah_hari_bulan);

// Ambil semua presensi pada bulan terpilih
$presensi_map = [];
$sr = $koneksi->prepare("SELECT tanggal, status FROM presensi WHERE id_user = ? AND tanggal BETWEEN ? AND ?");
$sr->bind_param("iss", $id_user, $awal_bulan, $akhir_bulan);
$sr->execute();
foreach ($sr->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
    $presensi_map[$r['tanggal']] = $r['status'];
}

// Ambil semua izin approved yang bersinggungan dengan bulan terpilih
$si = $koneksi->prepare("SELECT tanggal_mulai, tanggal_selesai FROM perizinan
                         WHERE id_user = ? AND status = 'approved'
                         AND tanggal_mulai <= ? AND tanggal_selesai >= ?");
$si->bind_param("iss", $id_user, $akhir_bulan, $awal_bulan);
$si->execute();
$izin_list = $si->get_result()->fetch_all(MYSQLI_ASSOC);

// Ambil daftar hari libur khusus dalam bulan terpilih
$libur_map = [];
$sl = $koneksi->prepare("SELECT tanggal FROM hari_libur WHERE tanggal BETWEEN ? AND ?");
if ($sl) {
    $sl->bind_param("ss", $awal_bulan, $akhir_bulan);
    $sl->execute();
    foreach ($sl->get_result()->fetch_all(MYSQLI_ASSOC) as $lb) {
        $libur_map[$lb['tanggal']] = true;
    }
}

$total_hadir = $total_telat = $total_izin = $total_alpha = 0;

for ($d = 1; $d <= $jumlah_hari_bulan; $d++) {
    $tgl = sprintf('%04d-%02d-%02d', $tahun, $bulan, $d);

    if (isset($presensi_map[$tgl])) {
        if ($presensi_map[$tgl] === 'hadir') $total_hadir++;
        elseif ($presensi_map[$tgl] === 'telat') $total_telat++;
        else $total_alpha++;
        continue;
    }

    // Lewati hari libur khusus & akhir pekan (di luar hari_kerja)
    $is_libur = isset($libur_map[$tgl]) || !in_array((int) date('N', strtotime($tgl)), $hari_kerja, true);
    if ($is_libur) {
        continue;
    }

    // Cek apakah tanggal masuk rentang izin/sakit yang disetujui
    $ada_izin = false;
    foreach ($izin_list as $iz) {
        if ($tgl >= $iz['tanggal_mulai'] && $tgl <= $iz['tanggal_selesai']) {
            $ada_izin = true;
            break;
        }
    }

    if ($ada_izin) {
        $total_izin++;
    } else {
        // Dihitung alpha hanya jika hari kerja sudah lewat (atau hari ini sudah lewat jam keluar baku)
        $sudah_lewat = ($tgl < $hari_ini) || ($tgl === $hari_ini && $jam_now > $jam_keluar_baku);
        if ($sudah_lewat && ($tgl_mulai_akun === null || $tgl >= $tgl_mulai_akun)) {
            $total_alpha++;
        }
    }
}

$total_semua = $total_hadir + $total_telat + $total_izin + $total_alpha;
$segmen = [
    ['Tepat Waktu',  $total_hadir, '#198754'],
    ['Terlambat',    $total_telat, '#ffc107'],
    ['Izin / Sakit', $total_izin,  '#0d6efd'],
    ['Alpha',        $total_alpha, '#dc3545'],
];

$tanggal_label = $nama_hari[(int) date('w')] . ', ' . date('d') . ' ' . $nama_bulan[(int) date('n')] . ' ' . date('Y');
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Presensi Saya - Presensi</title>
    <link href="../asset/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light text-dark">

    <!-- Toast Notifikasi Otomatis Hilang (Tengah Atas, 2 Detik) -->
    <?php if ($flash): ?>
        <?php
        $toast_bg  = 'bg-success text-white';
        $close_cls = 'btn-close-white';
        if ($flash['tipe'] === 'danger') {
            $toast_bg = 'bg-danger text-white';
        } elseif ($flash['tipe'] === 'warning') {
            $toast_bg  = 'bg-warning text-dark';
            $close_cls = '';
        } elseif ($flash['tipe'] === 'info') {
            $toast_bg  = 'bg-info text-dark';
            $close_cls = '';
        }
        ?>
        <div class="toast-container position-fixed top-0 start-50 translate-middle-x p-3" style="z-index: 1080;">
            <div id="notifToast" class="toast align-items-center <?= $toast_bg; ?> border-0 shadow" role="alert" aria-live="assertive" aria-atomic="true">
                <div class="d-flex">
                    <div class="toast-body fw-medium">
                        <?= htmlspecialchars($flash['pesan']); ?>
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
                            <a href="riwayat.php" class="nav-link text-dark d-flex align-items-center gap-2">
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
                        <h6 class="fw-bold mb-0">Halo, <?= htmlspecialchars($nama_user); ?></h6>
                        <small class="text-muted"><?= $tanggal_label; ?></small>
                    </div>
                    <span class="badge bg-light text-dark border px-3 py-2 fw-normal">
                        Divisi: <strong><?= htmlspecialchars($divisi_user); ?></strong>
                    </span>
                </header>

                <main class="p-3 p-md-4">

                    <!-- Kartu Absen -->
                    <div class="card rounded-2 mb-4">
                        <div class="card-body p-3 p-md-4">
                            <div class="row g-3 align-items-center">
                                <div class="col-12 col-lg">
                                    <div class="small text-uppercase text-muted fw-semibold mb-1">Status Hari Ini</div>
                                    <div class="fs-3 fw-bold <?= $warna_status; ?>"><?= $teks_status; ?></div>
                                    <div class="text-muted small"><?= $petunjuk; ?></div>
                                </div>
                                <div class="col-6 col-lg-auto">
                                    <div class="small text-muted">Jam Masuk</div>
                                    <div class="fw-bold fs-5"><?= $presensi_hari_ini['jam_masuk'] ?? '-'; ?></div>
                                    <div class="small text-muted">Baku: <?= htmlspecialchars(substr($jam_masuk_baku, 0, 5)); ?></div>
                                </div>
                                <div class="col-6 col-lg-auto">
                                    <div class="small text-muted">Jam Keluar</div>
                                    <div class="fw-bold fs-5"><?= $presensi_hari_ini['jam_keluar'] ?? '-'; ?></div>
                                    <div class="small text-muted">Baku: <?= htmlspecialchars(substr($jam_keluar_baku, 0, 5)); ?></div>
                                </div>
                            </div>

                            <?php if ($mode === 'masuk' || $mode === 'keluar'): ?>
                                <hr>
                                <form method="POST" id="formAbsen" class="row g-2 align-items-center">
                                    <input type="hidden" name="aksi" value="<?= $mode; ?>">
                                    <input type="hidden" name="lat" id="lat">
                                    <input type="hidden" name="lng" id="lng">
                                    <div class="col-12 col-md">
                                        <div class="small" id="infoLokasi">
                                            <span class="text-muted">Mencari lokasi kamu...</span>
                                        </div>
                                        <div class="small text-muted">Radius kantor: <?= $radius; ?> m</div>
                                    </div>
                                    <div class="col-12 col-md-auto d-flex gap-2">
                                        <button type="button" id="btnLokasi" class="btn btn-outline-secondary">Cek Ulang Lokasi</button>
                                        <button type="button" id="btnAbsen" class="btn <?= $mode === 'masuk' ? 'btn-success' : 'btn-primary'; ?> flex-fill" disabled>
                                            <?= $mode === 'masuk' ? 'Absen Masuk' : 'Absen Keluar'; ?>
                                        </button>
                                    </div>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Filter Periode Rekap -->
                    <div class="card rounded-2 mb-3">
                        <div class="card-body p-3">
                            <form method="GET" class="row g-2 align-items-end">
                                <div class="col-8 col-sm-6 col-md-4">
                                    <label class="form-label small fw-semibold mb-1">Rekap Bulan</label>
                                    <input type="month" name="periode" class="form-control form-control-sm" value="<?= htmlspecialchars($periode); ?>" required>
                                </div>
                                <div class="col-4 col-sm-auto d-flex gap-2">
                                    <button type="submit" class="btn btn-sm btn-primary">Tampilkan</button>
                                    <a href="dashboard.php" class="btn btn-sm btn-outline-secondary d-none d-sm-inline-block">Bulan Ini</a>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Rekap (diagram lingkaran) -->
                    <div class="card rounded-2">
                        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                            <span class="fw-bold">Rekap <?= $nama_bulan[$bulan] . ' ' . $tahun; ?></span>
                        </div>
                        <div class="card-body p-3 p-md-4">
                            <div class="row g-4 align-items-center">
                                <div class="col-12 col-sm-5 col-lg-4 text-center">
                                    <?php
                                    $r = 54;
                                    $keliling = 2 * M_PI * $r;
                                    $offset = 0;
                                    ?>
                                    <svg viewBox="0 0 140 140" width="100%" style="max-width: 190px;" role="img" aria-label="Diagram rekap presensi bulan ini">
                                        <circle cx="70" cy="70" r="<?= $r; ?>" fill="none" stroke="#e9ecef" stroke-width="18" />
                                        <?php if ($total_semua > 0): foreach ($segmen as $sg):
                                            if ($sg[1] <= 0) continue;
                                            $panjang = $keliling * $sg[1] / $total_semua; ?>
                                            <circle cx="70" cy="70" r="<?= $r; ?>" fill="none"
                                                stroke="<?= $sg[2]; ?>" stroke-width="18"
                                                stroke-dasharray="<?= round($panjang, 2); ?> <?= round($keliling - $panjang, 2); ?>"
                                                stroke-dashoffset="<?= round(-$offset, 2); ?>"
                                                transform="rotate(-90 70 70)" />
                                        <?php $offset += $panjang;
                                        endforeach; endif; ?>
                                        <text x="70" y="68" text-anchor="middle" font-size="26" font-weight="700" fill="#212529"><?= $total_semua; ?></text>
                                        <text x="70" y="86" text-anchor="middle" font-size="10" fill="#6c757d">total hari</text>
                                    </svg>
                                </div>
                                <div class="col-12 col-sm-7 col-lg-8">
                                    <?php foreach ($segmen as $sg): ?>
                                        <div class="d-flex align-items-center justify-content-between py-2 border-bottom">
                                            <span class="d-flex align-items-center gap-2">
                                                <span class="d-inline-block rounded-circle" style="width:12px;height:12px;background:<?= $sg[2]; ?>"></span>
                                                <?= $sg[0]; ?>
                                            </span>
                                            <span><strong><?= $sg[1]; ?></strong> hari</span>
                                        </div>
                                    <?php endforeach; ?>
                                    <?php if ($total_semua === 0): ?>
                                        <div class="small text-muted mt-3">Belum ada data presensi pada bulan ini.</div>
                                    <?php endif; ?>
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

    <?php if ($mode === 'masuk' || $mode === 'keluar'): ?>
        <script>
            const KANTOR = {
                lat: <?= $lat_kantor !== null ? $lat_kantor : 'null'; ?>,
                lng: <?= $lng_kantor !== null ? $lng_kantor : 'null'; ?>,
                radius: <?= $radius; ?>
            };

            const info = document.getElementById('infoLokasi');
            const btnAbsen = document.getElementById('btnAbsen');
            const btnLokasi = document.getElementById('btnLokasi');
            const form = document.getElementById('formAbsen');

            function hitungJarak(lat1, lng1, lat2, lng2) {
                const R = 6371000,
                    rad = Math.PI / 180;
                const dLat = (lat2 - lat1) * rad,
                    dLng = (lng2 - lng1) * rad;
                const a = Math.sin(dLat / 2) ** 2 + Math.cos(lat1 * rad) * Math.cos(lat2 * rad) * Math.sin(dLng / 2) ** 2;
                return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
            }

            function ambilLokasi(sukses, gagal) {
                if (!navigator.geolocation) {
                    gagal('Browser kamu tidak mendukung GPS.');
                    return;
                }
                navigator.geolocation.getCurrentPosition(
                    (pos) => sukses(pos.coords.latitude, pos.coords.longitude),
                    (err) => {
                        const pesan = {
                            1: 'Izin lokasi ditolak. Aktifkan izin lokasi di browser, lalu tekan "Cek Ulang Lokasi".',
                            2: 'Lokasi tidak tersedia. Pastikan GPS menyala.',
                            3: 'Pencarian lokasi terlalu lama. Coba lagi.'
                        };
                        gagal(pesan[err.code] || 'Gagal membaca lokasi.');
                    }, {
                        enableHighAccuracy: true,
                        timeout: 15000,
                        maximumAge: 0
                    }
                );
            }

            function cekLokasi() {
                btnAbsen.disabled = true;
                info.innerHTML = '<span class="text-muted">Mencari lokasi kamu...</span>';
                if (KANTOR.lat === null) {
                    info.innerHTML = '<span class="text-danger">Lokasi kantor belum diatur admin.</span>';
                    return;
                }
                ambilLokasi((lat, lng) => {
                    const jarak = Math.round(hitungJarak(lat, lng, KANTOR.lat, KANTOR.lng));
                    if (jarak <= KANTOR.radius) {
                        info.innerHTML = '<span class="text-success fw-semibold">Kamu di area kantor</span> <span class="text-muted">(jarak ' + jarak + ' m)</span>';
                        btnAbsen.disabled = false;
                    } else {
                        info.innerHTML = '<span class="text-danger fw-semibold">Kamu di luar area kantor</span> <span class="text-muted">(jarak ' + jarak + ' m)</span>';
                    }
                }, (pesan) => {
                    info.innerHTML = '<span class="text-danger">' + pesan + '</span>';
                });
            }

            btnLokasi.addEventListener('click', cekLokasi);

            // Saat tombol absen ditekan, ambil lokasi terbaru lalu kirim (server tetap memvalidasi radius)
            btnAbsen.addEventListener('click', () => {
                btnAbsen.disabled = true;
                btnAbsen.textContent = 'Memproses...';
                ambilLokasi((lat, lng) => {
                    document.getElementById('lat').value = lat;
                    document.getElementById('lng').value = lng;
                    form.submit();
                }, (pesan) => {
                    info.innerHTML = '<span class="text-danger">' + pesan + '</span>';
                    btnAbsen.textContent = '<?= $mode === 'masuk' ? 'Absen Masuk' : 'Absen Keluar'; ?>';
                    btnAbsen.disabled = false;
                });
            });

            cekLokasi();
        </script>
    <?php endif; ?>
</body>

</html>