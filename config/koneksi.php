<?php
date_default_timezone_set('Asia/Jakarta');

$koneksi = mysqli_connect("localhost", "root", "", "db_presensi");
if(mysqli_connect_errno()){
    echo "koneksi databases gagal :" .mysqli_connect_error();
}
?>