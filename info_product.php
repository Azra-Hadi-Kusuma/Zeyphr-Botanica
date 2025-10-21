<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

include 'koneksi.php';

$message = '';
$message_type = '';
$product_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if (!$product_id) {
    header('Location: inventoryW.php');
    exit;
}

try {
    $pdo = new PDO("mysql:host=$host;dbname=$database", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

$suppliers_query = mysqli_query($koneksi, "SELECT id, supplier_name FROM suppliers ORDER BY supplier_name ASC");
$suppliers = [];
if ($suppliers_query) {
    while ($row = mysqli_fetch_assoc($suppliers_query)) {
        $suppliers[] = $row;
    }
}

$query = mysqli_query($koneksi, "
    SELECT p.*, s.supplier_name 
    FROM products p 
    LEFT JOIN suppliers s ON p.supplier_id = s.id 
    WHERE p.id = $product_id
");
$product = mysqli_fetch_assoc($query);

if (!$product) {
    echo "<h2>Produk tidak ditemukan.</h2>";
    exit;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
     if (isset($_POST['action'])) {
        if ($_POST['action'] === 'delete_additional_image') {
            $image_id = (int) $_POST['image_id'];
            
            // Get image info
            $image_query = mysqli_query($koneksi, "SELECT image_url FROM product_images WHERE id = $image_id AND product_id = $product_id");
            
            if ($image_query && $image_data = mysqli_fetch_assoc($image_query)) {
                // Delete physical file
                if (file_exists('image/' . $image_data['image_url'])) {
                    unlink('image/' . $image_data['image_url']);
                }
                
                // Delete from database
                if (mysqli_query($koneksi, "DELETE FROM product_images WHERE id = $image_id")) {
                    header("Location: info_product.php?id=$product_id&image_deleted=1");
                    exit;
                } else {
                    $message = 'Gagal menghapus foto: ' . mysqli_error($koneksi);
                    $message_type = 'error';
                }
            } else {
                $message = 'Foto tidak ditemukan!';
                $message_type = 'error';
            }
        } elseif ($_POST['action'] === 'edit') {
            $product_name = mysqli_real_escape_string($koneksi, $_POST['product_name']);
            $description = mysqli_real_escape_string($koneksi, $_POST['description']);
            $purchase_price = (float) $_POST['purchase_price'];
            $selling_price = (float) $_POST['selling_price'];
            $units_purchased = (int) $_POST['units_purchased'];
            $stock_available = (int) $_POST['stock_available'];
            $units_sold = (int) $_POST['units_sold'];
            $supplier_id = (int) $_POST['supplier_id'];

            $image_name = null;
            if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = 'image/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }

                $file_extension = strtolower(pathinfo($_FILES['product_image']['name'], PATHINFO_EXTENSION));
                $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

                if (in_array($file_extension, $allowed_extensions)) {
                    if ($_FILES['product_image']['size'] <= 5 * 1024 * 1024) {
                        $image_name = 'product_' . $product_id . '_' . time() . '.' . $file_extension;
                        $upload_path = $upload_dir . $image_name;

                        if (move_uploaded_file($_FILES['product_image']['tmp_name'], $upload_path)) {
                            $old_image_query = mysqli_query($koneksi, "SELECT image_product FROM products WHERE id = $product_id");
                            if ($old_image_query && $old_image = mysqli_fetch_assoc($old_image_query)) {
                                if ($old_image['image_product'] && file_exists($upload_dir . $old_image['image_product'])) {
                                    unlink($upload_dir . $old_image['image_product']);
                                }
                            }
                        } else {
                            $message = 'Gagal mengunggah gambar!';
                            $message_type = 'error';
                        }
                    } else {
                        $message = 'Ukuran file terlalu besar! Maksimal 5MB.';
                        $message_type = 'error';
                    }
                } else {
                    $message = 'Format gambar tidak valid!';
                    $message_type = 'error';
                }
            }

            if (isset($_FILES['additional_images']) && !empty($_FILES['additional_images']['name'][0])) {
                $upload_dir = 'image/';
                $sort_query = mysqli_query($koneksi, "SELECT MAX(sort_order) as max_sort FROM product_images WHERE product_id = $product_id");
                $sort_result = mysqli_fetch_assoc($sort_query);
                $current_sort = $sort_result['max_sort'] ?? 0;

                foreach ($_FILES['additional_images']['tmp_name'] as $key => $tmp_name) {
                    if ($_FILES['additional_images']['error'][$key] === UPLOAD_ERR_OK) {
                        $file_extension = strtolower(pathinfo($_FILES['additional_images']['name'][$key], PATHINFO_EXTENSION));
                        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

                        if (in_array($file_extension, $allowed_extensions)) {
                            if ($_FILES['additional_images']['size'][$key] <= 5 * 1024 * 1024) {
                                $additional_image_name = 'product_' . $product_id . '_additional_' . time() . '_' . $key . '.' . $file_extension;
                                $upload_path = $upload_dir . $additional_image_name;

                                if (move_uploaded_file($tmp_name, $upload_path)) {
                                    $current_sort++;
                                    $insert_img = "INSERT INTO product_images (product_id, image_url, sort_order) 
                                                   VALUES ($product_id, '$additional_image_name', $current_sort)";
                                    mysqli_query($koneksi, $insert_img);
                                }
                            }
                        }
                    }
                }
            }

            if (empty($message) || $message_type !== 'error') {
                $update_query = "UPDATE products SET
                    product_name = '$product_name',
                    description = '$description',
                    purchase_price = $purchase_price,
                    selling_price = $selling_price,
                    units_purchased = $units_purchased,
                    stock_available = $stock_available,
                    units_sold = $units_sold,
                    supplier_id = " . ($supplier_id ? $supplier_id : 'NULL');

                if ($image_name) {
                    $update_query .= ", image_product = '$image_name'";
                }

                $update_query .= " WHERE id = $product_id";

                if (mysqli_query($koneksi, $update_query)) {
                    header("Location: info_product.php?id=$product_id&updated=1");
                    exit;
                } else {
                    $message = 'Gagal memperbarui produk: ' . mysqli_error($koneksi);
                    $message_type = 'error';
                }
            }
        } elseif ($_POST['action'] === 'delete') {
            // Cek apakah produk digunakan di sales_order_items
            $check_sales = mysqli_query($koneksi, "SELECT COUNT(*) as count FROM sales_order_items WHERE product_id = $product_id");
            $sales_count = mysqli_fetch_assoc($check_sales)['count'];
            
            // Cek apakah produk digunakan di purchase_order_items (jika ada)
            $check_purchase = mysqli_query($koneksi, "SELECT COUNT(*) as count FROM purchase_order_items WHERE product_id = $product_id");
            $purchase_count = $check_purchase ? mysqli_fetch_assoc($check_purchase)['count'] : 0;
            
            if ($sales_count > 0 || $purchase_count > 0) {
                $message = 'Produk tidak dapat dihapus karena masih digunakan dalam ' . 
                          ($sales_count > 0 ? "$sales_count order penjualan" : '') . 
                          ($sales_count > 0 && $purchase_count > 0 ? ' dan ' : '') .
                          ($purchase_count > 0 ? "$purchase_count order pembelian" : '') . '. ' .
                          'Hapus order terkait terlebih dahulu atau ubah produk di order tersebut.';
                $message_type = 'error';
            } else {
                // Hapus gambar produk
                $image_query = mysqli_query($koneksi, "SELECT image_product FROM products WHERE id = $product_id");
                if ($image_query && $image_data = mysqli_fetch_assoc($image_query)) {
                    if ($image_data['image_product'] && file_exists('image/' . $image_data['image_product'])) {
                        unlink('image/' . $image_data['image_product']);
                    }
                }

                // Hapus foto tambahan
                $additional_images_query = mysqli_query($koneksi, "SELECT image_url FROM product_images WHERE product_id = $product_id");
                while ($img = mysqli_fetch_assoc($additional_images_query)) {
                    if (file_exists('image/' . $img['image_url'])) {
                        unlink('image/' . $img['image_url']);
                    }
                }
                mysqli_query($koneksi, "DELETE FROM product_images WHERE product_id = $product_id");

                // Hapus produk
                $delete_query = "DELETE FROM products WHERE id = $product_id";
                if (mysqli_query($koneksi, $delete_query)) {
                    header('Location: inventoryW.php?deleted=1');
                    exit;
                } else {
                    $message = 'Gagal menghapus produk: ' . mysqli_error($koneksi);
                    $message_type = 'error';
                }
            }
        }
    }
}

if (isset($_GET['updated']) && $_GET['updated'] == 1) {
    $message = 'Produk berhasil diperbarui!';
    $message_type = 'success';
}

if (isset($_GET['image_deleted']) && $_GET['image_deleted'] == 1) {
    $message = 'Foto tambahan berhasil dihapus!';
    $message_type = 'success';
}

$query = mysqli_query($koneksi, "
    SELECT p.*, s.supplier_name 
    FROM products p 
    LEFT JOIN suppliers s ON p.supplier_id = s.id 
    WHERE p.id = $product_id
");
$product = mysqli_fetch_assoc($query);

if (!$product) {
    echo "<h2>Produk tidak ditemukan.</h2>";
    exit;
}

$additional_images_query = mysqli_query($koneksi, "SELECT * FROM product_images WHERE product_id = $product_id ORDER BY sort_order ASC");
$additional_images = [];
while ($img = mysqli_fetch_assoc($additional_images_query)) {
    $additional_images[] = $img;
}

$total_revenue = (isset($product['units_sold']) && isset($product['selling_price'])) ? (float) $product['units_sold'] * (float) $product['selling_price'] : 0;
$profit_per_unit = (isset($product['selling_price']) && isset($product['purchase_price'])) ? (float) $product['selling_price'] - (float) $product['purchase_price'] : 0;
$total_investment = (isset($product['units_purchased']) && isset($product['purchase_price'])) ? (float) $product['units_purchased'] * (float) $product['purchase_price'] : 0;

function getStockLevel($stock) {
    if ($stock >= 100) {
        return ['text' => 'Banyak', 'class' => 'stock-high', 'background' => '#d4edda', 'color' => '#155724'];
    } elseif ($stock >= 50) {
        return ['text' => 'Sedang', 'class' => 'stock-medium', 'background' => '#fff3cd', 'color' => '#856404'];
    } else {
        return ['text' => 'Sedikit', 'class' => 'stock-low', 'background' => '#f8d7da', 'color' => '#721c24'];
    }
}

$stock_info = getStockLevel(isset($product['stock_available']) ? (int) $product['stock_available'] : 0);
$selectedSupplierId = $product['supplier_id'];

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    session_destroy();
    header('Location: login.php');
    exit();
}

$names = explode(' ', $user['name']);
$initials = strtoupper(substr($names[0], 0, 1));
if (isset($names[1])) {
    $initials .= strtoupper(substr($names[1], 0, 1));
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($product['product_name'] ?? 'Produk'); ?> - Zephyr Botanica</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">

    <style>
        :root {
            --sidebar-width: 260px;
            --primary-color: #198754;
            --secondary-color: #6c757d;
            --border-radius: 12px;
            --shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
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

        /* ===== SIDEBAR ===== */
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

        .modal-footer{
            border-top: 1px solid #e9ecef;
        }

        /* ===== MAIN CONTENT ===== */
        .main-content {
            margin-left: var(--sidebar-width);
            transition: margin-left 0.3s ease;
            min-height: 100vh;
            padding-bottom: 2rem;
        }

        .hero-header {
            height: 180px;
            background: url("image/garden.png") center/cover no-repeat;
            position: relative;
            margin-bottom: 2rem;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            padding: 0 1rem;
        }

        .page-title {
            font-size: 1.75rem;
            font-weight: 700;
        }

        /* ===== PRODUCT IMAGE & INFO LAYOUT ===== */
        .product-header-card {
            border: none;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            margin-bottom: 2rem;
        }

        .product-main-section {
            display: grid;
            grid-template-columns: auto 1fr 1fr;
            gap: 3rem;
            padding: 2rem;
        }

        .product-image-container {
            width: 200px;
            height: 200px;
            border-radius: 10px;
            overflow: hidden;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            flex-shrink: 0;
        }

        .product-image-container img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .product-icon {
            font-size: 64px;
            color: var(--primary-color);
        }

        .product-info {
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
            gap: 1.5rem;
        }

        .product-name {
            font-size: 1.75rem;
            font-weight: 700;
            margin: 0;
            color: #212529;
        }

        .product-description {
            height: 200px;
            background: #f8f9fa;
            padding: 1.5rem;
            border-radius: 10px;
            border: 1px solid #dee2e6;
            max-height: 200px;
            overflow-y: auto;
            font-size: 0.95rem;
            line-height: 1.6;
            color: #555;
            text-align: justify;
        }

        .product-description::-webkit-scrollbar {
            width: 6px;
        }

        .product-description::-webkit-scrollbar-thumb {
            background: #dee2e6;
            border-radius: 10px;
        }

        .product-description::-webkit-scrollbar-thumb:hover {
            background: #adb5bd;
        }

        .carousel-section {
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .carousel-container {
            width: 100%;
            max-width: 450px;
            height: 280px;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
        }

        .carousel-inner {
            height: 100%;
        }

        .carousel-item {
            height: 100%;
        }

        .carousel-item img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        /* ===== BUTTONS ===== */
        .action-buttons {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
            flex-wrap: wrap;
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
            text-decoration: none;
        }

        .btn-delete:hover {
            background: #dbdbdbff;
            color: #000;
        }

        /* ===== DETAILS CARDS ===== */
        .details-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 2rem;
            margin-bottom: 2rem;
        }

        .info-card {
            border: none;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            overflow: hidden;
        }

        .info-card-header {
            background: white;
            padding: 1.5rem;
            border-bottom: 2px solid #f1f3f5;
        }

        .info-card-title {
            font-size: 1.1rem;
            font-weight: 600;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            color: #212529;
        }

        .info-card-title i {
            color: var(--secondary-color);
            font-size: 1.25rem;
        }

        .info-card-body {
            padding: 1.5rem;
        }

        .info-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 0;
            border-bottom: 1px solid #f1f3f5;
        }

        .info-row:last-child {
            border-bottom: none;
        }

        .info-label {
            color: #6c757d;
            font-weight: 500;
            font-size: 0.95rem;
        }

        .info-value {
            font-weight: 700;
            color: #212529;
            font-size: 1rem;
        }

        .info-value.success {
            color: var(--primary-color);
        }

        .info-value.danger {
            color: #dc3545;
        }

        .stock-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            border-radius: 6px;
            font-size: 0.85rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stock-high {
            background: #d4edda;
            color: #155724;
        }

        .stock-medium {
            background: #fff3cd;
            color: #856404;
        }

        .stock-low {
            background: #f8d7da;
            color: #721c24;
        }

        /* ===== ALERTS ===== */
        .alert {
            border: none;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            animation: slideDown 0.3s ease;
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* ===== IMAGE UPLOAD ===== */
        .image-upload-preview {
            max-height: 300px;
            overflow: hidden;
            border: 2px dashed #dee2e6;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            background: linear-gradient(145deg, #f8f9fa 0%, #e9ecef 100%);
            position: relative;
        }

        .image-upload-preview:hover {
            border-color: #757575;
            background: #e0e0e0;
            transform: translateY(-2px);
        }

        .image-upload-preview.drag-over {
            border-color: #0d6efd;
            background: linear-gradient(145deg, #cfe2ff 0%, #9ec5fe 100%);
            transform: scale(1.02);
        }

        .current-image {
            width: 100%;
            height: 100%;
            object-fit: contain;
            border-radius: 8px;
        }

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
            transition: all 0.2s ease;
        }

        .delete-image-btn:hover {
            background: rgba(220, 53, 69, 1);
            transform: scale(1.1);
        }

        .btn-batal{
            background: white;
            color: #6c757d;
            border: 1px solid #dee2e6;
            padding: 0.625rem 1.25rem;
            font-size: 14px;
            font-weight: 500;
            border-radius: 6px;
            transition: all 0.2s ease;
        }
        .btn-batal:hover {
            background: #f8f9fa;
            color: #495057;
        }


        /* ===== MODAL ===== */
        .modal-header {
            border-bottom: 1px solid #e9ecef;
            padding: 1.5rem;
        }

        .modal-body {
            max-height: calc(100vh - 200px);
            overflow-y: auto;
            -webkit-overflow-scrolling: touch;
        }

        /* ===== MOBILE RESPONSIVE ===== */
        .mobile-toggle {
            display: none;
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1050;
        }

        @media (max-width: 1200px) {
            .product-main-section {
                grid-template-columns: 1fr;
                gap: 2rem;
            }

            .details-grid {
                grid-template-columns: 1fr;
            }
        }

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
                padding-left: 0;
                padding-right: 0;
            }

            .page-header {
                padding: 1rem;
            }

            .product-main-section {
                padding: 1.5rem;
                gap: 1.5rem;
            }

            .product-image-container {
                width: 150px;
                height: 150px;
            }

            .product-name {
                font-size: 1.5rem;
            }

            .details-grid {
                grid-template-columns: 1fr;
                gap: 1rem;
            }

            .action-buttons {
                flex-direction: column;
            }

            .btn-edit, .btn-delete {
                width: 100%;
            }
        }

        @media (max-width: 576px) {
            .product-main-section {
                padding: 1rem;
            }

            .carousel-section {
                max-height: 250px;
            }

            .info-row {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.5rem;
            }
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
        <div class="hero-header"></div>

        <div class="container-fluid">
            <!-- Breadcrumb -->
            <nav aria-label="breadcrumb" class="mb-3" style="padding: 0 1rem;">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="dashboard_warehouse.php" class="text-decoration-none">Dasbor</a></li>
                    <li class="breadcrumb-item"><a href="inventoryW.php" class="text-decoration-none">Gudang</a></li>
                    <li class="breadcrumb-item active">Detail Produk</li>
                </ol>
            </nav>

            <!-- Alert Messages -->
            <div style="padding: 0 1rem;">
                <?php if ($message): ?>
                    <div class="alert alert-<?php echo $message_type === 'success' ? 'success' : 'danger'; ?> alert-dismissible fade show" role="alert">
                        <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : 'exclamation-triangle'; ?> me-2"></i>
                        <?php echo htmlspecialchars($message); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Product Header Card -->
            <div style="padding: 0 1rem; margin-bottom: 2rem;">
                <div class="product-header-card">
                    <div class="product-main-section">
                        <!-- Product Image -->
                        <div>
                            <div class="product-image-container">
                                <?php if (!empty($product['image_product']) && file_exists('image/' . $product['image_product'])): ?>
                                    <img src="image/<?php echo htmlspecialchars($product['image_product']); ?>" alt="<?php echo htmlspecialchars($product['product_name']); ?>">
                                <?php else: ?>
                                    <div class="d-flex align-items-center justify-content-center h-100">
                                        <i class="fas fa-seedling product-icon"></i>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Product Info -->
                        <div class="product-info">
                            <h2 class="product-name"><?php echo htmlspecialchars($product['product_name'] ?? 'Nama Produk'); ?></h2>
                            <div class="product-description">
                                <?php echo nl2br(htmlspecialchars($product['description'] ?? 'Tidak ada deskripsi tersedia')); ?>
                            </div>
                        </div>

                        <!-- Carousel -->
                        <div class="carousel-section">
                            <div class="carousel-container">
                                <div id="carouselExampleControls" class="carousel slide h-100" data-bs-ride="carousel" data-bs-interval="3000">
                                    <div class="carousel-inner">
                                        <?php if (!empty($additional_images)): ?>
                                            <?php foreach ($additional_images as $index => $img): ?>
                                                <div class="carousel-item <?php echo $index === 0 ? 'active' : ''; ?>">
                                                    <img src="image/<?php echo htmlspecialchars($img['image_url']); ?>" class="d-block w-100" alt="Foto <?php echo $index + 1; ?>" onclick="tampilkanFoto('image/<?php echo htmlspecialchars($img['image_url']); ?>')">
                                                </div>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <div class="carousel-item active">
                                                <div class="d-flex align-items-center justify-content-center h-100 bg-light">
                                                    <div class="text-center text-muted">
                                                        <i class="fas fa-images fa-3x mb-2"></i>
                                                        <p class="mb-0">Belum ada foto tambahan</p>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (count($additional_images) > 1): ?>
                                        <button class="carousel-control-prev" type="button" data-bs-target="#carouselExampleControls" data-bs-slide="prev">
                                            <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                                        </button>
                                        <button class="carousel-control-next" type="button" data-bs-target="#carouselExampleControls" data-bs-slide="next">
                                            <span class="carousel-control-next-icon" aria-hidden="true"></span>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div style="padding: 0 2rem 2rem 2rem;">
                        <div class="action-buttons">
                            <button class="btn-edit" data-bs-toggle="modal" data-bs-target="#editModal">
                                <i class="fas fa-edit me-2"></i>Edit Produk
                            </button>
                            <button class="btn-delete" data-bs-toggle="modal" data-bs-target="#deleteModal">
                                <i class="fas fa-trash me-2"></i>Hapus Produk
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Details Grid -->
            <div style="padding: 0 1rem;">
                <div class="details-grid">
                    <!-- Financial Information -->
                    <div class="info-card">
                        <div class="info-card-header">
                            <h5 class="info-card-title">
                                <i class="fas fa-chart-line"></i>
                                Informasi Keuangan
                            </h5>
                        </div>
                        <div class="info-card-body">
                            <div class="info-row">
                                <span class="info-label">Harga Beli</span>
                                <span class="info-value">Rp <?php echo number_format($product['purchase_price'] ?? 0, 0, ',', '.'); ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Harga Jual</span>
                                <span class="info-value">Rp <?php echo number_format($product['selling_price'] ?? 0, 0, ',', '.'); ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Keuntungan per Unit</span>
                                <span class="info-value <?php echo $profit_per_unit >= 0 ? 'success' : 'danger'; ?>">Rp <?php echo number_format($profit_per_unit, 0, ',', '.'); ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Total Investasi</span>
                                <span class="info-value">Rp <?php echo number_format($total_investment, 0, ',', '.'); ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Total Pendapatan</span>
                                <span class="info-value success">Rp <?php echo number_format($total_revenue, 0, ',', '.'); ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- Inventory Information -->
                    <div class="info-card">
                        <div class="info-card-header">
                            <h5 class="info-card-title">
                                <i class="fas fa-boxes"></i>
                                Informasi Gudang
                            </h5>
                        </div>
                        <div class="info-card-body">
                            <div class="info-row">
                                <span class="info-label">Unit Dibeli</span>
                                <span class="info-value"><?php echo number_format($product['units_purchased'] ?? 0, 0, ',', '.'); ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Stok Tersedia</span>
                                <span class="info-value"><?php echo number_format($product['stock_available'] ?? 0, 0, ',', '.'); ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Unit Terjual</span>
                                <span class="info-value"><?php echo number_format($product['units_sold'] ?? 0, 0, ',', '.'); ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Level Inventori</span>
                                <span class="stock-badge <?php echo $stock_info['class']; ?>">
                                    <i class="fas fa-circle" style="font-size: 7px;"></i>
                                    <?php echo strtoupper($stock_info['text']); ?>
                                </span>
                            </div>
                            <?php if (isset($product['supplier_name']) && $product['supplier_name']): ?>
                                <div class="info-row">
                                    <span class="info-label">Pemasok</span>
                                    <span class="info-value">
                                        <i class="fas fa-leaf" style="color: var(--primary-color); margin-right: 0.5rem;"></i>
                                        <?php echo htmlspecialchars($product['supplier_name']); ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal untuk Preview Foto -->
    <div class="modal fade" id="modalFoto" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content bg-dark">
                <div class="modal-body p-0">
                    <img id="fotoPreview" src="" class="w-100 rounded" style="object-fit: contain; max-height: 80vh;">
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Modal -->
    <div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editModalLabel">
                        <i class="fas fa-edit me-2"></i>Edit Produk
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" enctype="multipart/form-data" id="editForm">
                    <input type="hidden" name="action" value="edit">
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-12">
                                <label for="product_name" class="form-label fw-bold">Nama Produk <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="product_name" name="product_name" required value="<?php echo htmlspecialchars($product['product_name'] ?? ''); ?>">
                            </div>

                            <div class="col-12">
                                <label for="description" class="form-label fw-bold">Deskripsi</label>
                                <textarea class="form-control" id="description" name="description" rows="5"><?php echo htmlspecialchars($product['description'] ?? ''); ?></textarea>
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-bold">Gambar Produk Utama</label>
                                <div class="image-upload-preview d-flex align-items-center justify-content-center" id="imageUploadPreview" onclick="document.getElementById('product_image').click();">
                                    <?php if (isset($product['image_product']) && $product['image_product'] && file_exists('image/' . $product['image_product'])): ?>
                                        <img src="image/<?php echo htmlspecialchars($product['image_product']); ?>" class="current-image" alt="Current Image">
                                    <?php else: ?>
                                        <div class="text-center" id="uploadPlaceholder">
                                            <i class="fas fa-cloud-upload-alt fa-3x text-secondary mb-3"></i>
                                            <p class="mb-2"><strong>Drag & Drop gambar atau klik untuk pilih</strong></p>
                                            <small class="text-muted">Format: JPG, PNG, GIF, WebP (Max: 5MB)</small>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <input type="file" id="product_image" name="product_image" accept="image/*" class="d-none">
                                <small class="form-text text-muted">Biarkan kosong jika tidak ingin mengubah gambar</small>
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-bold">Foto Tambahan</label>
                                
                                <?php if (!empty($additional_images)): ?>
                                    <div class="mb-3">
                                        <p class="text-muted small mb-2">Foto tambahan saat ini:</p>
                                        <div class="additional-images-container">
                                            <?php foreach ($additional_images as $img): ?>
                                                <div class="additional-image-item">
                                                    <img src="image/<?php echo htmlspecialchars($img['image_url']); ?>" alt="Additional Image">
                                                    <button type="button" class="delete-image-btn" onclick="deleteAdditionalImage(<?php echo $img['id']; ?>)">
                                                        <i class="fas fa-times"></i>
                                                    </button>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <div class="image-upload-preview d-flex align-items-center justify-content-center" id="additionalUploadArea" style="height: 150px;" onclick="document.getElementById('additional_images').click();">
                                    <div class="text-center">
                                        <i class="fas fa-images fa-3x text-secondary mb-2"></i>
                                        <p class="mb-1"><strong>Tambah Foto Baru</strong></p>
                                        <small class="text-muted">Drag & Drop atau klik untuk pilih beberapa foto sekaligus</small>
                                    </div>
                                </div>
                                <input type="file" id="additional_images" name="additional_images[]" accept="image/*" multiple class="d-none">
                                <small class="form-text text-muted">Anda dapat memilih beberapa foto sekaligus (Max: 5MB per foto)</small>
                                <div id="additionalImagesPreview" class="additional-images-container mt-2"></div>
                            </div>

                            <div class="col-md-6">
                                <label for="purchase_price" class="form-label fw-bold">Harga Beli (Rp) <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" id="purchase_price" name="purchase_price" required min="0" step="1" value="<?php echo $product['purchase_price'] ?? ''; ?>">
                            </div>

                            <div class="col-md-6">
                                <label for="selling_price" class="form-label fw-bold">Harga Jual (Rp) <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" id="selling_price" name="selling_price" required min="0" step="1" value="<?php echo $product['selling_price'] ?? ''; ?>">
                            </div>

                            <div class="col-md-4">
                                <label for="stock_available" class="form-label fw-bold">Stok Tersedia <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" id="stock_available" name="stock_available" required min="0" value="<?php echo $product['stock_available'] ?? ''; ?>">
                            </div>

                            <div class="col-12">
                                <label for="supplier_id" class="form-label fw-bold">Supplier <span class="text-danger">*</span></label>
                                <select class="form-select" id="supplier_id" name="supplier_id" required>
                                    <option value="">-- Pilih Supplier --</option>
                                    <?php foreach ($suppliers as $supplier): ?>
                                        <option value="<?php echo $supplier['id']; ?>" <?php echo ($supplier['id'] == $selectedSupplierId) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($supplier['supplier_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-batal" data-bs-dismiss="modal">
                            <i class="fas fa-times me-2"></i>Batal
                        </button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Modal -->
    <div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="deleteModalLabel">
                        <i class="fas fa-exclamation-triangle me-2"></i>Konfirmasi Hapus
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3">Apakah Anda yakin ingin menghapus produk ini? Tindakan ini tidak dapat dibatalkan.</p>
                    <div class="alert alert-danger border-start border-4 border-danger mb-0">
                        <i class="fas fa-seedling me-2"></i>
                        <strong><?php echo htmlspecialchars($product['product_name'] ?? ''); ?></strong>
                    </div>
                </div>
                <div class="modal-footer bg-light 1rem 1.5rem 1.5rem;">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times me-2"></i>Batal
                    </button>
                    <form method="POST" class="d-inline">
                        <input type="hidden" name="action" value="delete">
                        <button type="submit" class="btn btn-danger">
                            <i class="fas fa-trash me-2"></i>Hapus Produk
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        function tampilkanFoto(src) {
            document.getElementById('fotoPreview').src = src;
            var modal = new bootstrap.Modal(document.getElementById('modalFoto'));
            modal.show();
        }

        function deleteAdditionalImage(imageId) {
            if (confirm('Apakah Anda yakin ingin menghapus foto ini?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="delete_additional_image">
                    <input type="hidden" name="image_id" value="${imageId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        function toggleUserMenu() {
            const userAccount = document.querySelector('.user-account');
            const userMenu = document.getElementById('user-menu');
            userAccount.classList.toggle('active');
            userMenu.classList.toggle('show');
        }

        document.addEventListener('click', function (event) {
            const userAccount = document.querySelector('.user-account');
            const userMenu = document.getElementById('user-menu');
            if (userAccount && !userAccount.contains(event.target)) {
                userAccount.classList.remove('active');
                userMenu.classList.remove('show');
            }
        });

        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            sidebar.classList.toggle('open');
        }

        function confirmLogout() {
            return confirm('Apakah Anda yakin ingin keluar?');
        }

        function preventDefaults(e) {
            e.preventDefault();
            e.stopPropagation();
        }

        const fileInput = document.getElementById('product_image');
        const uploadPreview = document.getElementById('imageUploadPreview');

        if (fileInput && uploadPreview) {
            fileInput.addEventListener('change', function (e) {
                const file = e.target.files[0];
                if (file) {
                    const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
                    if (!allowedTypes.includes(file.type)) {
                        alert('Tipe file tidak valid! Gunakan JPG, PNG, GIF, atau WebP.');
                        fileInput.value = '';
                        return;
                    }

                    if (file.size > 5 * 1024 * 1024) {
                        alert('Ukuran file terlalu besar! Maksimal 5MB.');
                        fileInput.value = '';
                        return;
                    }

                    const reader = new FileReader();
                    reader.onload = function (e) {
                        uploadPreview.innerHTML = `<img src="${e.target.result}" class="current-image" alt="Preview">`;
                    };
                    reader.readAsDataURL(file);
                }
            });

            ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
                uploadPreview.addEventListener(eventName, preventDefaults, false);
            });

            ['dragenter', 'dragover'].forEach(eventName => {
                uploadPreview.addEventListener(eventName, () => {
                    uploadPreview.classList.add('drag-over');
                }, false);
            });

            ['dragleave', 'drop'].forEach(eventName => {
                uploadPreview.addEventListener(eventName, () => {
                    uploadPreview.classList.remove('drag-over');
                }, false);
            });

            uploadPreview.addEventListener('drop', function (e) {
                const files = e.dataTransfer.files;
                if (files.length > 0) {
                    fileInput.files = files;
                    fileInput.dispatchEvent(new Event('change'));
                }
            });
        }

        const additionalImagesInput = document.getElementById('additional_images');
        const additionalPreviewContainer = document.getElementById('additionalImagesPreview');
        const additionalUploadArea = document.getElementById('additionalUploadArea');
        
        let filesArray = [];

        function removePreviewImage(index) {
            filesArray.splice(index, 1);
            updateFileInput();
            displayPreviewImages();
        }

        function updateFileInput() {
            const dt = new DataTransfer();
            filesArray.forEach(file => dt.items.add(file));
            additionalImagesInput.files = dt.files;
        }

        function handleMultipleFiles(files) {
            if (!additionalPreviewContainer) return;
            filesArray = []; // Reset array

            for (let i = 0; i < files.length; i++) {
                const file = files[i];
                const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
                
                if (!allowedTypes.includes(file.type)) {
                    alert(`File ${file.name} tidak valid! Gunakan JPG, PNG, GIF, atau WebP.`);
                    continue;
                }

                if (file.size > 5 * 1024 * 1024) {
                    alert(`File ${file.name} terlalu besar! Maksimal 5MB.`);
                    continue;
                }

                filesArray.push(file);
            }

            // Update file input dengan DataTransfer
            updateFileInput();
            displayPreviewImages();
        }

        function displayPreviewImages() {
            if (!additionalPreviewContainer) return;
            additionalPreviewContainer.innerHTML = '';

            filesArray.forEach((file, index) => {
                const reader = new FileReader();
                reader.onload = function (e) {
                    const imgDiv = document.createElement('div');
                    imgDiv.className = 'additional-image-item';
                    imgDiv.style.position = 'relative';
                    imgDiv.innerHTML = `
                        <img src="${e.target.result}" alt="Preview ${index + 1}">
                        <button type="button" class="delete-image-btn" onclick="removePreviewImage(${index})">
                            <i class="fas fa-times"></i>
                        </button>
                    `;
                    additionalPreviewContainer.appendChild(imgDiv);
                };
                reader.readAsDataURL(file);
            });
        }

        window.removePreviewImage = removePreviewImage;

        if (additionalUploadArea && additionalImagesInput) {
            ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
                additionalUploadArea.addEventListener(eventName, preventDefaults, false);
            });

            ['dragenter', 'dragover'].forEach(eventName => {
                additionalUploadArea.addEventListener(eventName, () => {
                    additionalUploadArea.classList.add('drag-over');
                }, false);
            });

            ['dragleave', 'drop'].forEach(eventName => {
                additionalUploadArea.addEventListener(eventName, () => {
                    additionalUploadArea.classList.remove('drag-over');
                }, false);
            });

            additionalUploadArea.addEventListener('drop', function (e) {
                const files = e.dataTransfer.files;
                if (files.length > 0) {
                    handleMultipleFiles(files);
                }
            });

            additionalImagesInput.addEventListener('change', function (e) {
                const files = e.target.files;
                if (files.length > 0) {
                    handleMultipleFiles(files);
                }
            });
        }

        document.addEventListener('DOMContentLoaded', function () {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    const bsAlert = new bootstrap.Alert(alert);
                    bsAlert.close();
                }, 5000);
            });
        });

        const editForm = document.getElementById('editForm');
        if (editForm) {
            editForm.addEventListener('submit', function (e) {
                const purchasePrice = parseFloat(document.getElementById('purchase_price').value);
                const sellingPrice = parseFloat(document.getElementById('selling_price').value);

                if (sellingPrice < purchasePrice) {
                    if (!confirm('Harga jual lebih rendah dari harga beli. Lanjutkan?')) {
                        e.preventDefault();
                    }
                }
            });
        }
    </script>
</body>

</html>

<?php ob_end_flush(); ?>