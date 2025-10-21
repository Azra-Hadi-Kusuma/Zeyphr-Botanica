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

// Get supplier ID from URL
$supplier_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($supplier_id === 0) {
    header('Location: suppliers.php');
    exit();
}

// Handle AJAX delete request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_supplier') {
    header('Content-Type: application/json');
    
    $supplier_id_delete = isset($_POST['supplier_id']) ? intval($_POST['supplier_id']) : 0;
    
    if ($supplier_id_delete === 0) {
        echo json_encode(['success' => false, 'message' => 'ID supplier tidak valid']);
        exit();
    }
    
    try {
        // Delete the supplier
        $stmtDelete = $pdo->prepare("DELETE FROM suppliers WHERE id = ?");
        $stmtDelete->execute([$supplier_id_delete]);
        
        echo json_encode(['success' => true, 'message' => 'Supplier berhasil dihapus']);
        exit();
        
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Gagal menghapus supplier: ' . $e->getMessage()]);
        exit();
    }
}

// Handle update supplier
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_supplier'])) {
    
    $supplier_name = trim($_POST['supplier_name']);
    $type_product = trim($_POST['type_product']);
    $contact_name = trim($_POST['contact_name']);
    $contact_email = trim($_POST['contact_email']);
    $contact_number = trim($_POST['contact_number']);
    $address = trim($_POST['address']);
    $image_product = trim($_POST['image_product']);
    
    try {
        $stmtUpdate = $pdo->prepare("
            UPDATE suppliers 
            SET supplier_name = ?, type_product = ?, contact_name = ?, 
                contact_email = ?, contact_number = ?, address = ?, image_product = ?
            WHERE id = ?
        ");
        $stmtUpdate->execute([
            $supplier_name, 
            $type_product, 
            $contact_name, 
            $contact_email, 
            $contact_number, 
            $address,
            $image_product,
            $supplier_id
        ]);
        
        header("Location: view_supplier.php?id=" . $supplier_id . "&success=1");
        exit();
    } catch (PDOException $e) {
        $error_message = "Gagal update supplier: " . $e->getMessage();
    }
}

// Get supplier details
$stmtSupplier = $pdo->prepare("SELECT * FROM suppliers WHERE id = ?");
$stmtSupplier->execute([$supplier_id]);
$supplier = $stmtSupplier->fetch(PDO::FETCH_ASSOC);

if (!$supplier) {
    header('Location: suppliers.php');
    exit();
}

// Get purchase order count for this supplier
$stmtOrderCount = $pdo->prepare("SELECT COUNT(*) FROM purchase_orders WHERE supplier_id = ?");
$stmtOrderCount->execute([$supplier_id]);
$purchaseOrderCount = $stmtOrderCount->fetchColumn();

// Get purchase order history
$stmtOrders = $pdo->prepare("
    SELECT 
        po.id,
        po.order_date,
        po.status,
        po.total_amount,
        po.order_massage,
        COUNT(poi.id) as item_count
    FROM purchase_orders po
    LEFT JOIN purchase_order_items poi ON po.id = poi.purchase_order_id
    WHERE po.supplier_id = ?
    GROUP BY po.id
    ORDER BY po.order_date DESC
");
$stmtOrders->execute([$supplier_id]);
$purchaseOrders = $stmtOrders->fetchAll(PDO::FETCH_ASSOC);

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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($supplier['supplier_name']); ?> - Zephyr Botanica</title>

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">

    <style>
        :root {
            --sidebar-width: 260px;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', system-ui, sans-serif;
            background: #f8f9fa;
            min-height: 100vh;
        }

        /* Sidebar Styles */
        .sidebar {
            position: fixed;
            left: 0;
            top: 0;
            width: var(--sidebar-width);
            height: 100vh;
            background: #ffffff;
            z-index: 1040;
            transition: all 0.3s ease;
            overflow-y: auto;
            border-right: 1px solid #e1e8ed;
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.05);
        }

        .sidebar-header {
            padding: 20px;
            border-bottom: 1px solid #e1e8ed;
        }

        .logo {
            width: 70px;
            height: 50px;
            background: url("image/logo\ Z.png") center/cover no-repeat;
        }

        .nav-link {
            color: #000000;
            font-weight: 500;
            font-size: 14px;
            padding: 12px 20px;
            border-radius: 0;
            transition: all 0.2s ease;
        }

        .nav-link:hover {
            background: #f8f9fa;
            color: #6b6b6b;
        }

        .nav-link.active {
            background: #f3f2f2;
            color: #000000;
            border-right: 3px solid #000000;
        }

        .nav-icon {
            width: 18px;
            margin-right: 12px;
        }

        .sidebar-footer {
            position: absolute;
            bottom: 0;
            width: 100%;
            border-top: 1px solid #e1e8ed;
            background: white;
        }

        .user-account {
            padding: 16px 20px;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .user-account:hover {
            background: #f8f9fa;
        }

        .user-avatar-sidebar {
            width: 36px;
            height: 36px;
            background: rgb(0, 0, 0);
            color: white;
            font-weight: 600;
            font-size: 12px;
        }

        #user-chevron {
            font-size: 12px;
            color: #5a6c7d;
            transition: transform 0.3s ease;
        }

        .user-account.active #user-chevron {
            transform: rotate(180deg);
        }

        .user-menu {
            background: white;
            border-top: 1px solid #e1e8ed;
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.3s ease;
        }

        .user-menu.show {
            max-height: 200px;
        }

        .user-menu-item {
            padding: 12px 20px;
            color: #5a6c7d;
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            display: flex;
            align-items: center;
            transition: all 0.2s ease;
        }

        .user-menu-item:hover {
            background: #f8f9fa;
            color: #2c3e50;
            padding-left: 24px;
        }

        .user-menu-item i {
            margin-right: 12px;
            width: 16px;
        }

        .logout-item {
            color: #dc3545 !important;
        }

        .logout-item:hover {
            background: #fef2f2 !important;
            color: #c82333 !important;
        }

        /* Main Content */
        .main-content {
            margin-left: var(--sidebar-width);
            transition: margin-left 0.3s ease;
            min-height: 100vh;
        }

        .hero-header {
            height: 200px;
            background: url("image/garden.png") center/cover no-repeat;
            position: relative;
        }

        /* Back Button */
        .back-button {
            display: inline-flex;
            align-items: center;
            color: #6c757d;
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            margin-bottom: 1.5rem;
            transition: all 0.2s ease;
        }

        .back-button:hover {
            color: #212529;
        }

        .back-button i {
            margin-right: 8px;
        }

        /* Supplier Info Card */
        .supplier-info-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            padding: 2rem;
            margin-bottom: 2rem;
        }

        .supplier-header {
            display: flex;
            align-items: flex-start;
            margin-bottom: 2rem;
        }

        .supplier-avatar {
            width: 80px;
            height: 80px;
            background: #f8f9fa;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 1.5rem;
            border: 2px solid #e9ecef;
        }

        .supplier-avatar i {
            font-size: 32px;
            color: #6c757d;
        }

        .supplier-title h1 {
            font-size: 1.75rem;
            font-weight: 700;
            color: #212529;
            margin-bottom: 0;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .info-item {
            display: flex;
            flex-direction: column;
        }

        .info-label {
            font-size: 13px;
            color: #6c757d;
            font-weight: 500;
            margin-bottom: 0.5rem;
        }

        .info-value {
            font-size: 15px;
            color: #212529;
            font-weight: 500;
        }

        .info-value a {
            color: #0d6efd;
            text-decoration: none;
        }

        .info-value a:hover {
            text-decoration: underline;
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 12px;
            padding-top: 1rem;
            border-top: 1px solid #e9ecef;
        }

        .btn-edit {
            background: #000000;
            color: white;
            border: none;
            padding: 0.625rem 1.25rem;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .btn-edit:hover {
            background: #333333;
            transform: translateY(-1px);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
        }

        .btn-delete {
            background: transparent;
            color: #6c757d;
            border: 1px solid #000;
            padding: 0.625rem 1.25rem;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .btn-delete:hover {
            background: #dbdbdb;
            color: #000;
        }

        /* Purchase Order History Section */
        .order-history-section {
            background: white;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            padding: 2rem;
        }

        .section-title {
            font-size: 1.25rem;
            font-weight: 700;
            color: #212529;
            margin-bottom: 1.5rem;
        }

        .table-responsive {
            border-radius: 8px;
            overflow: hidden;
        }

        .custom-table {
            width: 100%;
            margin-bottom: 0;
        }

        .custom-table thead {
            background: #f8f9fa;
        }

        .custom-table thead th {
            font-size: 13px;
            font-weight: 600;
            color: #495057;
            padding: 12px 16px;
            border-bottom: 2px solid #e9ecef;
            text-align: left;
        }

        .custom-table tbody td {
            padding: 16px;
            font-size: 14px;
            color: #212529;
            border-bottom: 1px solid #e9ecef;
            vertical-align: middle;
        }

        .custom-table tbody tr:hover {
            background: #f8f9fa;
        }

        .custom-table tbody tr:last-child td {
            border-bottom: none;
        }

        .status-badge {
            padding: 4px 10px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
            text-transform: capitalize;
            display: inline-block;
        }

        .status-received {
            background: #d1e7dd;
            color: #0a3622;
        }

        .status-draft {
            background: #fff3cd;
            color: #856404;
        }

        .status-pending {
            background: #cfe2ff;
            color: #084298;
        }

        .status-confirmed {
            background: #d4edda;
            color: #155724;
        }

        .empty-state {
            text-align: center;
            padding: 3rem 1rem;
            color: #6c757d;
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            opacity: 0.5;
        }

        .empty-state p {
            font-size: 14px;
            margin: 0;
        }

        /* Modal Styles */
        .modal-content {
            border-radius: 12px;
            border: none;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
        }

        .modal-header {
            border-bottom: 1px solid #e9ecef;
            padding: 1.5rem;
        }

        .modal-title {
            font-size: 18px;
            font-weight: 600;
            color: #212529;
        }

        .modal-body {
            padding: 1.5rem;
        }

        .modal-footer {
            border-top: 1px solid #e9ecef;
            padding: 1rem 1.5rem;
        }

        .form-label {
            font-size: 13px;
            font-weight: 600;
            color: #212529;
            margin-bottom: 0.5rem;
        }

        .form-control,
        .form-select {
            border: 1px solid #dee2e6;
            border-radius: 6px;
            padding: 0.625rem 0.875rem;
            font-size: 14px;
            transition: all 0.2s ease;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #0d6efd;
            box-shadow: 0 0 0 0.2rem rgba(13, 110, 253, 0.15);
        }

        .btn-cancel {
            background: white;
            color: #6c757d;
            border: 1px solid #dee2e6;
            padding: 0.625rem 1.25rem;
            font-size: 14px;
            font-weight: 500;
            border-radius: 6px;
            transition: all 0.2s ease;
        }

        .btn-cancel:hover {
            background: #f8f9fa;
            color: #495057;
        }

        .btn-submit {
            background: #000000;
            color: white;
            border: none;
            padding: 0.625rem 1.5rem;
            font-size: 14px;
            font-weight: 600;
            border-radius: 6px;
            transition: all 0.2s ease;
        }

        .btn-submit:hover {
            background: #333333;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
        }

        /* Image Upload Styles */
        .image-upload-section {
            border: 2px dashed #cbd5e0;
            border-radius: 12px;
            padding: 40px 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            background: #f7fafc;
            min-height: 200px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .image-upload-section:hover {
            border-color: #000000;
            background: #f0f4ff;
        }

        .image-upload-section.drag-over {
            border-color: #000000;
            background: #e6f0ff;
        }

        .upload-placeholder i {
            font-size: 48px;
            color: #a0aec0;
        }

        .current-image {
            max-width: 100%;
            max-height: 200px;
            border-radius: 8px;
            object-fit: contain;
        }

        .upload-loading i {
            font-size: 36px;
            color: #000000;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .image-preview {
            max-width: 100%;
            max-height: 200px;
            border-radius: 8px;
            border: 2px solid #e2e8f0;
        }

        .img-remove-btn {
            position: absolute;
            top: -10px;
            right: -10px;
            background: #dc3545;
            color: white;
            border: none;
            border-radius: 50%;
            width: 32px;
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            box-shadow: 0 2px 8px rgba(220, 53, 69, 0.3);
        }

        .img-remove-btn:hover {
            background: #c82333;
        }

        /* Delete Modal */
        .delete-modal .modal-content {
            border-radius: 16px;
            overflow: hidden;
        }

        .delete-modal .modal-header {
            background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);
            color: white;
            border: none;
        }

        .delete-modal .modal-title {
            color: white;
            display: flex;
            align-items: center;
        }

        .delete-modal .modal-title i {
            width: 48px;
            height: 48px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 1rem;
            font-size: 1.5rem;
        }

        .delete-modal .btn-close {
            filter: brightness(0) invert(1);
        }

        .delete-warning {
            background: #fff3cd;
            border-left: 4px solid #ffc107;
            padding: 1rem;
            border-radius: 6px;
            margin-top: 1rem;
        }

        .delete-warning p {
            margin: 0;
            color: #856404;
            font-size: 14px;
        }

        /* Loading Overlay */
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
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
            border: 4px solid #f3f3f3;
            border-top: 4px solid #000000;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        /* Mobile Toggle */
        .mobile-toggle {
            display: none;
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1050;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .mobile-toggle {
                display: block;
            }

            .sidebar {
                transform: translateX(-100%);
            }

            .sidebar.open {
                transform: translateX(0);
            }

            .main-content {
                margin-left: 0;
            }

            .supplier-header {
                flex-direction: column;
                align-items: center;
                text-align: center;
            }

            .supplier-avatar {
                margin-right: 0;
                margin-bottom: 1rem;
            }

            .info-grid {
                grid-template-columns: 1fr;
            }

            .custom-table {
                font-size: 12px;
            }

            .custom-table thead th,
            .custom-table tbody td {
                padding: 8px;
            }
        }

        /* Animations */
        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .supplier-info-card,
        .order-history-section {
            animation: fadeIn 0.5s ease;
        }
    </style>
</head>

<body>
    <!-- Loading Overlay -->
    <div class="loading-overlay" id="loadingOverlay">
        <div class="loading-spinner"></div>
    </div>

    <!-- Mobile Toggle Button -->
    <button class="mobile-toggle btn btn-light shadow-sm" onclick="toggleSidebar()">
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
                <a href="suppliers.php" class="nav-link active">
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
                <div style="height: 1px; background: #e1e8ed; margin: 8px 20px;"></div>
                <a href="logout.php" class="user-menu-item logout-item" onclick="return confirmLogout()">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Logout</span>
                </a>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Hero Header -->
        <div class="hero-header"></div>

        <div class="container-fluid py-4 px-3 px-md-4">
            <!-- Back Button -->
            <a href="suppliers.php" class="back-button">
                <i class="fas fa-arrow-left"></i>
                Kembali ke Supplier
            </a>

            <?php if (isset($error_message)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($error_message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert" id="successAlert">
                    <i class="fas fa-check-circle me-2"></i>Supplier berhasil diupdate!
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Supplier Info Card -->
            <div class="supplier-info-card">
                <div class="supplier-header">
                    <div class="supplier-avatar">
                        <?php if (!empty($supplier['image_product'])): ?>
                            <img src="image/<?php echo htmlspecialchars($supplier['image_product']); ?>" 
                                 alt="<?php echo htmlspecialchars($supplier['supplier_name']); ?>"
                                 style="width: 100%; height: 100%; object-fit: cover; border-radius: 8px;">
                        <?php else: ?>
                            <i class="fas fa-building"></i>
                        <?php endif; ?>
                    </div>
                    <div class="supplier-title">
                        <h1><?php echo htmlspecialchars($supplier['supplier_name']); ?></h1>
                    </div>
                </div>

                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-label">Nama Supplier</div>
                        <div class="info-value"><?php echo htmlspecialchars($supplier['supplier_name']); ?></div>
                    </div>

                    <div class="info-item">
                        <div class="info-label">Tipe Produk</div>
                        <div class="info-value"><?php echo htmlspecialchars($supplier['type_product']); ?></div>
                    </div>

                    <div class="info-item">
                        <div class="info-label">Nama Kontak</div>
                        <div class="info-value"><?php echo htmlspecialchars($supplier['contact_name']); ?></div>
                    </div>

                    <div class="info-item">
                        <div class="info-label">Email Kontak</div>
                        <div class="info-value">
                            <a href="mailto:<?php echo htmlspecialchars($supplier['contact_email']); ?>">
                                <?php echo htmlspecialchars($supplier['contact_email']); ?>
                            </a>
                        </div>
                    </div>

                    <div class="info-item">
                        <div class="info-label">Nomor Telepon Kontak</div>
                        <div class="info-value"><?php echo htmlspecialchars($supplier['contact_number']); ?></div>
                    </div>

                    <div class="info-item">
                        <div class="info-label">Purchase orders</div>
                        <div class="info-value"><?php echo $purchaseOrderCount; ?></div>
                    </div>
                </div>

                <?php if (!empty($supplier['address'])): ?>
                <div class="info-item mt-3">
                    <div class="info-label">Alamat</div>
                    <div class="info-value"><?php echo nl2br(htmlspecialchars($supplier['address'])); ?></div>
                </div>
                <?php endif; ?>

                <div class="action-buttons">
                    <button class="btn-edit" data-bs-toggle="modal" data-bs-target="#editSupplierModal">
                        Edit supplier
                    </button>
                    <button class="btn-delete" onclick="showDeleteModal()">
                        Delete supplier
                    </button>
                </div>
            </div>

            <!-- Purchase Order History -->
            <div class="order-history-section">
                <h2 class="section-title">Histori Order Pembelian</h2>
                
                <?php if (!empty($purchaseOrders)): ?>
                <div class="table-responsive">
                    <table class="custom-table">
                        <thead>
                            <tr>
                                <th><i class=""></i>Pesan Order</th>
                                <th><i class=""></i>Tenggat</th>
                                <th><i class=""></i>Status</th>
                                <th><i class=""></i>Jumlah Item</th>
                                <th><i class=""></i>Harga Order</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($purchaseOrders as $order): ?>
                            <tr style="cursor: pointer;" onclick="window.location.href='view_order_purshace.php?id=<?php echo $order['id']; ?>'">
                                <td>
                                    <?php 
                                    if (!empty($order['order_massage'])) {
                                        echo htmlspecialchars(substr($order['order_massage'], 0, 100));
                                        if (strlen($order['order_massage']) > 100) echo '...';
                                    } else {
                                        echo '<span class="text-muted">-</span>';
                                    }
                                    ?>
                                </td>
                                <td><?php echo date('n/j/Y', strtotime($order['order_date'])); ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo strtolower($order['status']); ?>">
                                        <?php echo ucfirst($order['status']); ?>
                                    </span>
                                </td>
                                <td><?php echo $order['item_count']; ?></td>
                                <td>Rp. <?php echo number_format($order['total_amount'], 0); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-inbox"></i>
                    <p>Belum ada riwayat purchase order untuk supplier ini</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Edit Supplier Modal -->
    <div class="modal fade" id="editSupplierModal" tabindex="-1" aria-labelledby="editSupplierModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editSupplierModalLabel">Edit Supplier</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action=""> 
                    <div class="modal-body" style="max-height: 70vh; overflow-y: auto;">
                        <div class="mb-3">
                            <label for="supplierName" class="form-label">
                                Nama Supplier <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control" id="supplierName" name="supplier_name"
                                value="<?php echo htmlspecialchars($supplier['supplier_name']); ?>" required>
                        </div>

                        <div class="mb-3">
                            <label for="typeProduct" class="form-label">
                                Tipe Produk <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control" id="typeProduct" name="type_product" 
                                value="<?php echo htmlspecialchars($supplier['type_product'] ?? ''); ?>" required>
                        </div>

                        <div class="mb-3">
                            <label for="contactName" class="form-label">
                                Nama Kontak <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control" id="contactName" name="contact_name" 
                                value="<?php echo htmlspecialchars($supplier['contact_name'] ?? ''); ?>" required>
                        </div>

                        <div class="mb-3">
                            <label for="supplierEmail" class="form-label">
                                Email <span class="text-danger">*</span>
                            </label>
                            <input type="email" class="form-control" id="supplierEmail" name="contact_email"
                                value="<?php echo htmlspecialchars($supplier['contact_email']); ?>" required>
                        </div>

                        <div class="mb-3">
                            <label for="supplierPhone" class="form-label">
                                Nomor Telepon <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control" id="supplierPhone" name="contact_number"
                                value="<?php echo htmlspecialchars($supplier['contact_number']); ?>" required>
                        </div>

                        <div class="mb-3">
                            <label for="supplierAddress" class="form-label">Alamat</label>
                            <textarea class="form-control" id="supplierAddress" name="address" rows="3"><?php echo htmlspecialchars($supplier['address'] ?? ''); ?></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Logo/Gambar Produk/Pemasok</label>
                            <div class="image-upload-section" id="imageUploadSection"
                                onclick="document.getElementById('supplier_image').click();">
                                <?php if (!empty($supplier['image_product']) && file_exists('image/' . $supplier['image_product'])): ?>
                                    <img src="image/<?php echo htmlspecialchars($supplier['image_product']); ?>" 
                                         alt="Current Image" class="current-image">
                                <?php else: ?>
                                    <div class="upload-placeholder" id="uploadPlaceholder">
                                        <i class="fas fa-cloud-upload-alt mb-3"></i>
                                        <div>
                                            <strong>Drag & Drop gambar atau klik untuk pilih</strong>
                                            <br>
                                            <small class="text-muted">Format: JPG, PNG, GIF, WebP (Max: 10MB)</small>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <input type="file" id="supplier_image" name="supplier_image" accept="image/*" class="d-none">
                            <div id="imagePreviewContainer" class="mt-3"></div>
                        </div>

                        <input type="hidden" name="image_product" id="uploadedImageName" 
                               value="<?php echo htmlspecialchars($supplier['image_product'] ?? ''); ?>">
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-cancel" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="update_supplier" class="btn btn-submit">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade delete-modal" id="deleteSupplierModal" tabindex="-1" aria-labelledby="deleteSupplierModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deleteSupplierModalLabel">
                        <i class="fas fa-exclamation-triangle"></i>
                        <span>Hapus Supplier</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3" style="font-size: 15px; color: #495057;">
                        Apakah Anda yakin ingin menghapus supplier ini? Tindakan ini tidak dapat dibatalkan.
                    </p>
                    <div class="delete-warning">
                        <p><strong><i class="fas fa-info-circle me-2"></i>Informasi Supplier:</strong></p>
                        <p class="mb-1"><strong>Nama:</strong> <?php echo htmlspecialchars($supplier['supplier_name']); ?></p>
                        <p class="mb-1"><strong>Email:</strong> <?php echo htmlspecialchars($supplier['contact_email']); ?></p>
                        <p class="mb-0"><strong>Total Purchase Orders:</strong> <?php echo $purchaseOrderCount; ?></p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-cancel" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-danger" onclick="deleteSupplier()">
                        <i class="fas fa-trash-alt me-2"></i>Hapus Supplier
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        // Initialize drag and drop when modal opens
        document.getElementById('editSupplierModal').addEventListener('shown.bs.modal', function () {
            initializeDragAndDrop();
        });

        // Auto hide success alert after 3 seconds
        window.addEventListener('DOMContentLoaded', function() {
            const successAlert = document.getElementById('successAlert');
            if (successAlert) {
                setTimeout(function() {
                    const bsAlert = new bootstrap.Alert(successAlert);
                    bsAlert.close();
                    
                    setTimeout(function() {
                        const url = new URL(window.location);
                        url.searchParams.delete('success');
                        window.history.replaceState({}, '', url);
                    }, 150);
                }, 3000);
            }
        });

        // Toggle user menu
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

        // Show delete modal
        function showDeleteModal() {
            const deleteModal = new bootstrap.Modal(document.getElementById('deleteSupplierModal'));
            deleteModal.show();
        }

        // Delete supplier with AJAX
        function deleteSupplier() {
            const loadingOverlay = document.getElementById('loadingOverlay');
            const deleteModal = bootstrap.Modal.getInstance(document.getElementById('deleteSupplierModal'));
            
            // Show loading
            loadingOverlay.classList.add('show');
            
            // Close modal
            deleteModal.hide();
            
            // Send AJAX request
            fetch(window.location.href, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=delete_supplier&supplier_id=<?php echo $supplier_id; ?>'
            })
            .then(response => response.json())
            .then(data => {
                loadingOverlay.classList.remove('show');
                
                if (data.success) {
                    // Show success message
                    showSuccessNotification('Supplier berhasil dihapus!');
                    
                    // Redirect after 1.5 seconds
                    setTimeout(() => {
                        window.location.href = 'suppliers.php?deleted=1';
                    }, 1500);
                } else {
                    // Show error message
                    showErrorNotification(data.message || 'Gagal menghapus supplier');
                }
            })
            .catch(error => {
                loadingOverlay.classList.remove('show');
                showErrorNotification('Terjadi kesalahan: ' + error.message);
            });
        }

        // Drag & Drop Functions
        function initializeDragAndDrop() {
            const uploadSection = document.getElementById('imageUploadSection');
            const fileInput = document.getElementById('supplier_image');

            if (!uploadSection || !fileInput) return;

            // Remove existing event listeners by cloning
            const newUploadSection = uploadSection.cloneNode(true);
            uploadSection.parentNode.replaceChild(newUploadSection, uploadSection);

            const uploadSectionFresh = document.getElementById('imageUploadSection');

            ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
                uploadSectionFresh.addEventListener(eventName, preventDefaults, false);
            });

            ['dragenter', 'dragover'].forEach(eventName => {
                uploadSectionFresh.addEventListener(eventName, () => uploadSectionFresh.classList.add('drag-over'), false);
            });

            ['dragleave', 'drop'].forEach(eventName => {
                uploadSectionFresh.addEventListener(eventName, () => uploadSectionFresh.classList.remove('drag-over'), false);
            });

            uploadSectionFresh.addEventListener('drop', handleDrop, false);
            
            uploadSectionFresh.addEventListener('click', function(e) {
                e.preventDefault();
                document.getElementById('supplier_image').click();
            });

            document.getElementById('supplier_image').addEventListener('change', function(e) {
                if (e.target.files.length > 0) {
                    handleFileUpload(e.target.files[0]);
                }
            });
        }

        function preventDefaults(e) {
            e.preventDefault();
            e.stopPropagation();
        }

        function handleDrop(e) {
            const files = e.dataTransfer.files;
            if (files.length > 0) {
                handleFileUpload(files[0]);
            }
        }

        function handleFileUpload(file) {
            const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
            const maxSize = 10 * 1024 * 1024;

            if (!allowedTypes.includes(file.type)) {
                showError('Tipe file tidak diizinkan. Gunakan format: JPEG, JPG, PNG, GIF, atau WebP');
                return;
            }

            if (file.size > maxSize) {
                showError('Ukuran file terlalu besar. Maksimal 10MB');
                return;
            }

            if (file.size === 0) {
                showError('File kosong');
                return;
            }

            uploadFile(file);
        }

        function uploadFile(file) {
            const formData = new FormData();
            formData.append('image', file);

            showLoading();

            fetch('upload_image.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(result => {
                if (result.success && result.filename) {
                    showImagePreview(result.filename);
                    document.getElementById('uploadedImageName').value = result.filename;
                } else {
                    showError(result.message || "Error saat upload file");
                    resetImageUpload();
                }
            })
            .catch(error => {
                console.error('Upload error:', error);
                showError('Gagal mengunggah file. Coba lagi.');
                resetImageUpload();
            });
        }

        function showLoading() {
            const uploadSection = document.getElementById('imageUploadSection');
            uploadSection.innerHTML = `
                <div class="upload-loading">
                    <i class="fas fa-spinner"></i>
                    <p class="mt-2">Mengunggah gambar...</p>
                </div>
            `;
            uploadSection.style.pointerEvents = 'none';
        }

        function showImagePreview(filename) {
            const uploadSection = document.getElementById('imageUploadSection');
            uploadSection.innerHTML = `<img src="image/${filename}" alt="Preview" class="current-image">`;
            uploadSection.style.pointerEvents = 'none';

            const previewContainer = document.getElementById('imagePreviewContainer');
            previewContainer.innerHTML = `
                <div class="position-relative d-inline-block">
                    <img src="image/${filename}" alt="Supplier Preview" class="image-preview">
                    <button type="button" class="img-remove-btn" onclick="removeImage(event)" title="Hapus gambar">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            `;
        }

        function showError(message) {
            resetImageUpload();
            const previewContainer = document.getElementById('imagePreviewContainer');
            previewContainer.innerHTML = `
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-triangle me-2"></i>${message}
                </div>
            `;
            setTimeout(() => {
                previewContainer.innerHTML = '';
            }, 5000);
        }

        function removeImage(event) {
            event.preventDefault();
            event.stopPropagation();
            resetImageUpload();
            document.getElementById('uploadedImageName').value = '';
        }

        function resetImageUpload() {
            const uploadSection = document.getElementById('imageUploadSection');
            uploadSection.innerHTML = `
                <div class="upload-placeholder">
                    <i class="fas fa-cloud-upload-alt mb-3"></i>
                    <div>
                        <strong>Drag & Drop gambar atau klik untuk pilih</strong>
                        <br>
                        <small class="text-muted">Format: JPG, PNG, GIF, WebP (Max: 10MB)</small>
                    </div>
                </div>
            `;
            uploadSection.style.pointerEvents = 'auto';
            document.getElementById('imagePreviewContainer').innerHTML = '';
            document.getElementById('supplier_image').value = '';
        }

        // Show success notification
        function showSuccessNotification(message) {
            const notification = document.createElement('div');
            notification.className = 'alert alert-success alert-dismissible fade show position-fixed';
            notification.style.cssText = 'top: 20px; right: 20px; z-index: 10000; min-width: 300px; box-shadow: 0 4px 12px rgba(0,0,0,0.15);';
            notification.innerHTML = `
                <i class="fas fa-check-circle me-2"></i>${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            `;
            document.body.appendChild(notification);
            
            setTimeout(() => {
                const bsAlert = new bootstrap.Alert(notification);
                bsAlert.close();
            }, 3000);
        }

        // Show error notification
        function showErrorNotification(message) {
            const notification = document.createElement('div');
            notification.className = 'alert alert-danger alert-dismissible fade show position-fixed';
            notification.style.cssText = 'top: 20px; right: 20px; z-index: 10000; min-width: 300px; box-shadow: 0 4px 12px rgba(0,0,0,0.15);';
            notification.innerHTML = `
                <i class="fas fa-exclamation-circle me-2"></i>${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            `;
            document.body.appendChild(notification);
            
            setTimeout(() => {
                const bsAlert = new bootstrap.Alert(notification);
                bsAlert.close();
            }, 5000);
        }
    </script>
</body>

</html>