<?php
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

// Get user information from database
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

// Get products data
$stmtProducts = $pdo->prepare("
    SELECT p.*, s.supplier_name 
    FROM products p
    LEFT JOIN suppliers s ON p.supplier_id = s.id
    ORDER BY p.product_name ASC
");
$stmtProducts->execute();
$products = $stmtProducts->fetchAll(PDO::FETCH_ASSOC);

// Get sales orders data with customers - UPDATED untuk hitung real-time
$stmtOrders = $pdo->prepare("
    SELECT 
        so.id,
        so.customer_id,
        so.order_date,
        so.status,
        c.name as customer_name,
        c.email as customer_email,
        IFNULL(SUM(p.selling_price * soi.quantity), 0) as calculated_total,
        COUNT(DISTINCT soi.id) as item_count
    FROM sales_orders so
    LEFT JOIN customers c ON so.customer_id = c.id
    LEFT JOIN sales_order_items soi ON so.id = soi.sales_order_id
    LEFT JOIN products p ON soi.product_id = p.id
    GROUP BY so.id, so.customer_id, so.order_date, so.status, c.name, c.email
    ORDER BY so.order_date DESC
");
$stmtOrders->execute();
$salesOrders = $stmtOrders->fetchAll(PDO::FETCH_ASSOC);

// Calculate order count by customer - UPDATED status
$stmtOrderCount = $pdo->prepare("
    SELECT 
        c.name as customer_name,
        c.email as customer_email,
        COUNT(so.id) as total_orders
    FROM customers c
    LEFT JOIN sales_orders so ON c.id = so.customer_id
    WHERE so.status IN ('confirmed', 'shipped', 'selesai')
    GROUP BY c.id, c.name, c.email
    ORDER BY total_orders DESC
    LIMIT 10
");
$stmtOrderCount->execute();
$orderCountData = $stmtOrderCount->fetchAll(PDO::FETCH_ASSOC);

// Get inventory data for charts
$stmtInventory = $pdo->prepare("
    SELECT product_name, stock_available
    FROM products
    WHERE stock_available > 0
    ORDER BY stock_available DESC
    LIMIT 10
");
$stmtInventory->execute();
$inventoryData = $stmtInventory->fetchAll(PDO::FETCH_ASSOC);

// Get revenue by customer - UPDATED untuk hitung dari items
$stmtCustomerRevenue = $pdo->prepare("
    SELECT 
        c.id,
        c.name as customer_name,
        c.email as customer_email,
        SUM(p.selling_price * soi.quantity) as total_revenue,
        COUNT(DISTINCT so.id) as order_count
    FROM customers c
    LEFT JOIN sales_orders so ON c.id = so.customer_id
    LEFT JOIN sales_order_items soi ON so.id = soi.sales_order_id
    LEFT JOIN products p ON soi.product_id = p.id
    WHERE so.status IN ('confirmed', 'shipped', 'selesai')
    GROUP BY c.id, c.name, c.email
    HAVING total_revenue > 0
    ORDER BY total_revenue DESC
    LIMIT 10
");
$stmtCustomerRevenue->execute();
$customerRevenueData = $stmtCustomerRevenue->fetchAll(PDO::FETCH_ASSOC);

// Monthly revenue data - UPDATED untuk hitung dari items
$stmtMonthlyRevenue = $pdo->prepare("
    SELECT 
        DATE_FORMAT(so.order_date, '%Y-%m') as month,
        DATE_FORMAT(so.order_date, '%M %Y') as month_name,
        SUM(p.selling_price * soi.quantity) as total_revenue,
        COUNT(DISTINCT so.id) as total_orders
    FROM sales_orders so
    LEFT JOIN sales_order_items soi ON so.id = soi.sales_order_id
    LEFT JOIN products p ON soi.product_id = p.id
    WHERE so.status IN ('confirmed', 'shipped', 'selesai')
    GROUP BY DATE_FORMAT(so.order_date, '%Y-%m')
    ORDER BY month DESC
    LIMIT 12
");
$stmtMonthlyRevenue->execute();
$monthlyRevenueData = array_reverse($stmtMonthlyRevenue->fetchAll(PDO::FETCH_ASSOC));

// Calculate totals for summary cards - UPDATED
$stmtTotals = $pdo->prepare("
    SELECT 
        COUNT(DISTINCT c.id) as total_customers,
        COUNT(DISTINCT so.id) as total_orders,
        SUM(CASE WHEN so.status IN ('confirmed', 'shipped', 'selesai') 
            THEN p.selling_price * soi.quantity ELSE 0 END) as total_revenue,
        SUM(CASE WHEN so.status = 'menunggu' THEN 1 ELSE 0 END) as pending_orders
    FROM customers c
    LEFT JOIN sales_orders so ON c.id = so.customer_id
    LEFT JOIN sales_order_items soi ON so.id = soi.sales_order_id
    LEFT JOIN products p ON soi.product_id = p.id
");
$stmtTotals->execute();
$totals = $stmtTotals->fetch(PDO::FETCH_ASSOC);
date_default_timezone_set('Asia/Jakarta');
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Zephyr Botanica - Dashboard Gudang</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    
    <!-- Chart.js -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/3.9.1/chart.min.js"></script>
    
    <!-- CSS from Folder css {/css/dash_style.css} -->
    <link rel="stylesheet" href="css/dash_style.css">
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
                <a href="dashboard_warehouse.php" class="nav-link active">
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
                <div class="user-menu-divider"></div>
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
                <h1>Selamat Datang, <?php echo htmlspecialchars($user['name']); ?>!</h1>
            </div>
        </div>

        <!-- Dashboard Content -->
        <div class="container-fluid p-4">
            <!-- Summary Cards -->
            <div class="row g-3 mb-4">
                <div class="col-12 col-md-6 col-xl-3">
                    <div class="summary-card revenue">
                        <h4><i class="fas fa-money-bill-wave"></i> Total Pendapatan</h4>
                        <div class="value">Rp <?php echo number_format($totals['total_revenue'] ?? 0, 0, ',', '.'); ?></div>
                        <div class="change">Semua pesanan selesai</div>
                    </div>
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <div class="summary-card orders">
                        <h4><i class="fas fa-shopping-cart"></i> Total Pesanan</h4>
                        <div class="value"><?php echo number_format($totals['total_orders'] ?? 0, 0, ',', '.'); ?></div>
                        <div class="change">Semua pesanan</div>
                    </div>
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <div class="summary-card customers">
                        <h4><i class="fas fa-users"></i> Total Pelanggan</h4>
                        <div class="value"><?php echo number_format($totals['total_customers'] ?? 0, 0, ',', '.'); ?></div>
                        <div class="change">Pelanggan terdaftar</div>
                    </div>
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <div class="summary-card pending">
                        <h4><i class="fas fa-clock"></i> Pesanan Menunggu</h4>
                        <div class="value"><?php echo number_format($totals['pending_orders'] ?? 0, 0, ',', '.'); ?></div>
                        <div class="change">Perlu konfirmasi</div>
                    </div>
                </div>
            </div>

            <!-- Menu Cards -->
            <div class="row g-3 mb-4">
                <div class="col-6 col-md-3">
                    <div class="menu-card" onclick="showInventory()">
                        <div class="menu-icon d-flex align-items-center justify-content-center mx-auto mb-3">
                            <i class="fas fa-seedling"></i>
                        </div>
                        <h3>Gudang</h3>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="menu-card" onclick="showSales()">
                        <div class="menu-icon d-flex align-items-center justify-content-center mx-auto mb-3">
                            <i class="fas fa-leaf"></i>
                        </div>
                        <h3>Order Penjualan</h3>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="menu-card" onclick="showPurchaseOrders()">
                        <div class="menu-icon d-flex align-items-center justify-content-center mx-auto mb-3">
                            <i class="fas fa-clipboard-list"></i>
                        </div>
                        <h3>Order Pembelian</h3>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="menu-card" onclick="showSuppliers()">
                        <div class="menu-icon d-flex align-items-center justify-content-center mx-auto mb-3">
                            <i class="fas fa-spa"></i>
                        </div>
                        <h3>Supplier</h3>
                    </div>
                </div>
            </div>

            <!-- Tabs Navigation -->
            <ul class="nav nav-tabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="inventory-tab" data-bs-toggle="tab" data-bs-target="#inventory-content" type="button" role="tab">
                        <i class="fas fa-seedling me-2"></i>Gudang
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="orders-tab" data-bs-toggle="tab" data-bs-target="#orders-content" type="button" role="tab">
                        <i class="fas fa-file-alt me-2"></i>Pesanan
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="reporting-tab" data-bs-toggle="tab" data-bs-target="#reporting-content" type="button" role="tab" onclick="setTimeout(initializeCharts, 100)">
                        <i class="fas fa-chart-bar me-2"></i>Laporan
                    </button>
                </li>
            </ul>

            <!-- Tab Content -->
            <div class="tab-content bg-white rounded-3 border border-top-0" style="border-top-left-radius: 0 !important; border-top-right-radius: 0 !important;">
                <!-- Inventory Tab -->
                <div class="tab-pane fade show active" id="inventory-content" role="tabpanel">
                    <div class="p-4 border-bottom">
                        <h3 class="fs-5 fw-semibold mb-0">Gudang</h3>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Gambar</th>
                                    <th>Deskripsi</th>
                                    <th>Nama Produk</th>
                                    <th>Supplier</th>
                                    <th>Unit Dibeli</th>
                                    <th>Unit Terjual</th>
                                    <th>Total Pendapatan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($products as $product): ?>
                                    <tr style="cursor: pointer;" onclick="openProductDetail(<?php echo $product['id']; ?>)">
                                        <td>
                                            <div class="product-image">
                                                <?php if (isset($product['image_product']) && $product['image_product'] && file_exists('image/' . $product['image_product'])): ?>
                                                    <img src="image/<?php echo htmlspecialchars($product['image_product']); ?>"
                                                        alt="<?php echo htmlspecialchars($product['product_name']); ?>" class="img-fluid">
                                                <?php else: ?>
                                                    <i class="fas fa-seedling text-muted"></i>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="text-truncate" style="max-width: 200px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                        <?php echo htmlspecialchars($product['description'] ?? ''); ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($product['product_name']); ?></td>
                                        <td><?php echo htmlspecialchars($product['supplier_name'] ?? 'Tidak Diketahui'); ?></td>
                                        <td class="number-cell"><?php echo (int) $product['units_purchased']; ?></td>
                                        <td class="number-cell"><?php echo (int) $product['units_sold']; ?></td>
                                        <td class="revenue-cell">
                                            Rp <?php
                                            $revenue = $product['selling_price'] * $product['units_sold'];
                                            echo number_format($revenue, 0, ',', '.');
                                            ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Orders Tab -->
                <div class="tab-pane fade" id="orders-content" role="tabpanel">
                    <div class="p-4 border-bottom">
                        <h3 class="fs-5 fw-semibold mb-0">Pesanan Penjualan</h3>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Pelanggan</th>
                                    <th>Email</th>
                                    <th>Status</th>
                                    <th>Jumlah Pesanan</th>
                                    <th>Tanggal Pesanan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $no = 1; ?>
                                <?php foreach ($salesOrders as $order): ?>
                                    <tr style="cursor: pointer;" onclick="window.location.href='view_order.php?id=<?php echo $order['id']; ?>'">
                                        <td><?php echo $no++; ?></td>
                                        <td><?php echo htmlspecialchars($order['customer_name'] ?? 'Pelanggan Tidak Diketahui'); ?></td>
                                        <td><?php echo htmlspecialchars($order['customer_email'] ?? 'Email tidak tersedia'); ?></td>
                                        <td>
                                            <span class="status-badge">
                                                <?php echo ucfirst($order['status']); ?>
                                            </span>
                                        </td>
                                        <td class="number-cell">Rp <?php echo number_format($order['calculated_total'], 0, ',', '.'); ?></td>
                                        <td><?php echo date('d/m/Y', strtotime($order['order_date'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Reporting Tab -->
                <div class="tab-pane fade" id="reporting-content" role="tabpanel">
                    <div class="p-4 border-bottom">
                        <h3 class="fs-5 fw-semibold mb-0">Laporan</h3>
                    </div>
                    <div class="p-4">
                        <div class="row g-3">
                            <!-- Order Count by Customer -->
                            <div class="col-12 col-lg-6">
                                <div class="chart-card">
                                    <div class="chart-title">Total Pesanan per Pelanggan</div>
                                    <div class="chart-canvas">
                                        <canvas id="orderCountChart"></canvas>
                                    </div>
                                </div>
                            </div>

                            <!-- Inventory Levels -->
                            <div class="col-12 col-lg-6">
                                <div class="chart-card">
                                    <div class="chart-title">Level Inventori</div>
                                    <div class="chart-canvas">
                                        <canvas id="inventoryChart"></canvas>
                                    </div>
                                </div>
                            </div>

                            <!-- Customer Revenue -->
                            <div class="col-12">
                                <div class="chart-card">
                                    <div class="chart-title">Pendapatan per Pelanggan</div>
                                    <div class="chart-canvas">
                                        <canvas id="customerRevenueChart"></canvas>
                                    </div>
                                    <div class="update-time">
                                        Terakhir diperbarui pada <?php echo date('d/m/Y H:i'); ?>
                                    </div>
                                </div>
                            </div>

                            <!-- Monthly Revenue Trend -->
                            <div class="col-12">
                                <div class="chart-card">
                                    <div class="chart-title">Tren Pendapatan Bulanan</div>
                                    <div class="chart-canvas">
                                        <canvas id="monthlyRevenueChart"></canvas>
                                    </div>
                                    <div class="update-time">
                                        Data 12 bulan terakhir
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        // User Menu Toggle
        function toggleUserMenu() {
            const userAccount = document.querySelector('.user-account');
            const userMenu = document.getElementById('user-menu');
            userAccount.classList.toggle('active');
            userMenu.classList.toggle('show');
        }

        // Logout Confirmation
        function confirmLogout() {
            return confirm('Apakah Anda yakin ingin logout?');
        }

        // Mobile Sidebar Toggle
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            sidebar.classList.toggle('open');
        }

        // Menu Card Actions
        function showInventory() {
            window.location.href = "inventoryW.php";
        }

        function showSales() {
            window.location.href = "sales_orders.php";
        }

        function showPurchaseOrders() {
            window.location.href = "purschase_orders.php";
        }

        function showSuppliers() {
            window.location.href = "suppliers.php";
        }

        // Close user menu when clicking outside
        document.addEventListener('click', function (event) {
            const userAccount = document.querySelector('.user-account');
            const userMenu = document.getElementById('user-menu');

            if (!userAccount.contains(event.target)) {
                userAccount.classList.remove('active');
                userMenu.classList.remove('show');
            }
        });

        // Click product row to open detail
        function openProductDetail(productId) {
            window.location.href = 'info_product.php?id=' + productId;
        }

        // Initialize Charts
        function initializeCharts() {
            // Order Count by Customer Chart
            const orderCountData = <?php echo json_encode($orderCountData); ?>;
            const orderCountCtx = document.getElementById('orderCountChart').getContext('2d');
            
            new Chart(orderCountCtx, {
                type: 'bar',
                data: {
                    labels: orderCountData.map(item => item.customer_name || 'Tidak Diketahui'),
                    datasets: [{
                        label: 'Jumlah Pesanan',
                        data: orderCountData.map(item => parseInt(item.total_orders)),
                        backgroundColor: [
                            '#3B82F6', '#1D4ED8', '#2563EB', '#1E40AF', '#1E3A8A',
                            '#312E81', '#6366F1', '#4F46E5', '#4338CA', '#3730A3'
                        ],
                        borderRadius: 4,
                        borderSkipped: false,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return context.parsed.y + ' pesanan';
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                precision: 0,
                                callback: function(value) {
                                    return value + ' pesanan';
                                }
                            }
                        },
                        x: {
                            ticks: {
                                maxRotation: 45
                            }
                        }
                    }
                }
            });

            // Inventory Levels Chart
            const inventoryData = <?php echo json_encode($inventoryData); ?>;
            const inventoryCtx = document.getElementById('inventoryChart').getContext('2d');
            
            new Chart(inventoryCtx, {
                type: 'bar',
                data: {
                    labels: inventoryData.map(item => item.product_name),
                    datasets: [{
                        label: 'Stok Tersedia',
                        data: inventoryData.map(item => parseInt(item.stock_available)),
                        backgroundColor: [
                            '#10B981', '#059669', '#047857', '#065F46', '#064E3B',
                            '#F59E0B', '#D97706', '#B45309', '#92400E', '#78350F'
                        ],
                        borderRadius: 4,
                        borderSkipped: false,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return context.parsed.y + ' unit';
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return value + ' unit';
                                }
                            }
                        },
                        x: {
                            ticks: {
                                maxRotation: 45
                            }
                        }
                    }
                }
            });

            // Customer Revenue Chart
            const customerRevenueData = <?php echo json_encode($customerRevenueData); ?>;
            const customerRevenueCtx = document.getElementById('customerRevenueChart').getContext('2d');
            
            new Chart(customerRevenueCtx, {
                type: 'bar',
                data: {
                    labels: customerRevenueData.map(item => item.customer_name || 'Pelanggan Tidak Diketahui'),
                    datasets: [{
                        label: 'Pendapatan (Rp)',
                        data: customerRevenueData.map(item => parseFloat(item.total_revenue || 0)),
                        backgroundColor: [
                            '#F59E0B', '#10B981', '#EF4444', '#8B5CF6', '#06B6D4',
                            '#84CC16', '#F97316', '#EC4899', '#6366F1', '#14B8A6'
                        ],
                        borderRadius: 4,
                        borderSkipped: false,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return 'Rp ' + context.parsed.y.toLocaleString('id-ID');
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return 'Rp ' + value.toLocaleString('id-ID');
                                }
                            }
                        },
                        x: {
                            ticks: {
                                maxRotation: 45
                            }
                        }
                    }
                }
            });

            // Monthly Revenue Chart
            const monthlyRevenueData = <?php echo json_encode($monthlyRevenueData); ?>;
            const monthlyRevenueCtx = document.getElementById('monthlyRevenueChart').getContext('2d');
            
            new Chart(monthlyRevenueCtx, {
                type: 'line',
                data: {
                    labels: monthlyRevenueData.map(item => item.month_name),
                    datasets: [{
                        label: 'Pendapatan (Rp)',
                        data: monthlyRevenueData.map(item => parseFloat(item.total_revenue || 0)),
                        borderColor: '#3B82F6',
                        backgroundColor: 'rgba(59, 130, 246, 0.1)',
                        borderWidth: 3,
                        fill: true,
                        tension: 0.4,
                        pointBackgroundColor: '#3B82F6',
                        pointBorderColor: '#ffffff',
                        pointBorderWidth: 2,
                        pointRadius: 6,
                        pointHoverRadius: 8,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return 'Rp ' + context.parsed.y.toLocaleString('id-ID');
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return 'Rp ' + (value / 1000000).toFixed(1) + ' jt';
                                }
                            }
                        },
                        x: {
                            ticks: {
                                maxRotation: 45
                            }
                        }
                    }
                }
            });
        }
    </script>
</body>

</html>