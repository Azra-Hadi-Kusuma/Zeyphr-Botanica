<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Zephyr Botanica Dashboard</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="css/dashS_style.css">
</head>
<body>
    <!-- Mobile Toggle Button -->
    <button class="mobile-toggle" onclick="toggleSidebar()">
        <i class="fas fa-bars"></i>
    </button>

    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <div class="logo-container">
                <div class="logo">
                </div>
                <div class="brand-text">
                    <h2>Zephyr Botanica</h2>
                </div>
            </div>
        </div>

        <nav class="nav-menu">
            <div class="nav-item">
                <a href="#" class="nav-link active">
                    <div class="nav-icon">
                        <i class="fas fa-tachometer-alt"></i>
                    </div>
                    Dashboard
                </a>
            </div>
            <div class="nav-item">
                <a href="#" class="nav-link">
                    <div class="nav-icon">
                        <i class="fas fa-seedling"></i>
                    </div>
                    Inventory
                </a>
            </div>
            <div class="nav-item">
                <a href="#" class="nav-link">
                    <div class="nav-icon">
                        <i class="fas fa-leaf"></i>
                    </div>
                    Sales orders
                </a>
            </div>
            <div class="nav-item">
                <a href="#" class="nav-link">
                    <div class="nav-icon">
                        <i class="fas fa-file-invoice"></i>
                    </div>
                    Purchase orders
                </a>
            </div>
            <div class="nav-item">
                <a href="#" class="nav-link">
                    <div class="nav-icon">
                        <i class="fas fa-spa"></i>
                    </div>
                    Suppliers
                </a>
            </div>
        </nav>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Hero Header -->
        <div class="hero-header">
            <div class="hero-content">
                <h1>Welcome back, Isaac!</h1>
            </div>
            <div class="user-info">
                <div class="user-avatar">IL</div>
                <div class="user-details">
                    <h3>Isaac Lawan</h3>
                    <span>isaac@example.com</span>
                </div>
            </div>
        </div>

        <!-- Dashboard Content -->
        <div class="dashboard-content">
            <!-- Menu Cards -->
            <div class="menu-cards">
                <div class="menu-card" onclick="showInventory()">
                    <div class="menu-icon">
                        <i class="fas fa-seedling"></i>
                    </div>
                    <h3>Plants & Seeds</h3>
                    <p>View all botanical inventory</p>
                </div>

                <div class="menu-card" onclick="showSales()">
                    <div class="menu-icon">
                        <i class="fas fa-leaf"></i>
                    </div>
                    <h3>Sales</h3>
                    <p>Track your botanical sales</p>
                </div>

                <div class="menu-card" onclick="showPurchaseOrders()">
                    <div class="menu-icon">
                        <i class="fas fa-clipboard-list"></i>
                    </div>
                    <h3>Purchase Orders</h3>
                    <p>Manage plant orders</p>
                </div>

                <div class="menu-card" onclick="showSuppliers()">
                    <div class="menu-icon">
                        <i class="fas fa-spa"></i>
                    </div>
                    <h3>Suppliers</h3>
                    <p>Nurseries & garden centers</p>
                </div>
            </div>

            <!-- Tabs Navigation -->
            <div class="tabs-nav">
                <button class="tab-btn active" onclick="switchTab('inventory')">
                    <i class="fas fa-seedling"></i> Plants & Seeds
                </button>
                <button class="tab-btn" onclick="switchTab('orders')">
                    <i class="fas fa-file-alt"></i> Orders
                </button>
                <button class="tab-btn" onclick="switchTab('reporting')">
                    <i class="fas fa-chart-bar"></i> Analytics
                </button>
            </div>

            <!-- Content Section -->
            <div class="content-section">
                <div class="section-header">
                    <h3 class="section-title">Plants & Seeds Inventory</h3>
                </div>

                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Image</th>
                                <th>Description</th>
                                <th>Plant name</th>
                                <th>Units purchased</th>
                                <th>Units sold</th>
                                <th>Total revenue</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>
                                    <div class="product-image">
                                        <i class="fas fa-seedling"></i>
                                    </div>
                                </td>
                                <td>Beautiful flowering plant perfect for indoor decoration and air purification.</td>
                                <td>Peace Lily (Spathiphyllum)</td>
                                <td class="number-cell">45</td>
                                <td class="number-cell">38</td>
                                <td class="revenue-cell">$1140</td>
                            </tr>
                            <tr>
                                <td>
                                    <div class="product-image">
                                        <i class="fas fa-leaf"></i>
                                    </div>
                                </td>
                                <td>Low-maintenance succulent perfect for beginners and modern spaces.</td>
                                <td>Snake Plant (Sansevieria)</td>
                                <td class="number-cell">72</td>
                                <td class="number-cell">59</td>
                                <td class="revenue-cell">$1770</td>
                            </tr>
                            <tr>
                                <td>
                                    <div class="product-image">
                                        <i class="fas fa-tree"></i>
                                    </div>
                                </td>
                                <td>Elegant indoor tree with braided trunk, brings good fortune.</td>
                                <td>Money Tree (Pachira aquatica)</td>
                                <td class="number-cell">28</td>
                                <td class="number-cell">25</td>
                                <td class="revenue-cell">$1250</td>
                            </tr>
                            <tr>
                                <td>
                                    <div class="product-image">
                                        <i class="fas fa-spa"></i>
                                    </div>
                                </td>
                                <td>Trailing plant with heart-shaped leaves, perfect for hanging baskets.</td>
                                <td>Pothos (Epipremnum aureum)</td>
                                <td class="number-cell">89</td>
                                <td class="number-cell">76</td>
                                <td class="revenue-cell">$1520</td>
                            </tr>
                            <tr>
                                <td>
                                    <div class="product-image">
                                        <i class="fas fa-cannabis"></i>
                                    </div>
                                </td>
                                <td>Large tropical plant with split leaves, perfect statement piece.</td>
                                <td>Monstera Deliciosa</td>
                                <td class="number-cell">35</td>
                                <td class="number-cell">28</td>
                                <td class="revenue-cell">$2240</td>
                            </tr>
                            <tr>
                                <td>
                                    <div class="product-image">
                                        <i class="fas fa-envira"></i>
                                    </div>
                                </td>
                                <td>Small indoor tree perfect for bonsai and meditation spaces.</td>
                                <td>Ficus Bonsai (Ficus microcarpa)</td>
                                <td class="number-cell">18</td>
                                <td class="number-cell">15</td>
                                <td class="revenue-cell">$1800</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer Badge -->
    <div class="footer-badge">
        <a href="#" class="softr-badge">
            <div class="softr-flag"></div>
            Made with Softr
        </a>
    </div>

    <script>
        // Mobile Sidebar Toggle
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            sidebar.classList.toggle('open');
        }

        // Tab Switching
        function switchTab(tabName) {
            // Remove active class from all tabs
            document.querySelectorAll('.tab-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            
            // Add active class to clicked tab
            event.target.classList.add('active');
            
            // Update content based on tab
            const sectionTitle = document.querySelector('.section-title');
            switch(tabName) {
                case 'inventory':
                    sectionTitle.textContent = 'Inventory';
                    break;
                case 'orders':
                    sectionTitle.textContent = 'Orders';
                    break;
                case 'reporting':
                    sectionTitle.textContent = 'Reports & Analytics';
                    break;
            }
        }

        // Menu Card Actions
        function showInventory() {
            switchTab('inventory');
            document.querySelector('.tab-btn').click();
        }

        function showSales() {
            alert('Sales module coming soon!');
        }

        function showPurchaseOrders() {
            alert('Purchase Orders module coming soon!');
        }

        function showSuppliers() {
            alert('Suppliers module coming soon!');
        }

        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', function(e) {
            const sidebar = document.getElementById('sidebar');
            const toggle = document.querySelector('.mobile-toggle');
            
            if (window.innerWidth <= 768 && 
                !sidebar.contains(e.target) && 
                !toggle.contains(e.target)) {
                sidebar.classList.remove('open');
            }
        });

        // Handle window resize
        window.addEventListener('resize', function() {
            const sidebar = document.getElementById('sidebar');
            if (window.innerWidth > 768) {
                sidebar.classList.remove('open');
            }
        });
    </script>
</body>
</html>