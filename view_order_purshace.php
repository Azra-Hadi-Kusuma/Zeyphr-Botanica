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
    die("Koneksi gagal: " . $e->getMessage());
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
    header('Location: purschase_orders.php');
    exit();
}

// Handle AJAX delete order request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_order') {
    header('Content-Type: application/json');
    
    $delete_order_id = isset($_POST['order_id']) ? intval($_POST['order_id']) : 0;
    
    if ($delete_order_id === 0) {
        echo json_encode(['success' => false, 'message' => 'ID order tidak valid']);
        exit();
    }
    
    try {
        $pdo->beginTransaction();
        
        // Check if order status is 'selesai' before deleting
        $stmtCheckStatus = $pdo->prepare("SELECT status FROM purchase_orders WHERE id = ?");
        $stmtCheckStatus->execute([$delete_order_id]);
        $orderStatus = $stmtCheckStatus->fetch(PDO::FETCH_ASSOC);
        
        // If status is 'selesai', we need to reduce stock back
        if ($orderStatus && $orderStatus['status'] === 'selesai') {
            // Get all items in the order
            $stmtItems = $pdo->prepare("
                SELECT poi.product_id, poi.quantity 
                FROM purchase_order_items poi 
                WHERE poi.purchase_order_id = ?
            ");
            $stmtItems->execute([$delete_order_id]);
            $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
            
            // Reduce stock for each product
            foreach ($items as $item) {
                $stmtUpdateStock = $pdo->prepare("
                    UPDATE products 
                    SET stock_available = stock_available - ? 
                    WHERE id = ?
                ");
                $stmtUpdateStock->execute([$item['quantity'], $item['product_id']]);
            }
        }
        
        // Delete order items first (foreign key constraint)
        $stmtDeleteItems = $pdo->prepare("DELETE FROM purchase_order_items WHERE purchase_order_id = ?");
        $stmtDeleteItems->execute([$delete_order_id]);
        
        // Delete the order
        $stmtDeleteOrder = $pdo->prepare("DELETE FROM purchase_orders WHERE id = ?");
        $stmtDeleteOrder->execute([$delete_order_id]);
        
        $pdo->commit();
        
        echo json_encode(['success' => true, 'message' => 'Order berhasil dihapus']);
        exit();
        
    } catch (PDOException $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Gagal menghapus order: ' . $e->getMessage()]);
        exit();
    }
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
        $stmtCheck = $pdo->prepare("SELECT id, quantity FROM purchase_order_items WHERE purchase_order_id = ? AND product_id = ?");
        $stmtCheck->execute([$order_id, $product_id]);
        $existingItem = $stmtCheck->fetch(PDO::FETCH_ASSOC);
        
        if ($existingItem) {
            echo json_encode(['success' => false, 'message' => 'Produk sudah ada dalam order ini!']);
            $pdo->rollBack();
            exit();
        }
        
        // Get product price
        $stmtProduct = $pdo->prepare("SELECT purchase_price FROM products WHERE id = ?");
        $stmtProduct->execute([$product_id]);
        $product = $stmtProduct->fetch(PDO::FETCH_ASSOC);
        
        if (!$product) {
            echo json_encode(['success' => false, 'message' => 'Produk tidak ditemukan']);
            $pdo->rollBack();
            exit();
        }
        
        // Check if order status is 'selesai'
        $stmtOrderStatus = $pdo->prepare("SELECT status FROM purchase_orders WHERE id = ?");
        $stmtOrderStatus->execute([$order_id]);
        $orderStatus = $stmtOrderStatus->fetch(PDO::FETCH_ASSOC);
        
        // Insert new item
        $stmtInsert = $pdo->prepare("INSERT INTO purchase_order_items (purchase_order_id, product_id, quantity) VALUES (?, ?, ?)");
        $stmtInsert->execute([$order_id, $product_id, $quantity]);
        
        // If order status is 'selesai', add stock and units_sold
        if ($orderStatus && $orderStatus['status'] === 'selesai') {
            $stmtUpdateStock = $pdo->prepare("
                UPDATE products 
                SET stock_available = stock_available + ?,
                    units_purchased = units_purchased + ?
                WHERE id = ?
            ");
            $stmtUpdateStock->execute([$quantity, $quantity, $product_id]);
        }
        
        // Update total amount in purchase_orders
        $stmtUpdateTotal = $pdo->prepare("
            UPDATE purchase_orders 
            SET total_amount = (
                SELECT SUM(p.purchase_price * poi.quantity) 
                FROM purchase_order_items poi 
                JOIN products p ON poi.product_id = p.id 
                WHERE poi.purchase_order_id = ?
            ),
            update_at = NOW()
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
        $stmtCount = $pdo->prepare("SELECT COUNT(*) as count FROM purchase_order_items WHERE purchase_order_id = ?");
        $stmtCount->execute([$order_id]);
        $count = $stmtCount->fetch(PDO::FETCH_ASSOC)['count'];
        
        if ($count <= 1) {
            echo json_encode(['success' => false, 'message' => 'Tidak dapat menghapus item terakhir! Order harus memiliki minimal 1 produk.']);
            $pdo->rollBack();
            exit();
        }
        
        // Get item details and order status before deleting
        $stmtItem = $pdo->prepare("
            SELECT poi.product_id, poi.quantity, po.status 
            FROM purchase_order_items poi
            JOIN purchase_orders po ON poi.purchase_order_id = po.id
            WHERE poi.id = ? AND poi.purchase_order_id = ?
        ");
        $stmtItem->execute([$item_id, $order_id]);
        $itemData = $stmtItem->fetch(PDO::FETCH_ASSOC);
        
        // If order status is 'selesai', reduce stock and units_sold
        if ($itemData && $itemData['status'] === 'selesai') {
            $stmtUpdateStock = $pdo->prepare("
                UPDATE products 
                SET stock_available = stock_available - ?,
                    units_purchased = units_purchased - ?
                WHERE id = ?
            ");
            $stmtUpdateStock->execute([$itemData['quantity'], $itemData['quantity'], $itemData['product_id']]);
        }
        
        // Delete the item
        $stmtDelete = $pdo->prepare("DELETE FROM purchase_order_items WHERE id = ? AND purchase_order_id = ?");
        $stmtDelete->execute([$item_id, $order_id]);
        
        // Update total amount
        $stmtUpdateTotal = $pdo->prepare("
            UPDATE purchase_orders 
            SET total_amount = (
                SELECT SUM(p.purchase_price * poi.quantity) 
                FROM purchase_order_items poi 
                JOIN products p ON poi.product_id = p.id 
                WHERE poi.purchase_order_id = ?
            ),
            update_at = NOW()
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
        
        // Get current quantity and order status
        $stmtCurrent = $pdo->prepare("
            SELECT poi.quantity, poi.product_id, po.status 
            FROM purchase_order_items poi
            JOIN purchase_orders po ON poi.purchase_order_id = po.id
            WHERE poi.id = ? AND poi.purchase_order_id = ?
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
        
        // If order status is 'selesai', adjust stock and units_sold
        if ($currentData['status'] === 'selesai' && $quantityDiff != 0) {
            $stmtUpdateStock = $pdo->prepare("
                UPDATE products 
                SET stock_available = stock_available + ?,
                    units_purchased = units_purchased + ?
                WHERE id = ?
            ");
            $stmtUpdateStock->execute([$quantityDiff, $quantityDiff, $currentData['product_id']]);
        }
        
        // Update quantity
        $stmtUpdate = $pdo->prepare("UPDATE purchase_order_items SET quantity = ? WHERE id = ? AND purchase_order_id = ?");
        $stmtUpdate->execute([$quantity, $item_id, $order_id]);
        
        // Update total amount
        $stmtUpdateTotal = $pdo->prepare("
            UPDATE purchase_orders 
            SET total_amount = (
                SELECT SUM(p.purchase_price * poi.quantity) 
                FROM purchase_order_items poi 
                JOIN products p ON poi.product_id = p.id 
                WHERE poi.purchase_order_id = ?
            ),
            update_at = NOW()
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

// Handle status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_order'])) {
    $supplier_id = intval($_POST['supplier_id']);
    $due_date = $_POST['due_date'];
    $new_status = $_POST['status'];
    $order_message = $_POST['order_message'] ?? '';
    $current_status = $_POST['current_status'];
    
    try {
        $pdo->beginTransaction();
        
        // Handle stock changes based on status change
        if ($current_status !== 'selesai' && $new_status === 'selesai') {
            // Status berubah menjadi 'selesai' - TAMBAH stok DAN units_sold
            $stmtItems = $pdo->prepare("
                SELECT poi.product_id, poi.quantity 
                FROM purchase_order_items poi 
                WHERE poi.purchase_order_id = ?
            ");
            $stmtItems->execute([$order_id]);
            $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($items as $item) {
                // Update stock_available dan units_sold
                $stmtUpdateStock = $pdo->prepare("
                    UPDATE products 
                    SET stock_available = stock_available + ?,
                        units_purchased = units_purchased + ?
                    WHERE id = ?
                ");
                $stmtUpdateStock->execute([$item['quantity'], $item['quantity'], $item['product_id']]);
            }
        } elseif ($current_status === 'selesai' && $new_status !== 'selesai') {
            // Status berubah dari 'selesai' - KURANGI stok DAN units_sold (kembalikan seperti semula)
            $stmtItems = $pdo->prepare("
                SELECT poi.product_id, poi.quantity 
                FROM purchase_order_items poi 
                WHERE poi.purchase_order_id = ?
            ");
            $stmtItems->execute([$order_id]);
            $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($items as $item) {
                // Kembalikan stock_available dan units_sold
                $stmtUpdateStock = $pdo->prepare("
                    UPDATE products 
                    SET stock_available = stock_available - ?,
                        units_purchased = units_purchased - ?
                    WHERE id = ?
                ");
                $stmtUpdateStock->execute([$item['quantity'], $item['quantity'], $item['product_id']]);
            }
        }
        
        // Update purchase_orders table
        $stmtUpdate = $pdo->prepare("
            UPDATE purchase_orders 
            SET supplier_id = ?, due_date = ?, status = ?, order_massage = ?, update_at = NOW() 
            WHERE id = ?
        ");
        $stmtUpdate->execute([$supplier_id, $due_date, $new_status, $order_message, $order_id]);
        
        $pdo->commit();
        
        // Set session message instead of URL parameter
        $_SESSION['success_message'] = 'Order berhasil diperbarui!';
        
        // Reload page to show updated data
        header("Location: view_order_purshace.php?id=" . $order_id);
        exit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        $error_message = "Gagal update order: " . $e->getMessage();
    }
}

// Get order details with supplier info
$stmtOrder = $pdo->prepare("
    SELECT 
        po.id,
        po.supplier_id,
        po.order_date,
        po.due_date,
        po.total_amount,
        po.status,
        po.order_massage,
        s.supplier_name as supplier_name,
        s.contact_email as supplier_email
    FROM purchase_orders po
    LEFT JOIN suppliers s ON po.supplier_id = s.id
    WHERE po.id = ?
");
$stmtOrder->execute([$order_id]);
$order = $stmtOrder->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    header('Location: purschase_orders.php');
    exit();
}

// Get order items
$stmtItems = $pdo->prepare("
    SELECT 
        poi.id,
        poi.product_id,
        poi.quantity,
        p.product_name,
        p.purchase_price as unit_price,
        (p.purchase_price * poi.quantity) as subtotal
    FROM purchase_order_items poi
    LEFT JOIN products p ON poi.product_id = p.id
    WHERE poi.purchase_order_id = ?
");
$stmtItems->execute([$order_id]);
$orderItems = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

// Hitung total
$totalQuantity = 0;
$calculatedTotal = 0;
$orderItemCount = count($orderItems);
foreach ($orderItems as $item) {
    $totalQuantity += $item['quantity'];
    $calculatedTotal += $item['subtotal'];
}

// Ambil daftar suppliers
$stmtSuppliers = $pdo->query("SELECT id, supplier_name, contact_email FROM suppliers ORDER BY supplier_name ASC");
$suppliers = $stmtSuppliers->fetchAll(PDO::FETCH_ASSOC);

// Ambil daftar products
$stmtProducts = $pdo->query("SELECT id, product_name, purchase_price, stock_available FROM products ORDER BY product_name ASC");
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
    <title>Order Pembelian #<?php echo $order['id']; ?> - Zephyr Botanica</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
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

        .status-badge {
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            text-transform: capitalize;
            letter-spacing: 0.3px;
            display: inline-block;
        }

        .status-dikonfirmasi {
            background: #d1e7dd;
            color: #0a3622;
        }

        .status-menunggu {
            background: #fff3cd;
            color: #856404;
        }

        .status-dikirim {
            background: #cfe2ff;
            color: #084298;
        }

        .status-selesai {
            background: #d4edda;
            color: #155724;
        }

        .action-buttons {
            display: flex;
            gap: 12px;
            align-items: center;
            margin-top: 2rem;
        }

        .btn-update-status {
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

        .btn-update-status:hover {
            background: #333333;
            transform: translateY(-1px);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
        }

        .btn-delete-order {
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

        .btn-delete-order:hover {
            background: #dbdbdbff;
            color: #000;
        }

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

        .mobile-toggle {
            display: none;
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1050;
        }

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

        .status-info-box {
            background: #e7f3ff;
            border-left: 4px solid #0d6efd;
            padding: 1rem;
            border-radius: 6px;
            margin-top: 1rem;
        }

        .status-info-box p {
            margin: 0;
            color: #084298;
            font-size: 13px;
        }

        .status-info-box i {
            margin-right: 8px;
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
            }

            .order-total {
                font-size: 1.5rem;
            }

            .order-detail-card {
                padding: 1.5rem;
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
    </style>
</head>

<body>
    <div class="loading-overlay" id="loadingOverlay">
        <div class="loading-spinner"></div>
    </div>

    <button class="mobile-toggle btn btn-light shadow-sm" onclick="toggleSidebar()">
        <i class="fas fa-bars"></i>
    </button>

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
                    <span>Keluar</span>
                </a>
            </div>
        </div>
    </div>

    <div class="main-content">
        <div class="hero-header"></div>

        <div class="container-fluid py-4 px-3 px-md-4">
            <a href="purschase_orders.php" class="back-button">
                <i class="fas fa-arrow-left"></i>
                Kembali ke Order Pembelian
            </a>

            <?php if (isset($error_message)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($error_message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert" id="successAlert">
                    <i class="fas fa-check-circle me-2"></i>Order berhasil diperbarui!
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <div class="order-detail-card">
                <div class="order-total">
                    Rp. <?php echo number_format($calculatedTotal, 2, '.', ','); ?>
                </div>

                <div class="detail-row">
                    <div class="detail-label"><?php echo htmlspecialchars($order['supplier_name']); ?></div>
                    <div class="detail-value"></div>
                </div>

                <div class="detail-row">
                    <div class="detail-label">Status</div>
                    <div class="detail-value">
                        <span class="status-badge status-<?php echo strtolower(str_replace(' ', '-', $order['status'])); ?>">
                            <?php echo ucfirst($order['status']); ?>
                        </span>
                    </div>
                </div>

                <div class="detail-row">
                    <div class="detail-label">Tanggal Jatuh Tempo</div>
                    <div class="detail-value">
                        <?php echo date('d/m/Y', strtotime($order['due_date'])); ?>
                    </div>
                </div>

                <div class="detail-row">
                    <div class="detail-label">Email Supplier</div>
                    <div class="detail-value">
                        <a href="mailto:<?php echo htmlspecialchars($order['supplier_email']); ?>">
                            <?php echo htmlspecialchars($order['supplier_email']); ?>
                        </a>
                    </div>
                </div>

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

                <div class="detail-row">
                    <div class="detail-label">Jumlah Item</div>
                    <div class="detail-value"><?php echo $orderItemCount; ?></div>
                </div>

                <div class="detail-row">
                    <div class="detail-label">Pesan Order</div>
                    <div class="detail-value">
                        <?php 
                        if (!empty($order['order_massage'])) {
                            echo nl2br(htmlspecialchars($order['order_massage']));
                        } else {
                            echo '<span class="text-muted">-</span>';
                        }
                        ?>
                    </div>
                </div>

                <div class="action-buttons">
                    <button class="btn-update-status" data-bs-toggle="modal" data-bs-target="#updateOrderModal">
                        Perbarui Order
                    </button>
                    <button class="btn-delete-order" onclick="showDeleteModal()">
                        Hapus Order
                    </button>
                </div>
            </div>

            <div class="related-orders-card">
                <div class="related-orders-header">
                    <div class="d-flex align-items-center">
                        <i class="fas fa-box me-2" style="color: #6c757d;"></i>
                        <h5 class="mb-0">Item Order Pembelian</h5>
                    </div>
                </div>

                <div class="related-orders-body">
                    <div class="search-add-container">
                        <div class="search-box">
                            <i class="fas fa-search search-icon"></i>
                            <input type="text" class="search-input" id="searchOrderItems" placeholder="Cari...">
                        </div>
                        <button class="btn-add-item" data-bs-toggle="modal" data-bs-target="#addItemModal">
                            Tambah Item
                        </button>
                    </div>

                    <div class="table-responsive">
                        <table class="orders-table">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Produk</th>
                                    <th>Harga per Item</th>
                                    <th>Jumlah</th>
                                    <th>Total Biaya</th>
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
                                            <td>Rp. <?php echo number_format($item['unit_price'], 2); ?></td>
                                            <td><?php echo $item['quantity']; ?></td>
                                            <td class="fw-bold">Rp. <?php echo number_format($item['subtotal'], 2); ?></td>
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
                                        <td colspan="6">
                                            <div class="empty-state-content">
                                                <i class="fas fa-inbox"></i>
                                                <p>Tidak ada hasil ditemukan. Silakan sesuaikan pencarian Anda.</p>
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

    <div class="modal fade" id="updateOrderModal" tabindex="-1" aria-labelledby="updateOrderModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="updateOrderModalLabel">Perbarui Order</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action="">
                    <input type="hidden" name="current_status" value="<?php echo htmlspecialchars($order['status']); ?>">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="supplierSelect" class="form-label">
                                Supplier <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="supplierSelect" name="supplier_id" required>
                                <option value="">Pilih supplier...</option>
                                <?php foreach ($suppliers as $supplier): ?>
                                    <option value="<?php echo $supplier['id']; ?>" 
                                        <?php echo ($supplier['id'] == $order['supplier_id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($supplier['supplier_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="dueDate" class="form-label">
                                Tanggal Jatuh Tempo <span class="text-danger">*</span>
                            </label>
                            <input type="date" class="form-control" id="dueDate" name="due_date" 
                                value="<?php echo $order['due_date']; ?>" required>
                        </div>

                        <div class="mb-3">
                            <label for="orderStatus" class="form-label">
                                Status <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="orderStatus" name="status" required>
                                <option value="menunggu" <?php echo $order['status'] === 'menunggu' ? 'selected' : ''; ?>>Menunggu</option>
                                <option value="dikonfirmasi" <?php echo $order['status'] === 'dikonfirmasi' ? 'selected' : ''; ?>>Dikonfirmasi</option>
                                <option value="dikirim" <?php echo $order['status'] === 'dikirim' ? 'selected' : ''; ?>>Dikirim</option>
                                <option value="selesai" <?php echo $order['status'] === 'selesai' ? 'selected' : ''; ?>>Selesai</option>
                            </select>
                            
                            <div class="status-info-box">
                                <p id="statusInfoText">
                                    <i class="fas fa-info-circle"></i>
                                    <?php if ($order['status'] === 'selesai'): ?>
                                        Mengubah status dari "Selesai" akan mengembalikan produk seperti semula.
                                    <?php else: ?>
                                        Mengubah status ke "Selesai" akan mempengaruhi produk secara otomatis!
                                    <?php endif; ?>
                                </p>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="orderMessage" class="form-label">Pesan Order</label>
                            <textarea class="form-control" id="orderMessage" name="order_message" rows="3" 
                                placeholder="Masukkan pesan untuk supplier..."><?php echo htmlspecialchars($order['order_massage'] ?? ''); ?></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-cancel" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="update_order" class="btn btn-submit">Perbarui Order</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade delete-modal" id="deleteOrderModal" tabindex="-1" aria-labelledby="deleteOrderModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deleteOrderModalLabel">
                        <i class="fas fa-exclamation-triangle"></i>
                        <span>Hapus Order</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3" style="font-size: 15px; color: #495057;">
                        Apakah Anda yakin ingin menghapus order pembelian ini? Tindakan ini tidak dapat dibatalkan.
                    </p>
                    <div class="delete-warning">
                        <p><strong><i class="fas fa-info-circle me-2"></i>Informasi Order:</strong></p>
                        <p class="mb-1"><strong>ID Order:</strong> #<?php echo $order['id']; ?></p>
                        <p class="mb-1"><strong>Supplier:</strong> <?php echo htmlspecialchars($order['supplier_name']); ?></p>
                        <p class="mb-0"><strong>Total:</strong> $<?php echo number_format($calculatedTotal, 0); ?></p>
                        <?php if ($order['status'] === 'selesai'): ?>
                        <p class="mb-0 mt-2" style="color: #dc3545;"><strong><i class="fas fa-exclamation-triangle me-1"></i>Peringatan:</strong> Menghapus order dengan status "Selesai" akan mengurangi stok produk!</p>
                        <?php endif; ?>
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
                                <option value="<?php echo $product['id']; ?>">
                                    <?php echo htmlspecialchars($product['product_name']); ?> 
                                    (Rp. <?php echo number_format($product['purchase_price'], 2); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="addQuantity" class="form-label">
                            Jumlah <span class="text-danger">*</span>
                        </label>
                        <input type="number" class="form-control" id="addQuantity" value="1" min="1" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-cancel" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-submit" onclick="addItem()">Tambah Item</button>
                </div>
            </div>
        </div>
    </div>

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
                            Jumlah <span class="text-danger">*</span>
                        </label>
                        <input type="number" class="form-control" id="editQuantity" min="1" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-cancel" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-submit" onclick="updateItem()">Perbarui Item</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        const currentStatus = '<?php echo $order['status']; ?>';
        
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

        function showDeleteModal() {
            const deleteModal = new bootstrap.Modal(document.getElementById('deleteOrderModal'));
            deleteModal.show();
        }

        function deleteOrder() {
            const loadingOverlay = document.getElementById('loadingOverlay');
            const deleteModal = bootstrap.Modal.getInstance(document.getElementById('deleteOrderModal'));
            
            loadingOverlay.classList.add('show');
            deleteModal.hide();
            
            fetch(window.location.href, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=delete_order&order_id=<?php echo $order_id; ?>'
            })
            .then(response => response.json())
            .then(data => {
                loadingOverlay.classList.remove('show');
                
                if (data.success) {
                    showSuccessNotification('Order berhasil dihapus!');
                    setTimeout(() => {
                        window.location.href = 'purschase_orders.php?deleted=1';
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

        function deleteItem(itemId) {
            if (!confirm('Apakah Anda yakin ingin menghapus item ini?')) {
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
            
            // Status change listener
            const statusSelect = document.getElementById('orderStatus');
            if (statusSelect) {
                statusSelect.addEventListener('change', updateStatusInfoText);
            }
        });

        function updateStatusInfoText() {
            const statusSelect = document.getElementById('orderStatus');
            const statusInfoText = document.getElementById('statusInfoText');
            const newStatus = statusSelect.value;
            
            if (currentStatus !== 'selesai' && newStatus === 'selesai') {
                statusInfoText.innerHTML = '<i class="fas fa-arrow-up"></i> Mengubah status ke "Selesai" akan <strong>mempengaruhi</strong> produk secara otomatis.';
                statusInfoText.parentElement.style.borderLeftColor = '#198754';
                statusInfoText.parentElement.style.backgroundColor = '#d1e7dd';
                statusInfoText.style.color = '#0a3622';
            } else if (currentStatus === 'selesai' && newStatus !== 'selesai') {
                statusInfoText.innerHTML = '<i class="fas fa-arrow-down"></i> Mengubah status dari "Selesai" akan <strong>mengembalikan</strong> produk seperti semula.';
                statusInfoText.parentElement.style.borderLeftColor = '#ffc107';
                statusInfoText.parentElement.style.backgroundColor = '#fff3cd';
                statusInfoText.style.color = '#856404';
            } else {
                statusInfoText.innerHTML = '<i class="fas fa-info-circle"></i> Status netral.';
                statusInfoText.parentElement.style.borderLeftColor = '#0d6efd';
                statusInfoText.parentElement.style.backgroundColor = '#e7f3ff';
                statusInfoText.style.color = '#084298';
            }
        }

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
                        option.textContent = optionText + ' (Sudah ditambahkan)';
                    }
                });
            }
        }

        document.getElementById('addItemModal')?.addEventListener('hidden.bs.modal', function () {
            document.getElementById('addProductSelect').value = '';
            document.getElementById('addQuantity').value = '1';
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
                showErrorNotification('Jumlah harus minimal 1');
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
    </script>
</body>
</html>