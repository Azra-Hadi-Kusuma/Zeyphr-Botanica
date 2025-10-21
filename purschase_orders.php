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

// Get purchase orders data with suppliers
$stmtOrders = $pdo->prepare("
    SELECT 
        po.id,
        po.supplier_id,
        po.order_date,
        po.due_date,
        po.total_amount,
        po.order_massage as order_message,
        po.status,
        po.created_by,
        s.supplier_name,
        s.contact_name,
        s.contact_email,
        u.name as created_by_name
    FROM purchase_orders po
    LEFT JOIN suppliers s ON po.supplier_id = s.id
    LEFT JOIN users u ON po.created_by = u.id
    ORDER BY po.order_date DESC
");
$stmtOrders->execute();
$purchaseOrders = $stmtOrders->fetchAll(PDO::FETCH_ASSOC);

// Ambil daftar suppliers untuk dropdown
$stmtSuppliers = $pdo->query("SELECT id, supplier_name, contact_email FROM suppliers ORDER BY supplier_name ASC");
$suppliers = $stmtSuppliers->fetchAll(PDO::FETCH_ASSOC);

// Items akan ditambahkan di halaman view_order_purshace.php
$orderItems = [];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_order'])) {
    $supplier_id = !empty($_POST['supplier_id']) ? intval($_POST['supplier_id']) : 0;
    $due_date = isset($_POST['due_date']) ? $_POST['due_date'] : '';
    $order_message = isset($_POST['order_message']) ? trim($_POST['order_message']) : null;
    
    try {
        // Validasi input
        if (empty($supplier_id)) {
            throw new Exception("Supplier harus dipilih");
        }
        if (empty($due_date)) {
            throw new Exception("Tanggal jatuh tempo harus diisi");
        }
        
        // Insert new purchase order
        $stmtInsert = $pdo->prepare("
            INSERT INTO purchase_orders (supplier_id, order_date, due_date, total_amount, order_massage, status, created_by)
            VALUES (?, CURDATE(), ?, 0.00, ?, 'menunggu', ?)
        ");
        $stmtInsert->execute([$supplier_id, $due_date, $order_message, $_SESSION['user_id']]);
        
        // Get the newly created order ID
        $new_order_id = $pdo->lastInsertId();
        
        // Redirect ke view_order_purshace.php
        header("Location: view_order_purshace.php?id=" . $new_order_id);
        exit();
        
    } catch (Exception $e) {
        $error_message = "Gagal membuat order: " . $e->getMessage();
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Pembelian - Zephyr Botanica</title>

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

        /* Hero Header */
        .hero-header {
            height: 200px;
            background: url("image/garden.png") center/cover no-repeat;
            position: relative;
            display: flex;
            align-items: center;
            padding: 0 2rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .hero-content h1 {
            color: white;
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .hero-content p {
            color: rgba(255, 255, 255, 0.9);
            font-size: 1rem;
            margin-bottom: 0;
        }

        /* Cards */
        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            margin-bottom: 1.5rem;
        }

        .card-header {
            background: white;
            border-bottom: 1px solid #e9ecef;
            padding: 1.25rem 1.5rem;
            border-radius: 12px 12px 0 0 !important;
        }

        /* Order Cards */
        .order-card {
            transition: all 0.3s ease;
            border: 1px solid #e9ecef;
        }

        .order-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1) !important;
        }

        .order-detail-label {
            font-size: 11px;
            color: #6c757d;
            text-transform: uppercase;
            font-weight: 600;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
        }

        .order-detail-value {
            font-size: 14px;
            color: #212529;
            font-weight: 500;
        }

        /* Status Badges */
        .status-badge {
            padding: 4px 10px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            text-transform: capitalize;
            letter-spacing: 0.3px;
            display: inline-block;
        }

        .status-menunggu {
            background: #fff3cd;
            color: #856404;
        }

        .status-terkonfirmasi,
        .status-confirmed {
            background: #d1e7dd;
            color: #0a3622;
        }

        .status-dikirim,
        .status-shipped {
            background: #cfe2ff;
            color: #084298;
        }

        .status-selesai {
            background: #d4edda;
            color: #155724;
        }

        .status-dibatalkan {
            background: #f8d7da;
            color: #721c24;
        }

        /* Search Input */
        .search-input {
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 0.75rem 1rem;
            padding-left: 2.5rem;
            width: 100%;
            transition: all 0.3s ease;
            background: white;
        }

        .search-input:focus {
            outline: none;
            border-color: #0d6efd;
            box-shadow: 0 0 0 0.2rem rgba(13, 110, 253, 0.25);
        }

        .search-wrapper {
            position: relative;
        }

        .search-wrapper i {
            position: absolute;
            left: 16px;
            top: 50%;
            transform: translateY(-50%);
            color: #5a6c7d;
        }

        /* Mobile Toggle */
        .mobile-toggle {
            display: none;
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1050;
        }

        /* Action Buttons */
        .btn-action {
            padding: 0.75rem 1.5rem;
            font-weight: 600;
            border-radius: 6px;
            transition: all 0.2s ease;
        }

        .btn-action:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
        }

        .btn-dark {
            background: #212529;
            border-color: #212529;
        }

        .btn-dark:hover {
            background: #000000;
            border-color: #000000;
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
            border-top: none;
            padding: 1rem 1.5rem 1.5rem;
        }

        .form-label {
            font-size: 13px;
            font-weight: 600;
            color: #212529;
            margin-bottom: 0.5rem;
        }

        .form-label .text-danger {
            margin-left: 2px;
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

        .btn-create {
            background: #000000;
            color: white;
            border: none;
            padding: 0.625rem 1.5rem;
            font-size: 14px;
            font-weight: 600;
            border-radius: 6px;
            transition: all 0.2s ease;
        }

        .btn-create:hover {
            color: white;
            background: #333333;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
        }

        .btn-close {
            font-size: 12px;
        }

        /* Supplier Filter Buttons */
        .supplier-btn {
            padding: 6px 12px;
            border: 1px solid #dee2e6;
            border-radius: 4px;
            background: white;
            color: #495057;
            font-size: 12px;
            cursor: pointer;
            transition: all 0.2s ease;
            font-weight: 500;
        }

        .supplier-btn:hover {
            background: #f8f9fa;
            border-color: #adb5bd;
        }

        .supplier-btn.active {
            background: #212529;
            color: white;
            border-color: #212529;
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

            .search-input {
                width: 100%;
                margin-bottom: 1rem;
            }

            .hero-content h1 {
                font-size: 1.5rem;
            }

            .hero-content p {
                font-size: 0.875rem;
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

        .card {
            animation: fadeIn 0.5s ease;
        }
    </style>
</head>

<body>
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
                <a href="purschase_orders.php" class="nav-link active">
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
        <div class="hero-header d-flex align-items-center justify-content-between px-4">
            <div class="hero-content">
                <h1>Order Pembelian</h1>
                <p>Kelola orderan pembelian dari supplier</p>
            </div>
        </div>

        <!-- Page Content -->
        <div class="container-fluid p-4">
            <!-- Page Header -->
            <div class="row mb-4 g-3">
                <div class="col-12 col-md-10">
                    <div class="search-wrapper">
                        <i class="fas fa-search"></i>
                        <input type="text" id="searchInput" placeholder="Cari orderan" class="search-input w-100">
                    </div>
                </div>
                <div class="col-12 col-md-2">
                    <button class="btn btn-dark btn-action w-100" data-bs-toggle="modal" data-bs-target="#createOrderModal">
                        <i class="fas fa-plus me-2"></i>Tambah Order
                    </button>
                </div>
            </div>

            <?php if (isset($error_message)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($error_message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <!-- Supplier Filter -->
            <div class="mb-4">
                <div class="order-detail-label mb-2">Pemasok</div>
                <div class="d-flex gap-2 flex-wrap">
                    <button class="supplier-btn active" onclick="filterBySupplier('all')">Semua</button>
                    <?php foreach ($suppliers as $supplier): ?>
                        <button class="supplier-btn" onclick="filterBySupplier('<?php echo htmlspecialchars($supplier['supplier_name']); ?>')">
                            <?php echo htmlspecialchars($supplier['supplier_name']); ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Orders List Grid -->
            <div id="ordersContainer" class="row g-3">
                <?php if (empty($purchaseOrders)): ?>
                    <div class="col-12">
                        <div class="card shadow-sm text-center py-5">
                            <div class="card-body">
                                <i class="fas fa-inbox fa-4x text-muted mb-3"></i>
                                <h5 class="text-muted">Belum ada orderan pembelian</h5>
                                <p class="text-muted mb-0">Mulai buat order baru dari supplier Anda</p>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <?php foreach ($purchaseOrders as $order): ?>
                        <div class="col-12 col-sm-6 col-md-4 col-lg-3" data-supplier="<?php echo htmlspecialchars($order['supplier_name'] ?? ''); ?>" data-order-card>
                            <div class="order-card card shadow-sm h-100" 
                                onclick="window.location.href='view_order_purshace.php?id=<?php echo $order['id']; ?>'" 
                                style="cursor: pointer;">
                                <div class="card-body d-flex flex-column">
                                    <!-- Order ID -->
                                    <h6 class="mb-3 fw-bold" style="font-size: 18px;">
                                        <?php echo htmlspecialchars($order['id']); ?>
                                    </h6>

                                    <!-- Order Message -->
                                    <div class="mb-3">
                                        <div class="order-detail-label">Order message</div>
                                        <div class="order-detail-value" style="line-height: 1.5; font-size: 13px;">
                                            <?php 
                                            if (!empty($order['order_message'])) {
                                                $message = htmlspecialchars($order['order_message']);
                                                echo strlen($message) > 80 ? substr($message, 0, 80) . '...' : $message;
                                            } else {
                                                echo '<span class="text-muted">-</span>';
                                            }
                                            ?>
                                        </div>
                                    </div>

                                    <!-- Due Date -->
                                    <div class="mb-3">
                                        <div class="order-detail-label">Order due date</div>
                                        <div class="order-detail-value">
                                            <?php echo date('n/j/Y', strtotime($order['due_date'])); ?>
                                        </div>
                                    </div>

                                    <!-- Supplier Badge -->
                                    <div class="mb-3">
                                        <div class="order-detail-label">Supplier</div>
                                        <div class="order-detail-value">
                                            <span class="badge" style="background: #e9ecef; color: #212529; font-weight: 500; padding: 4px 10px; border-radius: 4px; font-size: 11px;">
                                                <?php echo htmlspecialchars($order['supplier_name'] ?? '-'); ?>
                                            </span>
                                        </div>
                                    </div>

                                    <!-- Status -->
                                    <div class="mt-auto">
                                        <div class="order-detail-label">Status</div>
                                        <div class="order-detail-value">
                                            <span class="status-badge status-<?php echo strtolower(str_replace(' ', '-', $order['status'])); ?>">
                                                <?php echo ucfirst($order['status']); ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Create Order Modal -->
    <div class="modal fade" id="createOrderModal" tabindex="-1" aria-labelledby="createOrderModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="createOrderModalLabel">Buat Order Baru</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <!-- Supplier -->
                        <div class="mb-3">
                            <label for="supplierSelect" class="form-label">
                                Supplier <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="supplierSelect" name="supplier_id" required>
                                <option value="">-Pilih supplier-</option>
                                <?php foreach ($suppliers as $supplier): ?>
                                    <option value="<?php echo $supplier['id']; ?>">
                                        <?php echo htmlspecialchars($supplier['supplier_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Due Date -->
                        <div class="mb-3">
                            <label for="dueDate" class="form-label">
                                Tanggal Jatuh Tempo <span class="text-danger">*</span>
                            </label>
                            <input type="date" class="form-control" id="dueDate" name="due_date" required>
                        </div>

                        <!-- Order Message -->
                        <div class="mb-3">
                            <label for="orderMessage" class="form-label">
                                Pesan Order
                            </label>
                            <textarea class="form-control" id="orderMessage" name="order_message" rows="4" placeholder="Contoh: Assalamualaikum wr. wb. Selamat Siang, Saya ingin membeli..."></textarea>
                            <small class="text-muted">Pesan untuk supplier (opsional)</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-cancel" data-bs-dismiss="modal">
                            <i class="fas fa-times me-2"></i>Batal
                        </button>
                        <button type="submit" name="create_order" class="btn btn-create">
                            <i class="fas fa-check me-2"></i>Buat Order
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <script>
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

        // Search functionality
        document.getElementById('searchInput').addEventListener('keyup', function() {
            const searchValue = this.value.toLowerCase();
            const orderCards = document.querySelectorAll('[data-order-card]');

            orderCards.forEach(card => {
                const text = card.textContent.toLowerCase();
                card.style.display = text.includes(searchValue) ? '' : 'none';
            });
        });

        // Filter by supplier
        function filterBySupplier(supplierName) {
            const orderCards = document.querySelectorAll('[data-order-card]');
            const supplierBtns = document.querySelectorAll('.supplier-btn');

            // Update active button
            supplierBtns.forEach(btn => {
                btn.classList.remove('active');
                if ((supplierName === 'all' && btn.textContent.trim() === 'Semua') || 
                    (supplierName !== 'all' && btn.textContent.trim() === supplierName)) {
                    btn.classList.add('active');
                }
            });

            // Filter cards
            orderCards.forEach(card => {
                if (supplierName === 'all') {
                    card.style.display = '';
                } else {
                    card.style.display = card.getAttribute('data-supplier') === supplierName ? '' : 'none';
                }
            });
        }
    </script>
</body>

</html>