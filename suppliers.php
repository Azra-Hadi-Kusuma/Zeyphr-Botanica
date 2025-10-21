<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

include 'koneksi.php';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$database", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

// Get user information
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    session_destroy();
    header('Location: login.php');
    exit();
}

// Get user initials for avatar
$names = explode(' ', $user['name']);
$initials = strtoupper(substr($names[0], 0, 1));
if (isset($names[1])) {
    $initials .= strtoupper(substr($names[1], 0, 1));
}

// Handle AJAX requests for adding supplier
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_supplier') {
    try {
        // Validate required fields
        if (empty(trim($_POST['supplier_name']))) {
            echo json_encode(['success' => false, 'message' => 'Nama supplier harus diisi']);
            exit();
        }

        if (empty(trim($_POST['contact_name']))) {
            echo json_encode(['success' => false, 'message' => 'Nama kontak harus diisi']);
            exit();
        }

        if (empty(trim($_POST['contact_email']))) {
            echo json_encode(['success' => false, 'message' => 'Email harus diisi']);
            exit();
        }

        // Validate email format
        if (!filter_var($_POST['contact_email'], FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'message' => 'Format email tidak valid']);
            exit();
        }

        // Prepare data
        $imageName = isset($_POST['image_product']) && !empty(trim($_POST['image_product'])) ? trim($_POST['image_product']) : null;

        // Insert into database
        $stmt = $pdo->prepare("INSERT INTO suppliers (supplier_name, contact_name, contact_email, contact_number, address, image_product) VALUES (?, ?, ?, ?, ?, ?)");

        $result = $stmt->execute([
            trim($_POST['supplier_name']),
            trim($_POST['contact_name']),
            trim($_POST['contact_email']),
            isset($_POST['contact_number']) ? trim($_POST['contact_number']) : null,
            isset($_POST['address']) ? trim($_POST['address']) : null,
            $imageName
        ]);

        if ($result) {
            echo json_encode([
                'success' => true,
                'id' => $pdo->lastInsertId(),
                'message' => 'Supplier berhasil ditambahkan'
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Gagal menyimpan ke database']);
        }

    } catch (PDOException $e) {
        error_log("Database error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    } catch (Exception $e) {
        error_log("General error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
    exit();
}

// Handle AJAX requests for updating supplier
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_supplier') {
    try {
        $supplierId = intval($_POST['supplier_id']);
        
        // Validate required fields
        if (empty(trim($_POST['supplier_name']))) {
            echo json_encode(['success' => false, 'message' => 'Nama supplier harus diisi']);
            exit();
        }

        if (empty(trim($_POST['contact_name']))) {
            echo json_encode(['success' => false, 'message' => 'Nama kontak harus diisi']);
            exit();
        }

        if (empty(trim($_POST['email']))) {
            echo json_encode(['success' => false, 'message' => 'Email harus diisi']);
            exit();
        }

        // Validate email format
        if (!filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'message' => 'Format email tidak valid']);
            exit();
        }

        // Check if email already exists (except current supplier)
        $stmt = $pdo->prepare("SELECT id FROM suppliers WHERE email = ? AND id != ?");
        $stmt->execute([trim($_POST['email']), $supplierId]);
        if ($stmt->fetch()) {
            echo json_encode(['success' => false, 'message' => 'Email sudah digunakan oleh supplier lain']);
            exit();
        }

        // Prepare data
        $imageName = isset($_POST['image_product']) && !empty(trim($_POST['image_product'])) ? trim($_POST['image_product']) : null;

        // Update database
        $stmt = $pdo->prepare("UPDATE suppliers SET supplier_name = ?, contact_name = ?, email = ?, phone = ?, address = ?, image_product = ? WHERE id = ?");

        $result = $stmt->execute([
            trim($_POST['supplier_name']),
            trim($_POST['contact_name']),
            trim($_POST['email']),
            isset($_POST['phone']) ? trim($_POST['phone']) : '',
            isset($_POST['address']) ? trim($_POST['address']) : '',
            $imageName,
            $supplierId
        ]);

        if ($result) {
            echo json_encode([
                'success' => true,
                'message' => 'Supplier berhasil diperbarui'
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Gagal memperbarui database']);
        }

    } catch (PDOException $e) {
        error_log("Database error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    } catch (Exception $e) {
        error_log("General error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
    exit();
}

// Handle AJAX requests for deleting supplier
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_supplier') {
    try {
        $supplierId = intval($_POST['supplier_id']);
        
        // Check if supplier has products
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM products WHERE supplier_id = ?");
        $stmt->execute([$supplierId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result['count'] > 0) {
            echo json_encode(['success' => false, 'message' => 'Tidak dapat menghapus supplier yang masih memiliki produk']);
            exit();
        }

        // Delete supplier
        $stmt = $pdo->prepare("DELETE FROM suppliers WHERE id = ?");
        $result = $stmt->execute([$supplierId]);

        if ($result) {
            echo json_encode([
                'success' => true,
                'message' => 'Supplier berhasil dihapus'
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Gagal menghapus supplier']);
        }

    } catch (PDOException $e) {
        error_log("Database error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    } catch (Exception $e) {
        error_log("General error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
    exit();
}

// Handle search
$search = isset($_GET['search']) ? $_GET['search'] : '';
$searchCondition = '';
$params = [];

if (!empty($search)) {
    $searchCondition = "WHERE supplier_name LIKE ? OR contact_name LIKE ? OR email LIKE ?";
    $params = ["%$search%", "%$search%", "%$search%"];
}

// Get suppliers from database with purchase orders count
$sql = "SELECT s.*, 
        (SELECT COUNT(*) FROM purchase_orders po WHERE po.supplier_id = s.id) as purchase_orders_count 
        FROM suppliers s 
        $searchCondition 
        ORDER BY s.supplier_name ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$suppliers = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Suppliers - Zephyr Botanica</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    
    <link rel="stylesheet" href="css/inventory_style.css?v=1">
    <style>
        .supplier-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
            cursor: pointer;
            height: 100%;
            display: flex;
            flex-direction: column;
        }

        .supplier-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.12);
        }

        .supplier-image {
            width: 100%;
            height: 180px;
            border-radius: 12px 12px 0 0;
            background: #cbd5e0;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
        }

        .supplier-image.has-image {
            background: #f8f9fa;
        }

        .supplier-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .supplier-image i {
            font-size: 60px;
            color: rgba(255, 255, 255, 0.9);
        }

        .supplier-card .card-body {
            padding: 20px;
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        .supplier-name {
            font-size: 16px;
            font-weight: 600;
            color: #2d3748;
            margin-bottom: 8px;
        }

        .contact-info {
            font-size: 13px;
            color: #718096;
            margin-bottom: 4px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .contact-info i {
            width: 16px;
            color: #666666ff;
        }

        .purchase-orders-badge {
            border: 2px solid #e2e8f0;
            display: inline-block;
            padding: 4px 12px;
            color: #000000ff;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-top: auto;
        }

        .empty-state {
            padding: 60px 20px;
            text-align: center;
        }

        .empty-state i {
            font-size: 64px;
            color: #cbd5e0;
            margin-bottom: 16px;
        }

        .empty-state h3 {
            color: #2d3748;
            margin-bottom: 8px;
        }

        .empty-state p {
            color: #718096;
        }

        .add-supplier-btn {
            background: #212529;
            color: #ffffff;
            border: none;
            font-weight: 600;
            transition: all 0.2s ease;
            border-radius: 8px;
            padding: 0.75rem 1.5rem;
        }

        .add-supplier-btn:hover {
            color: #ffffff;
            background: #000000ff;
            transform: translateY(-2px);
        }

        /* Modal Styles */
        .modal-content {
            border-radius: 16px;
            border: none;
        }

        .modal-header {
            background: white;
            color: black;
            border-radius: 16px 16px 0 0;
            padding: 20px 24px;
        }

        .modal-header .btn-close {
            color: black;
            
            filter: brightness(0) invert(1);
        }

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
            border-color: #667eea;
            background: #f0f4ff;
        }

        .image-upload-section.drag-over {
            border-color: #667eea;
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
            color: #667eea;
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

        .upload-error {
            color: #dc3545;
            padding: 12px;
            background: #fee;
            border-radius: 8px;
            margin-top: 12px;
        }

        .btn-delete {
            background: #dc3545;
            color: white;
            border: none;
        }

        .btn-delete:hover {
            background: #c82333;
            color: white;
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
        <div class="hero-header d-flex align-items-center justify-content-between px-4">
            <div class="hero-content">
                <h1>Suppliers</h1>
                <p>Kelola data supplier dan partner bisnis Anda</p>
            </div>
        </div>

        <!-- Page Content -->
        <div class="container-fluid p-4">
            <!-- Page Header -->
            <div class="row mb-4 g-3">
                <div class="col-12 col-md-10">
                    <form method="GET" class="position-relative">
                        <i class="fas fa-search search-icon"></i>
                        <input type="text" name="search" class="form-control search-input" 
                               placeholder="Cari supplier" 
                               value="<?php echo htmlspecialchars($search); ?>">
                    </form>
                </div>
                <div class="col-12 col-md-2">
                    <button onclick="openAddSupplierModal()" class="btn add-supplier-btn w-100">
                        <i class="fas fa-plus me-2"></i>
                        Tambah Supplier
                    </button>
                </div>
            </div>

            <!-- Suppliers Grid -->
            <div class="row g-3">
                <?php if (empty($suppliers)): ?>
                    <div class="col-12">
                        <div class="text-center py-5 empty-state">
                            <i class="fas fa-box-open mb-3"></i>
                            <h3 class="fw-semibold">Tidak ada supplier</h3>
                            <p class="text-muted"><?php echo empty($search) ? 'Mulai tambahkan supplier untuk bisnis Anda' : 'Tidak ada supplier yang cocok dengan pencarian'; ?></p>
                        </div>
                    </div>
                <?php else: ?>
                    <?php foreach ($suppliers as $supplier): ?>
                        <?php
                        $hasImage = !empty($supplier['image_product']) && file_exists('image/' . $supplier['image_product']);
                        ?>
                        <div class="col-12 col-sm-6 col-md-4 col-lg-3">
                            <div class="supplier-card" onclick="openSupplierDetail(<?php echo $supplier['id']; ?>)">
                                <div class="supplier-image <?php echo $hasImage ? 'has-image' : ''; ?>">
                                    <?php if ($hasImage): ?>
                                        <img src="image/<?php echo htmlspecialchars($supplier['image_product']); ?>"
                                            alt="<?php echo htmlspecialchars($supplier['supplier_name']); ?>">
                                    <?php else: ?>
                                        <i class="fas fa-building"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="card-body">
                                    <h5 class="supplier-name"><?php echo htmlspecialchars($supplier['type_product']); ?></h5>
                                    
                                    <div class="contact-info">
                                        <i class="fas fa-user"></i>
                                        <span><?php echo htmlspecialchars($supplier['contact_name']); ?></span>
                                    </div>
                                    
                                    <div class="contact-info">
                                        <i class="fas fa-envelope"></i>
                                        <span><?php echo htmlspecialchars($supplier['contact_email']); ?></span>
                                    </div>
                                    
                                    <?php if (!empty($supplier['phone'])): ?>
                                    <div class="contact-info">
                                        <i class="fas fa-phone"></i>
                                        <span><?php echo htmlspecialchars($supplier['phone']); ?></span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <div class="mt-3">
                                        <span class="purchase-orders-badge">
                                            <?php echo $supplier['purchase_orders_count']; ?> Order Pembelian
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Modal Tambah/Edit Supplier -->
    <div class="modal fade" id="supplierModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="supplierModalTitle">Tambah Supplier</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <form id="supplierForm">
                        <input type="hidden" name="action" id="formAction" value="add_supplier">
                        <input type="hidden" name="supplier_id" id="supplierId">

                        <div class="mb-3">
                            <label for="supplierName" class="form-label fw-semibold">Nama Supplier <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="supplierName" name="supplier_name" required>
                        </div>

                        <div class="mb-3">
                            <label for="contactName" class="form-label fw-semibold">Nama Kontak <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="contactName" name="contact_name" required>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="email" class="form-label fw-semibold">Email <span class="text-danger">*</span></label>
                                <input type="email" class="form-control" id="email" name="email" required>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label for="phone" class="form-label fw-semibold">Telepon</label>
                                <input type="text" class="form-control" id="phone" name="phone">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="address" class="form-label fw-semibold">Alamat</label>
                            <textarea class="form-control" id="address" name="address" rows="3" 
                                      placeholder="Masukkan alamat lengkap..."></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Logo/Gambar Produk/Pemasok</label>
                            <div class="image-upload-section" id="imageUploadSection"
                                onclick="document.getElementById('supplier_image').click();">
                                <div class="upload-placeholder" id="uploadPlaceholder">
                                    <i class="fas fa-cloud-upload-alt mb-3"></i>
                                    <div>
                                        <strong>Drag & Drop gambar atau klik untuk pilih</strong>
                                        <br>
                                        <small class="text-muted">Format: JPG, PNG, GIF, WebP (Max: 10MB)</small>
                                    </div>
                                </div>
                            </div>
                            <input type="file" id="supplier_image" name="supplier_image" accept="image/*" class="d-none">
                            <div id="imagePreviewContainer" class="mt-3"></div>
                        </div>

                        <input type="hidden" name="image_product" id="uploadedImageName">
                    </form>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times me-2"></i>Batal
                    </button>
                    <button type="button" class="btn btn-success" onclick="saveSupplier()">
                        <i class="fas fa-save me-2"></i>Simpan Supplier
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Detail Supplier -->
    <div class="modal fade" id="detailSupplierModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Detail Supplier</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4" id="detailSupplierContent">
                    <!-- Content will be loaded dynamically -->
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times me-2"></i>Tutup
                    </button>
                    <button type="button" class="btn btn-primary" onclick="editSupplier()">
                        <i class="fas fa-edit me-2"></i>Edit
                    </button>
                    <button type="button" class="btn btn-delete" onclick="deleteSupplier()">
                        <i class="fas fa-trash me-2"></i>Hapus
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        let supplierModal;
        let detailSupplierModal;
        let currentSupplierId = null;

        // Initialize Bootstrap Modal
        document.addEventListener('DOMContentLoaded', function() {
            supplierModal = new bootstrap.Modal(document.getElementById('supplierModal'));
            detailSupplierModal = new bootstrap.Modal(document.getElementById('detailSupplierModal'));
            initializeDragAndDrop();

            // Auto-submit search
            const searchInput = document.querySelector('.search-input');
            let searchTimeout;
            if (searchInput) {
                searchInput.addEventListener('input', function() {
                    clearTimeout(searchTimeout);
                    searchTimeout = setTimeout(() => {
                        this.form.submit();
                    }, 500);
                });
            }
        });

        function openAddSupplierModal() {
            document.getElementById('supplierForm').reset();
            document.getElementById('supplierModalTitle').textContent = 'Tambah Supplier';
            document.getElementById('formAction').value = 'add_supplier';
            document.getElementById('supplierId').value = '';
            resetImageUpload();
            supplierModal.show();
        }

        function openSupplierDetail(supplierId) {
    // Redirect ke halaman detail supplier
    window.location.href = 'view_supplier.php?id=' + supplierId;
}

        function editSupplier() {
            if (!currentSupplierId) return;
            
            detailSupplierModal.hide();
            
            // Fetch supplier details
            fetch('get_supplier_detail.php?id=' + currentSupplierId)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const supplier = data.supplier;
                        
                        document.getElementById('supplierModalTitle').textContent = 'Edit Supplier';
                        document.getElementById('formAction').value = 'update_supplier';
                        document.getElementById('supplierId').value = supplier.id;
                        document.getElementById('supplierName').value = supplier.supplier_name;
                        document.getElementById('contactName').value = supplier.contact_name;
                        document.getElementById('email').value = supplier.email;
                        document.getElementById('phone').value = supplier.phone || '';
                        document.getElementById('address').value = supplier.address || '';
                        
                        if (supplier.image_product) {
                            showImagePreview(supplier.image_product);
                            document.getElementById('uploadedImageName').value = supplier.image_product;
                        } else {
                            resetImageUpload();
                        }
                        
                        supplierModal.show();
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Terjadi kesalahan saat memuat data supplier');
                });
        }

        function deleteSupplier() {
            if (!currentSupplierId) return;
            
            if (!confirm('Apakah Anda yakin ingin menghapus supplier ini?')) {
                return;
            }
            
            const formData = new FormData();
            formData.append('action', 'delete_supplier');
            formData.append('supplier_id', currentSupplierId);
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(result => {
                if (result.success) {
                    alert('Supplier berhasil dihapus!');
                    detailSupplierModal.hide();
                    location.reload();
                } else {
                    alert('Gagal menghapus supplier: ' + (result.message || 'Unknown error'));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Terjadi kesalahan saat menghapus supplier!');
            });
        }

        // Drag & Drop Functions
        function initializeDragAndDrop() {
            const uploadSection = document.getElementById('imageUploadSection');
            const fileInput = document.getElementById('supplier_image');

            ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
                uploadSection.addEventListener(eventName, preventDefaults, false);
            });

            ['dragenter', 'dragover'].forEach(eventName => {
                uploadSection.addEventListener(eventName, () => uploadSection.classList.add('drag-over'), false);
            });

            ['dragleave', 'drop'].forEach(eventName => {
                uploadSection.addEventListener(eventName, () => uploadSection.classList.remove('drag-over'), false);
            });

            uploadSection.addEventListener('drop', handleDrop, false);
            fileInput.addEventListener('change', function(e) {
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
                    <button type="button" class="img-remove-btn" onclick="removeImage()" title="Hapus gambar">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            `;
        }

        function showError(message) {
            resetImageUpload();
            const previewContainer = document.getElementById('imagePreviewContainer');
            previewContainer.innerHTML = `
                <div class="upload-error">
                    <i class="fas fa-exclamation-triangle me-2"></i>${message}
                </div>
            `;
            setTimeout(() => {
                previewContainer.innerHTML = '';
            }, 5000);
        }

        function removeImage() {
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

        function saveSupplier() {
            const formData = new FormData();
            const action = document.getElementById('formAction').value;
            const supplierId = document.getElementById('supplierId').value;
            const supplierName = document.getElementById('supplierName').value.trim();
            const contactName = document.getElementById('contactName').value.trim();
            const email = document.getElementById('email').value.trim();
            const phone = document.getElementById('phone').value.trim();
            const address = document.getElementById('address').value.trim();
            const imageSupplier = document.getElementById('uploadedImageName').value;

            if (!supplierName) {
                alert('Nama supplier harus diisi!');
                return;
            }
            if (!contactName) {
                alert('Nama kontak harus diisi!');
                return;
            }
            if (!email) {
                alert('Email harus diisi!');
                return;
            }

            formData.append('action', action);
            if (action === 'update_supplier') {
                formData.append('supplier_id', supplierId);
            }
            formData.append('supplier_name', supplierName);
            formData.append('contact_name', contactName);
            formData.append('contact_email', email);
            formData.append('contact_number', phone);
            formData.append('address', address);
            formData.append('image_product', imageSupplier || '');

            const saveBtn = event.target;
            const originalText = saveBtn.innerHTML;
            saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Menyimpan...';
            saveBtn.disabled = true;

            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(result => {
                if (result.success) {
                    alert(action === 'update_supplier' ? 'Supplier berhasil diperbarui!' : 'Supplier berhasil ditambahkan!');
                    supplierModal.hide();
                    location.reload();
                } else {
                    alert('Gagal menyimpan supplier: ' + (result.message || 'Unknown error'));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Terjadi kesalahan saat menyimpan supplier!');
            })
            .finally(() => {
                saveBtn.innerHTML = originalText;
                saveBtn.disabled = false;
            });
        }

        function toggleUserMenu() {
            const userAccount = document.querySelector('.user-account');
            const userMenu = document.getElementById('user-menu');
            userAccount.classList.toggle('active');
            userMenu.classList.toggle('show');
        }

        function confirmLogout() {
            return confirm('Apakah Anda yakin ingin logout?');
        }

        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            sidebar.classList.toggle('open');
        }

        // Close user menu when clicking outside
        document.addEventListener('click', function(event) {
            const userAccount = document.querySelector('.user-account');
            const userMenu = document.getElementById('user-menu');
            if (!userAccount.contains(event.target)) {
                userAccount.classList.remove('active');
                userMenu.classList.remove('show');
            }
        });
    </script>
</body>

</html>