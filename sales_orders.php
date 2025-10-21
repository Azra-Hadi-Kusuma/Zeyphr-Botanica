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

// Handle AJAX delete request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_order') {
    header('Content-Type: application/json');
    
    $order_id = isset($_POST['order_id']) ? intval($_POST['order_id']) : 0;
    
    if ($order_id === 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid order ID']);
        exit();
    }
    
    try {
        $pdo->beginTransaction();
        
        // Get order status before deletion
        $stmtOrderStatus = $pdo->prepare("SELECT status FROM sales_orders WHERE id = ?");
        $stmtOrderStatus->execute([$order_id]);
        $orderStatus = $stmtOrderStatus->fetch(PDO::FETCH_ASSOC);
        
        // If status is 'selesai', return stock before deletion
        if ($orderStatus && $orderStatus['status'] === 'selesai') {
            $stmtItems = $pdo->prepare("SELECT product_id, quantity FROM sales_order_items WHERE sales_order_id = ?");
            $stmtItems->execute([$order_id]);
            $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($items as $item) {
                $stmtUpdateStock = $pdo->prepare("
                    UPDATE products 
                    SET stock_available = stock_available + ?,
                        units_sold = units_sold - ?
                    WHERE id = ?
                ");
                $stmtUpdateStock->execute([$item['quantity'], $item['quantity'], $item['product_id']]);
            }
        }
        
        // Delete order items first (foreign key constraint)
        $stmtDeleteItems = $pdo->prepare("DELETE FROM sales_order_items WHERE sales_order_id = ?");
        $stmtDeleteItems->execute([$order_id]);
        
        // Delete the order
        $stmtDeleteOrder = $pdo->prepare("DELETE FROM sales_orders WHERE id = ?");
        $stmtDeleteOrder->execute([$order_id]);
        
        $pdo->commit();
        
        echo json_encode(['success' => true, 'message' => 'Order berhasil dihapus']);
        exit();
        
    } catch (PDOException $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Gagal menghapus order: ' . $e->getMessage()]);
        exit();
    }
}

// Handle status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_order'])) {
    $order_id = intval($_POST['order_id']);
    $customer_id = intval($_POST['customer_id']);
    $sales_id = intval($_POST['sales_id']);
    $new_status = $_POST['status'];
    $product_ids = $_POST['product_id'] ?? [];
    $quantities = $_POST['quantity'] ?? [];
    
    try {
        $pdo->beginTransaction();
        
        // Get old order status and items
        $stmtOldOrder = $pdo->prepare("SELECT status FROM sales_orders WHERE id = ?");
        $stmtOldOrder->execute([$order_id]);
        $oldOrder = $stmtOldOrder->fetch(PDO::FETCH_ASSOC);
        $old_status = $oldOrder['status'];
        
        // Get old order items
        $stmtOldItems = $pdo->prepare("SELECT product_id, quantity FROM sales_order_items WHERE sales_order_id = ?");
        $stmtOldItems->execute([$order_id]);
        $oldItems = $stmtOldItems->fetchAll(PDO::FETCH_ASSOC);
        
        // If old status was 'selesai', return the stock
        if ($old_status === 'selesai') {
            foreach ($oldItems as $item) {
                $stmtReturnStock = $pdo->prepare("
                    UPDATE products 
                    SET stock_available = stock_available + ?,
                        units_sold = units_sold - ?
                    WHERE id = ?
                ");
                $stmtReturnStock->execute([$item['quantity'], $item['quantity'], $item['product_id']]);
            }
        }
        
        // Update sales_orders table
        $stmtUpdate = $pdo->prepare("
            UPDATE sales_orders 
            SET customer_id = ?, sales_id = ?, status = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        $stmtUpdate->execute([$customer_id, $sales_id, $new_status, $order_id]);
        
        // Delete existing order items
        $stmtDelete = $pdo->prepare("DELETE FROM sales_order_items WHERE sales_order_id = ?");
        $stmtDelete->execute([$order_id]);
        
        // Insert new order items and calculate total
        $total_amount = 0;
        $stmtInsertItem = $pdo->prepare("
            INSERT INTO sales_order_items (sales_order_id, product_id, quantity) 
            VALUES (?, ?, ?)
        ");
        
        $newItems = [];
        foreach ($product_ids as $index => $product_id) {
            if (!empty($product_id) && !empty($quantities[$index]) && $quantities[$index] > 0) {
                $product_id = intval($product_id);
                $quantity = intval($quantities[$index]);
                
                // Get product info
                $stmtProduct = $pdo->prepare("SELECT selling_price, stock_available FROM products WHERE id = ?");
                $stmtProduct->execute([$product_id]);
                $product = $stmtProduct->fetch(PDO::FETCH_ASSOC);
                
                if ($product) {
                    // If new status is 'selesai', check stock availability
                    if ($new_status === 'selesai') {
                        if ($quantity > $product['stock_available']) {
                            $pdo->rollBack();
                            $error_message = "Stok tidak mencukupi untuk produk dengan ID: $product_id. Tersedia: {$product['stock_available']}, Dibutuhkan: $quantity";
                            goto skip_commit;
                        }
                    }
                    
                    $stmtInsertItem->execute([$order_id, $product_id, $quantity]);
                    $total_amount += ($product['selling_price'] * $quantity);
                    
                    $newItems[] = [
                        'product_id' => $product_id,
                        'quantity' => $quantity
                    ];
                }
            }
        }
        
        // If new status is 'selesai', reduce stock and increase units_sold
        if ($new_status === 'selesai') {
            foreach ($newItems as $item) {
                $stmtReduceStock = $pdo->prepare("
                    UPDATE products 
                    SET stock_available = stock_available - ?,
                        units_sold = units_sold + ?
                    WHERE id = ?
                ");
                $stmtReduceStock->execute([$item['quantity'], $item['quantity'], $item['product_id']]);
            }
        }
        
        // Update total_amount
        $stmtUpdateTotal = $pdo->prepare("UPDATE sales_orders SET total_amount = ? WHERE id = ?");
        $stmtUpdateTotal->execute([$total_amount, $order_id]);
        
        $pdo->commit();
        
        // Reload page to show updated data
        header("Location: sales_orders.php?success=1");
        exit();
        
        skip_commit:
        // Label for goto when stock is insufficient
        
    } catch (PDOException $e) {
        $pdo->rollBack();
        $error_message = "Gagal update order: " . $e->getMessage();
    }
}

// Get sales orders data with customers and sales person
$stmtOrders = $pdo->prepare("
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
    ORDER BY so.order_date DESC
");
$stmtOrders->execute();
$salesOrders = $stmtOrders->fetchAll(PDO::FETCH_ASSOC);

// Ambil semua item sekaligus
$stmtItems = $pdo->query("
    SELECT soi.sales_order_id, p.product_name, soi.quantity
    FROM sales_order_items soi
    LEFT JOIN products p ON soi.product_id = p.id
");
$allItems = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

// Kelompokkan item berdasarkan order_id
$orderItems = [];
foreach ($allItems as $item) {
    $orderItems[$item['sales_order_id']][] = $item;
}

// Ambil daftar customers untuk dropdown
$stmtCustomers = $pdo->query("SELECT id, name, email FROM customers ORDER BY name ASC");
$customers = $stmtCustomers->fetchAll(PDO::FETCH_ASSOC);

// Ambil daftar sales persons untuk dropdown
$stmtSales = $pdo->query("SELECT id, name, email FROM users WHERE role = 'sales' ORDER BY name ASC");
$salesPersons = $stmtSales->fetchAll(PDO::FETCH_ASSOC);

// Ambil daftar products untuk dropdown
$stmtProducts = $pdo->query("SELECT id, product_name, selling_price, stock_available FROM products ORDER BY product_name ASC");
$products = $stmtProducts->fetchAll(PDO::FETCH_ASSOC);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_order'])) {
    $customer_id = intval($_POST['customer_id']);
    $sales_id = intval($_POST['sales_id']);
    
    try {
        // Insert new order
        $stmtInsert = $pdo->prepare("
            INSERT INTO sales_orders (customer_id, sales_id, order_date, total_amount, status, created_at)
            VALUES (?, ?, NOW(), 0, 'menunggu', NOW())
        ");
        $stmtInsert->execute([$customer_id, $sales_id]);
        
        // Get the newly created order ID
        $new_order_id = $pdo->lastInsertId();
        
        // Redirect to view_order.php
        header("Location: view_order.php?id=" . $new_order_id);
        exit();
    } catch (PDOException $e) {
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
    <title>Order Penjualan - Zephyr Botanica</title>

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
            cursor: pointer;
        }

        .order-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1) !important;
            border-color: #dee2e6;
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

        /* Order Action Buttons */
        .order-actions {
            display: flex;
            gap: 8px;
            justify-content: flex-end;
        }

        .btn-order-action {
            padding: 6px 12px;
            font-size: 13px;
            font-weight: 500;
            border-radius: 6px;
            border: none;
            cursor: pointer;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .btn-view {
            background: #0d6efd;
            color: white;
        }

        .btn-view:hover {
            background: #0b5ed7;
            color: white;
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

        /* Prevent card click when clicking action buttons */
        .btn-order-action {
            position: relative;
            z-index: 10;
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
            max-height: 70vh;
            overflow-y: auto;
        }

        .modal-footer {
            border-top: 1px solid #e9ecef;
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

        .product-item {
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 1rem;
            position: relative;
        }

        .product-item-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 0.75rem;
        }

        .product-item-title {
            font-size: 14px;
            font-weight: 600;
            color: #212529;
        }

        .btn-remove-product {
            background: transparent;
            border: none;
            color: #dc3545;
            font-size: 12px;
            cursor: pointer;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            transition: all 0.2s ease;
        }

        .btn-remove-product:hover {
            background: #f8d7da;
        }

        .btn-add-product {
            background: #f8f9fa;
            border: 1px dashed #dee2e6;
            color: #6c757d;
            padding: 0.625rem 1rem;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 500;
            width: 100%;
            cursor: pointer;
            transition: all 0.2s ease;
            margin-top: 0.5rem;
        }

        .btn-add-product:hover {
            background: #e9ecef;
            color: #495057;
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

        /* Delete Confirmation Modal */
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
            font-size: 1.25rem;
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
            opacity: 0.8;
        }

        .delete-modal .modal-body {
            padding: 2rem 1.5rem;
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

        .delete-modal .btn-danger {
            background: #dc3545;
            border: none;
            padding: 0.625rem 1.5rem;
            font-weight: 600;
            transition: all 0.2s ease;
        }

        .delete-modal .btn-danger:hover {
            background: #c82333;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(220, 53, 69, 0.3);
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

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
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

            .order-actions {
                flex-direction: column;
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
        <div class="hero-header d-flex align-items-center justify-content-between px-4">
            <div class="hero-content">
                <h1>Order Penjualan</h1>
                <p>Kelola orderan penjualan produk botanical</p>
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

            <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert" id="successAlert">
                    <i class="fas fa-check-circle me-2"></i>Order berhasil diupdate!
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['deleted'])): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert" id="deletedAlert">
                    <i class="fas fa-check-circle me-2"></i>Order berhasil dihapus!
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <!-- Orders List -->
            <div id="ordersContainer">
                <?php if (empty($salesOrders)): ?>
                    <div class="card shadow-sm text-center py-5">
                        <div class="card-body">
                            <i class="fas fa-inbox fa-4x text-muted mb-3"></i>
                            <h5 class="text-muted">Belum ada orderan penjualan</h5>
                            <p class="text-muted mb-0">Mulai buat order baru untuk pelanggan Anda</p>
                        </div>
                    </div>
                <?php else: ?>
                    <?php $no = 1; ?>
                    <?php foreach ($salesOrders as $order): ?>
                        <?php $items = $orderItems[$order['id']] ?? []; ?>
                        <div class="order-card card shadow-sm mb-3" onclick="window.location.href='view_order.php?id=<?php echo $order['id']; ?>'" style="cursor: pointer;">
                            <div class="card-body">
                                
                                <!-- Baris Email dan Status -->
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <h6 class="mb-0 fw-bold">
                                        <?php echo htmlspecialchars($order['customer_email'] ?? 'Email tidak tersedia'); ?>
                                    </h6>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="status-badge status-<?php echo strtolower(str_replace(' ', '-', $order['status'])); ?>">
                                            <?php echo ucfirst($order['status']); ?>
                                        </span>
                                    </div>
                                </div>

                                <!-- Detail Pesanan -->
                                <div class="row g-4">
                                    <div class="col-md-3">
                                        <div class="order-detail-label">Nomor Pesanan</div>
                                        <div class="order-detail-value">
                                            <?php echo $no++; ?>
                                        </div>
                                    </div>

                                    <div class="col-md-3">
                                        <div class="order-detail-label">Daftar Produk</div>
                                        <div class="order-detail-value">
                                            <?php if(empty($items)): ?>
                                                <span class="text-muted">-</span>
                                            <?php else: ?>
                                                <?php foreach ($items as $item): ?>
                                                    <?php echo htmlspecialchars($item['product_name']); ?>
                                                    <span class="badge bg-light text-dark border ms-1">
                                                        x<?php echo $item['quantity']; ?>
                                                    </span><br>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <div class="col-md-2">
                                        <div class="order-detail-label">Penanggung Jawab (Sales)</div>
                                        <div class="order-detail-value">
                                            <?php 
                                            if (!empty($order['sales_email'])) {
                                                echo htmlspecialchars($order['sales_email']);
                                            } else {
                                                echo '<span class="text-muted">Belum ditentukan</span>';
                                            }
                                            ?>
                                        </div>
                                    </div>

                                    <div class="col-md-2">
                                        <div class="order-detail-label">Tanggal Pemesanan</div>
                                        <div class="order-detail-value">
                                            <?php echo date('d/m/Y, H:i', strtotime($order['order_date'])); ?>
                                        </div>
                                    </div>

                                    <div class="col-md-2">
                                        <div class="order-actions">
                                            <button class="btn-order-action btn-edit" onclick="event.stopPropagation(); editOrder(<?php echo $order['id']; ?>)">
                                                <i class="fas fa-edit"></i> Edit
                                            </button>
                                            <button class="btn-order-action btn-delete" onclick="event.stopPropagation(); confirmDeleteOrder(<?php echo $order['id']; ?>, '<?php echo htmlspecialchars($order['customer_email'], ENT_QUOTES); ?>')">
                                                <i class="fas fa-trash"></i> Delete
                                            </button>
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
                        <!-- Customer Email -->
                        <div class="mb-3">
                            <label for="customerEmail" class="form-label">
                                Email Customer <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="customerEmail" name="customer_id" required>
                                <option value="">-Pilih customer-</option>
                                <?php foreach ($customers as $customer): ?>
                                    <option value="<?php echo $customer['id']; ?>">
                                        <?php echo htmlspecialchars($customer['email']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Related Sales Person -->
                        <div class="mb-3">
                            <label for="salesPerson" class="form-label">
                                Sales Person <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="salesPerson" name="sales_id" required>
                                <option value="">-Pilih sales-</option>
                                <?php foreach ($salesPersons as $sales): ?>
                                    <option value="<?php echo $sales['id']; ?>">
                                        <?php echo htmlspecialchars($sales['name']); ?> (<?php echo htmlspecialchars($sales['email']); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-cancel" data-bs-dismiss="modal">
                            <i class="fas fa-times me-2"></i>Batal
                        </button>
                        <button type="submit" name="create_order" class="btn btn-success">
                            <i class="fas fa-check me-2"></i>Buat Order
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Order Modal -->
    <div class="modal fade" id="editOrderModal" tabindex="-1" aria-labelledby="editOrderModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editOrderModalLabel">Edit Order</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action="" id="editOrderForm">
                    <input type="hidden" name="order_id" id="editOrderId">
                    <div class="modal-body">
                        <!-- Customer Email -->
                        <div class="mb-3">
                            <label for="editCustomerEmail" class="form-label">
                                Customer email <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="editCustomerEmail" name="customer_id" required>
                                <option value="">Select customer...</option>
                                <?php foreach ($customers as $customer): ?>
                                    <option value="<?php echo $customer['id']; ?>">
                                        <?php echo htmlspecialchars($customer['email']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Related Sales Person -->
                        <div class="mb-3">
                            <label for="editSalesPerson" class="form-label">
                                Related Sales Person <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="editSalesPerson" name="sales_id" required>
                                <option value="">Select sales person...</option>
                                <?php foreach ($salesPersons as $sales): ?>
                                    <option value="<?php echo $sales['id']; ?>">
                                        <?php echo htmlspecialchars($sales['name']); ?> (<?php echo htmlspecialchars($sales['email']); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Status -->
                        <div class="mb-3">
                            <label for="editOrderStatus" class="form-label">
                                Status <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="editOrderStatus" name="status" required>
                                <option value="menunggu">Menunggu</option>
                                <option value="confirmed">Confirmed</option>
                                <option value="shipped">Shipped</option>
                                <option value="selesai">Selesai</option>
                            </select>
                        </div>

                        <!-- Products -->
                        <div class="mb-3">
                            <label class="form-label">
                                Order Items <span class="text-danger">*</span>
                            </label>
                            <div id="editProductsContainer">
                                <!-- Products will be loaded dynamically -->
                            </div>
                            <button type="button" class="btn-add-product" onclick="addEditProduct()">
                                <i class="fas fa-plus"></i> Add Product
                            </button>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-cancel" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="update_order" class="btn btn-submit">Update Order</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade delete-modal" id="deleteOrderModal" tabindex="-1" aria-labelledby="deleteOrderModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deleteOrderModalLabel">
                        <i class="fas fa-exclamation-triangle"></i>
                        <span>Delete Order</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3" style="font-size: 15px; color: #495057;">
                        Apakah Anda yakin ingin menghapus order ini? Tindakan ini tidak dapat dibatalkan.
                    </p>
                    <div class="delete-warning">
                        <p><strong><i class="fas fa-info-circle me-2"></i>Informasi Order:</strong></p>
                        <p class="mb-1"><strong>Order ID:</strong> <span id="deleteOrderId"></span></p>
                        <p class="mb-0"><strong>Customer:</strong> <span id="deleteOrderCustomer"></span></p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-cancel" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-danger" onclick="deleteOrder()">
                        <i class="fas fa-trash-alt me-2"></i>Hapus Order
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        let currentDeleteOrderId = null;
        let editProductCount = 0;
        const products = <?php echo json_encode($products); ?>;

        // Auto hide success alert after 3 seconds
        window.addEventListener('DOMContentLoaded', function() {
            const successAlert = document.getElementById('successAlert');
            const deletedAlert = document.getElementById('deletedAlert');
            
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

            if (deletedAlert) {
                setTimeout(function() {
                    const bsAlert = new bootstrap.Alert(deletedAlert);
                    bsAlert.close();
                    setTimeout(function() {
                        const url = new URL(window.location);
                        url.searchParams.delete('deleted');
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

        // Search functionality
        document.getElementById('searchInput').addEventListener('keyup', function() {
            const searchValue = this.value.toLowerCase();
            const orderCards = document.querySelectorAll('.order-card');

            orderCards.forEach(card => {
                const text = card.textContent.toLowerCase();
                card.style.display = text.includes(searchValue) ? '' : 'none';
            });
        });

        // Edit Order
        function editOrder(orderId) {
            // Show loading
            document.getElementById('loadingOverlay').classList.add('show');

            // Fetch order details
            fetch(`get_order_details.php?id=${orderId}`)
                .then(response => response.json())
                .then(data => {
                    document.getElementById('loadingOverlay').classList.remove('show');
                    
                    if (data.success) {
                        // Populate form
                        document.getElementById('editOrderId').value = data.order.id;
                        document.getElementById('editCustomerEmail').value = data.order.customer_id;
                        document.getElementById('editSalesPerson').value = data.order.sales_id;
                        document.getElementById('editOrderStatus').value = data.order.status;
                        
                        // Populate products
                        const container = document.getElementById('editProductsContainer');
                        container.innerHTML = '';
                        editProductCount = 0;
                        
                        if (data.items && data.items.length > 0) {
                            data.items.forEach(item => {
                                addEditProductWithData(item.product_id, item.quantity);
                            });
                        } else {
                            addEditProduct();
                        }
                        
                        // Show modal
                        const editModal = new bootstrap.Modal(document.getElementById('editOrderModal'));
                        editModal.show();
                    } else {
                        showErrorNotification(data.message || 'Gagal memuat data order');
                    }
                })
                .catch(error => {
                    document.getElementById('loadingOverlay').classList.remove('show');
                    showErrorNotification('Terjadi kesalahan: ' + error.message);
                });
        }

        // Add product to edit form
        function addEditProduct() {
            addEditProductWithData(null, 1);
        }

        function addEditProductWithData(productId, quantity) {
            editProductCount++;
            const container = document.getElementById('editProductsContainer');
            const productHTML = `
                <div class="product-item">
                    <div class="product-item-header">
                        <span class="product-item-title">Product #${editProductCount}</span>
                        <button type="button" class="btn-remove-product" onclick="removeEditProduct(this)">
                            <i class="fas fa-times"></i> Remove
                        </button>
                    </div>
                    <div class="row">
                        <div class="col-md-8 mb-2">
                            <label class="form-label" style="font-size: 12px; font-weight: 500;">Product</label>
                            <select class="form-select product-select" name="product_id[]" onchange="updateEditProductOptions()" required>
                                <option value="">Select product...</option>
                                ${products.map(p => `
                                    <option value="${p.id}" ${p.id == productId ? 'selected' : ''}>
                                        ${p.product_name} (Rp ${parseInt(p.selling_price).toLocaleString('id-ID')}) - Stock: ${p.stock_available}
                                    </option>
                                `).join('')}
                            </select>
                        </div>
                        <div class="col-md-4 mb-2">
                            <label class="form-label" style="font-size: 12px; font-weight: 500;">Quantity</label>
                            <input type="number" class="form-control" name="quantity[]" value="${quantity}" min="1" required>
                        </div>
                    </div>
                </div>
            `;
            container.insertAdjacentHTML('beforeend', productHTML);
            updateEditProductOptions();
        }

        // Remove product from edit form
        function removeEditProduct(button) {
            const productItems = document.querySelectorAll('#editProductsContainer .product-item');
            if (productItems.length > 1) {
                button.closest('.product-item').remove();
                document.querySelectorAll('#editProductsContainer .product-item').forEach((item, index) => {
                    item.querySelector('.product-item-title').textContent = `Product #${index + 1}`;
                });
                editProductCount = productItems.length - 1;
                updateEditProductOptions();
            } else {
                alert('Minimal harus ada 1 produk dalam order!');
            }
        }

        // Update product options in edit form
        function updateEditProductOptions() {
            const allSelects = document.querySelectorAll('#editProductsContainer .product-select');
            const selectedValues = [];
            
            allSelects.forEach(select => {
                if (select.value) {
                    selectedValues.push(select.value);
                }
            });
            
            allSelects.forEach(select => {
                const currentValue = select.value;
                const options = select.querySelectorAll('option');
                
                options.forEach(option => {
                    if (option.value === '') return;
                    
                    if (selectedValues.includes(option.value) && option.value !== currentValue) {
                        option.style.display = 'none';
                        option.disabled = true;
                    } else {
                        option.style.display = '';
                        option.disabled = false;
                    }
                });
            });
        }

        // Confirm delete order
        function confirmDeleteOrder(orderId, customerEmail) {
            currentDeleteOrderId = orderId;
            document.getElementById('deleteOrderId').textContent = '#' + orderId;
            document.getElementById('deleteOrderCustomer').textContent = customerEmail;
            
            const deleteModal = new bootstrap.Modal(document.getElementById('deleteOrderModal'));
            deleteModal.show();
        }

        // Delete order with AJAX
        function deleteOrder() {
            if (!currentDeleteOrderId) return;
            
            const loadingOverlay = document.getElementById('loadingOverlay');
            const deleteModal = bootstrap.Modal.getInstance(document.getElementById('deleteOrderModal'));
            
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
                body: `action=delete_order&order_id=${currentDeleteOrderId}`
            })
            .then(response => response.json())
            .then(data => {
                loadingOverlay.classList.remove('show');
                
                if (data.success) {
                    showSuccessNotification('Order berhasil dihapus!');
                    setTimeout(() => {
                        window.location.href = 'sales_orders.php?deleted=1';
                    }, 1500);
                } else {
                    showErrorNotification(data.message || 'Gagal menghapus order');
                }
            })
            .catch(error => {
                loadingOverlay.classList.remove('show');
                showErrorNotification('Terjadi kesalahan: ' + error.message);
            });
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