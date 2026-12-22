<?php
session_start();
date_default_timezone_set('Asia/Jakarta');
include "../config/koneksi.php";

if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

// Pastikan kolom status_akun & tgl_nonaktif tersedia
$cek_kolom = mysqli_query($koneksi, "SHOW COLUMNS FROM user LIKE 'status_akun'");
if ($cek_kolom && mysqli_num_rows($cek_kolom) === 0) {
    mysqli_query($koneksi, "ALTER TABLE user ADD COLUMN status_akun ENUM('aktif', 'nonaktif') NOT NULL DEFAULT 'aktif'");
}
$cek_nonaktif = mysqli_query($koneksi, "SHOW COLUMNS FROM user LIKE 'tgl_nonaktif'");
if ($cek_nonaktif && mysqli_num_rows($cek_nonaktif) === 0) {
    mysqli_query($koneksi, "ALTER TABLE user ADD COLUMN tgl_nonaktif DATE NULL");
}

$id_admin_login = (int) $_SESSION['id_user'];
$nama_admin     = $_SESSION['nama_lengkap'] ?? 'Admin';
$hari_ini       = date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $flash = ['tipe' => 'danger', 'pesan' => 'Permintaan tidak valid.'];

    // 1. Tambah Pegawai Baru
    if (isset($_POST['tambah_user'])) {
        $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
        $username     = trim($_POST['username'] ?? '');
        $password_raw = $_POST['password'] ?? '';
        $divisi       = trim($_POST['divisi'] ?? '');
        $divisi_db    = ($divisi === '') ? null : $divisi;
        $role         = (($_POST['role'] ?? 'user') === 'admin') ? 'admin' : 'user';

        if ($nama_lengkap === '' || $username === '' || $password_raw === '') {
            $flash = ['tipe' => 'warning', 'pesan' => 'Nama lengkap, username, dan password wajib diisi.'];
        } else {
            $st_cek = $koneksi->prepare("SELECT id_user FROM user WHERE username = ? LIMIT 1");
            $st_cek->bind_param("s", $username);
            $st_cek->execute();
            if ($st_cek->get_result()->num_rows > 0) {
                $flash = ['tipe' => 'warning', 'pesan' => "Username '$username' sudah digunakan. Pilih username lain."];
            } else {
                $password_hash = password_hash($password_raw, PASSWORD_DEFAULT);
                $st_ins = $koneksi->prepare("INSERT INTO user (nama_lengkap, username, password, divisi, role, status_akun) VALUES (?, ?, ?, ?, ?, 'aktif')");
                $st_ins->bind_param("sssss", $nama_lengkap, $username, $password_hash, $divisi_db, $role);
                if ($st_ins->execute()) {
                    $flash = ['tipe' => 'success', 'pesan' => 'Data pegawai berhasil ditambahkan.'];
                } else {
                    $flash = ['tipe' => 'danger', 'pesan' => 'Gagal menambahkan data pegawai.'];
                }
            }
        }
    }

    // 2. Edit Data Pegawai
    elseif (isset($_POST['edit_user'])) {
        $id_edit      = (int) ($_POST['id_user'] ?? 0);
        $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
        $username     = trim($_POST['username'] ?? '');
        $divisi       = trim($_POST['divisi'] ?? '');
        $divisi_db    = ($divisi === '') ? null : $divisi;
        $role         = (($_POST['role'] ?? 'user') === 'admin') ? 'admin' : 'user';
        $password_raw = $_POST['password'] ?? '';

        if ($id_edit === $id_admin_login) {
            $role = 'admin'; // Cegah admin mengubah role akunnya sendiri
        }

        if ($id_edit <= 0 || $nama_lengkap === '' || $username === '') {
            $flash = ['tipe' => 'warning', 'pesan' => 'Nama lengkap dan username wajib diisi.'];
        } else {
            $st_cek = $koneksi->prepare("SELECT id_user FROM user WHERE username = ? AND id_user != ? LIMIT 1");
            $st_cek->bind_param("si", $username, $id_edit);
            $st_cek->execute();
            if ($st_cek->get_result()->num_rows > 0) {
                $flash = ['tipe' => 'warning', 'pesan' => "Username '$username' sudah digunakan akun lain."];
            } else {
                if ($password_raw !== '') {
                    $password_hash = password_hash($password_raw, PASSWORD_DEFAULT);
                    $st_upd = $koneksi->prepare("UPDATE user SET nama_lengkap = ?, username = ?, password = ?, divisi = ?, role = ? WHERE id_user = ?");
                    $st_upd->bind_param("sssssi", $nama_lengkap, $username, $password_hash, $divisi_db, $role, $id_edit);
                } else {
                    $st_upd = $koneksi->prepare("UPDATE user SET nama_lengkap = ?, username = ?, divisi = ?, role = ? WHERE id_user = ?");
                    $st_upd->bind_param("ssssi", $nama_lengkap, $username, $divisi_db, $role, $id_edit);
                }

                if ($st_upd->execute()) {
                    if ($id_edit === $id_admin_login) {
                        $_SESSION['nama_lengkap'] = $nama_lengkap;
                    }
                    $flash = ['tipe' => 'success', 'pesan' => 'Data pegawai berhasil diperbarui.'];
                } else {
                    $flash = ['tipe' => 'danger', 'pesan' => 'Gagal memperbarui data pegawai.'];
                }
            }
        }
    }

    // 3. Ubah Status Aktif / Nonaktif (beserta pencatatan tgl_nonaktif)
    elseif (isset($_POST['toggle_status'])) {
        $id_target = (int) ($_POST['id_user'] ?? 0);
        if ($id_target === $id_admin_login) {
            $flash = ['tipe' => 'warning', 'pesan' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.'];
        } elseif ($id_target > 0) {
            $st_cek = $koneksi->prepare("SELECT status_akun FROM user WHERE id_user = ? LIMIT 1");
            $st_cek->bind_param("i", $id_target);
            $st_cek->execute();
            $row_u = $st_cek->get_result()->fetch_assoc();

            if ($row_u) {
                if ($row_u['status_akun'] === 'aktif') {
                    $st_upd = $koneksi->prepare("UPDATE user SET status_akun = 'nonaktif', tgl_nonaktif = ? WHERE id_user = ?");
                    $st_upd->bind_param("si", $hari_ini, $id_target);
                    $status_baru = 'NONAKTIF';
                } else {
                    $st_upd = $koneksi->prepare("UPDATE user SET status_akun = 'aktif', tgl_nonaktif = NULL WHERE id_user = ?");
                    $st_upd->bind_param("i", $id_target);
                    $status_baru = 'AKTIF';
                }

                if ($st_upd->execute()) {
                    $flash = ['tipe' => 'success', 'pesan' => "Status akun berhasil diubah menjadi $status_baru."];
                } else {
                    $flash = ['tipe' => 'danger', 'pesan' => 'Gagal mengubah status akun.'];
                }
            }
        }
    }

    // 4. Hapus Permanen (Hanya jika belum punya riwayat presensi/perizinan)
    elseif (isset($_POST['hapus_user'])) {
        $id_hapus = (int) ($_POST['id_user'] ?? 0);
        if ($id_hapus === $id_admin_login) {
            $flash = ['tipe' => 'warning', 'pesan' => 'Anda tidak dapat menghapus akun Anda sendiri.'];
        } elseif ($id_hapus > 0) {
            $st_p = $koneksi->prepare("SELECT COUNT(*) AS jml FROM presensi WHERE id_user = ?");
            $st_p->bind_param("i", $id_hapus);
            $st_p->execute();
            $jml_p = (int) $st_p->get_result()->fetch_assoc()['jml'];

            $st_i = $koneksi->prepare("SELECT COUNT(*) AS jml FROM perizinan WHERE id_user = ?");
            $st_i->bind_param("i", $id_hapus);
            $st_i->execute();
            $jml_i = (int) $st_i->get_result()->fetch_assoc()['jml'];

            if (($jml_p + $jml_i) > 0) {
                $flash = ['tipe' => 'warning', 'pesan' => 'Pegawai ini sudah memiliki riwayat presensi/izin sehingga tidak bisa dihapus permanen. Gunakan tombol Nonaktifkan agar riwayat tetap tersimpan.'];
            } else {
                $st_del = $koneksi->prepare("DELETE FROM user WHERE id_user = ?");
                $st_del->bind_param("i", $id_hapus);
                if ($st_del->execute() && $st_del->affected_rows > 0) {
                    $flash = ['tipe' => 'success', 'pesan' => 'Akun pegawai berhasil dihapus permanen.'];
                } else {
                    $flash = ['tipe' => 'danger', 'pesan' => 'Gagal menghapus data pegawai.'];
                }
            }
        }
    }

    $_SESSION['flash'] = $flash;
    header("Location: kelolauser.php");
    exit;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Hitung izin pending untuk badge sidebar (Khusus role 'user')
$total_izin_pending = 0;
$q_pending = @mysqli_query($koneksi, "SELECT COUNT(*) AS jml FROM perizinan iz JOIN user u ON iz.id_user = u.id_user WHERE iz.status = 'pending' AND u.role = 'user'");
if ($q_pending && $row_p = mysqli_fetch_assoc($q_pending)) {
    $total_izin_pending = (int) $row_p['jml'];
}

// Ambil semua data pegawai beserta jumlah riwayatnya
$q_users = mysqli_query($koneksi, "
    SELECT
        u.*,
        (SELECT COUNT(*) FROM presensi p WHERE p.id_user = u.id_user) AS jml_presensi,
        (SELECT COUNT(*) FROM perizinan iz WHERE iz.id_user = u.id_user) AS jml_izin
    FROM user u
    ORDER BY u.status_akun ASC, u.nama_lengkap ASC
");
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Pegawai - Admin</title>
    <link rel="stylesheet" href="../asset/css/bootstrap.min.css">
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
                            <a href="kelolauser.php" class="nav-link active d-flex align-items-center gap-2">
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
                        <h6 class="fw-bold mb-0">Data Pegawai</h6>
                        <small class="text-muted">Kelola akun pegawai dan administrator</small>
                    </div>
                    <div>
                        <span class="badge bg-light text-dark border px-3 py-2 fw-normal">
                            Admin: <strong><?= htmlspecialchars($nama_admin); ?></strong>
                        </span>
                    </div>
                </header>

                <!-- Isi Halaman -->
                <main class="p-3 p-md-4">
                    <div class="card rounded-2">
                        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                            <span class="fw-bold">Daftar Akun Pegawai</span>
                            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#modalTambah">
                                + Tambah Pegawai
                            </button>
                        </div>
                        <div class="table-responsive" style="max-height: 480px; overflow-y: auto;">
                            <table class="table table-hover align-middle text-nowrap mb-0">
                                <thead class="table-light sticky-top">
                                    <tr>
                                        <th class="ps-3">No</th>
                                        <th>Nama Lengkap</th>
                                        <th>Username</th>
                                        <th>Divisi</th>
                                        <th>Role</th>
                                        <th>Status Akun</th>
                                        <th class="text-end pe-3">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($q_users && mysqli_num_rows($q_users) > 0): ?>
                                        <?php $no = 1; while ($row = mysqli_fetch_assoc($q_users)): ?>
                                        <?php
                                            $punya_riwayat    = ((int) $row['jml_presensi'] + (int) $row['jml_izin']) > 0;
                                            $is_self          = ((int) $row['id_user'] === $id_admin_login);
                                            $is_aktif         = ($row['status_akun'] === 'aktif');
                                            $confirm_nonaktif = htmlspecialchars(json_encode('Nonaktifkan akun ' . $row['nama_lengkap'] . '? Pegawai ini tidak akan bisa login, namun riwayat absen tetap tersimpan.'), ENT_QUOTES, 'UTF-8');
                                            $confirm_aktif    = htmlspecialchars(json_encode('Aktifkan kembali akun ' . $row['nama_lengkap'] . '?'), ENT_QUOTES, 'UTF-8');
                                            $confirm_hapus    = htmlspecialchars(json_encode('Hapus permanen akun ' . $row['nama_lengkap'] . '?'), ENT_QUOTES, 'UTF-8');
                                        ?>
                                        <tr class="<?= !$is_aktif ? 'table-secondary text-muted' : ''; ?>">
                                            <td class="ps-3"><?= $no++; ?></td>
                                            <td class="fw-medium"><?= htmlspecialchars($row['nama_lengkap']); ?></td>
                                            <td><?= htmlspecialchars($row['username']); ?></td>
                                            <td><?= htmlspecialchars($row['divisi'] ?? '-'); ?></td>
                                            <td>
                                                <?php if ($row['role'] === 'admin'): ?>
                                                    <span class="badge bg-dark">Admin</span>
                                                <?php else: ?>
                                                    <span class="badge bg-light text-dark border">Pegawai</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($is_aktif): ?>
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle">Aktif</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">Nonaktif</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end pe-3">
                                                <button type="button"
                                                    class="btn btn-sm btn-outline-primary"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#modalEdit"
                                                    data-id="<?= (int) $row['id_user']; ?>"
                                                    data-nama="<?= htmlspecialchars($row['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-username="<?= htmlspecialchars($row['username'], ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-divisi="<?= htmlspecialchars($row['divisi'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-role="<?= htmlspecialchars($row['role'], ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-self="<?= $is_self ? '1' : '0'; ?>">
                                                    Edit
                                                </button>

                                                <?php if (!$is_self): ?>
                                                    <form method="POST" class="d-inline">
                                                        <input type="hidden" name="id_user" value="<?= (int) $row['id_user']; ?>">
                                                        <?php if ($is_aktif): ?>
                                                            <button type="submit" name="toggle_status" class="btn btn-sm btn-outline-warning" onclick="return confirm(<?= $confirm_nonaktif; ?>);">
                                                                Nonaktifkan
                                                            </button>
                                                        <?php else: ?>
                                                            <button type="submit" name="toggle_status" class="btn btn-sm btn-outline-success" onclick="return confirm(<?= $confirm_aktif; ?>);">
                                                                Aktifkan
                                                            </button>
                                                        <?php endif; ?>
                                                    </form>

                                                    <?php if (!$punya_riwayat): ?>
                                                        <form method="POST" class="d-inline">
                                                            <input type="hidden" name="id_user" value="<?= (int) $row['id_user']; ?>">
                                                            <button type="submit" name="hapus_user" class="btn btn-sm btn-outline-danger" onclick="return confirm(<?= $confirm_hapus; ?>);">
                                                                Hapus
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="7" class="text-center text-muted py-4">Belum ada data pegawai.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="card-footer bg-white small text-muted">
                            Catatan: Akun yang sudah memiliki riwayat presensi atau izin hanya dapat dinonaktifkan agar arsip laporan tidak hilang.
                        </div>
                    </div>
                </main>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Pegawai -->
    <div class="modal fade" id="modalTambah" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title fw-bold">Tambah Pegawai Baru</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Nama Lengkap</label>
                        <input type="text" name="nama_lengkap" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Username</label>
                        <input type="text" name="username" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Password</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Divisi</label>
                        <input type="text" name="divisi" class="form-control" placeholder="Contoh: Operasional, Keuangan">
                    </div>
                    <div class="mb-0">
                        <label class="form-label small fw-medium">Role</label>
                        <select name="role" class="form-select">
                            <option value="user">Pegawai (User)</option>
                            <option value="admin">Administrator (Admin)</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" name="tambah_user" class="btn btn-sm btn-primary">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit Pegawai -->
    <div class="modal fade" id="modalEdit" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title fw-bold">Edit Data Pegawai</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id_user" id="editId">
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Nama Lengkap</label>
                        <input type="text" name="nama_lengkap" id="editNama" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Username</label>
                        <input type="text" name="username" id="editUsername" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Password Baru <small class="text-muted">(Kosongkan jika tidak diganti)</small></label>
                        <input type="password" name="password" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Divisi</label>
                        <input type="text" name="divisi" id="editDivisi" class="form-control">
                    </div>
                    <div class="mb-0">
                        <label class="form-label small fw-medium">Role</label>
                        <select name="role" id="editRole" class="form-select">
                            <option value="user">Pegawai (User)</option>
                            <option value="admin">Administrator (Admin)</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" name="edit_user" class="btn btn-sm btn-primary">Simpan Perubahan</button>
                </div>
            </form>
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

        const modalEdit = document.getElementById('modalEdit');
        if (modalEdit) {
            modalEdit.addEventListener('show.bs.modal', function (event) {
                const btn = event.relatedTarget;
                document.getElementById('editId').value = btn.getAttribute('data-id');
                document.getElementById('editNama').value = btn.getAttribute('data-nama');
                document.getElementById('editUsername').value = btn.getAttribute('data-username');
                document.getElementById('editDivisi').value = btn.getAttribute('data-divisi');
                const roleSelect = document.getElementById('editRole');
                roleSelect.value = btn.getAttribute('data-role');
                roleSelect.disabled = (btn.getAttribute('data-self') === '1');
            });
        }
    </script>
</body>

</html>