<?php
session_start();
include "../config/koneksi.php";

if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

// Pastikan kolom status_akun tersedia
$cek_kolom = mysqli_query($koneksi, "SHOW COLUMNS FROM user LIKE 'status_akun'");
if ($cek_kolom && mysqli_num_rows($cek_kolom) === 0) {
    mysqli_query($koneksi, "ALTER TABLE user ADD COLUMN status_akun ENUM('aktif', 'nonaktif') NOT NULL DEFAULT 'aktif'");
}

$id_admin_login = (int) $_SESSION['id_user'];
$nama_admin     = $_SESSION['nama_lengkap'] ?? 'Admin';
$pesan          = "";
$tipe_pesan     = "success";

// Hitung izin pending untuk badge sidebar
$total_izin_pending = 0;
$q_pending = @mysqli_query($koneksi, "SELECT COUNT(*) AS jml FROM perizinan WHERE status = 'pending'");
if ($q_pending && $row_p = mysqli_fetch_assoc($q_pending)) {
    $total_izin_pending = (int) $row_p['jml'];
}

// 1. Tambah Pegawai Baru
if (isset($_POST['tambah_user'])) {
    $nama_lengkap = mysqli_real_escape_string($koneksi, trim($_POST['nama_lengkap']));
    $username     = mysqli_real_escape_string($koneksi, trim($_POST['username']));
    $password_raw = $_POST['password'];
    $divisi       = mysqli_real_escape_string($koneksi, trim($_POST['divisi']));
    $role         = $_POST['role'] === 'admin' ? 'admin' : 'user';

    if ($nama_lengkap === '' || $username === '' || $password_raw === '') {
        $pesan = "Nama lengkap, username, dan password wajib diisi.";
        $tipe_pesan = "warning";
    } else {
        $cek_username = mysqli_query($koneksi, "SELECT id_user FROM user WHERE username = '$username' LIMIT 1");
        if (mysqli_num_rows($cek_username) > 0) {
            $pesan = "Username '$username' sudah digunakan. Pilih username lain.";
            $tipe_pesan = "warning";
        } else {
            $password_hash = password_hash($password_raw, PASSWORD_DEFAULT);
            $sql = "INSERT INTO user (nama_lengkap, username, password, divisi, role, status_akun)
                    VALUES ('$nama_lengkap', '$username', '$password_hash', '$divisi', '$role', 'aktif')";
            if (mysqli_query($koneksi, $sql)) {
                $pesan = "Data pegawai berhasil ditambahkan.";
                $tipe_pesan = "success";
            } else {
                $pesan = "Gagal menambahkan data pegawai.";
                $tipe_pesan = "danger";
            }
        }
    }
}

// 2. Edit Data Pegawai
if (isset($_POST['edit_user'])) {
    $id_edit      = (int) $_POST['id_user'];
    $nama_lengkap = mysqli_real_escape_string($koneksi, trim($_POST['nama_lengkap']));
    $username     = mysqli_real_escape_string($koneksi, trim($_POST['username']));
    $divisi       = mysqli_real_escape_string($koneksi, trim($_POST['divisi']));
    $role         = $_POST['role'] === 'admin' ? 'admin' : 'user';
    $password_raw = $_POST['password'];

    if ($id_edit === $id_admin_login) {
        $role = 'admin'; // Cegah admin mengubah role akunnya sendiri
    }

    $cek_username = mysqli_query($koneksi, "SELECT id_user FROM user WHERE username = '$username' AND id_user != $id_edit LIMIT 1");
    if (mysqli_num_rows($cek_username) > 0) {
        $pesan = "Username '$username' sudah digunakan akun lain.";
        $tipe_pesan = "warning";
    } else {
        if ($password_raw !== '') {
            $password_hash = password_hash($password_raw, PASSWORD_DEFAULT);
            $sql = "UPDATE user SET 
                        nama_lengkap = '$nama_lengkap',
                        username = '$username',
                        password = '$password_hash',
                        divisi = '$divisi',
                        role = '$role'
                    WHERE id_user = $id_edit";
        } else {
            $sql = "UPDATE user SET 
                        nama_lengkap = '$nama_lengkap',
                        username = '$username',
                        divisi = '$divisi',
                        role = '$role'
                    WHERE id_user = $id_edit";
        }

        if (mysqli_query($koneksi, $sql)) {
            if ($id_edit === $id_admin_login) {
                $_SESSION['nama_lengkap'] = $_POST['nama_lengkap'];
                $nama_admin = $_POST['nama_lengkap'];
            }
            $pesan = "Data pegawai berhasil diperbarui.";
            $tipe_pesan = "success";
        } else {
            $pesan = "Gagal memperbarui data pegawai.";
            $tipe_pesan = "danger";
        }
    }
}

// 3. Ubah Status Aktif / Nonaktif
if (isset($_GET['toggle_status'])) {
    $id_target = (int) $_GET['toggle_status'];
    if ($id_target === $id_admin_login) {
        $pesan = "Anda tidak dapat menonaktifkan akun Anda sendiri.";
        $tipe_pesan = "warning";
    } else {
        $q_cek = mysqli_query($koneksi, "SELECT status_akun FROM user WHERE id_user = $id_target LIMIT 1");
        if ($row_u = mysqli_fetch_assoc($q_cek)) {
            $status_baru = ($row_u['status_akun'] === 'aktif') ? 'nonaktif' : 'aktif';
            if (mysqli_query($koneksi, "UPDATE user SET status_akun = '$status_baru' WHERE id_user = $id_target")) {
                $pesan = "Status akun berhasil diubah menjadi " . strtoupper($status_baru) . ".";
                $tipe_pesan = "success";
            }
        }
    }
}

// 4. Hapus Permanen (Hanya diizinkan jika belum punya riwayat presensi/perizinan)
if (isset($_GET['hapus'])) {
    $id_hapus = (int) $_GET['hapus'];
    if ($id_hapus === $id_admin_login) {
        $pesan = "Anda tidak dapat menghapus akun Anda sendiri.";
        $tipe_pesan = "warning";
    } else {
        $q_cek_p = mysqli_query($koneksi, "SELECT COUNT(*) AS jml FROM presensi WHERE id_user = $id_hapus");
        $jml_p   = (int) mysqli_fetch_assoc($q_cek_p)['jml'];

        $q_cek_i = mysqli_query($koneksi, "SELECT COUNT(*) AS jml FROM perizinan WHERE id_user = $id_hapus");
        $jml_i   = (int) mysqli_fetch_assoc($q_cek_i)['jml'];

        if (($jml_p + $jml_i) > 0) {
            $pesan = "Pegawai ini sudah memiliki riwayat presensi/izin sehingga tidak bisa dihapus permanen. Gunakan tombol Nonaktifkan agar riwayat tetap tersimpan.";
            $tipe_pesan = "warning";
        } else {
            if (mysqli_query($koneksi, "DELETE FROM user WHERE id_user = $id_hapus")) {
                $pesan = "Akun pegawai berhasil dihapus permanen.";
                $tipe_pesan = "success";
            } else {
                $pesan = "Gagal menghapus data pegawai.";
                $tipe_pesan = "danger";
            }
        }
    }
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
                <header class="bg-white border-bottom px-3 px-md-4 py-3 d-flex justify-content-between align-items-center">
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
                    <?php if ($pesan !== ""): ?>
                        <div class="alert alert-<?= $tipe_pesan; ?> alert-dismissible fade show" role="alert">
                            <?= htmlspecialchars($pesan); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>

                    <div class="card rounded-2">
                        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                            <span class="fw-bold">Daftar Akun Pegawai</span>
                            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#modalTambah">
                                + Tambah Pegawai
                            </button>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle text-nowrap mb-0">
                                <thead class="table-light">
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
                                    <?php if (mysqli_num_rows($q_users) > 0): ?>
                                        <?php $no = 1; while ($row = mysqli_fetch_assoc($q_users)): ?>
                                        <?php
                                            $punya_riwayat = ((int)$row['jml_presensi'] + (int)$row['jml_izin']) > 0;
                                            $is_self = ((int)$row['id_user'] === $id_admin_login);
                                            $is_aktif = ($row['status_akun'] === 'aktif');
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
                                                    data-id="<?= $row['id_user']; ?>"
                                                    data-nama="<?= htmlspecialchars($row['nama_lengkap']); ?>"
                                                    data-username="<?= htmlspecialchars($row['username']); ?>"
                                                    data-divisi="<?= htmlspecialchars($row['divisi'] ?? ''); ?>"
                                                    data-role="<?= $row['role']; ?>"
                                                    data-self="<?= $is_self ? '1' : '0'; ?>">
                                                    Edit
                                                </button>

                                                <?php if (!$is_self): ?>
                                                    <?php if ($is_aktif): ?>
                                                        <a href="kelolauser.php?toggle_status=<?= $row['id_user']; ?>"
                                                           class="btn btn-sm btn-outline-warning"
                                                           onclick="return confirm('Nonaktifkan akun <?= htmlspecialchars($row['nama_lengkap']); ?>? Pegawai ini tidak akan bisa login, namun riwayat absen tetap tersimpan.');">
                                                            Nonaktifkan
                                                        </a>
                                                    <?php else: ?>
                                                        <a href="kelolauser.php?toggle_status=<?= $row['id_user']; ?>"
                                                           class="btn btn-sm btn-outline-success"
                                                           onclick="return confirm('Aktifkan kembali akun <?= htmlspecialchars($row['nama_lengkap']); ?>?');">
                                                            Aktifkan
                                                        </a>
                                                    <?php endif; ?>

                                                    <?php if (!$punya_riwayat): ?>
                                                        <a href="kelolauser.php?hapus=<?= $row['id_user']; ?>"
                                                           class="btn btn-sm btn-outline-danger"
                                                           onclick="return confirm('Hapus permanen akun <?= htmlspecialchars($row['nama_lengkap']); ?>?');">
                                                            Hapus
                                                        </a>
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