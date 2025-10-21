<?php
session_start();
include "koneksi.php";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email_input = mysqli_real_escape_string($koneksi, $_POST['username']);
    $password_input = $_POST['password'];

    // Query berdasarkan email
    $sql = "SELECT id, name, email, password, role FROM users WHERE email='$email_input' LIMIT 1";
    $result = mysqli_query($koneksi, $sql);

    if (!$result) {
        header("Location: login.php?msg=Database error occurred!");
        exit;
    }

    if (mysqli_num_rows($result) > 0) {
        $row = mysqli_fetch_assoc($result);
        
        // Check password
        if (password_verify($password_input, $row['password'])) {
            // Set session variables
            $_SESSION['user_id'] = $row['id'];
            $_SESSION['name'] = $row['name'];
            $_SESSION['email'] = $row['email'];
            $_SESSION['role'] = $row['role'];

            // Redirect berdasarkan role
            switch($row['role']) {
                case 'manager_gudang':
                    header("Location: dashboard_warehouse.php");
                    break;
                case 'sales':
                    header("Location: dashboard_sales.php");
                    break;
                default:
                    header("Location: dashboard_warehouse.php");
            }
            exit;
        }
    }

    // Login failed
    header("Location: login.php?msg=Email atau password salah!");
    exit;
}
?>