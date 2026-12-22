<?php
session_start();
date_default_timezone_set('Asia/Jakarta');
include '../config/koneksi.php';

if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

// Filter Status (Default: semua)
$filter = isset($_GET['status']) ? $_GET['status'] : 'semua';
if (!in_array($filter, ['pending', 'approved', 'rejected'], true)) {
    $filter = 'semua';
}

// ================= PROSES APPROVAL (Setujui / Tolak) =================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi_izin'])) {
    $id_perizinan = (int) ($_POST['id_perizinan'] ?? 0);
    $status_baru  = $_POST['status_baru'] ?? '';
    $flash = ['tipe' => 'danger', 'pesan' => 'Permintaan tidak valid.'];

    if ($id_perizinan > 0 && in_array($status_baru, ['approved', 'rejected'], true)) {
        // Hanya pengajuan yang masih pending yang boleh diproses
        $upd = $koneksi->prepare("UPDATE perizinan SET status = ? WHERE id_perizinan = ? AND status = 'pending'");
        $upd->bind_param("si", $status_baru, $id_perizinan);
        if ($upd->execute()) {
            if ($upd->affected_rows > 0) {
                $label = ($status_baru === 'approved') ? 'disetujui' : 'ditolak';
                $flash = ['tipe' => 'success', 'pesan' => "Pengajuan izin berhasil $label."];
            } else {
                $flash = ['tipe' => 'warning', 'pesan' => 'Pengajuan ini sudah diproses sebelumnya.'];
            }
        } else {
            $flash = ['tipe' => 'danger', 'pesan' => 'Gagal memperbarui status pengajuan.'];
        }
    }

    $_SESSION['flash'] = $flash;
    header("Location: kelola_izin.php" . ($filter !== 'semua' ? "?status=$filter" : ''));
    exit;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Hitung Izin Pending untuk Badge Sidebar (Khusus role 'user')
$q_izin_pending = mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM perizinan iz JOIN user u ON iz.id_user = u.id_user WHERE iz.status = 'pending' AND u.role = 'user'");
$total_izin_pending = $q_izin_pending ? (int) mysqli_fetch_assoc($q_izin_pending)['total'] : 0;

// Ambil Data Perizinan + Data Pegawai
if ($filter !== 'semua') {
    $st_izin = $koneksi->prepare("
        SELECT p.*, u.nama_lengkap, u.divisi
        FROM perizinan p
        JOIN user u ON p.id_user = u.id_user
        WHERE p.status = ? AND u.role = 'user'
        ORDER BY FIELD(p.status, 'pending', 'approved', 'rejected'), p.id_perizinan DESC
    ");
    $st_izin->bind_param("s", $filter);
    $st_izin->execute();
    $q_perizinan = $st_izin->get_result();
} else {
    $q_perizinan = mysqli_query($koneksi, "
        SELECT p.*, u.nama_lengkap, u.divisi
        FROM perizinan p
        JOIN user u ON p.id_user = u.id_user
        WHERE u.role = 'user'
        ORDER BY FIELD(p.status, 'pending', 'approved', 'rejected'), p.id_perizinan DESC
    ");
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Perizinan - Presensi</title>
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
                            <a href="kelola_izin.php" class="nav-link active d-flex justify-content-between align-items-center">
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
                        <h6 class="fw-bold mb-0">Kelola Perizinan</h6>
                        <small class="text-muted">Persetujuan izin dan sakit pegawai</small>
                    </div>
                    <div>
                        <span class="badge bg-light text-dark border px-3 py-2 fw-normal">
                            Admin: <strong><?= htmlspecialchars($_SESSION['nama_lengkap']); ?></strong>
                        </span>
                    </div>
                </header>

                <main class="p-3 p-md-4">
                    <!-- Filter Status -->
                    <div class="mb-3 d-flex flex-wrap gap-2">
                        <a href="kelola_izin.php" class="btn btn-sm <?= $filter === 'semua' ? 'btn-primary' : 'btn-outline-secondary bg-white'; ?>">
                            Semua
                        </a>
                        <a href="kelola_izin.php?status=pending" class="btn btn-sm <?= $filter === 'pending' ? 'btn-primary' : 'btn-outline-secondary bg-white'; ?>">
                            Menunggu (<?= $total_izin_pending; ?>)
                        </a>
                        <a href="kelola_izin.php?status=approved" class="btn btn-sm <?= $filter === 'approved' ? 'btn-primary' : 'btn-outline-secondary bg-white'; ?>">
                            Disetujui
                        </a>
                        <a href="kelola_izin.php?status=rejected" class="btn btn-sm <?= $filter === 'rejected' ? 'btn-primary' : 'btn-outline-secondary bg-white'; ?>">
                            Ditolak
                        </a>
                    </div>

                    <!-- Tabel Perizinan -->
                    <div class="card rounded-2">
                        <div class="card-header bg-white py-3">
                            <span class="fw-bold">Daftar Pengajuan Izin</span>
                        </div>
                        <div class="table-responsive" style="max-height: 480px; overflow-y: auto;">
                            <table class="table table-hover align-middle text-nowrap mb-0">
                                <thead class="table-light sticky-top">
                                    <tr>
                                        <th class="ps-3">No</th>
                                        <th>Pegawai</th>
                                        <th>Tanggal</th>
                                        <th>Jenis</th>
                                        <th>Keterangan</th>
                                        <th>Bukti</th>
                                        <th>Status</th>
                                        <th class="text-end pe-3">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($q_perizinan && mysqli_num_rows($q_perizinan) > 0): ?>
                                        <?php $no = 1;
                                        while ($row = mysqli_fetch_assoc($q_perizinan)): ?>
                                            <tr>
                                                <td class="ps-3 text-muted"><?= $no++; ?></td>
                                                <td>
                                                    <div class="fw-medium"><?= htmlspecialchars($row['nama_lengkap']); ?></div>
                                                    <small class="text-muted"><?= htmlspecialchars($row['divisi'] ?? '-'); ?></small>
                                                </td>
                                                <td>
                                                    <?= date('d/m/Y', strtotime($row['tanggal_mulai'])); ?>
                                                    <?php if (!empty($row['tanggal_selesai']) && $row['tanggal_selesai'] !== $row['tanggal_mulai']): ?>
                                                        s/d <?= date('d/m/Y', strtotime($row['tanggal_selesai'])); ?>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-capitalize"><?= htmlspecialchars($row['jenis']); ?></td>
                                                <td class="text-wrap" style="max-width: 220px;">
                                                    <?= htmlspecialchars($row['keterangan']); ?>
                                                </td>
                                                <td>
                                                    <?php if (!empty($row['bukti_file'])): ?>
                                                        <?php $bukti_aman = basename($row['bukti_file']); ?>
                                                        <button type="button" class="btn btn-sm btn-outline-primary"
                                                            data-bs-toggle="modal" data-bs-target="#modalBukti"
                                                            data-file="../uploads/bukti_izin/<?= htmlspecialchars($bukti_aman, ENT_QUOTES, 'UTF-8'); ?>">
                                                            Lihat File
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
                                                <td class="text-end pe-3">
                                                    <?php if ($row['status'] === 'pending'): ?>
                                                        <form method="POST" action="kelola_izin.php<?= $filter !== 'semua' ? '?status=' . $filter : ''; ?>" class="d-inline-flex gap-1">
                                                            <input type="hidden" name="id_perizinan" value="<?= (int) $row['id_perizinan']; ?>">
                                                            <input type="hidden" name="aksi_izin" value="1">
                                                            <button type="submit" name="status_baru" value="approved" onclick="return confirm('Setujui pengajuan izin ini?');" class="btn btn-sm btn-success">
                                                                Setujui
                                                            </button>
                                                            <button type="submit" name="status_baru" value="rejected" onclick="return confirm('Tolak pengajuan izin ini?');" class="btn btn-sm btn-outline-danger">
                                                                Tolak
                                                            </button>
                                                        </form>
                                                    <?php else: ?>
                                                        <span class="text-muted small">Selesai</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="8" class="text-center text-muted py-4">
                                                Belum ada data pengajuan perizinan.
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
                img.alt = 'Bukti';
                isiBukti.appendChild(img);
            }
        });
        modalBukti.addEventListener('hidden.bs.modal', () => {
            isiBukti.innerHTML = '';
        });
    </script>
</body>

</html>