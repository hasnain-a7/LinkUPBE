<?php

require_once 'cors.php';
require_once 'database.php';
require_once 'auth.php';

$database = new Database();
$db = $database->getConnection();
$method = $_SERVER['REQUEST_METHOD'];

$token_data = Auth::getUserFromToken($db);

if (!$token_data) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$currentUserId = $token_data['user_id'];


// ================================
// GET SUGGESTIONS
// ================================
if ($method === 'GET' && isset($_GET['action']) && $_GET['action'] === 'suggestions') {

    try {

        $query = "
            SELECT id, name, email, headline, profile_image, connections
            FROM users
            WHERE id != :current_user
            ORDER BY id DESC
        ";

        $stmt = $db->prepare($query);
        $stmt->bindParam(':current_user', $currentUserId, PDO::PARAM_INT);
        $stmt->execute();

        $suggestions = [];

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

            $suggestions[] = [
                'id' => (string)$row['id'],
                'name' => $row['name'],
                'email' => $row['email'],
                'headline' => $row['headline'],
                'profileImage' => $row['profile_image'],
                'connections' => (int)$row['connections']
            ];
        }

        echo json_encode([
            'success' => true,
            'suggestions' => $suggestions
        ]);

    } catch (Exception $e) {

        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }

    exit();
}


// ================================
// GET PENDING REQUESTS
// ================================
if ($method === 'GET' && isset($_GET['action']) && $_GET['action'] === 'pending') {

    try {

        $query = "
            SELECT c.id AS request_id, c.created_at,
                   u.id AS user_id, u.name, u.email, u.headline, u.profile_image, u.connections
            FROM connections c
            JOIN users u ON u.id = c.sender_id
            WHERE c.receiver_id = :current_user
              AND c.status = 'pending'
            ORDER BY c.created_at DESC
        ";

        $stmt = $db->prepare($query);
        $stmt->bindParam(':current_user', $currentUserId, PDO::PARAM_INT);
        $stmt->execute();

        $requests = [];

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

            $requests[] = [
                'request_id' => (string)$row['request_id'],
                'user' => [
                    'id' => (string)$row['user_id'],
                    'name' => $row['name'],
                    'email' => $row['email'],
                    'headline' => $row['headline'],
                    'profileImage' => $row['profile_image'],
                    'connections' => (int)$row['connections']
                ],
                'created_at' => $row['created_at']
            ];
        }

        echo json_encode([
            'success' => true,
            'requests' => $requests
        ]);

    } catch (Exception $e) {

        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }

    exit();
}


// ================================
// GET MY CONNECTIONS
// ================================
if ($method === 'GET' && isset($_GET['action']) && $_GET['action'] === 'my-connections') {

    try {

        $query = "
            SELECT u.id, u.name, u.email, u.headline, u.profile_image, u.connections
            FROM connections c
            JOIN users u
              ON u.id = IF(c.sender_id = :current_user, c.receiver_id, c.sender_id)
            WHERE (c.sender_id = :current_user2 OR c.receiver_id = :current_user3)
              AND c.status = 'accepted'
            ORDER BY u.name ASC
        ";

        $stmt = $db->prepare($query);
        $stmt->bindParam(':current_user', $currentUserId, PDO::PARAM_INT);
        $stmt->bindParam(':current_user2', $currentUserId, PDO::PARAM_INT);
        $stmt->bindParam(':current_user3', $currentUserId, PDO::PARAM_INT);
        $stmt->execute();

        $connections = [];

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

            $connections[] = [
                'id' => (string)$row['id'],
                'name' => $row['name'],
                'email' => $row['email'],
                'headline' => $row['headline'],
                'profileImage' => $row['profile_image'],
                'connections' => (int)$row['connections']
            ];
        }

        echo json_encode([
            'success' => true,
            'connections' => $connections
        ]);

    } catch (Exception $e) {

        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }

    exit();
}


// ================================
// GET CONNECTION STATUS
// ================================
if ($method === 'GET' && isset($_GET['action']) && $_GET['action'] === 'status' && isset($_GET['user_id'])) {

    $userId = $_GET['user_id'];

    try {

        $query = "
            SELECT *
            FROM connections
            WHERE (sender_id = :me AND receiver_id = :other)
               OR (sender_id = :other2 AND receiver_id = :me2)
            LIMIT 1
        ";

        $stmt = $db->prepare($query);
        $stmt->bindParam(':me', $currentUserId, PDO::PARAM_INT);
        $stmt->bindParam(':me2', $currentUserId, PDO::PARAM_INT);
        $stmt->bindParam(':other', $userId, PDO::PARAM_INT);
        $stmt->bindParam(':other2', $userId, PDO::PARAM_INT);
        $stmt->execute();

        if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

            echo json_encode([
                'success' => true,
                'status' => $row['status'],
                'is_sender' => $row['sender_id'] == $currentUserId,
                'request_id' => (string)$row['id']
            ]);

        } else {

            echo json_encode([
                'success' => true,
                'status' => 'none',
                'is_sender' => false,
                'request_id' => null
            ]);
        }

    } catch (Exception $e) {

        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }

    exit();
}


// ================================
// SEND CONNECTION REQUEST
// ================================
if ($method === 'POST' && !isset($_GET['action'])) {

    $data = json_decode(file_get_contents("php://input"), true);
    $receiverId = $data['receiver_id'] ?? null;

    if (!$receiverId) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'receiver_id required']);
        exit();
    }

    if ($receiverId == $currentUserId) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Cannot connect with yourself']);
        exit();
    }

    try {

        // Prevent duplicates
        $check = "
            SELECT * FROM connections
            WHERE (sender_id = :me AND receiver_id = :other)
               OR (sender_id = :other2 AND receiver_id = :me2)
        ";

        $stmt = $db->prepare($check);
        $stmt->bindParam(':me', $currentUserId, PDO::PARAM_INT);
        $stmt->bindParam(':me2', $currentUserId, PDO::PARAM_INT);
        $stmt->bindParam(':other', $receiverId, PDO::PARAM_INT);
        $stmt->bindParam(':other2', $receiverId, PDO::PARAM_INT);
        $stmt->execute();

        if ($stmt->rowCount() > 0) {

            $existing = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($existing['status'] === 'accepted') {
                echo json_encode(['success' => false, 'message' => 'Already connected']);
                exit();
            }

            if ($existing['status'] === 'pending') {
                echo json_encode(['success' => false, 'message' => 'Request already pending']);
                exit();
            }
        }

        // Insert request
        $query = "
            INSERT INTO connections (sender_id, receiver_id, status)
            VALUES (:sender, :receiver, 'pending')
        ";

        $stmt = $db->prepare($query);
        $stmt->bindParam(':sender', $currentUserId, PDO::PARAM_INT);
        $stmt->bindParam(':receiver', $receiverId, PDO::PARAM_INT);
        $stmt->execute();

        echo json_encode([
            'success' => true,
            'message' => 'Connection request sent',
            'request_id' => (string)$db->lastInsertId()
        ]);

    } catch (Exception $e) {

        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }

    exit();
}


// ================================
// ACCEPT / REJECT REQUEST
// ================================
if ($method === 'POST' && isset($_GET['action']) && isset($_GET['id'])) {

    $requestId = $_GET['id'];
    $action = $_GET['action'];

    try {

        $check = "
            SELECT * FROM connections
            WHERE id = :id AND receiver_id = :me
        ";

        $stmt = $db->prepare($check);
        $stmt->bindParam(':id', $requestId, PDO::PARAM_INT);
        $stmt->bindParam(':me', $currentUserId, PDO::PARAM_INT);
        $stmt->execute();

        if ($stmt->rowCount() == 0) {
            echo json_encode(['success' => false, 'message' => 'Request not found']);
            exit();
        }

        $request = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($action === 'accept') {

            $update = "UPDATE connections SET status='accepted' WHERE id=:id";
            $stmt = $db->prepare($update);
            $stmt->bindParam(':id', $requestId, PDO::PARAM_INT);
            $stmt->execute();

            // Increase connection count
            $db->prepare("UPDATE users SET connections = connections + 1 WHERE id = ?")
               ->execute([$request['sender_id']]);

            $db->prepare("UPDATE users SET connections = connections + 1 WHERE id = ?")
               ->execute([$request['receiver_id']]);

            echo json_encode(['success' => true, 'message' => 'Connection accepted']);

        } elseif ($action === 'reject') {

            $update = "UPDATE connections SET status='rejected' WHERE id=:id";
            $stmt = $db->prepare($update);
            $stmt->bindParam(':id', $requestId, PDO::PARAM_INT);
            $stmt->execute();

            echo json_encode(['success' => true, 'message' => 'Request rejected']);

        } else {

            echo json_encode(['success' => false, 'message' => 'Invalid action']);
        }

    } catch (Exception $e) {

        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }

    exit();
}


// ================================
// FALLBACK
// ================================
http_response_code(404);
echo json_encode(['success' => false, 'message' => 'Endpoint not found']);

?>
