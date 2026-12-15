<?php
session_start();
include "../config/koneksi.php";

if (!isset($_SESSION['id_user']) || $_SESSION['role'] != 'admin') {
    header("Location: ../index.php");
    exit;
}

$id_login   = (int) $_SESSION['id_user'];
$nama_admin = $_SESSION['nama_lengkap'] ?? 'Admin';
$pesan = "";
$tipe_pesan = "success";

$total_izin_pending = 0;
$q_pending = @mysqli_query($koneksi, "SELECT COUNT(*) AS jml FROM perizinan WHERE status='pending'");
if ($q_pending && $row_pending = mysqli_fetch_assoc($q_pending)) {
    $total_izin_pending = (int) $row_pending['jml'];
}

// 1. TAMBAH USER
if (isset($_POST['tambah'])) {
    $nama_lengkap = mysqli_real_escape_string($koneksi, trim($_POST['nama_lengkap']));
    $username     = mysqli_real_escape_string($koneksi, trim($_POST['username']));
    $password     = md5($_POST['password']);
    $role         = mysqli_real_escape_string($koneksi, $_POST['role']);
    $divisi       = mysqli_real_escape_string($koneksi, trim($_POST['divisi']));

    $cek = mysqli_query($koneksi, "SELECT id_user FROM user WHERE username='$username'");
    if (mysqli_num_rows($cek) > 0) {
        $pesan = "Username sudah digunakan!";
        $tipe_pesan = "danger";
    } else {
        $sql = "INSERT INTO user (username, password, nama_lengkap, role, divisi)
                VALUES ('$username', '$password', '$nama_lengkap', '$role', '$divisi')";
        if (mysqli_query($koneksi, $sql)) {
            $pesan = "User baru berhasil ditambahkan.";
        } else {
            $pesan = "Gagal menambah user.";
            $tipe_pesan = "danger";
        }
    }
}

// 2. EDIT USER
if (isset($_POST['edit'])) {
    $id_user      = (int) $_POST['id_user'];
    $nama_lengkap = mysqli_real_escape_string($koneksi, trim($_POST['nama_lengkap']));
    $username     = mysqli_real_escape_string($koneksi, trim($_POST['username']));
    $role         = mysqli_real_escape_string($koneksi, $_POST['role']);
    $divisi       = mysqli_real_escape_string($koneksi, trim($_POST['divisi']));

    if (!empty($_POST['password'])) {
        $password = md5($_POST['password']);
        $sql = "UPDATE user SET
                    username='$username',
                    password='$password',
                    nama_lengkap='$nama_lengkap',
                    role='$role',
                    divisi='$divisi'
                WHERE id_user=$id_user";
    } else {
        $sql = "UPDATE user SET
                    username='$username',
                    nama_lengkap='$nama_lengkap',
                    role='$role',
                    divisi='$divisi'
                WHERE id_user=$id_user";
    }

    if (mysqli_query($koneksi, $sql)) {
        $pesan = "Data user berhasil diperbarui.";
    } else {
        $pesan = "Gagal memperbarui data user.";
        $tipe_pesan = "danger";
    }
}

// 3. HAPUS USER
if (isset($_GET['hapus'])) {
    $id_hapus = (int) $_GET['hapus'];
    if ($id_hapus === $id_login) {
        $pesan = "Akun yang sedang login tidak bisa dihapus!";
        $tipe_pesan = "warning";
    } else {
        if (mysqli_query($koneksi, "DELETE FROM user WHERE id_user=$id_hapus")) {
            $pesan = "User berhasil dihapus.";
        } else {
            $pesan = "Gagal menghapus user (cek apakah user sudah punya data presensi/izin).";
            $tipe_pesan = "danger";
        }
    }
}

// Ambil data untuk mode edit
$data_edit = null;
if (isset($_GET['edit'])) {
    $id_edit = (int) $_GET['edit'];
    $q_edit = mysqli_query($koneksi, "SELECT * FROM user WHERE id_user=$id_edit LIMIT 1");
    $data_edit = mysqli_fetch_assoc($q_edit);
}

// Ambil semua data user
$daftar_user = mysqli_query($koneksi, "SELECT id_user, username, nama_lengkap, role, divisi FROM user ORDER BY id_user DESC");
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Pegawai / Kelola User - Presensi</title>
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
                        <small class="text-muted">Kelola akun pegawai & peserta PKL</small>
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
                        <!-- Form Tambah / Edit -->
                        <div class="col-12 col-xl-4">
                            <div class="card rounded-2">
                                <div class="card-header bg-white py-3">
                                    <span class="fw-bold"><?= $data_edit ? "Edit Data User" : "Tambah User Baru"; ?></span>
                                </div>
                                <div class="card-body p-3 p-md-4">
                                    <form method="POST">
                                        <?php if ($data_edit) : ?>
                                            <input type="hidden" name="id_user" value="<?= $data_edit['id_user']; ?>">
                                        <?php endif; ?>

                                        <div class="mb-3">
                                            <label class="form-label small fw-medium">Nama Lengkap</label>
                                            <input type="text" name="nama_lengkap" class="form-control"
                                                value="<?= htmlspecialchars($data_edit['nama_lengkap'] ?? ''); ?>" required>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label small fw-medium">Username</label>
                                            <input type="text" name="username" class="form-control"
                                                value="<?= htmlspecialchars($data_edit['username'] ?? ''); ?>" required>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label small fw-medium">
                                                Password <?= $data_edit ? "<span class='text-muted fw-normal'>(kosongkan jika tidak diubah)</span>" : ""; ?>
                                            </label>
                                            <input type="password" name="password" class="form-control" <?= $data_edit ? "" : "required"; ?>>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label small fw-medium">Role</label>
                                            <select name="role" class="form-select" required>
                                                <option value="user" <?= (($data_edit['role'] ?? '') == 'user') ? 'selected' : ''; ?>>user</option>
                                                <option value="admin" <?= (($data_edit['role'] ?? '') == 'admin') ? 'selected' : ''; ?>>admin</option>
                                            </select>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label small fw-medium">Divisi</label>
                                            <input type="text" name="divisi" class="form-control"
                                                value="<?= htmlspecialchars($data_edit['divisi'] ?? ''); ?>" required>
                                        </div>

                                        <?php if ($data_edit) : ?>
                                            <button type="submit" name="edit" class="btn btn-primary w-100">Simpan Perubahan</button>
                                            <a href="kelolauser.php" class="btn btn-outline-secondary w-100 mt-2">Batal</a>
                                        <?php else : ?>
                                            <button type="submit" name="tambah" class="btn btn-primary w-100">Tambah User</button>
                                        <?php endif; ?>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- Tabel Daftar User dengan Scroll -->
                        <div class="col-12 col-xl-8">
                            <div class="card rounded-2">
                                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                                    <span class="fw-bold">Daftar Akun Pegawai</span>
                                </div>
                                <div class="table-responsive" style="max-height: 430px; overflow-y: auto;">
                                    <table class="table table-hover align-middle text-nowrap mb-0">
                                        <thead class="table-light sticky-top">
                                            <tr>
                                                <th class="ps-3">No</th>
                                                <th>Nama Pegawai</th>
                                                <th>Username</th>
                                                <th>Divisi</th>
                                                <th>Role</th>
                                                <th>Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php $no = 1;
                                            while ($row = mysqli_fetch_assoc($daftar_user)) :
                                                $is_self = ((int) $row['id_user'] === $id_login);
                                            ?>
                                                <tr>
                                                    <td class="ps-3 text-muted"><?= $no++; ?></td>
                                                    <td class="fw-medium">
                                                        <?= htmlspecialchars($row['nama_lengkap']); ?>
                                                        <?php if ($is_self) : ?>
                                                            <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle ms-1">Akun Anda</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><?= htmlspecialchars($row['username']); ?></td>
                                                    <td><?= htmlspecialchars($row['divisi'] ?? '-'); ?></td>
                                                    <td>
                                                        <span class="badge <?= $row['role'] == 'admin' ? 'bg-primary-subtle text-primary border border-primary-subtle' : 'bg-secondary-subtle text-secondary border'; ?>">
                                                            <?= htmlspecialchars($row['role']); ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <div class="d-flex gap-1">
                                                            <a href="kelolauser.php?edit=<?= $row['id_user']; ?>" class="btn btn-sm btn-outline-warning">Edit</a>
                                                            <?php if ($is_self) : ?>
                                                                <button type="button" class="btn btn-sm btn-outline-secondary" disabled>Hapus</button>
                                                            <?php else : ?>
                                                                <a href="kelolauser.php?hapus=<?= $row['id_user']; ?>"
                                                                    class="btn btn-sm btn-outline-danger"
                                                                    onclick="return confirm('Yakin ingin menghapus user ini?')">Hapus</a>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endwhile; ?>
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
</body>

</html>