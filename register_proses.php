<?php
include "koneksi.php";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $name = mysqli_real_escape_string($koneksi, $_POST['name']);
    $email = mysqli_real_escape_string($koneksi, $_POST['email']);
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT); // Menggunakan password_hash yang lebih aman
    $kode = isset($_POST['kode_rahasia']) ? $_POST['kode_rahasia'] : "";

    $kode_warehouse = "ZYPHER123"; // kode rahasia untuk warehouse manager
    $kode_sales = "SALES456"; // kode rahasia untuk sales manager

    // 1. Cek apakah email sudah dipakai di tabel users
    $cek = "SELECT * FROM users WHERE email='$email'";
    $result = mysqli_query($koneksi, $cek);

    if (mysqli_num_rows($result) > 0) {
        header("Location: register.php?msg=Email sudah dipakai!");
        exit;
    }

    // 2. Tentukan role berdasarkan kode rahasia
    $role = 'manager_gudang'; // default role
    $success_msg = "Akun berhasil dibuat!";

    if ($kode === $kode_sales) {
        $role = 'sales';
        $success_msg = "Akun berhasil dibuat!";
    } elseif ($kode === $kode_warehouse) {
        $role = 'manager_gudang';
        $success_msg = "Akun berhasil dibuat!";
    } elseif (!empty($kode) && $kode !== $kode_warehouse && $kode !== $kode_sales) {
        // Jika kode diisi tapi salah
        header("Location: register.php?msg=Kode rahasia tidak valid!");
        exit;
    }

    // 3. Simpan ke tabel users dengan role yang sesuai
    $sql = "INSERT INTO users (name, email, password, role) 
            VALUES ('$name', '$email', '$password', '$role')";
    
    if (mysqli_query($koneksi, $sql)) {
        header("Location: register.php?msg=$success_msg");
    } else {
        header("Location: register.php?msg=Gagal membuat akun! Error: " . mysqli_error($koneksi));
    }
}
?>