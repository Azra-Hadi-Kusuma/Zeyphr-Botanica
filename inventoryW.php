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

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_product') {
    try {
        // Validate required fields
        if (empty(trim($_POST['product_name']))) {
            echo json_encode(['success' => false, 'message' => 'Nama produk harus diisi']);
            exit();
        }

        if (empty($_POST['purchase_price']) || $_POST['purchase_price'] <= 0) {
            echo json_encode(['success' => false, 'message' => 'Harga beli harus diisi dan lebih dari 0']);
            exit();
        }

        if (empty($_POST['selling_price']) || $_POST['selling_price'] <= 0) {
            echo json_encode(['success' => false, 'message' => 'Harga jual harus diisi dan lebih dari 0']);
            exit();
        }

        if (!isset($_POST['stock_available']) || $_POST['stock_available'] < 0) {
            echo json_encode(['success' => false, 'message' => 'Stok harus diisi dan tidak boleh negatif']);
            exit();
        }

        // Prepare data
        $imageName = isset($_POST['image_product']) && !empty(trim($_POST['image_product'])) ? trim($_POST['image_product']) : null;
        $supplierId = isset($_POST['supplier_id']) && !empty(trim($_POST['supplier_id'])) ? intval($_POST['supplier_id']) : null;

        // Insert into database
        $stmt = $pdo->prepare("INSERT INTO products (product_name, description, purchase_price, selling_price, stock_available, supplier_id, image_product, units_sold) VALUES (?, ?, ?, ?, ?, ?, ?, 0)");

        $result = $stmt->execute([
            trim($_POST['product_name']),
            isset($_POST['description']) ? trim($_POST['description']) : '',
            floatval($_POST['purchase_price']),
            floatval($_POST['selling_price']),
            intval($_POST['stock_available']),
            $supplierId,
            $imageName
        ]);

        if ($result) {
            $newId = $pdo->lastInsertId();
            
            // Handle additional images if provided
            if (isset($_POST['additional_images']) && !empty($_POST['additional_images'])) {
                $additionalImages = json_decode($_POST['additional_images'], true);
                if (is_array($additionalImages)) {
                    $sort_order = 1;
                    foreach ($additionalImages as $imgName) {
                        $stmt = $pdo->prepare("INSERT INTO product_images (product_id, image_url, sort_order) VALUES (?, ?, ?)");
                        $stmt->execute([$newId, $imgName, $sort_order]);
                        $sort_order++;
                    }
                }
            }
            
            echo json_encode([
                'success' => true,
                'id' => $newId,
                'message' => 'Produk berhasil ditambahkan'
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

// Handle search
$search = isset($_GET['search']) ? $_GET['search'] : '';
$searchCondition = '';
$params = [];

if (!empty($search)) {
    $searchCondition = "WHERE product_name LIKE ? OR description LIKE ?";
    $params = ["%$search%", "%$search%"];
}

// Get products from database with supplier info
$sql = "SELECT p.*, s.supplier_name 
        FROM products p 
        LEFT JOIN suppliers s ON p.supplier_id = s.id 
        $searchCondition 
        ORDER BY p.product_name ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get suppliers for dropdown
$stmt = $pdo->prepare("SELECT * FROM suppliers ORDER BY supplier_name ASC");
$stmt->execute();
$suppliers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Function to determine stock level
function getStockLevel($stock)
{
    if ($stock >= 100)
        return ['level' => 'high', 'text' => 'Banyak', 'class' => 'stock-high'];
    if ($stock >= 50)
        return ['level' => 'medium', 'text' => 'Sedang', 'class' => 'stock-medium'];
    return ['level' => 'low', 'text' => 'Dikit', 'class' => 'stock-low'];
}

// Function to get plant icon based on product name
function getPlantIcon($productName)
{
    $name = strtolower($productName);
    if (strpos($name, 'tree') !== false || strpos($name, 'bonsai') !== false)
        return 'fas fa-tree';
    if (strpos($name, 'flower') !== false || strpos($name, 'lily') !== false || strpos($name, 'rose') !== false)
        return 'fas fa-seedling';
    if (strpos($name, 'succulent') !== false || strpos($name, 'cactus') !== false || strpos($name, 'aloe') !== false)
        return 'fas fa-spa';
    if (strpos($name, 'fern') !== false || strpos($name, 'palm') !== false)
        return 'fas fa-leaf';
    if (strpos($name, 'vine') !== false || strpos($name, 'ivy') !== false || strpos($name, 'pothos') !== false)
        return 'fas fa-cannabis';
    return 'fas fa-seedling';
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory - Zephyr Botanica</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    
    <link rel="stylesheet" href="css/inventory_style.css?v=3">
    <style>
        /* Additional Images Gallery */
        .additional-images-container {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 15px;
        }

        .additional-image-item {
            position: relative;
            width: 100px;
            height: 100px;
            border-radius: 8px;
            overflow: hidden;
            border: 2px solid #dee2e6;
        }

        .additional-image-item img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .delete-image-btn {
            position: absolute;
            top: 5px;
            right: 5px;
            background: rgba(220, 53, 69, 0.9);
            color: white;
            border: none;
            border-radius: 50%;
            width: 25px;
            height: 25px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 12px;
            z-index: 10;
        }

        .delete-image-btn:hover {
            background: rgba(220, 53, 69, 1);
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
                <a href="inventoryW.php" class="nav-link active">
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
                <h1>Gudang Toko</h1>
                <p>Manajemen produk-produk yang ada</p>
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
                               placeholder="Cari produk yang ada" 
                               value="<?php echo htmlspecialchars($search); ?>">
                    </form>
                </div>
                <div class="col-12 col-md-2">
                    <button onclick="openAddProductModal()" class="btn add-product-btn w-100">
                        <i class="fas fa-plus me-2"></i>
                        Tambah Produk
                    </button>
                </div>
            </div>

            <!-- Inventory Grid -->
            <div class="row g-3">
                <?php if (empty($products)): ?>
                    <div class="col-12">
                        <div class="text-center py-5 empty-state">
                            <i class="fas fa-seedling mb-3"></i>
                            <h3 class="fw-semibold">Produk tidak ditemukan</h3>
                            <p class="text-muted"><?php echo empty($search) ? 'Mulai bangun inventori botanical Anda' : 'Tidak ada produk yang cocok dengan pencarian'; ?></p>
                        </div>
                    </div>
                <?php else: ?>
                    <?php foreach ($products as $product): ?>
                        <?php
                        $stockInfo = getStockLevel($product['stock_available']);
                        $plantIcon = getPlantIcon($product['product_name']);
                        $hasImage = !empty($product['image_product']) && file_exists('image/' . $product['image_product']);
                        ?>
                        <div class="col-12 col-sm-6 col-md-4 col-lg-2">
                            <div class="inventory-card" onclick="openProductDetail(<?php echo $product['id']; ?>)">
                                <div class="card-image <?php echo $hasImage ? 'has-image' : ''; ?>">
                                    <?php if ($hasImage): ?>
                                        <img src="image/<?php echo htmlspecialchars($product['image_product']); ?>"
                                            alt="<?php echo htmlspecialchars($product['product_name']); ?>">
                                    <?php else: ?>
                                        <i class="<?php echo $plantIcon; ?> plant-icon"></i>
                                    <?php endif; ?>
                                    <div class="stock-badge <?php echo $stockInfo['class']; ?>">
                                        <?php echo $stockInfo['text']; ?>
                                    </div>
                                </div>
                                <div class="card-body d-flex flex-column p-3">
                                    <h5 class="card-title fw-semibold mb-2"><?php echo htmlspecialchars($product['product_name']); ?></h5>
                                    
                                    <div class="mb-3">
                                        <small class="text-muted d-block mb-1">Deskripsi</small>
                                        <small>
                                            <?php
                                                $desc = htmlspecialchars($product['description']);
                                                echo strlen($desc) > 30 ? substr($desc, 0, 30) . '...' : $desc;
                                            ?>
                                        </small>
                                    </div>
                                    <div class="mt-auto border-top pt-3">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <small class="text-muted">Stock</small>
                                            <small class="fw-semibold"><?php echo number_format($product['stock_available']); ?></small>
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

    <!-- Modal Tambah Produk -->
    <div class="modal fade" id="addProductModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="productModalTitle">Tambah Produk</h5>
                    <button type="button" class="btn-close me-1" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <form id="productForm">
                        <input type="hidden" name="action" value="add_product">

                        <div class="mb-3">
                            <label for="productName" class="form-label fw-semibold">Nama Produk <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="productName" name="product_name" required>
                        </div>

                        <div class="mb-3">
                            <label for="productDescription" class="form-label fw-semibold">Deskripsi</label>
                            <textarea class="form-control" id="productDescription" name="description" rows="3" 
                                      placeholder="Masukkan deskripsi produk..."></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Gambar Produk Utama</label>
                            <div class="image-upload-section" id="imageUploadSection"
                                onclick="document.getElementById('product_image').click();">
                                <div class="upload-placeholder" id="uploadPlaceholder">
                                    <i class="fas fa-cloud-upload-alt mb-3"></i>
                                    <div>
                                        <strong>Drag & Drop gambar atau klik untuk pilih</strong>
                                        <br>
                                        <small class="text-muted">Format: JPG, PNG, GIF, WebP (Max: 10MB)</small>
                                    </div>
                                </div>
                            </div>
                            <input type="file" id="product_image" name="product_image" accept="image/*" class="d-none">
                            <div id="imagePreviewContainer" class="mt-3"></div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Foto Tambahan</label>
                            <div class="image-upload-section" id="additionalImagesUploadSection" 
                                style="height: 150px;"
                                onclick="document.getElementById('additional_images').click();">
                                <div class="upload-placeholder">
                                    <i class="fas fa-images mb-2"></i>
                                    <div>
                                        <strong>Tambah Foto Tambahan</strong>
                                        <br>
                                        <small class="text-muted">Klik untuk pilih beberapa foto sekaligus</small>
                                    </div>
                                </div>
                            </div>
                            <input type="file" id="additional_images" name="additional_images[]" accept="image/*" multiple class="d-none">
                            <small class="form-text text-muted d-block mt-2">Anda dapat memilih beberapa foto sekaligus (Max: 10MB per foto)</small>
                            <div id="additionalImagesPreviewContainer" class="additional-images-container"></div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="purchaseCost" class="form-label fw-semibold">Harga Beli (Rp) <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" id="purchaseCost" name="purchase_price" step="0.01" min="0" required>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label for="sellingPrice" class="form-label fw-semibold">Harga Jual (Rp) <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" id="sellingPrice" name="selling_price" step="0.01" min="0" required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="stockAvailable" class="form-label fw-semibold">Stok <span class="text-danger">*</span></label>
                            <input type="number" class="form-control" id="stockAvailable" name="stock_available" min="0" required>
                        </div>

                        <div class="mb-3">
                            <label for="supplierId" class="form-label fw-semibold">Supplier</label>
                            <select class="form-select" id="supplierId" name="supplier_id" required>
                                <option value="">-- Pilih Supplier --</option>
                                <?php foreach ($suppliers as $supplier): ?>
                                    <option value="<?php echo $supplier['id']; ?>">
                                        <?php echo htmlspecialchars($supplier['supplier_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <input type="hidden" name="image_product" id="uploadedImageName">
                    </form>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-cancle" data-bs-dismiss="modal">
                        <i class="fas fa-times me-2"></i>Batal
                    </button>
                    <button type="button" class="btn btn-success" onclick="saveProduct()">
                        <i class="fas fa-check me-2"></i>Simpan Produk
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        let addProductModal;
        let uploadedAdditionalImages = [];

        // Initialize Bootstrap Modal
        document.addEventListener('DOMContentLoaded', function() {
            addProductModal = new bootstrap.Modal(document.getElementById('addProductModal'));
            initializeDragAndDrop();
            initializeAdditionalImagesDragAndDrop();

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

        function openAddProductModal() {
            document.getElementById('productForm').reset();
            resetImageUpload();
            resetAdditionalImages();
            uploadedAdditionalImages = [];
            addProductModal.show();
        }

        // Drag & Drop Functions
        function initializeDragAndDrop() {
            const uploadSection = document.getElementById('imageUploadSection');
            const fileInput = document.getElementById('product_image');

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
                    <img src="image/${filename}" alt="Product Preview" class="image-preview">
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
            document.getElementById('product_image').value = '';
        }

        // Additional Images Functions
        function initializeAdditionalImagesDragAndDrop() {
            const uploadSection = document.getElementById('additionalImagesUploadSection');
            const fileInput = document.getElementById('additional_images');

            ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
                uploadSection.addEventListener(eventName, preventDefaults, false);
            });

            ['dragenter', 'dragover'].forEach(eventName => {
                uploadSection.addEventListener(eventName, () => uploadSection.classList.add('drag-over'), false);
            });

            ['dragleave', 'drop'].forEach(eventName => {
                uploadSection.addEventListener(eventName, () => uploadSection.classList.remove('drag-over'), false);
            });

            uploadSection.addEventListener('drop', handleAdditionalImagesDrop, false);
            fileInput.addEventListener('change', function(e) {
                if (e.target.files.length > 0) {
                    handleMultipleFileUpload(e.target.files);
                }
            });
        }

        function handleAdditionalImagesDrop(e) {
            const files = e.dataTransfer.files;
            if (files.length > 0) {
                handleMultipleFileUpload(files);
            }
        }

        function handleMultipleFileUpload(files) {
            const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
            const maxSize = 10 * 1024 * 1024;

            for (let i = 0; i < files.length; i++) {
                const file = files[i];

                if (!allowedTypes.includes(file.type)) {
                    alert(`File ${file.name}: Tipe file tidak diizinkan`);
                    continue;
                }

                if (file.size > maxSize) {
                    alert(`File ${file.name}: Ukuran file terlalu besar (Max: 10MB)`);
                    continue;
                }

                if (file.size === 0) {
                    alert(`File ${file.name}: File kosong`);
                    continue;
                }

                uploadAdditionalFile(file);
            }
        }

        function uploadAdditionalFile(file) {
            const formData = new FormData();
            formData.append('image', file);

            fetch('upload_image.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(result => {
                if (result.success && result.filename) {
                    uploadedAdditionalImages.push(result.filename);
                    addAdditionalImagePreview(result.filename);
                } else {
                    alert(result.message || "Error saat upload file");
                }
            })
            .catch(error => {
                console.error('Upload error:', error);
                alert('Gagal mengunggah file. Coba lagi.');
            });
        }

        function addAdditionalImagePreview(filename) {
            const previewContainer = document.getElementById('additionalImagesPreviewContainer');
            
            const imageDiv = document.createElement('div');
            imageDiv.className = 'additional-image-item';
            imageDiv.setAttribute('data-filename', filename);
            imageDiv.innerHTML = `
                <img src="image/${filename}" alt="Additional Image">
                <button type="button" class="delete-image-btn" onclick="removeAdditionalImage('${filename}')">
                    <i class="fas fa-times"></i>
                </button>
            `;
            
            previewContainer.appendChild(imageDiv);
        }

        function removeAdditionalImage(filename) {
            const index = uploadedAdditionalImages.indexOf(filename);
            if (index > -1) {
                uploadedAdditionalImages.splice(index, 1);
            }

            const previewContainer = document.getElementById('additionalImagesPreviewContainer');
            const imageItem = previewContainer.querySelector(`[data-filename="${filename}"]`);
            if (imageItem) {
                imageItem.remove();
            }
        }

        function resetAdditionalImages() {
            const uploadSection = document.getElementById('additionalImagesUploadSection');
            uploadSection.innerHTML = `
                <div class="upload-placeholder">
                    <i class="fas fa-images mb-2"></i>
                    <div>
                        <strong>Tambah Foto Tambahan</strong>
                        <br>
                        <small class="text-muted">Klik untuk pilih beberapa foto sekaligus</small>
                    </div>
                </div>
            `;
            uploadSection.style.pointerEvents = 'auto';
            document.getElementById('additionalImagesPreviewContainer').innerHTML = '';
            document.getElementById('additional_images').value = '';
        }

        function saveProduct() {
            const formData = new FormData();
            const productName = document.getElementById('productName').value.trim();
            const description = document.getElementById('productDescription').value.trim();
            const purchaseCost = document.getElementById('purchaseCost').value;
            const sellingPrice = document.getElementById('sellingPrice').value;
            const stockAvailable = document.getElementById('stockAvailable').value;
            const supplierId = document.getElementById('supplierId').value;
            const imageProduct = document.getElementById('uploadedImageName').value;

            if (!productName) {
                alert('Nama produk harus diisi!');
                return;
            }
            if (!purchaseCost || purchaseCost <= 0) {
                alert('Harga beli harus diisi dan lebih dari 0!');
                return;
            }
            if (!sellingPrice || sellingPrice <= 0) {
                alert('Harga jual harus diisi dan lebih dari 0!');
                return;
            }
            if (!stockAvailable || stockAvailable < 0) {
                alert('Stok harus diisi dan tidak boleh negatif!');
                return;
            }

            formData.append('action', 'add_product');
            formData.append('product_name', productName);
            formData.append('description', description);
            formData.append('purchase_price', purchaseCost);
            formData.append('selling_price', sellingPrice);
            formData.append('stock_available', stockAvailable);
            formData.append('supplier_id', supplierId || '');
            formData.append('image_product', imageProduct || '');
            formData.append('additional_images', JSON.stringify(uploadedAdditionalImages));

            const saveBtn = event.target;
            const originalText = saveBtn.innerHTML;
            saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Menyimpan...';
            saveBtn.disabled = true;

            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.text())
            .then(text => {
                try {
                    const result = JSON.parse(text);
                    if (result.success) {
                        alert('Produk berhasil ditambahkan!');
                        addProductModal.hide();
                        location.reload();
                    } else {
                        alert('Gagal menambah produk: ' + (result.message || 'Unknown error'));
                    }
                } catch (e) {
                    console.error('JSON parse error:', e);
                    alert('Error parsing response');
                }
            })
            .catch(error => {
                console.error('Fetch error:', error);
                alert('Terjadi kesalahan saat menyimpan produk!');
            })
            .finally(() => {
                saveBtn.innerHTML = originalText;
                saveBtn.disabled = false;
            });
        }

        function openProductDetail(productId) {
            window.location.href = 'info_product.php?id=' + productId;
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