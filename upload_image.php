<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

ini_set('display_errors', 1);
error_reporting(E_ALL);

$uploadDir = 'image/';

// Create upload directory if it doesn't exist
if (!file_exists($uploadDir)) {
    if (!mkdir($uploadDir, 0755, true)) {
        echo json_encode(['success' => false, 'message' => 'Failed to create upload directory']);
        exit;
    }
}

// Check if directory is writable
if (!is_writable($uploadDir)) {
    echo json_encode(['success' => false, 'message' => 'Upload directory is not writable']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['image'])) {
    $file = $_FILES['image'];

    // Check for upload errors
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errorMessages = [
            UPLOAD_ERR_INI_SIZE => 'File is too large (server limit)',
            UPLOAD_ERR_FORM_SIZE => 'File is too large (form limit)',
            UPLOAD_ERR_PARTIAL => 'File was only partially uploaded',
            UPLOAD_ERR_NO_FILE => 'No file was uploaded',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
            UPLOAD_ERR_EXTENSION => 'File upload stopped by extension'
        ];
        
        $message = isset($errorMessages[$file['error']]) ? $errorMessages[$file['error']] : 'Unknown upload error';
        echo json_encode(['success' => false, 'message' => $message]);
        exit;
    }

    // Validate file
    $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
    $maxSize = 10 * 1024 * 1024; // 10MB

    // Check file size
    if ($file['size'] > $maxSize) {
        echo json_encode(['success' => false, 'message' => 'File too large. Maximum size is 10MB']);
        exit;
    }

    // Check if file is empty
    if ($file['size'] === 0) {
        echo json_encode(['success' => false, 'message' => 'File is empty']);
        exit;
    }

    // Verify file type using both mime_content_type and file extension
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    // Also check using getimagesize for additional validation
    $imageInfo = getimagesize($file['tmp_name']);
    if ($imageInfo === false) {
        echo json_encode(['success' => false, 'message' => 'File is not a valid image']);
        exit;
    }

    if (!in_array($mimeType, $allowedTypes)) {
        echo json_encode(['success' => false, 'message' => 'Invalid file type. Allowed: JPEG, PNG, GIF, WebP']);
        exit;
    }

    // Generate unique filename
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    // Validate extension
    $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    if (!in_array($extension, $allowedExtensions)) {
        echo json_encode(['success' => false, 'message' => 'Invalid file extension']);
        exit;
    }

    // Generate unique filename with timestamp and random string
    $uniqueId = uniqid('img_', true);
    $timestamp = time();
    $filename = $uniqueId . '_' . $timestamp . '.' . $extension;
    $filepath = $uploadDir . $filename;

    // Ensure filename is unique
    $counter = 1;
    while (file_exists($filepath)) {
        $filename = $uniqueId . '_' . $timestamp . '_' . $counter . '.' . $extension;
        $filepath = $uploadDir . $filename;
        $counter++;
    }

    // Move uploaded file
    if (move_uploaded_file($file['tmp_name'], $filepath)) {
        // Verify file was actually moved and exists
        if (file_exists($filepath)) {
            // Set proper file permissions
            chmod($filepath, 0644);
            
            echo json_encode([
                'success' => true,
                'filename' => $filename,
                'filepath' => $filepath,
                'filesize' => filesize($filepath),
                'filetype' => $mimeType,
                'message' => 'Image uploaded successfully'
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'File upload failed - file not found after move']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to move uploaded file']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'No image provided or invalid request method']);
}
?>