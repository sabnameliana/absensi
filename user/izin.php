<?php
session_start();
date_default_timezone_set('Asia/Jakarta');
include '../config/koneksi.php';

if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'user') {
    header("Location: ../index.php");
    exit;
}

$id_user = (int) $_SESSION['id_user'];

// Cek data & status aktif pegawai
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
$divisi_user = (isset($me['divisi']) && $me['divisi'] !== '') ? $me['divisi'] : '-';
$hari_ini    = date('Y-m-d');

// ================= PROSES PENGAJUAN =================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && empty($_FILES) && isset($_SERVER['CONTENT_LENGTH']) && (int) $_SERVER['CONTENT_LENGTH'] > 0) {
    $_SESSION['flash'] = ['tipe' => 'danger', 'pesan' => 'Ukuran file melebihi batas server. Maksimal 2 MB.'];
    header("Location: izin.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajukan'])) {
    $jenis     = $_POST['jenis'] ?? '';
    $mulai     = $_POST['tanggal_mulai'] ?? '';
    $selesai   = $_POST['tanggal_selesai'] ?? '';
    $ket       = trim($_POST['keterangan'] ?? '');
    $flash     = null;
    $nama_file = null;
    $path_file = null;

    $valid_tgl = function ($t) {
        $d = DateTime::createFromFormat('Y-m-d', $t);
        return $d && $d->format('Y-m-d') === $t;
    };
    $f = $_FILES['bukti_file'] ?? null;

    if (!in_array($jenis, ['izin', 'sakit'], true)) {
        $flash = ['tipe' => 'danger', 'pesan' => 'Jenis pengajuan tidak valid.'];
    } elseif (!$valid_tgl($mulai) || !$valid_tgl($selesai)) {
        $flash = ['tipe' => 'danger', 'pesan' => 'Tanggal tidak valid.'];
    } elseif ($mulai < $hari_ini) {
        // Hapus blok ini & atribut min pada input date jika ingin mengizinkan pengajuan mundur (misal sakit kemarin)
        $flash = ['tipe' => 'danger', 'pesan' => 'Tanggal mulai tidak boleh sebelum hari ini.'];
    } elseif ($selesai < $mulai) {
        $flash = ['tipe' => 'danger', 'pesan' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.'];
    } elseif ($ket === '') {
        $flash = ['tipe' => 'danger', 'pesan' => 'Keterangan wajib diisi.'];
    } elseif (!$f || empty($f['name']) || (int) $f['error'] === UPLOAD_ERR_NO_FILE) {
        $flash = ['tipe' => 'danger', 'pesan' => 'Bukti foto wajib dilampirkan sebelum mengirim pengajuan.'];
    } else {
        // Cek bentrok dengan pengajuan yang masih pending atau sudah approved
        $cek_overlap = $koneksi->prepare("
            SELECT id_perizinan FROM perizinan
            WHERE id_user = ?
              AND status IN ('pending', 'approved')
              AND tanggal_mulai <= ?
              AND tanggal_selesai >= ?
            LIMIT 1
        ");
        $cek_overlap->bind_param("iss", $id_user, $selesai, $mulai);
        $cek_overlap->execute();

        if ($cek_overlap->get_result()->num_rows > 0) {
            $flash = ['tipe' => 'warning', 'pesan' => 'Sudah ada pengajuan izin/sakit yang aktif atau menunggu pada rentang tanggal tersebut.'];
        }
    }

    // Validasi & simpan file bukti foto
    if (!$flash) {
        $err_code = (int) $f['error'];
        $ext      = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        $mime_map = ['image/jpeg' => 'jpg', 'image/png' => 'png'];

        $finfo     = @finfo_open(FILEINFO_MIME_TYPE);
        $mime_asli = ($finfo && is_uploaded_file($f['tmp_name'])) ? @finfo_file($finfo, $f['tmp_name']) : false;
        if (is_resource($finfo)) {
            @finfo_close($finfo);
        }

        if ($err_code === UPLOAD_ERR_INI_SIZE || $err_code === UPLOAD_ERR_FORM_SIZE) {
            $flash = ['tipe' => 'danger', 'pesan' => 'Ukuran foto melebihi batas maksimal 2 MB.'];
        } elseif ($err_code !== UPLOAD_ERR_OK) {
            $flash = ['tipe' => 'danger', 'pesan' => 'Upload foto gagal. Coba lagi.'];
        } elseif ($f['size'] > 2 * 1024 * 1024) {
            $flash = ['tipe' => 'danger', 'pesan' => 'Ukuran foto maksimal 2 MB.'];
        } elseif (!in_array($ext, ['jpg', 'jpeg', 'png'], true) || !isset($mime_map[$mime_asli]) || @getimagesize($f['tmp_name']) === false) {
            $flash = ['tipe' => 'danger', 'pesan' => 'Bukti harus berupa foto JPG atau PNG yang valid.'];
        } else {
            $dir = __DIR__ . '/../uploads/bukti_izin/';
            if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
                $flash = ['tipe' => 'danger', 'pesan' => 'Gagal menyiapkan folder penyimpanan bukti.'];
            } else {
                $ext_simpan = $mime_map[$mime_asli];
                $nama_file  = 'izin_' . $id_user . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext_simpan;
                $path_file  = $dir . $nama_file;
                if (!move_uploaded_file($f['tmp_name'], $path_file)) {
                    $flash     = ['tipe' => 'danger', 'pesan' => 'Gagal menyimpan file bukti foto.'];
                    $nama_file = null;
                    $path_file = null;
                }
            }
        }
    }

    if (!$flash) {
        $ins = $koneksi->prepare("INSERT INTO perizinan (id_user, tanggal_mulai, tanggal_selesai, jenis, keterangan, bukti_file, status, waktu_pengajuan) VALUES (?, ?, ?, ?, ?, ?, 'pending', NOW())");
        $ins->bind_param("isssss", $id_user, $mulai, $selesai, $jenis, $ket, $nama_file);
        if ($ins->execute()) {
            $flash = ['tipe' => 'success', 'pesan' => 'Pengajuan berhasil dikirim. Tunggu persetujuan admin.'];
        } else {
            if ($path_file !== null && is_file($path_file)) {
                @unlink($path_file);
            }
            $flash = ['tipe' => 'danger', 'pesan' => 'Gagal menyimpan pengajuan.'];
        }
    }

    $_SESSION['flash'] = $flash;
    header("Location: izin.php");
    exit;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Daftar izin saya
$sl = $koneksi->prepare("SELECT * FROM perizinan WHERE id_user = ? ORDER BY waktu_pengajuan DESC, id_perizinan DESC");
$sl->bind_param("i", $id_user);
$sl->execute();
$daftar = $sl->get_result()->fetch_all(MYSQLI_ASSOC);

$total_izin_pending = 0;
foreach ($daftar as $d) {
    if ($d['status'] === 'pending') $total_izin_pending++;
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengajuan Izin - Presensi</title>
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
                            <a href="dashboard.php" class="nav-link text-dark d-flex align-items-center gap-2">
                                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z" />
                                    <circle cx="12" cy="10" r="3" />
                                </svg>
                                Presensi
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="izin.php" class="nav-link active d-flex justify-content-between align-items-center">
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
                        <h6 class="fw-bold mb-0">Pengajuan Izin</h6>
                        <small class="text-muted">Ajukan izin atau sakit, lalu pantau statusnya</small>
                    </div>
                    <span class="badge bg-light text-dark border px-3 py-2 fw-normal">
                        <?= htmlspecialchars($nama_user); ?> &middot; <?= htmlspecialchars($divisi_user); ?>
                    </span>
                </header>

                <main class="p-3 p-md-4">
                    <div class="card rounded-2">
                        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                            <span class="fw-bold">Pengajuan Saya</span>
                            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#modalAjukan">
                                + Ajukan Izin
                            </button>
                        </div>
                        <div class="table-responsive" style="max-height: 430px; overflow-y: auto;">
                            <table class="table table-hover align-middle text-nowrap mb-0">
                                <thead class="table-light sticky-top">
                                    <tr>
                                        <th class="ps-3">No</th>
                                        <th>Tanggal</th>
                                        <th>Jenis</th>
                                        <th>Keterangan</th>
                                        <th>Bukti</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($daftar) > 0): ?>
                                        <?php $no = 1;
                                        foreach ($daftar as $row): ?>
                                            <tr>
                                                <td class="ps-3 text-muted"><?= $no++; ?></td>
                                                <td>
                                                    <?= date('d/m/Y', strtotime($row['tanggal_mulai'])); ?>
                                                    <?php if (!empty($row['tanggal_selesai']) && $row['tanggal_selesai'] !== $row['tanggal_mulai']): ?>
                                                        s/d <?= date('d/m/Y', strtotime($row['tanggal_selesai'])); ?>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-capitalize"><?= htmlspecialchars($row['jenis']); ?></td>
                                                <td class="text-wrap" style="max-width: 240px;"><?= htmlspecialchars($row['keterangan']); ?></td>
                                                <td>
                                                    <?php if (!empty($row['bukti_file'])): ?>
                                                        <?php $bukti_aman = basename($row['bukti_file']); ?>
                                                        <button type="button" class="btn btn-sm btn-outline-primary"
                                                            data-bs-toggle="modal" data-bs-target="#modalBukti"
                                                            data-file="../uploads/bukti_izin/<?= htmlspecialchars($bukti_aman, ENT_QUOTES, 'UTF-8'); ?>">
                                                            Lihat
                                                        </button>
                                                    <?php else: ?>
                                                        <span class="text-muted">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($row['status'] === 'pending'): ?>
                                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Menunggu</span>
                                                    <?php elseif ($row['status'] === 'approved'): ?>
                                                        <span class="badge bg-success-subtle text-success border border-success-subtle">Disetujui</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Ditolak</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-muted py-4">Belum ada pengajuan.</td>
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

    <!-- Modal Ajukan Izin -->
    <div class="modal fade" id="modalAjukan" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" enctype="multipart/form-data" class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title fw-bold">Form Pengajuan Izin</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Jenis</label>
                        <select name="jenis" class="form-select" required>
                            <option value="izin">Izin</option>
                            <option value="sakit">Sakit</option>
                        </select>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-medium">Tanggal Mulai</label>
                            <input type="date" name="tanggal_mulai" id="tglMulai" class="form-control" min="<?= $hari_ini; ?>" value="<?= $hari_ini; ?>" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-medium">Tanggal Selesai</label>
                            <input type="date" name="tanggal_selesai" id="tglSelesai" class="form-control" min="<?= $hari_ini; ?>" value="<?= $hari_ini; ?>" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Keterangan</label>
                        <textarea name="keterangan" class="form-control" rows="3" placeholder="Tulis alasan singkat..." required></textarea>
                    </div>
                    <div class="mb-0">
                        <label class="form-label small fw-medium">Bukti Foto <span class="text-danger">*</span></label>
                        <input type="file" name="bukti_file" class="form-control" accept="image/jpeg,image/png,.jpg,.jpeg,.png" required>
                        <div class="form-text">Wajib foto JPG atau PNG. Maksimal 2 MB.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" name="ajukan" class="btn btn-sm btn-primary">Kirim Pengajuan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Lihat Bukti -->
    <div class="modal fade" id="modalBukti" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title fw-bold">Bukti Pengajuan</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body text-center p-2 p-md-3" id="isiBukti"></div>
                <div class="modal-footer justify-content-between">
                    <a href="#" id="linkBukti" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-link text-decoration-none">Buka di tab baru</a>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                </div>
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

        // Tanggal selesai otomatis mengikuti tanggal mulai
        const mulai = document.getElementById('tglMulai');
        const selesai = document.getElementById('tglSelesai');
        mulai.addEventListener('change', () => {
            if (mulai.value) {
                selesai.min = mulai.value;
                if (selesai.value && selesai.value < mulai.value) selesai.value = mulai.value;
            }
        });

        // Reset isi form saat modal pengajuan ditutup (Batal atau silang)
        const modalAjukan = document.getElementById('modalAjukan');
        if (modalAjukan) {
            const formAjukan = modalAjukan.querySelector('form');
            modalAjukan.addEventListener('hidden.bs.modal', () => {
                if (formAjukan) {
                    formAjukan.reset();
                }
                selesai.min = mulai.min;
            });
        }

        // Tampilkan bukti foto di dalam pop-up
        const modalBukti = document.getElementById('modalBukti');
        const isiBukti = document.getElementById('isiBukti');
        const linkBukti = document.getElementById('linkBukti');
        const allowedExt = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'];

        modalBukti.addEventListener('show.bs.modal', (e) => {
            const file = e.relatedTarget.getAttribute('data-file') || '';
            const ext = file.split('?')[0].split('.').pop().toLowerCase();
            linkBukti.href = file;
            isiBukti.innerHTML = '';

            if (!allowedExt.includes(ext)) {
                const msg = document.createElement('p');
                msg.className = 'text-muted mb-0 py-3';
                msg.textContent = 'Pratinjau tidak tersedia untuk jenis file ini. Silakan buka di tab baru.';
                isiBukti.appendChild(msg);
            } else if (ext === 'pdf') {
                const frame = document.createElement('iframe');
                frame.src = file;
                frame.style.width = '100%';
                frame.style.height = '70vh';
                frame.style.border = '0';
                isiBukti.appendChild(frame);
            } else {
                const img = document.createElement('img');
                img.src = file;
                img.className = 'img-fluid rounded';
                img.alt = 'Bukti Foto';
                isiBukti.appendChild(img);
            }
        });
        modalBukti.addEventListener('hidden.bs.modal', () => {
            isiBukti.innerHTML = '';
        });
    </script>
</body>

</html>