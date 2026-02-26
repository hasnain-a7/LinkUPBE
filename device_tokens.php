<?php
// device_tokens.php - Store and manage FCM device tokens
require_once 'cors.php';
require_once 'database.php';
require_once 'auth.php';

$database = new Database();
$db = $database->getConnection();
$method = $_SERVER['REQUEST_METHOD'];
$token_data = Auth::getUserFromToken($db);

// Store/Update FCM token
if ($method === 'POST') {
    if (!$token_data) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit();
    }

    $data = json_decode(file_get_contents("php://input"));

    if (empty($data->fcm_token)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'FCM token is required']);
        exit();
    }

    $fcm_token = $data->fcm_token;
    $user_id = $token_data['user_id'];

    try {
        // Check if token already exists for this user
        $check_query = "SELECT id FROM device_tokens WHERE user_id = :user_id";
        $check_stmt = $db->prepare($check_query);
        $check_stmt->bindParam(':user_id', $user_id);
        $check_stmt->execute();

        if ($check_stmt->rowCount() > 0) {
            // Update existing token
            $update_query = "UPDATE device_tokens SET token = :token, updated_at = CURRENT_TIMESTAMP WHERE user_id = :user_id";
            $update_stmt = $db->prepare($update_query);
            $update_stmt->bindParam(':token', $fcm_token);
            $update_stmt->bindParam(':user_id', $user_id);
            $update_stmt->execute();

            http_response_code(200);
            echo json_encode([
                'success' => true,
                'message' => 'FCM token updated successfully'
            ]);
        } else {
            // Insert new token
            $insert_query = "INSERT INTO device_tokens (user_id, token) VALUES (:user_id, :token)";
            $insert_stmt = $db->prepare($insert_query);
            $insert_stmt->bindParam(':user_id', $user_id);
            $insert_stmt->bindParam(':token', $fcm_token);
            $insert_stmt->execute();

            http_response_code(201);
            echo json_encode([
                'success' => true,
                'message' => 'FCM token stored successfully'
            ]);
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Failed to store token: ' . $e->getMessage()
        ]);
    }
}

// Get FCM token for a user
else if ($method === 'GET' && isset($_GET['user_id'])) {
    if (!$token_data) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit();
    }

    $user_id = $_GET['user_id'];

    try {
        $query = "SELECT token FROM device_tokens WHERE user_id = :user_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->execute();

        if ($stmt->rowCount() > 0) {
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            http_response_code(200);
            echo json_encode([
                'success' => true,
                'token' => $row['token']
            ]);
        } else {
            http_response_code(404);
            echo json_encode([
                'success' => false,
                'message' => 'No token found for this user'
            ]);
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Failed: ' . $e->getMessage()
        ]);
    }
}

// Delete FCM token (logout)
else if ($method === 'DELETE') {
    if (!$token_data) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit();
    }

    $user_id = $token_data['user_id'];

    try {
        $query = "DELETE FROM device_tokens WHERE user_id = :user_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->execute();

        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => 'FCM token deleted successfully'
        ]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Failed: ' . $e->getMessage()
        ]);
    }
}

else {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
}
?>