<?php
session_start();
include 'koneksi.php';

// Cek user sudah login atau belum
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

try {
    $pdo = new PDO("mysql:host=$host;dbname=$database", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

// Ambil data user login
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    session_destroy();
    header('Location: login.php');
    exit();
}

// Handle AJAX upload avatar
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'upload_avatar') {
    header('Content-Type: application/json');
    
    if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === 0) {
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $filename = $_FILES['avatar']['name'];
        $filetype = $_FILES['avatar']['type'];
        $filesize = $_FILES['avatar']['size'];
        
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        
        if (!in_array($ext, $allowed)) {
            echo json_encode(['success' => false, 'message' => 'Format file tidak diizinkan']);
            exit();
        }
        
        if ($filesize > 5 * 1024 * 1024) {
            echo json_encode(['success' => false, 'message' => 'Ukuran file terlalu besar (max 5MB)']);
            exit();
        }
        
        $newFilename = 'avatar_' . $_SESSION['user_id'] . '_' . time() . '.' . $ext;
        $uploadPath = 'uploads/avatars/' . $newFilename;
        
        if (!file_exists('uploads/avatars')) {
            mkdir('uploads/avatars', 0777, true);
        }
        
        if (move_uploaded_file($_FILES['avatar']['tmp_name'], $uploadPath)) {
            // Hapus avatar lama jika ada
            if (!empty($user['user_avatar']) && file_exists('uploads/avatars/' . $user['user_avatar'])) {
                unlink('uploads/avatars/' . $user['user_avatar']);
            }
            
            // Update database
            $stmtUpdate = $pdo->prepare("UPDATE users SET user_avatar = ? WHERE id = ?");
            $stmtUpdate->execute([$newFilename, $_SESSION['user_id']]);
            
            echo json_encode(['success' => true, 'filename' => $newFilename, 'message' => 'Avatar berhasil diupload']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Gagal mengupload file']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Tidak ada file yang diupload']);
    }
    exit();
}

// Handle update profile
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    // Validasi email unik
    $stmtCheck = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
    $stmtCheck->execute([$email, $_SESSION['user_id']]);
    if ($stmtCheck->fetch()) {
        $error_message = "Email sudah digunakan oleh user lain";
    } else {
        // Update nama dan email
        $stmtUpdate = $pdo->prepare("UPDATE users SET name = ?, email = ? WHERE id = ?");
        $stmtUpdate->execute([$name, $email, $_SESSION['user_id']]);
        
        // Update password jika diisi
        if (!empty($new_password)) {
            if (password_verify($current_password, $user['password'])) {
                if ($new_password === $confirm_password) {
                    $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                    $stmtPass = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                    $stmtPass->execute([$hashed, $_SESSION['user_id']]);
                    $success_message = "Profil dan password berhasil diperbarui";
                } else {
                    $error_message = "Konfirmasi password tidak cocok";
                }
            } else {
                $error_message = "Password saat ini salah";
            }
        } else {
            $success_message = "Profil berhasil diperbarui";
        }
        
        // Refresh user data
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
    }
}

// Ambil inisial nama user
$names = explode(' ', $user['name']);
$initials = strtoupper(substr($names[0], 0, 1));
if (isset($names[1])) {
    $initials .= strtoupper(substr($names[1], 0, 1));
}

date_default_timezone_set('Asia/Jakarta');
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Profil Saya - Zephyr Botanica</title>

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            --sidebar-width: 280px;
            --primary-color: #000000;
            --primary-hover: #2d2d2d;
            --text-primary: #1a1a1a;
            --text-secondary: #6c757d;
            --bg-glass: rgba(255, 255, 255, 0.98);
            --shadow-sm: 0 2px 8px rgba(0, 0, 0, 0.08);
            --shadow-md: 0 4px 16px rgba(0, 0, 0, 0.12);
            --shadow-lg: 0 8px 32px rgba(0, 0, 0, 0.16);
            --transition-smooth: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            --transition-fast: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', system-ui, sans-serif;
            background: #0a0a0a;
            min-height: 100vh;
            overflow-x: hidden;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        /* Video Background */
        .video-background {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: 0;
            overflow: hidden;
        }

        .video-background iframe {
            position: absolute;
            top: 50%;
            left: 50%;
            width: 100vw;
            height: 56.25vw;
            min-height: 100vh;
            min-width: 177.77vh;
            transform: translate(-50%, -50%) scale(1.1);
            pointer-events: none;
            opacity: 0;
            transition: opacity 2s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .video-background iframe.active {
            opacity: 1;
        }

        .video-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: radial-gradient(circle at center, rgba(0, 0, 0, 0.4) 0%, rgba(0, 0, 0, 0.75) 100%);
            backdrop-filter: blur(2px);
            z-index: 1;
        }

        /* Sidebar */
        .sidebar {
            position: fixed;
            left: 0;
            top: 0;
            width: var(--sidebar-width);
            height: 100vh;
            background: var(--bg-glass);
            backdrop-filter: blur(30px) saturate(180%);
            z-index: 1040;
            transition: var(--transition-smooth);
            overflow-y: auto;
            overflow-x: hidden;
            border-right: 1px solid rgba(0, 0, 0, 0.06);
            box-shadow: 4px 0 24px rgba(0, 0, 0, 0.08);
        }

        .sidebar-header {
            padding: 24px 20px;
            border-bottom: 1px solid rgba(0, 0, 0, 0.06);
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.6) 0%, transparent 100%);
        }

        .logo {
            width: 60px;
            height: 45px;
            background: url("image/logo\ Z.png") center/cover no-repeat;
            transition: transform 0.3s ease;
            flex-shrink: 0;
        }

        .logo:hover {
            transform: scale(1.05);
        }

        .brand-text h2 {
            font-weight: 700;
            letter-spacing: -0.5px;
            background: linear-gradient(135deg, #000000 0%, #434343 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            font-size: 1.1rem;
            margin: 0;
            white-space: nowrap;
        }

        .nav-link {
            color: var(--text-primary);
            font-weight: 500;
            font-size: 14px;
            padding: 12px 20px;
            margin: 4px 10px;
            border-radius: 12px;
            transition: var(--transition-fast);
            position: relative;
            overflow: hidden;
            display: flex;
            align-items: center;
        }

        .nav-link::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            width: 0;
            height: 100%;
            background: linear-gradient(90deg, rgba(0, 0, 0, 0.03), transparent);
            transition: width 0.3s ease;
        }

        .nav-link:hover {
            background: rgba(0, 0, 0, 0.04);
            color: var(--primary-color);
            transform: translateX(4px);
        }

        .nav-link:hover::before {
            width: 100%;
        }

        .nav-link.active {
            background: linear-gradient(135deg, #000000 0%, #2d2d2d 100%);
            color: #ffffff;
            box-shadow: var(--shadow-md);
            transform: translateX(4px);
        }

        .nav-icon {
            width: 18px;
            margin-right: 12px;
            transition: transform 0.3s ease;
            flex-shrink: 0;
        }

        .nav-link:hover .nav-icon {
            transform: scale(1.1);
        }

        .sidebar-footer {
            position: absolute;
            bottom: 0;
            width: 100%;
            border-top: 1px solid rgba(0, 0, 0, 0.06);
            background: linear-gradient(0deg, rgba(255, 255, 255, 0.6) 0%, transparent 100%);
        }

        .user-account {
            padding: 16px 20px;
            cursor: pointer;
            transition: var(--transition-fast);
            border-radius: 0;
            display: flex;
            align-items: center;
        }

        .user-account:hover {
            background: rgba(0, 0, 0, 0.03);
        }

        .user-avatar-sidebar {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, #000000, #434343);
            color: white;
            font-weight: 700;
            font-size: 13px;
            box-shadow: var(--shadow-sm);
            transition: var(--transition-fast);
            flex-shrink: 0;
        }

        .user-account:hover .user-avatar-sidebar {
            transform: scale(1.05);
            box-shadow: var(--shadow-md);
        }

        .user-info-sidebar {
            flex-grow: 1;
            min-width: 0;
            margin: 0 10px;
        }

        .user-info-sidebar h4 {
            font-weight: 600;
            letter-spacing: -0.2px;
            font-size: 0.95rem;
            margin: 0;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .user-info-sidebar span {
            font-size: 0.8rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            display: block;
        }

        #user-chevron {
            font-size: 10px;
            color: var(--text-secondary);
            transition: transform 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            flex-shrink: 0;
        }

        .user-account.active #user-chevron {
            transform: rotate(180deg);
        }

        .user-menu {
            background: rgba(248, 249, 250, 0.6);
            backdrop-filter: blur(10px);
            border-top: 1px solid rgba(0, 0, 0, 0.06);
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .user-menu.show {
            max-height: 250px;
        }

        .user-menu-item {
            padding: 12px 20px 12px 40px;
            color: var(--text-secondary);
            text-decoration: none;
            font-size: 13px;
            font-weight: 500;
            display: flex;
            align-items: center;
            transition: var(--transition-fast);
        }

        .user-menu-item:hover {
            background: rgba(255, 255, 255, 0.8);
            color: var(--text-primary);
            padding-left: 44px;
        }

        .user-menu-item i {
            margin-right: 10px;
            width: 16px;
            flex-shrink: 0;
        }

        .logout-item {
            color: #dc3545 !important;
        }

        .logout-item:hover {
            background: rgba(220, 53, 69, 0.08) !important;
            color: #c82333 !important;
        }

        /* Main Content */
        .main-content {
            margin-left: var(--sidebar-width);
            position: relative;
            z-index: 2;
            min-height: 100vh;
            padding: 2rem 1.5rem;
            width: calc(100% - var(--sidebar-width));
        }

        /* Profile Container */
        .profile-container {
            max-width: 1200px;
            margin: 0 auto;
            animation: fadeInUp 0.8s cubic-bezier(0.4, 0, 0.2, 1);
            width: 100%;
        }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(40px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Back Button */
        .back-button {
            display: inline-flex;
            align-items: center;
            color: rgba(255, 255, 255, 0.95);
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 1.5rem;
            transition: var(--transition-smooth);
            padding: 10px 20px;
            background: rgba(255, 255, 255, 0.12);
            backdrop-filter: blur(20px) saturate(180%);
            border-radius: 100px;
            border: 1px solid rgba(255, 255, 255, 0.18);
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.2);
            white-space: nowrap;
        }

        .back-button:hover {
            color: #ffffff;
            background: rgba(255, 255, 255, 0.18);
            transform: translateX(-8px);
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.3);
        }

        .back-button i {
            margin-right: 8px;
            transition: transform 0.3s ease;
        }

        .back-button:hover i {
            transform: translateX(-4px);
        }

        /* Profile Header Card */
        .profile-header-card {
            background: var(--bg-glass);
            backdrop-filter: blur(30px) saturate(180%);
            border-radius: 24px;
            padding: 2rem;
            margin-bottom: 1.5rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid rgba(0, 0, 0, 0.06);
            position: relative;
            overflow: hidden;
            transition: var(--transition-smooth);
            width: 100%;
        }

        .profile-header-card:hover {
            box-shadow: 0 12px 48px rgba(0, 0, 0, 0.2);
            transform: translateY(-4px);
        }

        .profile-header-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #000000 0%, #434343 50%, #000000 100%);
            background-size: 200% 100%;
            animation: gradientShift 3s ease infinite;
        }

        @keyframes gradientShift {
            0%, 100% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
        }

        .profile-header {
            display: flex;
            align-items: center;
            gap: 1.5rem;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
        }

        .avatar-container {
            position: relative;
            flex-shrink: 0;
        }

        .profile-avatar {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid #ffffff;
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.16);
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            font-weight: 800;
            transition: var(--transition-smooth);
        }

        .avatar-container:hover .profile-avatar {
            transform: scale(1.05);
            box-shadow: 0 16px 56px rgba(0, 0, 0, 0.24);
        }

        .avatar-upload-btn {
            position: absolute;
            bottom: 5px;
            right: 5px;
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: linear-gradient(135deg, #000000, #2d2d2d);
            color: white;
            border: 3px solid white;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: var(--transition-smooth);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.3);
            font-size: 0.8rem;
        }

        .avatar-upload-btn:hover {
            background: linear-gradient(135deg, #2d2d2d, #434343);
            transform: scale(1.15) rotate(15deg);
            box-shadow: 0 8px 28px rgba(0, 0, 0, 0.4);
        }

        .profile-info {
            flex-grow: 1;
            min-width: 0;
        }

        .profile-info h1 {
            font-size: 1.75rem;
            font-weight: 800;
            color: var(--text-primary);
            margin-bottom: 0.5rem;
            letter-spacing: -0.5px;
            word-break: break-word;
        }

        .profile-role {
            display: inline-block;
            padding: 6px 16px;
            background: linear-gradient(135deg, #000000, #2d2d2d);
            color: white;
            border-radius: 100px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            box-shadow: var(--shadow-sm);
            transition: var(--transition-fast);
        }

        .profile-role:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .profile-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 1rem;
            margin-top: 1.5rem;
            padding-top: 1.5rem;
            border-top: 1px solid rgba(0, 0, 0, 0.08);
        }

        .stat-item {
            text-align: center;
            padding: 1rem;
            background: rgba(0, 0, 0, 0.02);
            border-radius: 12px;
            transition: var(--transition-fast);
            min-width: 0;
        }

        .stat-item:hover {
            background: rgba(0, 0, 0, 0.04);
            transform: translateY(-4px);
        }

        .stat-value {
            font-size: 1.1rem;
            font-weight: 700;
            color: var(--primary-color);
            margin-bottom: 0.3rem;
            letter-spacing: -0.3px;
            word-break: break-all;
        }

        .stat-label {
            font-size: 10px;
            color: var(--text-secondary);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.6px;
        }

        /* Profile Form Card */
        .profile-form-card {
            background: var(--bg-glass);
            backdrop-filter: blur(30px) saturate(180%);
            border-radius: 24px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid rgba(0, 0, 0, 0.06);
            transition: var(--transition-smooth);
            width: 100%;
        }

        .profile-form-card:hover {
            box-shadow: 0 12px 48px rgba(0, 0, 0, 0.2);
        }

        .section-title {
            font-size: 1.4rem;
            font-weight: 800;
            color: var(--text-primary);
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 3px solid var(--primary-color);
            letter-spacing: -0.5px;
            display: flex;
            align-items: center;
            flex-wrap: wrap;
        }

        .section-title i {
            margin-right: 10px;
            color: var(--primary-color);
        }

        .form-floating {
            margin-bottom: 1.25rem;
        }

        .form-floating > .form-control {
            border: 2px solid rgba(0, 0, 0, 0.08);
            border-radius: 12px;
            padding: 1rem;
            height: 56px;
            font-size: 14px;
            font-weight: 500;
            transition: var(--transition-fast);
            background: rgba(255, 255, 255, 0.6);
        }

        .form-floating > .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 4px rgba(0, 0, 0, 0.06);
            background: #ffffff;
            transform: translateY(-2px);
        }

        .form-floating > label {
            padding: 1rem;
            color: var(--text-secondary);
            font-weight: 600;
            font-size: 13px;
        }

        .password-divider {
            margin: 2rem 0;
            border: none;
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(0, 0, 0, 0.1), transparent);
        }

        .btn-save-profile {
            background: linear-gradient(135deg, #000000, #2d2d2d);
            color: white;
            border: none;
            padding: 14px 36px;
            border-radius: 100px;
            font-size: 14px;
            font-weight: 700;
            transition: var(--transition-smooth);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.2);
            text-transform: uppercase;
            letter-spacing: 1px;
            position: relative;
            overflow: hidden;
            width: 100%;
            max-width: 300px;
        }

        .btn-save-profile::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s ease;
        }

        .btn-save-profile:hover::before {
            left: 100%;
        }

        .btn-save-profile:hover {
            transform: translateY(-4px);
            box-shadow: 0 16px 40px rgba(0, 0, 0, 0.3);
            background: linear-gradient(135deg, #1a1a1a, #3d3d3d);
        }

        .btn-save-profile:active {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.2);
        }

        /* Alerts */
        .alert {
            border-radius: 14px;
            border: none;
            padding: 1rem 1.25rem;
            margin-bottom: 1.25rem;
            animation: slideInDown 0.6s cubic-bezier(0.4, 0, 0.2, 1);
            backdrop-filter: blur(10px);
            font-weight: 500;
            font-size: 14px;
        }

        @keyframes slideInDown {
            from {
                opacity: 0;
                transform: translateY(-30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .alert-success {
            background: linear-gradient(135deg, rgba(212, 237, 218, 0.95), rgba(195, 230, 203, 0.95));
            color: #155724;
            box-shadow: var(--shadow-md);
        }

        .alert-danger {
            background: linear-gradient(135deg, rgba(248, 215, 218, 0.95), rgba(245, 198, 203, 0.95));
            color: #721c24;
            box-shadow: var(--shadow-md);
        }

        /* Loading Overlay */
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.85);
            backdrop-filter: blur(12px);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 9999;
        }

        .loading-overlay.show {
            display: flex;
        }

        .loading-spinner {
            width: 60px;
            height: 60px;
            border: 4px solid rgba(255, 255, 255, 0.15);
            border-top: 4px solid #ffffff;
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Mobile Toggle */
        .mobile-toggle {
            display: none;
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1050;
            background: var(--bg-glass);
            backdrop-filter: blur(20px);
            border: none;
            padding: 12px;
            border-radius: 12px;
            box-shadow: var(--shadow-md);
            transition: var(--transition-fast);
        }

        .mobile-toggle:hover {
            transform: scale(1.1);
            box-shadow: var(--shadow-lg);
        }

        /* Custom Scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }

        ::-webkit-scrollbar-track {
            background: rgba(0, 0, 0, 0.05);
        }

        ::-webkit-scrollbar-thumb {
            background: linear-gradient(180deg, rgba(0, 0, 0, 0.3), rgba(0, 0, 0, 0.5));
            border-radius: 10px;
            transition: background 0.3s ease;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: linear-gradient(180deg, rgba(0, 0, 0, 0.5), rgba(0, 0, 0, 0.7));
        }

        /* Responsive Breakpoints */
        @media (max-width: 1400px) {
            .profile-container {
                max-width: 100%;
            }
        }

        @media (max-width: 1200px) {
            .main-content {
                padding: 1.5rem 1rem;
            }
            
            .profile-header-card,
            .profile-form-card {
                padding: 1.75rem;
            }
        }

        @media (max-width: 992px) {
            :root {
                --sidebar-width: 260px;
            }
            
            .sidebar {
                width: 260px;
            }
            
            .main-content {
                margin-left: 260px;
                width: calc(100% - 260px);
            }
            
            .profile-info h1 {
                font-size: 1.5rem;
            }
            
            .profile-avatar {
                width: 90px;
                height: 90px;
                font-size: 1.75rem;
            }
        }

        @media (max-width: 768px) {
            .mobile-toggle {
                display: block;
            }

            .sidebar {
                width: 280px;
                transform: translateX(-100%);
                box-shadow: none;
            }

            .sidebar.open {
                transform: translateX(0);
                box-shadow: 8px 0 48px rgba(0, 0, 0, 0.3);
            }

            .main-content {
                margin-left: 0;
                width: 100%;
                padding: 1rem;
                padding-top: 70px;
            }

            .profile-header {
                flex-direction: column;
                text-align: center;
                gap: 1rem;
            }

            .profile-header-card,
            .profile-form-card {
                padding: 1.5rem;
                border-radius: 20px;
            }

            .profile-info h1 {
                font-size: 1.4rem;
            }

            .profile-stats {
                grid-template-columns: 1fr;
                gap: 0.75rem;
            }

            .profile-avatar {
                width: 100px;
                height: 100px;
                font-size: 2rem;
            }

            .back-button {
                font-size: 12px;
                padding: 8px 16px;
            }

            .section-title {
                font-size: 1.2rem;
            }

            .btn-save-profile {
                max-width: 100%;
                padding: 12px 28px;
                font-size: 13px;
            }

            .stat-value {
                font-size: 1rem;
            }

            .stat-label {
                font-size: 9px;
            }

            .form-floating > .form-control {
                font-size: 13px;
                height: 52px;
            }

            .form-floating > label {
                font-size: 12px;
            }
        }

        @media (max-width: 576px) {
            .main-content {
                padding: 0.75rem;
                padding-top: 65px;
            }

            .profile-header-card,
            .profile-form-card {
                padding: 1.25rem;
                border-radius: 16px;
            }

            .profile-info h1 {
                font-size: 1.25rem;
            }

            .profile-avatar {
                width: 85px;
                height: 85px;
                font-size: 1.75rem;
                border: 3px solid #ffffff;
            }

            .avatar-upload-btn {
                width: 30px;
                height: 30px;
                font-size: 0.7rem;
                border: 2px solid white;
            }

            .profile-role {
                font-size: 10px;
                padding: 5px 14px;
            }

            .section-title {
                font-size: 1.1rem;
                margin-bottom: 1.25rem;
                padding-bottom: 0.75rem;
            }

            .section-title i {
                margin-right: 8px;
            }

            .back-button {
                font-size: 11px;
                padding: 7px 14px;
                margin-bottom: 1rem;
            }

            .btn-save-profile {
                padding: 11px 24px;
                font-size: 12px;
            }

            .profile-stats {
                gap: 0.5rem;
                margin-top: 1rem;
                padding-top: 1rem;
            }

            .stat-item {
                padding: 0.75rem;
            }

            .stat-value {
                font-size: 0.9rem;
                margin-bottom: 0.25rem;
            }

            .stat-label {
                font-size: 8px;
                letter-spacing: 0.5px;
            }

            .form-floating {
                margin-bottom: 1rem;
            }

            .form-floating > .form-control {
                font-size: 12px;
                height: 50px;
                padding: 0.875rem;
            }

            .form-floating > label {
                font-size: 11px;
                padding: 0.875rem;
            }

            .password-divider {
                margin: 1.5rem 0;
            }

            .alert {
                padding: 0.875rem 1rem;
                font-size: 13px;
            }

            .sidebar-header {
                padding: 20px 16px;
            }

            .logo {
                width: 50px;
                height: 40px;
            }

            .brand-text h2 {
                font-size: 1rem;
            }

            .nav-link {
                font-size: 13px;
                padding: 10px 16px;
                margin: 3px 8px;
            }

            .nav-icon {
                width: 16px;
                margin-right: 10px;
            }

            .user-account {
                padding: 14px 16px;
            }

            .user-avatar-sidebar {
                width: 36px;
                height: 36px;
                font-size: 12px;
            }

            .user-info-sidebar h4 {
                font-size: 0.875rem;
            }

            .user-info-sidebar span {
                font-size: 0.75rem;
            }

            .user-menu-item {
                padding: 10px 16px 10px 36px;
                font-size: 12px;
            }

            .user-menu-item:hover {
                padding-left: 40px;
            }

            .user-menu-item i {
                margin-right: 8px;
                width: 14px;
            }
        }

        @media (max-width: 400px) {
            .main-content {
                padding: 0.5rem;
                padding-top: 60px;
            }

            .profile-header-card,
            .profile-form-card {
                padding: 1rem;
                border-radius: 14px;
            }

            .profile-info h1 {
                font-size: 1.1rem;
            }

            .profile-avatar {
                width: 75px;
                height: 75px;
                font-size: 1.5rem;
            }

            .section-title {
                font-size: 1rem;
            }

            .back-button {
                font-size: 10px;
                padding: 6px 12px;
            }

            .btn-save-profile {
                padding: 10px 20px;
                font-size: 11px;
                letter-spacing: 0.8px;
            }

            .profile-stats {
                margin-top: 0.75rem;
                padding-top: 0.75rem;
            }

            .stat-item {
                padding: 0.5rem;
            }

            .stat-value {
                font-size: 0.85rem;
            }

            .stat-label {
                font-size: 7px;
            }
        }

        /* Landscape orientation untuk mobile */
        @media (max-height: 600px) and (orientation: landscape) {
            .sidebar {
                overflow-y: auto;
            }

            .profile-header-card {
                padding: 1.25rem;
            }

            .profile-header {
                flex-direction: row;
                gap: 1rem;
            }

            .profile-avatar {
                width: 70px;
                height: 70px;
                font-size: 1.5rem;
            }

            .main-content {
                padding: 1rem;
            }
        }

        /* Fix untuk overflow issues */
        .row {
            margin-left: 0;
            margin-right: 0;
        }

        .row > * {
            padding-left: 0.5rem;
            padding-right: 0.5rem;
        }

        @media (max-width: 576px) {
            .row > * {
                padding-left: 0.25rem;
                padding-right: 0.25rem;
            }
        }

        /* Prevent text overflow */
        h1, h2, h3, h4, h5, h6, p, span, a {
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        /* Ensure images don't overflow */
        img {
            max-width: 100%;
            height: auto;
        }

        /* Fix untuk form controls di mobile */
        @media (max-width: 768px) {
            .form-control:focus {
                transform: none;
            }
        }

        /* Smooth transitions untuk sidebar */
        @media (max-width: 768px) {
            .sidebar {
                transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            }
        }

        /* Fix untuk landscape mode */
        @media (orientation: landscape) and (max-height: 500px) {
            .profile-avatar {
                width: 60px;
                height: 60px;
                font-size: 1.25rem;
            }

            .profile-header-card {
                padding: 1rem;
            }

            .profile-form-card {
                padding: 1rem;
            }

            .section-title {
                font-size: 1rem;
                margin-bottom: 1rem;
            }
        }
    </style>
</head>

<body>
    <!-- Video Background with YouTube Embeds -->
    <div class="video-background">
        <iframe id="video1" class="active"
            src="https://www.youtube.com/embed/q76bMs-NwRk?autoplay=1&mute=1&loop=1&controls=0&showinfo=0&playlist=q76bMs-NwRk&vq=hd1080"
            frameborder="0" allow="autoplay; encrypted-media" allowfullscreen>
        </iframe>
        <iframe id="video2"
            src="https://www.youtube.com/embed/mPW-Z8lTXoU?autoplay=1&mute=1&loop=1&controls=0&showinfo=0&playlist=mPW-Z8lTXoU&vq=hd1080"
            frameborder="0" allow="autoplay; encrypted-media" allowfullscreen>
        </iframe>
        <iframe id="video3"
            src="https://www.youtube.com/embed/QW4eLx3Uins?autoplay=1&mute=1&loop=1&controls=0&showinfo=0&playlist=QW4eLx3Uins&vq=hd1080"
            frameborder="0" allow="autoplay; encrypted-media" allowfullscreen>
        </iframe>
        <div class="video-overlay"></div>
    </div>

    <!-- Loading Overlay -->
    <div class="loading-overlay" id="loadingOverlay">
        <div class="loading-spinner"></div>
    </div>

    <!-- Mobile Toggle Button -->
    <button class="mobile-toggle btn" onclick="toggleSidebar()">
        <i class="fas fa-bars"></i>
    </button>

    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <div class="d-flex align-items-center">
                <div class="logo me-2"></div>
                <div class="brand-text">
                    <h2 class="mb-0 fs-5 fw-semibold">Zephyr Botanica</h2>
                </div>
            </div>
        </div>

        <nav class="nav-menu py-3">
            <div class="nav flex-column">
                <a href="dashboard_warehouse.php" class="nav-link">
                    <i class="fas fa-home nav-icon"></i>
                    <span>Dashboard</span>
                </a>
                <a href="inventoryW.php" class="nav-link">
                    <i class="fas fa-seedling nav-icon"></i>
                    <span>Gudang</span>
                </a>
                <a href="sales_orders.php" class="nav-link">
                    <i class="fas fa-leaf nav-icon"></i>
                    <span>Order Penjualan</span>
                </a>
                <a href="purschase_orders.php" class="nav-link">
                    <i class="fas fa-clipboard-list nav-icon"></i>
                    <span>Order Pembelian</span>
                </a>
                <a href="suppliers.php" class="nav-link">
                    <i class="fas fa-spa nav-icon"></i>
                    <span>Supplier</span>
                </a>
            </div>
        </nav>

        <div class="sidebar-footer">
            <div class="user-account d-flex align-items-center" onclick="toggleUserMenu()">
                <div class="user-avatar-sidebar rounded-circle d-flex align-items-center justify-content-center me-3">
                    <?php echo $initials; ?>
                </div>
                <div class="user-info-sidebar flex-grow-1">
                    <h4 class="mb-0 fs-6 fw-semibold"><?php echo htmlspecialchars($user['name']); ?></h4>
                    <span class="text-muted small"><?php echo htmlspecialchars($user['role']); ?></span>
                </div>
                <i class="fas fa-chevron-down" id="user-chevron"></i>
            </div>

            <div class="user-menu" id="user-menu">
                <a href="profile.php" class="user-menu-item">
                    <i class="fas fa-user"></i>
                    <span>Profil</span>
                </a>
                <a href="settings.php" class="user-menu-item">
                    <i class="fas fa-cog"></i>
                    <span>Pengaturan</span>
                </a>
                <div style="height: 1px; background: rgba(0, 0, 0, 0.1); margin: 8px 20px;"></div>
                <a href="logout.php" class="user-menu-item logout-item" onclick="return confirmLogout()">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Logout</span>
                </a>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="profile-container">
            <!-- Back Button -->
            <a href="dashboard_warehouse.php" class="back-button">
                <i class="fas fa-arrow-left"></i>
                Kembali ke Dashboard
            </a>

            <?php if (isset($success_message)): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($success_message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if (isset($error_message)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error_message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Profile Header Card -->
            <div class="profile-header-card">
                <div class="profile-header">
                    <div class="avatar-container">
                        <?php if (!empty($user['user_avatar']) && file_exists('uploads/avatars/' . $user['user_avatar'])): ?>
                            <img src="uploads/avatars/<?php echo htmlspecialchars($user['user_avatar']); ?>" alt="Avatar" class="profile-avatar clickable-avatar" id="profileAvatar" title="Klik untuk melihat foto">
                        <?php else: ?>
                            <div class="profile-avatar" id="profileAvatar"><?php echo $initials; ?></div>
                        <?php endif; ?>
                        <label for="avatarUpload" class="avatar-upload-btn" title="Upload Avatar">
                            <i class="fas fa-camera"></i>
                        </label>
                        <input type="file" id="avatarUpload" accept="image/*" style="display: none;">
                    </div>
                    <div class="profile-info">
                        <h1><?php echo htmlspecialchars($user['name']); ?></h1>
                        <span class="profile-role"><?php echo htmlspecialchars($user['role']); ?></span>
                    </div>
                </div>

                <div class="profile-stats">
                    <div class="stat-item">
                        <div class="stat-value"><?php echo htmlspecialchars($user['email']); ?></div>
                        <div class="stat-label">Email Address</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value"><?php echo date('d M Y', strtotime($user['created_at'] ?? 'now')); ?></div>
                        <div class="stat-label">Member Since</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value">
                            <i class="fas fa-check-circle text-success"></i> Active
                        </div>
                        <div class="stat-label">Account Status</div>
                    </div>
                </div>
            </div>

            <!-- Profile Form Card -->
            <div class="profile-form-card">
                <h2 class="section-title">
                    <i class="fas fa-user-edit"></i>
                    Edit Profil
                </h2>

                <form method="POST" action="">
                    <!-- Personal Information -->
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-floating">
                                <input type="text" class="form-control" id="name" name="name" 
                                       value="<?php echo htmlspecialchars($user['name']); ?>" 
                                       placeholder="Nama Lengkap" required>
                                <label for="name">Nama Lengkap</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-floating">
                                <input type="email" class="form-control" id="email" name="email" 
                                       value="<?php echo htmlspecialchars($user['email']); ?>" 
                                       placeholder="Email" required>
                                <label for="email">Email</label>
                            </div>
                        </div>
                    </div>

                    <div class="form-floating">
                        <input type="text" class="form-control" id="role" name="role" 
                               value="<?php echo htmlspecialchars($user['role']); ?>" 
                               placeholder="Role" readonly disabled>
                        <label for="role">Role</label>
                    </div>

                    <hr class="password-divider">

                    <!-- Change Password Section -->
                    <h3 class="section-title">
                        <i class="fas fa-lock"></i>
                        Ubah Password
                    </h3>
                    <p class="text-muted mb-4" style="font-weight: 500;">Kosongkan jika tidak ingin mengubah password</p>

                    <div class="form-floating">
                        <input type="password" class="form-control" id="current_password" 
                               name="current_password" placeholder="Password Saat Ini">
                        <label for="current_password">Password Saat Ini</label>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-floating">
                                <input type="password" class="form-control" id="new_password" 
                                       name="new_password" placeholder="Password Baru">
                                <label for="new_password">Password Baru</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-floating">
                                <input type="password" class="form-control" id="confirm_password" 
                                       name="confirm_password" placeholder="Konfirmasi Password">
                                <label for="confirm_password">Konfirmasi Password</label>
                            </div>
                        </div>
                    </div>

                    <div class="text-end mt-4">
                        <button type="submit" name="update_profile" class="btn-save-profile">
                            <i class="fas fa-save me-2"></i>Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        // Video Background Rotation with smooth transitions
        let currentVideo = 0;
        const videos = document.querySelectorAll('.video-background iframe');
        
        function switchVideo() {
            videos[currentVideo].classList.remove('active');
            currentVideo = (currentVideo + 1) % videos.length;
            videos[currentVideo].classList.add('active');
        }

        // Switch video every 15 seconds for smoother experience
        setInterval(switchVideo, 15000);

        // Toggle user menu with smooth animation
        function toggleUserMenu() {
            const userAccount = document.querySelector('.user-account');
            const userMenu = document.getElementById('user-menu');

            userAccount.classList.toggle('active');
            userMenu.classList.toggle('show');
        }

        // Close user menu when clicking outside
        document.addEventListener('click', function (event) {
            const userAccount = document.querySelector('.user-account');
            const userMenu = document.getElementById('user-menu');

            if (userAccount && !userAccount.contains(event.target)) {
                userAccount.classList.remove('active');
                userMenu.classList.remove('show');
            }
        });

        // Toggle sidebar for mobile
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            sidebar.classList.toggle('open');
        }

        // Confirm logout
        function confirmLogout() {
            return confirm('Apakah Anda yakin ingin keluar?');
        }

        // Avatar Upload with enhanced feedback
        document.getElementById('avatarUpload').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (!file) return;

            // Validate file type
            const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
            if (!allowedTypes.includes(file.type)) {
                showNotification('Format file tidak diizinkan. Gunakan: JPG, PNG, GIF, atau WebP', 'danger');
                return;
            }

            // Validate file size (5MB max)
            if (file.size > 5 * 1024 * 1024) {
                showNotification('Ukuran file terlalu besar. Maksimal 5MB', 'danger');
                return;
            }

            // Show loading
            const loadingOverlay = document.getElementById('loadingOverlay');
            loadingOverlay.classList.add('show');

            // Upload file
            const formData = new FormData();
            formData.append('avatar', file);
            formData.append('action', 'upload_avatar');

            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                loadingOverlay.classList.remove('show');
                
                if (data.success) {
                    // Update avatar preview with smooth transition
                    const profileAvatar = document.getElementById('profileAvatar');
                    profileAvatar.style.opacity = '0';
                    
                    setTimeout(() => {
                        profileAvatar.innerHTML = `<img src="uploads/avatars/${data.filename}?t=${Date.now()}" alt="Avatar" style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;">`;
                        profileAvatar.style.opacity = '1';
                    }, 300);
                    
                    showNotification(data.message, 'success');
                    
                    // Reload page after 2 seconds
                    setTimeout(() => {
                        window.location.reload();
                    }, 2000);
                } else {
                    showNotification(data.message, 'danger');
                }
            })
            .catch(error => {
                loadingOverlay.classList.remove('show');
                showNotification('Terjadi kesalahan saat mengupload avatar', 'danger');
                console.error('Error:', error);
            });
        });

        // Enhanced notification system
        function showNotification(message, type = 'success') {
            const alertClass = type === 'success' ? 'alert-success' : 'alert-danger';
            const iconClass = type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle';
            
            const notification = document.createElement('div');
            notification.className = `alert ${alertClass} alert-dismissible fade show position-fixed`;
            notification.style.cssText = 'top: 24px; right: 24px; z-index: 10000; min-width: 320px; max-width: 500px; box-shadow: 0 12px 40px rgba(0,0,0,0.3); animation: slideInRight 0.6s cubic-bezier(0.4, 0, 0.2, 1); backdrop-filter: blur(20px); font-weight: 600;';
            notification.innerHTML = `
                <i class="fas ${iconClass} me-2"></i>${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            `;
            document.body.appendChild(notification);
            
            setTimeout(() => {
                notification.style.animation = 'slideOutRight 0.6s cubic-bezier(0.4, 0, 0.2, 1)';
                setTimeout(() => {
                    const bsAlert = new bootstrap.Alert(notification);
                    bsAlert.close();
                }, 600);
            }, 4000);
        }

        // Password validation with real-time feedback
        const newPassword = document.getElementById('new_password');
        const confirmPassword = document.getElementById('confirm_password');
        const currentPassword = document.getElementById('current_password');

        function validatePasswords() {
            if (newPassword.value || confirmPassword.value) {
                if (!currentPassword.value) {
                    currentPassword.setCustomValidity('Password saat ini harus diisi untuk mengubah password');
                } else {
                    currentPassword.setCustomValidity('');
                }

                if (newPassword.value !== confirmPassword.value) {
                    confirmPassword.setCustomValidity('Password tidak cocok');
                } else if (newPassword.value.length < 6) {
                    newPassword.setCustomValidity('Password minimal 6 karakter');
                } else {
                    confirmPassword.setCustomValidity('');
                    newPassword.setCustomValidity('');
                }
            } else {
                currentPassword.setCustomValidity('');
                newPassword.setCustomValidity('');
                confirmPassword.setCustomValidity('');
            }
        }

        newPassword.addEventListener('input', validatePasswords);
        confirmPassword.addEventListener('input', validatePasswords);
        currentPassword.addEventListener('input', validatePasswords);

        // Auto hide alerts after 6 seconds
        window.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert:not(.position-fixed)');
            alerts.forEach(alert => {
                setTimeout(() => {
                    alert.style.animation = 'slideOutRight 0.6s cubic-bezier(0.4, 0, 0.2, 1)';
                    setTimeout(() => {
                        const bsAlert = new bootstrap.Alert(alert);
                        bsAlert.close();
                    }, 600);
                }, 6000);
            });
        });

        // Smooth scroll behavior
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            });
        });

        // Enhanced ripple effect for buttons
        document.querySelectorAll('.btn-save-profile').forEach(button => {
            button.addEventListener('click', function(e) {
                const ripple = document.createElement('span');
                const rect = button.getBoundingClientRect();
                const size = Math.max(rect.width, rect.height);
                const x = e.clientX - rect.left - size / 2;
                const y = e.clientY - rect.top - size / 2;
                
                ripple.style.cssText = `
                    position: absolute;
                    width: ${size}px;
                    height: ${size}px;
                    border-radius: 50%;
                    background: rgba(255, 255, 255, 0.6);
                    left: ${x}px;
                    top: ${y}px;
                    pointer-events: none;
                    animation: ripple 0.8s cubic-bezier(0.4, 0, 0.2, 1);
                `;
                
                button.style.position = 'relative';
                button.style.overflow = 'hidden';
                button.appendChild(ripple);
                
                setTimeout(() => ripple.remove(), 800);
            });
        });

        // Add ripple animation
        const rippleStyle = document.createElement('style');
        rippleStyle.textContent = `
            @keyframes ripple {
                from {
                    transform: scale(0);
                    opacity: 1;
                }
                to {
                    transform: scale(3);
                    opacity: 0;
                }
            }
            @keyframes slideOutRight {
                from {
                    opacity: 1;
                    transform: translateX(0);
                }
                to {
                    opacity: 0;
                    transform: translateX(100px);
                }
            }
        `;
        document.head.appendChild(rippleStyle);

        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', function(e) {
            const sidebar = document.getElementById('sidebar');
            const mobileToggle = document.querySelector('.mobile-toggle');
            
            if (window.innerWidth <= 768 && 
                sidebar.classList.contains('open') && 
                !sidebar.contains(e.target) && 
                !mobileToggle.contains(e.target)) {
                sidebar.classList.remove('open');
            }
        });

        // Smooth transitions for form inputs
        document.querySelectorAll('.form-control').forEach(input => {
            input.addEventListener('focus', function() {
                this.parentElement.style.transform = 'translateY(-2px)';
            });
            
            input.addEventListener('blur', function() {
                this.parentElement.style.transform = 'translateY(0)';
            });
        });

        // Add smooth opacity transition to profile avatar
        const profileAvatar = document.getElementById('profileAvatar');
        profileAvatar.style.transition = 'opacity 0.3s ease';

        // Performance optimization: Pause inactive videos
        document.addEventListener('visibilitychange', function() {
            const activeVideo = document.querySelector('.video-background iframe.active');
            if (document.hidden) {
                // Videos auto-pause when tab is inactive
            } else {
                // Videos auto-resume when tab is active
            }
        });

        // Smooth page load animation
        window.addEventListener('load', function() {
            document.body.style.opacity = '0';
            setTimeout(() => {
                document.body.style.transition = 'opacity 0.6s ease';
                document.body.style.opacity = '1';
            }, 100);
        });

        // Add hover effect to stat items
        document.querySelectorAll('.stat-item').forEach(item => {
            item.addEventListener('mouseenter', function() {
                this.style.boxShadow = '0 8px 24px rgba(0, 0, 0, 0.12)';
            });
            
            item.addEventListener('mouseleave', function() {
                this.style.boxShadow = 'none';
            });
        });

        // Enhanced form submission feedback
        document.querySelector('form').addEventListener('submit', function(e) {
            const submitBtn = this.querySelector('.btn-save-profile');
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Menyimpan...';
            submitBtn.disabled = true;
        });
    </script>
</body>

</html>