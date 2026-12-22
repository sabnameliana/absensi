<?php
session_start();
include "config/koneksi.php";

// Pastikan kolom status_akun tersedia
$cek_kolom = mysqli_query($koneksi, "SHOW COLUMNS FROM user LIKE 'status_akun'");
if ($cek_kolom && mysqli_num_rows($cek_kolom) === 0) {
    mysqli_query($koneksi, "ALTER TABLE user ADD COLUMN status_akun ENUM('aktif', 'nonaktif') NOT NULL DEFAULT 'aktif'");
}

// Jika sudah login, arahkan sesuai role
if (isset($_SESSION['id_user']) && isset($_SESSION['role'])) {
    if ($_SESSION['role'] === 'admin') {
        header("Location: admin/dashboard.php");
    } else {
        header("Location: user/dashboard.php");
    }
    exit;
}

$pesan_error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $username = mysqli_real_escape_string($koneksi, trim($_POST['username']));
    $password = $_POST['password'];

    if ($username === '' || $password === '') {
        $pesan_error = "Username dan password wajib diisi.";
    } else {
        $q_user = mysqli_query($koneksi, "SELECT * FROM user WHERE username = '$username' LIMIT 1");
        if ($q_user && mysqli_num_rows($q_user) === 1) {
            $user = mysqli_fetch_assoc($q_user);

            // Mendukung password hash maupun teks biasa
            $password_valid = password_verify($password, $user['password'])
                || $password === $user['password']
                || md5($password) === $user['password'];

            if ($password_valid) {
                if (isset($user['status_akun']) && $user['status_akun'] === 'nonaktif') {
                    $pesan_error = "Akun Anda telah dinonaktifkan. Silakan hubungi Admin.";
                } else {
                    $_SESSION['id_user']      = $user['id_user'];
                    $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
                    $_SESSION['username']     = $user['username'];
                    $_SESSION['role']         = $user['role'];

                    if ($user['role'] === 'admin') {
                        header("Location: admin/dashboard.php");
                    } else {
                        header("Location: user/dashboard.php");
                    }
                    exit;
                }
            } else {
                $pesan_error = "Username atau password salah.";
            }
        } else {
            $pesan_error = "Username atau password salah.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Sistem Presensi</title>
    <link rel="stylesheet" href="asset/css/bootstrap.min.css">
</head>
<body class="bg-light text-dark d-flex align-items-center min-vh-100">

<!-- Toast Notifikasi Otomatis Hilang (Tengah Atas, 2 Detik) -->
<?php if ($pesan_error !== ""): ?>
    <div class="toast-container position-fixed top-0 start-50 translate-middle-x p-3" style="z-index: 1080;">
        <div id="notifToast" class="toast align-items-center bg-danger text-white border-0 shadow" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body fw-medium">
                    <?= htmlspecialchars($pesan_error); ?>
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Tutup"></button>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-12 col-sm-9 col-md-6 col-lg-4">
            <div class="card rounded-2 shadow-sm">
                <div class="card-body p-4">
                    <div class="text-center mb-4">
                        <h5 class="fw-bold mb-1">PRESENSI PEGAWAI</h5>
                        <small class="text-muted">Silakan masuk menggunakan akun Anda</small>
                    </div>

                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label small fw-medium">Username</label>
                            <input type="text" name="username" class="form-control" placeholder="Masukkan username" required autofocus>
                        </div>
                        <div class="mb-4">
                            <label class="form-label small fw-medium">Password</label>
                            <input type="password" name="password" class="form-control" placeholder="Masukkan password" required>
                        </div>
                        <button type="submit" name="login" class="btn btn-primary w-100 fw-semibold">
                            Masuk
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="asset/js/bootstrap.bundle.min.js"></script>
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