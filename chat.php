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

// GET: fetch messages with a user
if ($method === 'GET' && isset($_GET['user_id'])) {
    $userId = $_GET['user_id'];

    try {
        $query = "SELECT * FROM messages 
                  WHERE (sender_id = :me AND receiver_id = :user)
                     OR (sender_id = :user2 AND receiver_id = :me2)
                  ORDER BY created_at ASC";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':me', $currentUserId);
        $stmt->bindParam(':me2', $currentUserId);
        $stmt->bindParam(':user', $userId);
        $stmt->bindParam(':user2', $userId);
        $stmt->execute();

        $messages = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $messages[] = [
                'sender_id' => (string)$row['sender_id'],
                'receiver_id' => (string)$row['receiver_id'],
                'text' => $row['text'],
                'created_at' => $row['created_at'],
            ];
        }

        echo json_encode(['success' => true, 'messages' => $messages]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

// POST: send message
else if ($method === 'POST') {
    $data = json_decode(file_get_contents("php://input"), true);
    $receiverId = $data['receiver_id'] ?? null;
    $text = trim($data['text'] ?? '');

    if (!$receiverId || $text === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'receiver_id and text are required']);
        exit();
    }

    try {
        $query = "INSERT INTO messages (sender_id, receiver_id, text, created_at) 
                  VALUES (:sender, :receiver, :text, NOW())";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':sender', $currentUserId);
        $stmt->bindParam(':receiver', $receiverId);
        $stmt->bindParam(':text', $text);
        $stmt->execute();

        echo json_encode([
            'success' => true,
            'message' => 'Message sent',
            'sender_id' => (string)$currentUserId,
        ]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

else {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Endpoint not found']);
}
?>
