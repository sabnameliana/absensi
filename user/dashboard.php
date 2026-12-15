<?php
session_start();
date_default_timezone_set('Asia/Jakarta');
include '../config/koneksi.php'; // Ubah jadi '../koneksi.php' jika file ada di luar folder config

if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'user') {
    header("Location: ../login.php");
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

// Data user (nama & divisi)
$st = $koneksi->prepare("SELECT nama_lengkap, divisi FROM user WHERE id_user = ?");
$st->bind_param("i", $id_user);
$st->execute();
$me = $st->get_result()->fetch_assoc();
$nama_user = $me['nama_lengkap'] ?? 'Pegawai';
$divisi_user = $me['divisi'] ?? '-';

// Pengaturan kantor
$q_set = mysqli_query($koneksi, "SELECT * FROM pengaturan ORDER BY id_pengaturan ASC LIMIT 1");
$set = $q_set ? mysqli_fetch_assoc($q_set) : null;
$jam_masuk_baku  = $set['jam_masuk_baku'] ?? '08:00:00';
$jam_keluar_baku = $set['jam_keluar_baku'] ?? '16:00:00';
$lat_kantor = ($set && is_numeric($set['latitude_kantor'])) ? (float) $set['latitude_kantor'] : null;
$lng_kantor = ($set && is_numeric($set['longitude_kantor'])) ? (float) $set['longitude_kantor'] : null;
$radius     = (int) ($set['radius_meter'] ?? 100);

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

    if ($lat_kantor === null || $lng_kantor === null) {
        $flash['pesan'] = 'Lokasi kantor belum diatur oleh admin. Hubungi administrator.';
    } elseif (!is_numeric($lat) || !is_numeric($lng)) {
        $flash['pesan'] = 'Lokasi kamu tidak terbaca. Aktifkan GPS/izin lokasi lalu coba lagi.';
    } else {
        $jarak = hitung_jarak((float) $lat, (float) $lng, $lat_kantor, $lng_kantor);
        $koordinat = $lat . ',' . $lng;
        $presensi = ambil_presensi_hari_ini($koneksi, $id_user, $hari_ini);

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

if (!$presensi_hari_ini) {
    $mode = 'masuk';
    $teks_status = 'Belum Absen';
    $warna_status = 'text-danger';
    $petunjuk = 'Tekan tombol di bawah saat kamu sudah berada di kantor.';
} elseif (empty($presensi_hari_ini['jam_keluar'])) {
    $mode = 'keluar';
    $teks_status = $presensi_hari_ini['status'] === 'telat' ? 'Sudah Masuk (Telat)' : 'Sudah Masuk';
    $warna_status = $presensi_hari_ini['status'] === 'telat' ? 'text-warning' : 'text-success';
    $petunjuk = 'Jangan lupa absen keluar saat pulang.';
} else {
    $mode = 'selesai';
    $teks_status = 'Presensi Selesai';
    $warna_status = 'text-primary';
    $petunjuk = 'Presensi hari ini sudah lengkap. Terima kasih!';
}

// Badge izin pending
$sp = $koneksi->prepare("SELECT COUNT(*) AS total FROM perizinan WHERE id_user = ? AND status = 'pending'");
$sp->bind_param("i", $id_user);
$sp->execute();
$total_izin_pending = (int) $sp->get_result()->fetch_assoc()['total'];

// Filter periode riwayat
$periode = (isset($_GET['periode']) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $_GET['periode'])) ? $_GET['periode'] : date('Y-m');
[$tahun, $bulan] = array_map('intval', explode('-', $periode));

$sr = $koneksi->prepare("SELECT * FROM presensi WHERE id_user = ? AND MONTH(tanggal) = ? AND YEAR(tanggal) = ? ORDER BY tanggal DESC");
$sr->bind_param("iii", $id_user, $bulan, $tahun);
$sr->execute();
$riwayat = $sr->get_result()->fetch_all(MYSQLI_ASSOC);

$total_hadir = $total_telat = $total_alpha = 0;
foreach ($riwayat as $r) {
    if ($r['status'] === 'hadir') $total_hadir++;
    elseif ($r['status'] === 'telat') $total_telat++;
    else $total_alpha++;
}

$si = $koneksi->prepare("SELECT COUNT(*) AS total FROM perizinan WHERE id_user = ? AND status = 'approved' AND MONTH(tanggal_mulai) = ? AND YEAR(tanggal_mulai) = ?");
$si->bind_param("iii", $id_user, $bulan, $tahun);
$si->execute();
$total_izin = (int) $si->get_result()->fetch_assoc()['total'];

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

                    <?php if ($flash): ?>
                        <div class="alert alert-<?= $flash['tipe']; ?> alert-dismissible fade show" role="alert">
                            <?= htmlspecialchars($flash['pesan']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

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

                            <?php if ($mode !== 'selesai'): ?>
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

                    <!-- Filter Periode -->
                    <div class="card rounded-2 mb-3">
                        <div class="card-body p-3">
                            <form method="GET" class="row g-2 align-items-end">
                                <div class="col-8 col-sm-6 col-md-4">
                                    <label class="form-label small fw-semibold mb-1">Riwayat Bulan</label>
                                    <input type="month" name="periode" class="form-control form-control-sm" value="<?= htmlspecialchars($periode); ?>" required>
                                </div>
                                <div class="col-4 col-sm-auto d-flex gap-2">
                                    <button type="submit" class="btn btn-sm btn-primary">Tampilkan</button>
                                    <a href="dashboard.php" class="btn btn-sm btn-outline-secondary d-none d-sm-inline-block">Bulan Ini</a>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Rekap -->
                    <div class="mb-2 small text-uppercase text-muted fw-semibold">Rekap <?= $nama_bulan[$bulan] . ' ' . $tahun; ?></div>
                    <div class="row g-3 mb-4">
                        <div class="col-6 col-xl-3">
                            <div class="card border-0 border-start border-4 border-success rounded-2 h-100">
                                <div class="card-body p-3">
                                    <div class="small text-uppercase text-muted fw-semibold mb-1">Tepat Waktu</div>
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
                            <div class="card border-0 border-start border-4 border-primary rounded-2 h-100">
                                <div class="card-body p-3">
                                    <div class="small text-uppercase text-muted fw-semibold mb-1">Izin / Sakit</div>
                                    <div class="fs-3 fw-bold text-primary"><?= $total_izin; ?></div>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-xl-3">
                            <div class="card border-0 border-start border-4 border-danger rounded-2 h-100">
                                <div class="card-body p-3">
                                    <div class="small text-uppercase text-muted fw-semibold mb-1">Alpha</div>
                                    <div class="fs-3 fw-bold text-danger"><?= $total_alpha; ?></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tabel Riwayat -->
                    <div class="card rounded-2">
                        <div class="card-header bg-white py-3">
                            <span class="fw-bold">Riwayat Presensi Saya</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle text-nowrap mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th class="ps-3">Tanggal</th>
                                        <th>Jam Masuk</th>
                                        <th>Jam Keluar</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($riwayat) > 0): ?>
                                        <?php foreach ($riwayat as $row): ?>
                                            <tr>
                                                <td class="ps-3"><?= date('d/m/Y', strtotime($row['tanggal'])); ?></td>
                                                <td><?= $row['jam_masuk'] ?? '<span class="text-muted">-</span>'; ?></td>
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
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="4" class="text-center text-muted py-4">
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

    <?php if ($mode !== 'selesai'): ?>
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