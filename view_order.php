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

// Get order ID from URL
$order_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($order_id === 0) {
    header('Location: sales_orders.php');
    exit();
}

// Handle AJAX add item request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_item') {
    header('Content-Type: application/json');
    
    $product_id = isset($_POST['product_id']) ? intval($_POST['product_id']) : 0;
    $quantity = isset($_POST['quantity']) ? intval($_POST['quantity']) : 0;
    
    if ($product_id === 0 || $quantity === 0) {
        echo json_encode(['success' => false, 'message' => 'Data tidak valid']);
        exit();
    }
    
    try {
        $pdo->beginTransaction();
        
        // Check if product already exists in this order
        $stmtCheck = $pdo->prepare("SELECT id, quantity FROM sales_order_items WHERE sales_order_id = ? AND product_id = ?");
        $stmtCheck->execute([$order_id, $product_id]);
        $existingItem = $stmtCheck->fetch(PDO::FETCH_ASSOC);
        
        if ($existingItem) {
            echo json_encode(['success' => false, 'message' => 'Produk sudah ada dalam order ini!']);
            $pdo->rollBack();
            exit();
        }
        
        // Get product info
        $stmtProduct = $pdo->prepare("SELECT selling_price, stock_available FROM products WHERE id = ?");
        $stmtProduct->execute([$product_id]);
        $product = $stmtProduct->fetch(PDO::FETCH_ASSOC);
        
        if (!$product) {
            echo json_encode(['success' => false, 'message' => 'Produk tidak ditemukan']);
            $pdo->rollBack();
            exit();
        }
        
        // Check if order status is 'selesai'
        $stmtOrderStatus = $pdo->prepare("SELECT status FROM sales_orders WHERE id = ?");
        $stmtOrderStatus->execute([$order_id]);
        $orderStatus = $stmtOrderStatus->fetch(PDO::FETCH_ASSOC);
        
        // If order status is 'selesai', check stock
        if ($orderStatus && $orderStatus['status'] === 'selesai') {
            if ($quantity > $product['stock_available']) {
                echo json_encode(['success' => false, 'message' => 'Stok tidak mencukupi! Tersedia: ' . $product['stock_available']]);
                $pdo->rollBack();
                exit();
            }
        }
        
        // Insert new item
        $stmtInsert = $pdo->prepare("INSERT INTO sales_order_items (sales_order_id, product_id, quantity) VALUES (?, ?, ?)");
        $stmtInsert->execute([$order_id, $product_id, $quantity]);
        
        // If order status is 'selesai', reduce stock
        if ($orderStatus && $orderStatus['status'] === 'selesai') {
            $stmtUpdateStock = $pdo->prepare("
                UPDATE products 
                SET stock_available = stock_available - ?,
                    units_sold = units_sold + ?
                WHERE id = ?
            ");
            $stmtUpdateStock->execute([$quantity, $quantity, $product_id]);
        }
        
        // Update total amount in sales_orders
        $stmtUpdateTotal = $pdo->prepare("
            UPDATE sales_orders 
            SET total_amount = (
                SELECT SUM(p.selling_price * soi.quantity) 
                FROM sales_order_items soi 
                JOIN products p ON soi.product_id = p.id 
                WHERE soi.sales_order_id = ?
            )
            WHERE id = ?
        ");
        $stmtUpdateTotal->execute([$order_id, $order_id]);
        
        $pdo->commit();
        
        echo json_encode(['success' => true, 'message' => 'Item berhasil ditambahkan']);
        exit();
        
    } catch (PDOException $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Gagal menambahkan item: ' . $e->getMessage()]);
        exit();
    }
}

// Handle AJAX delete item request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_item') {
    header('Content-Type: application/json');
    
    $item_id = isset($_POST['item_id']) ? intval($_POST['item_id']) : 0;
    
    if ($item_id === 0) {
        echo json_encode(['success' => false, 'message' => 'ID item tidak valid']);
        exit();
    }
    
    try {
        $pdo->beginTransaction();
        
        // Check if this is the last item
        $stmtCount = $pdo->prepare("SELECT COUNT(*) as count FROM sales_order_items WHERE sales_order_id = ?");
        $stmtCount->execute([$order_id]);
        $count = $stmtCount->fetch(PDO::FETCH_ASSOC)['count'];
        
        if ($count <= 1) {
            echo json_encode(['success' => false, 'message' => 'Tidak dapat menghapus item terakhir! Order harus memiliki minimal 1 produk.']);
            $pdo->rollBack();
            exit();
        }
        
        // Get item details and order status before deleting
        $stmtItem = $pdo->prepare("
            SELECT soi.product_id, soi.quantity, so.status 
            FROM sales_order_items soi
            JOIN sales_orders so ON soi.sales_order_id = so.id
            WHERE soi.id = ? AND soi.sales_order_id = ?
        ");
        $stmtItem->execute([$item_id, $order_id]);
        $itemData = $stmtItem->fetch(PDO::FETCH_ASSOC);
        
        // If order status is 'selesai', return stock
        if ($itemData && $itemData['status'] === 'selesai') {
            $stmtUpdateStock = $pdo->prepare("
                UPDATE products 
                SET stock_available = stock_available + ?,
                    units_sold = units_sold - ?
                WHERE id = ?
            ");
            $stmtUpdateStock->execute([$itemData['quantity'], $itemData['quantity'], $itemData['product_id']]);
        }
        
        // Delete the item
        $stmtDelete = $pdo->prepare("DELETE FROM sales_order_items WHERE id = ? AND sales_order_id = ?");
        $stmtDelete->execute([$item_id, $order_id]);
        
        // Update total amount
        $stmtUpdateTotal = $pdo->prepare("
            UPDATE sales_orders 
            SET total_amount = (
                SELECT SUM(p.selling_price * soi.quantity) 
                FROM sales_order_items soi 
                JOIN products p ON soi.product_id = p.id 
                WHERE soi.sales_order_id = ?
            )
            WHERE id = ?
        ");
        $stmtUpdateTotal->execute([$order_id, $order_id]);
        
        $pdo->commit();
        
        echo json_encode(['success' => true, 'message' => 'Item berhasil dihapus']);
        exit();
        
    } catch (PDOException $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Gagal menghapus item: ' . $e->getMessage()]);
        exit();
    }
}

// Handle AJAX update item request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_item') {
    header('Content-Type: application/json');
    
    $item_id = isset($_POST['item_id']) ? intval($_POST['item_id']) : 0;
    $quantity = isset($_POST['quantity']) ? intval($_POST['quantity']) : 0;
    
    if ($item_id === 0 || $quantity === 0) {
        echo json_encode(['success' => false, 'message' => 'Data tidak valid']);
        exit();
    }
    
    try {
        $pdo->beginTransaction();
        
        // Get current quantity, product info and order status
        $stmtCurrent = $pdo->prepare("
            SELECT soi.quantity, soi.product_id, so.status, p.stock_available 
            FROM sales_order_items soi
            JOIN sales_orders so ON soi.sales_order_id = so.id
            JOIN products p ON soi.product_id = p.id
            WHERE soi.id = ? AND soi.sales_order_id = ?
        ");
        $stmtCurrent->execute([$item_id, $order_id]);
        $currentData = $stmtCurrent->fetch(PDO::FETCH_ASSOC);
        
        if (!$currentData) {
            echo json_encode(['success' => false, 'message' => 'Item tidak ditemukan']);
            $pdo->rollBack();
            exit();
        }
        
        $oldQuantity = $currentData['quantity'];
        $quantityDiff = $quantity - $oldQuantity;
        
        // If order status is 'selesai', adjust stock
        if ($currentData['status'] === 'selesai' && $quantityDiff != 0) {
            // Check if stock is sufficient for increase
            if ($quantityDiff > 0 && $quantityDiff > $currentData['stock_available']) {
                echo json_encode(['success' => false, 'message' => 'Stok tidak mencukupi! Tersedia: ' . $currentData['stock_available']]);
                $pdo->rollBack();
                exit();
            }
            
            $stmtUpdateStock = $pdo->prepare("
                UPDATE products 
                SET stock_available = stock_available - ?,
                    units_sold = units_sold + ?
                WHERE id = ?
            ");
            $stmtUpdateStock->execute([$quantityDiff, $quantityDiff, $currentData['product_id']]);
        }
        
        // Update quantity
        $stmtUpdate = $pdo->prepare("UPDATE sales_order_items SET quantity = ? WHERE id = ? AND sales_order_id = ?");
        $stmtUpdate->execute([$quantity, $item_id, $order_id]);
        
        // Update total amount
        $stmtUpdateTotal = $pdo->prepare("
            UPDATE sales_orders 
            SET total_amount = (
                SELECT SUM(p.selling_price * soi.quantity) 
                FROM sales_order_items soi 
                JOIN products p ON soi.product_id = p.id 
                WHERE soi.sales_order_id = ?
            )
            WHERE id = ?
        ");
        $stmtUpdateTotal->execute([$order_id, $order_id]);
        
        $pdo->commit();
        
        echo json_encode(['success' => true, 'message' => 'Item berhasil diupdate']);
        exit();
        
    } catch (PDOException $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Gagal update item: ' . $e->getMessage()]);
        exit();
    }
}

// Get order details with sales person info
$stmtOrder = $pdo->prepare("
    SELECT 
        so.id,
        so.customer_id,
        so.sales_id,
        so.order_date,
        so.total_amount,
        so.status,
        c.name as customer_name,
        c.email as customer_email,
        u.name as sales_name,
        u.email as sales_email
    FROM sales_orders so
    LEFT JOIN customers c ON so.customer_id = c.id
    LEFT JOIN users u ON so.sales_id = u.id AND u.role = 'sales'
    WHERE so.id = ?
");
$stmtOrder->execute([$order_id]);
$order = $stmtOrder->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    header('Location: sales_orders.php');
    exit();
}

// Get order items - harga diambil langsung dari tabel products
$stmtItems = $pdo->prepare("
    SELECT 
        soi.id,
        soi.product_id,
        soi.quantity,
        p.product_name,
        p.selling_price as unit_price,
        p.stock_available,
        (p.selling_price * soi.quantity) as subtotal
    FROM sales_order_items soi
    LEFT JOIN products p ON soi.product_id = p.id
    WHERE soi.sales_order_id = ?
");
$stmtItems->execute([$order_id]);
$orderItems = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

// Hitung total quantity dan total amount
$totalQuantity = 0;
$calculatedTotal = 0;
$orderItemCount = count($orderItems);
foreach ($orderItems as $item) {
    $totalQuantity += $item['quantity'];
    $calculatedTotal += $item['subtotal'];
}

// Cek apakah stok mencukupi untuk semua produk
$stockSufficient = true;
$stockWarnings = [];
foreach ($orderItems as $item) {
    if ($item['quantity'] > $item['stock_available']) {
        $stockSufficient = false;
        $stockWarnings[] = "{$item['product_name']}: Dibutuhkan {$item['quantity']}, Tersedia {$item['stock_available']}";
    }
}

// Ambil daftar products untuk dropdown
$stmtProducts = $pdo->query("SELECT id, product_name, selling_price, stock_available FROM products ORDER BY product_name ASC");
$products = $stmtProducts->fetchAll(PDO::FETCH_ASSOC);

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
    <title>Order Detail #<?php echo $order['id']; ?> - Zephyr Botanica</title>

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

        /* Order Detail Card */
        .order-detail-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            padding: 2rem;
            margin-bottom: 2rem;
        }

        .order-total {
            font-size: 2rem;
            font-weight: 700;
            color: #212529;
            margin-bottom: 2rem;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 0;
            border-bottom: 1px solid #e9ecef;
        }

        .detail-row:last-child {
            border-bottom: none;
        }

        .detail-label {
            font-size: 14px;
            color: #6c757d;
            font-weight: 500;
        }

        .detail-value {
            font-size: 14px;
            color: #212529;
            font-weight: 500;
            text-align: right;
        }

        .detail-value a {
            color: #0d6efd;
            text-decoration: none;
        }

        .detail-value a:hover {
            text-decoration: underline;
        }

        /* Status Badge */
        .status-badge {
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            text-transform: capitalize;
            letter-spacing: 0.3px;
            display: inline-block;
        }

        .status-confirmed {
            background: #d1e7dd;
            color: #0a3622;
        }

        .status-pending, .status-menunggu {
            background: #fff3cd;
            color: #856404;
        }

        .status-shipped, .status-dikirim {
            background: #cfe2ff;
            color: #084298;
        }

        .status-selesai, .status-completed {
            background: #d4edda;
            color: #155724;
        }

        .status-dibatalkan, .status-cancelled {
            background: #f8d7da;
            color: #721c24;
        }

        /* Products Table */
        .products-table {
            width: 100%;
            margin-top: 2rem;
        }

        .products-table table {
            width: 100%;
            border-collapse: collapse;
        }

        .products-table th {
            background: #f8f9fa;
            padding: 12px;
            text-align: left;
            font-weight: 600;
            font-size: 14px;
            color: #495057;
            border-bottom: 2px solid #dee2e6;
        }

        .products-table td {
            padding: 12px;
            border-bottom: 1px solid #e9ecef;
            font-size: 14px;
        }

        .products-table tr:last-child td {
            border-bottom: none;
        }

        .stock-warning-badge {
            background: #f8d7da;
            color: #721c24;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            margin-left: 8px;
        }

        .stock-ok-badge {
            background: #d4edda;
            color: #155724;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            margin-left: 8px;
        }

        /* Related Orders Card */
        .related-orders-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            overflow: hidden;
            margin-bottom: 2rem;
        }

        .related-orders-header {
            padding: 1.5rem 2rem;
            border-bottom: 1px solid #e9ecef;
        }

        .related-orders-header h5 {
            font-size: 16px;
            font-weight: 600;
            color: #212529;
        }

        .related-orders-body {
            padding: 1.5rem 2rem;
        }

        .search-add-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            gap: 1rem;
        }

        .search-box {
            position: relative;
            flex: 1;
            max-width: 400px;
        }

        .search-icon {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #6c757d;
            font-size: 14px;
        }

        .search-input {
            width: 100%;
            padding: 0.625rem 0.875rem 0.625rem 2.5rem;
            border: 1px solid #dee2e6;
            border-radius: 6px;
            font-size: 14px;
            transition: all 0.2s ease;
        }

        .search-input:focus {
            outline: none;
            border-color: #0d6efd;
            box-shadow: 0 0 0 0.2rem rgba(13, 110, 253, 0.15);
        }

        .btn-add-item {
            background: #000000;
            color: white;
            border: none;
            padding: 0.625rem 1.25rem;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s ease;
            white-space: nowrap;
        }

        .btn-add-item:hover {
            background: #333333;
            transform: translateY(-1px);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
        }

        .orders-table {
            width: 100%;
            border-collapse: collapse;
        }

        .orders-table thead th {
            text-align: left;
            padding: 0.75rem 1rem;
            font-size: 13px;
            font-weight: 600;
            color: #6c757d;
            border-bottom: 2px solid #e9ecef;
            background: #f8f9fa;
        }

        .orders-table tbody td {
            padding: 1rem;
            font-size: 14px;
            color: #212529;
            border-bottom: 1px solid #e9ecef;
        }

        .orders-table tbody tr:hover {
            background: #f8f9fa;
        }

        .orders-table tbody tr:last-child td {
            border-bottom: none;
        }

        .empty-state {
            background: white !important;
        }

        .empty-state-content {
            text-align: center;
            padding: 3rem 1rem;
        }

        .empty-state-content i {
            font-size: 3rem;
            color: #dee2e6;
            margin-bottom: 1rem;
        }

        .empty-state-content p {
            color: #6c757d;
            font-size: 14px;
            margin: 0;
        }

        .action-btns {
            display: flex;
            gap: 8px;
        }

        .btn-edit-item,
        .btn-delete-item {
            padding: 0.375rem 0.75rem;
            border-radius: 4px;
            font-size: 12px;
            cursor: pointer;
            transition: all 0.2s ease;
            border: none;
        }

        .btn-edit-item {
            background: #000000;
            color: white;
        }

        .btn-edit-item:hover {
            background: #333333;
        }

        .btn-delete-item {
            background: transparent;
            color: #6c757d;
            border: 1px solid #dee2e6;
        }

        .btn-delete-item:hover {
            background: #dbdbdbff;
            color: #000;
        }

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

            .order-total {
                font-size: 1.5rem;
            }

            .order-detail-card {
                padding: 1.5rem;
            }

            .products-table {
                overflow-x: auto;
            }

            .search-add-container {
                flex-direction: column;
                align-items: stretch;
            }

            .search-box {
                max-width: 100%;
            }

            .btn-add-item {
                width: 100%;
            }

            .related-orders-body {
                padding: 1rem;
            }

            .orders-table {
                font-size: 12px;
            }

            .orders-table thead th,
            .orders-table tbody td {
                padding: 0.75rem 0.5rem;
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

        .order-detail-card {
            animation: fadeIn 0.5s ease;
        }

        .alert {
            animation: fadeIn 0.3s ease;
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
                <a href="sales_orders.php" class="nav-link active">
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

        <div class="container-fluid py-4 px-3 px-md-4">
            <!-- Back Button -->
            <a href="sales_orders.php" class="back-button">
                <i class="fas fa-arrow-left"></i>
                Kembali ke Penjualan
            </a>

            <?php if (!$stockSufficient && $order['status'] !== 'selesai'): ?>
                <div class="alert alert-warning alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <strong>Peringatan Stok:</strong> Beberapa produk tidak memiliki stok yang cukup!
                    <ul class="mb-0 mt-2">
                        <?php foreach ($stockWarnings as $warning): ?>
                            <li><?php echo htmlspecialchars($warning); ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Order Detail Card -->
            <div class="order-detail-card">
                <!-- Order Total -->
                <div class="order-total">
                    Rp <?php echo number_format($calculatedTotal, 0, ',', '.'); ?>
                </div>

                <!-- Pelanggan -->
                <div class="detail-row">
                    <div class="detail-label">Pelanggan</div>
                    <div class="detail-value">
                        <a href="mailto:<?php echo htmlspecialchars($order['customer_email']); ?>">
                            <?php echo htmlspecialchars($order['customer_email']); ?>
                        </a>
                    </div>
                </div>

                <!-- Jumlah Pesanan -->
                <div class="detail-row">
                    <div class="detail-label">Jumlah Pesanan</div>
                    <div class="detail-value"><?php echo $totalQuantity; ?> unit</div>
                </div>

                <!-- Daftar Produk Dipesan -->
                <div class="detail-row">
                    <div class="detail-label">Produk Dipesan</div>
                    <div class="detail-value">
                        <?php 
                        if (!empty($orderItems)) {
                            $itemNames = array_column($orderItems, 'product_name');
                            echo htmlspecialchars(implode(', ', $itemNames));
                        } else {
                            echo '<span class="text-muted">Tidak ada produk</span>';
                        }
                        ?>
                    </div>
                </div>

                <!-- Sales -->
                <div class="detail-row">
                    <div class="detail-label">Penanggung Jawab (Sales)</div>
                    <div class="detail-value">
                        <?php 
                        if (!empty($order['sales_name'])) {
                            echo htmlspecialchars($order['sales_name']);
                        } else {
                            echo '<span class="text-muted">Belum ditentukan</span>';
                        }
                        ?>
                    </div>
                </div>

                <!-- Status -->
                <div class="detail-row">
                    <div class="detail-label">Status</div>
                    <div class="detail-value">
                        <span class="status-badge status-<?php echo strtolower(str_replace(' ', '-', $order['status'])); ?>">
                            <?php echo ucfirst($order['status']); ?>
                        </span>
                    </div>
                </div>

                <!-- Tanggal Pesanan -->
                <div class="detail-row">
                    <div class="detail-label">Tanggal Pesanan</div>
                    <div class="detail-value">
                        <?php echo date('d/m/Y, H:i', strtotime($order['order_date'])); ?>
                    </div>
                </div>

                <!-- Products Table -->
                <div class="products-table">
                    <h6 class="fw-bold mb-3">Detail Produk:</h6>
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Produk</th>
                                <th class="text-center">Kuantitas</th>
                                <th class="text-end">Harga Satuan</th>
                                <th class="text-end">Subtotal</th>
                                <th class="text-center">Status Stok</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orderItems as $item): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                                    <td class="text-center"><?php echo $item['quantity']; ?></td>
                                    <td class="text-end">Rp <?php echo number_format($item['unit_price'], 0, ',', '.'); ?></td>
                                    <td class="text-end fw-bold">Rp <?php echo number_format($item['subtotal'], 0, ',', '.'); ?></td>
                                    <td class="text-center">
                                        <?php if ($item['quantity'] <= $item['stock_available']): ?>
                                            <span class="stock-ok-badge">
                                                <i class="fas fa-check-circle"></i> Stok: <?php echo $item['stock_available']; ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="stock-warning-badge">
                                                <i class="fas fa-exclamation-triangle"></i> Kurang: <?php echo ($item['quantity'] - $item['stock_available']); ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Item Order Penjualan Card -->
            <div class="related-orders-card">
                <div class="related-orders-header">
                    <div class="d-flex align-items-center">
                        <i class="fas fa-shopping-cart me-2" style="color: #6c757d;"></i>
                        <h5 class="mb-0">Item Order Penjualan</h5>
                    </div>
                </div>

                <div class="related-orders-body">
                    <div class="search-add-container">
                        <div class="search-box">
                            <i class="fas fa-search search-icon"></i>
                            <input type="text" class="search-input" id="searchOrderItems" placeholder="Cari produk...">
                        </div>
                        <button class="btn-add-item" data-bs-toggle="modal" data-bs-target="#addItemModal">
                            <i class="fas fa-plus me-2"></i>Tambah Item
                        </button>
                    </div>

                    <div class="table-responsive">
                        <table class="orders-table">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Produk</th>
                                    <th>Harga Satuan</th>
                                    <th>Kuantitas</th>
                                    <th>Subtotal</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="orderItemsTableBody">
                                <?php if (!empty($orderItems)): ?>
                                    <?php $no = 1; ?>
                                    <?php foreach ($orderItems as $item): ?>
                                        <tr data-item-id="<?php echo $item['id']; ?>">
                                            <td><?php echo $no++; ?></td>
                                            <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                                            <td>Rp <?php echo number_format($item['unit_price'], 0, ',', '.'); ?></td>
                                            <td><?php echo $item['quantity']; ?></td>
                                            <td class="fw-bold">Rp <?php echo number_format($item['subtotal'], 0, ',', '.'); ?></td>
                                            <td>
                                                <div class="action-btns">
                                                    <button class="btn-edit-item" onclick="editItem(<?php echo $item['id']; ?>, <?php echo $item['quantity']; ?>, '<?php echo htmlspecialchars($item['product_name'], ENT_QUOTES); ?>')">
                                                        <i class="fas fa-edit"></i> Edit
                                                    </button>
                                                    <button class="btn-delete-item" onclick="deleteItem(<?php echo $item['id']; ?>)">
                                                        <i class="fas fa-trash"></i> Hapus
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr class="empty-state">
                                        <td colspan="7">
                                            <div class="empty-state-content">
                                                <i class="fas fa-inbox"></i>
                                                <p>Tidak ada item dalam order ini.</p>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Add Item -->
    <div class="modal fade" id="addItemModal" tabindex="-1" aria-labelledby="addItemModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="addItemModalLabel">Tambah Item Order</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="addProductSelect" class="form-label">
                            Produk <span class="text-danger">*</span>
                        </label>
                        <select class="form-select" id="addProductSelect" required>
                            <option value="">Pilih produk...</option>
                            <?php foreach ($products as $product): ?>
                                <option value="<?php echo $product['id']; ?>" data-stock="<?php echo $product['stock_available']; ?>">
                                    <?php echo htmlspecialchars($product['product_name']); ?> 
                                    (Rp <?php echo number_format($product['selling_price'], 0, ',', '.'); ?>) - Stok: <?php echo $product['stock_available']; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="addQuantity" class="form-label">
                            Kuantitas <span class="text-danger">*</span>
                        </label>
                        <input type="number" class="form-control" id="addQuantity" value="1" min="1" required>
                        <small class="text-muted" id="stockInfo"></small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-dark" onclick="addItem()">Tambah Item</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Edit Item -->
    <div class="modal fade" id="editItemModal" tabindex="-1" aria-labelledby="editItemModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editItemModalLabel">Edit Item Order</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="editItemId">
                    
                    <div class="mb-3">
                        <label class="form-label">Produk</label>
                        <input type="text" class="form-control" id="editProductName" readonly>
                    </div>

                    <div class="mb-3">
                        <label for="editQuantity" class="form-label">
                            Kuantitas <span class="text-danger">*</span>
                        </label>
                        <input type="number" class="form-control" id="editQuantity" min="1" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-dark" onclick="updateItem()">Perbarui Item</button>
                </div>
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
        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.getElementById('searchOrderItems');
            const tableBody = document.getElementById('orderItemsTableBody');
            
            if (searchInput) {
                searchInput.addEventListener('input', function() {
                    const searchTerm = this.value.toLowerCase();
                    const rows = tableBody.querySelectorAll('tr:not(.empty-state)');
                    let visibleCount = 0;
                    
                    rows.forEach(row => {
                        const text = row.textContent.toLowerCase();
                        if (text.includes(searchTerm)) {
                            row.style.display = '';
                            visibleCount++;
                        } else {
                            row.style.display = 'none';
                        }
                    });
                    
                    const emptyState = tableBody.querySelector('.empty-state');
                    if (emptyState) {
                        emptyState.style.display = visibleCount === 0 ? '' : 'none';
                    }
                });
            }
            
            updateAddProductOptions();
            
            // Update stock info when product is selected
            const productSelect = document.getElementById('addProductSelect');
            if (productSelect) {
                productSelect.addEventListener('change', function() {
                    const selectedOption = this.options[this.selectedIndex];
                    const stock = selectedOption.getAttribute('data-stock');
                    const stockInfo = document.getElementById('stockInfo');
                    
                    if (stock) {
                        stockInfo.textContent = `Stok tersedia: ${stock} unit`;
                        stockInfo.style.color = stock > 0 ? '#198754' : '#dc3545';
                    } else {
                        stockInfo.textContent = '';
                    }
                });
            }
        });

        function updateAddProductOptions() {
            const existingProducts = [];
            document.querySelectorAll('#orderItemsTableBody tr:not(.empty-state)').forEach(row => {
                const cells = row.querySelectorAll('td');
                if (cells.length > 1) {
                    existingProducts.push(cells[1].textContent.trim());
                }
            });
            
            const selectElement = document.getElementById('addProductSelect');
            if (selectElement) {
                const options = selectElement.querySelectorAll('option');
                options.forEach(option => {
                    if (option.value === '') return;
                    
                    const optionText = option.textContent.trim();
                    const productName = optionText.split('(')[0].trim();
                    
                    if (existingProducts.includes(productName)) {
                        option.disabled = true;
                        option.style.color = '#ccc';
                        if (!option.textContent.includes('(Sudah ditambahkan)')) {
                            option.textContent = optionText + ' (Sudah ditambahkan)';
                        }
                    }
                });
            }
        }

        // Reset modal when closed
        document.getElementById('addItemModal')?.addEventListener('hidden.bs.modal', function () {
            document.getElementById('addProductSelect').value = '';
            document.getElementById('addQuantity').value = '1';
            document.getElementById('stockInfo').textContent = '';
        });

        document.getElementById('editItemModal')?.addEventListener('hidden.bs.modal', function () {
            document.getElementById('editItemId').value = '';
            document.getElementById('editProductName').value = '';
            document.getElementById('editQuantity').value = '';
        });

        function addItem() {
            const productId = document.getElementById('addProductSelect').value;
            const quantity = document.getElementById('addQuantity').value;
            
            if (!productId || !quantity || quantity < 1) {
                showErrorNotification('Mohon lengkapi semua field');
                return;
            }
            
            const loadingOverlay = document.getElementById('loadingOverlay');
            loadingOverlay.classList.add('show');
            
            fetch(window.location.href, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=add_item&product_id=${productId}&quantity=${quantity}`
            })
            .then(response => response.json())
            .then(data => {
                loadingOverlay.classList.remove('show');
                
                if (data.success) {
                    showSuccessNotification(data.message);
                    setTimeout(() => {
                        location.reload();
                    }, 1000);
                } else {
                    showErrorNotification(data.message);
                }
            })
            .catch(error => {
                loadingOverlay.classList.remove('show');
                showErrorNotification('Terjadi kesalahan: ' + error.message);
            });
        }

        function editItem(itemId, quantity, productName) {
            document.getElementById('editItemId').value = itemId;
            document.getElementById('editProductName').value = productName;
            document.getElementById('editQuantity').value = quantity;
            
            const editModal = new bootstrap.Modal(document.getElementById('editItemModal'));
            editModal.show();
        }

        function updateItem() {
            const itemId = document.getElementById('editItemId').value;
            const quantity = document.getElementById('editQuantity').value;
            
            if (!quantity || quantity < 1) {
                showErrorNotification('Kuantitas harus minimal 1');
                return;
            }
            
            const loadingOverlay = document.getElementById('loadingOverlay');
            loadingOverlay.classList.add('show');
            
            fetch(window.location.href, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=update_item&item_id=${itemId}&quantity=${quantity}`
            })
            .then(response => response.json())
            .then(data => {
                loadingOverlay.classList.remove('show');
                
                if (data.success) {
                    showSuccessNotification(data.message);
                    setTimeout(() => {
                        location.reload();
                    }, 1000);
                } else {
                    showErrorNotification(data.message);
                }
            })
            .catch(error => {
                loadingOverlay.classList.remove('show');
                showErrorNotification('Terjadi kesalahan: ' + error.message);
            });
        }

        function deleteItem(itemId) {
            if (!confirm('Apakah Anda yakin ingin menghapus item ini dari order?')) {
                return;
            }
            
            const loadingOverlay = document.getElementById('loadingOverlay');
            loadingOverlay.classList.add('show');
            
            fetch(window.location.href, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=delete_item&item_id=${itemId}`
            })
            .then(response => response.json())
            .then(data => {
                loadingOverlay.classList.remove('show');
                
                if (data.success) {
                    showSuccessNotification(data.message);
                    setTimeout(() => {
                        location.reload();
                    }, 1000);
                } else {
                    showErrorNotification(data.message);
                }
            })
            .catch(error => {
                loadingOverlay.classList.remove('show');
                showErrorNotification('Terjadi kesalahan: ' + error.message);
            });
        }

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