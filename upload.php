<?php
require_once 'cors.php';
require_once 'database.php';
require_once 'auth.php';

$database = new Database();
$db = $database->getConnection();
$token_data = Auth::getUserFromToken($db);
$method = $_SERVER['REQUEST_METHOD'];

if (!$token_data) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$upload_dir = 'uploads/';
$allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
$max_file_size = 5 * 1024 * 1024; // 5MB

if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0755, true);
}

$subdirs = ['profiles', 'covers', 'posts'];
foreach ($subdirs as $subdir) {
    $path = $upload_dir . $subdir;
    if (!file_exists($path)) {
        mkdir($path, 0755, true);
    }
}

function generateUniqueFilename($original_name) {
    $extension = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
    return uniqid() . '_' . time() . '.' . $extension;
}

function getFileUrl($filename, $type = 'posts') {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://";
    $host = $_SERVER['HTTP_HOST'];
    $base_path = dirname($_SERVER['PHP_SELF']);
    return $protocol . $host . $base_path . '/uploads/' . $type . '/' . $filename;
}

if ($method === 'POST') {
    if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'No file uploaded or upload error']);
        exit();
    }
    
    $file = $_FILES['image'];
    $upload_type = isset($_POST['type']) ? $_POST['type'] : 'posts';
    
    if (!in_array($upload_type, ['profiles', 'covers', 'posts'])) {
        $upload_type = 'posts';
    }
    
    $file_type = mime_content_type($file['tmp_name']);
    if (!in_array($file_type, $allowed_types)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid file type']);
        exit();
    }
    
    if ($file['size'] > $max_file_size) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'File too large. Max 5MB']);
        exit();
    }
    
    try {
        $filename = generateUniqueFilename($file['name']);
        $upload_path = $upload_dir . $upload_type . '/' . $filename;
        
        if (move_uploaded_file($file['tmp_name'], $upload_path)) {
            $file_url = getFileUrl($filename, $upload_type);
            
            if ($upload_type === 'profiles') {
                $query = "UPDATE users SET profile_image = :image_url WHERE id = :user_id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':image_url', $file_url);
                $stmt->bindParam(':user_id', $token_data['user_id']);
                $stmt->execute();
            } else if ($upload_type === 'covers') {
                $query = "UPDATE users SET cover_image = :image_url WHERE id = :user_id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':image_url', $file_url);
                $stmt->bindParam(':user_id', $token_data['user_id']);
                $stmt->execute();
            }
            
            http_response_code(200);
            echo json_encode([
                'success' => true,
                'message' => 'File uploaded successfully',
                'imageUrl' => $file_url,
                'filename' => $filename,
                'type' => $upload_type
            ]);
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Failed to move uploaded file']);
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Upload failed: ' . $e->getMessage()]);
    }
}

else if ($method === 'DELETE') {
    $data = json_decode(file_get_contents("php://input"));
    
    if (empty($data->imageUrl)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Image URL is required']);
        exit();
    }
    
    try {
        $image_url = $data->imageUrl;
        $filename = basename($image_url);
        
        if (strpos($image_url, '/profiles/') !== false) {
            $type = 'profiles';
        } else if (strpos($image_url, '/covers/') !== false) {
            $type = 'covers';
        } else {
            $type = 'posts';
        }
        
        $file_path = $upload_dir . $type . '/' . $filename;
        
        if (file_exists($file_path)) {
            if (unlink($file_path)) {
                http_response_code(200);
                echo json_encode(['success' => true, 'message' => 'File deleted successfully']);
            } else {
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Failed to delete file']);
            }
        } else {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'File not found']);
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Delete failed: ' . $e->getMessage()]);
    }
}

else {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
}
?>
