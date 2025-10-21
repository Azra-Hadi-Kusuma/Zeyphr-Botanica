<?php
include "koneksi.php";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Ambil data dari form
    $product_name = mysqli_real_escape_string($koneksi, $_POST['product_name']);
    $description = mysqli_real_escape_string($koneksi, $_POST['description']);
    $supplier_id = (int)$_POST['supplier_id'];
    $purchase_price = (float)$_POST['purchase_price'];
    $selling_price = (float)$_POST['selling_price'];
    $stock_available = isset($_POST['stock_available']) ? (int)$_POST['stock_available'] : 0;
    $units_sold = 0;
    
    // Handle image upload
    $image_product = '';
    if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] == 0) {
        $uploadDir = 'image/';
        
        // Create directory if not exists
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        $file = $_FILES['product_image'];
        $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
        $maxSize = 10 * 1024 * 1024; // 10MB
        
        // Validate file type
        if (in_array($file['type'], $allowedTypes)) {
            // Validate file size
            if ($file['size'] <= $maxSize) {
                // Generate unique filename
                $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
                $filename = uniqid() . '_' . time() . '.' . $extension;
                $filepath = $uploadDir . $filename;
                
                // Move uploaded file
                if (move_uploaded_file($file['tmp_name'], $filepath)) {
                    $image_path = $filepath;
                } else {
                    die("Error: Failed to upload image");
                }
            } else {
                die("Error: File size too large (max 10MB)");
            }
        } else {
            die("Error: Invalid file type. Only JPG, PNG, GIF allowed");
        }
    }
    
    // Insert data ke database
    $sql = "INSERT INTO products (product_name, description, supplier_id, purchase_price, selling_price, stock_available, units_sold, image_path) 
            VALUES ('$product_name', '$description', $supplier_id, $purchase_price, $selling_price, $stock_available, $units_sold, '$image_path')";
    
    if (mysqli_query($koneksi, $sql)) {
        // Success - redirect back to inventory page
        echo "<script>
                alert('Product added successfully!');
                window.location.href = 'inventoryW.php';
              </script>";
    } else {
        // Error
        echo "<script>
                alert('Error adding product: " . mysqli_error($koneksi) . "');
                window.history.back();
              </script>";
    }
} else {
    // If not POST request, redirect back
    header("Location: inventoryW.php");
    exit();
}
?>