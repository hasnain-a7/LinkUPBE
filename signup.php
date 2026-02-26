<?php
require_once 'cors.php';
require_once 'database.php';
require_once 'auth.php';

$database = new Database();
$db = $database->getConnection();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'POST') {
    $data = json_decode(file_get_contents("php://input"));

    if (empty($data->name) || empty($data->email) || empty($data->password) || empty($data->headline)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'All fields are required']);
        exit();
    }

    try {
        $check_query = "SELECT id FROM users WHERE email = :email LIMIT 1";
        $check_stmt = $db->prepare($check_query);
        $check_stmt->bindParam(':email', $data->email);
        $check_stmt->execute();

        if ($check_stmt->rowCount() > 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Email already exists']);
            exit();
        }

        $hashed_password = password_hash($data->password, PASSWORD_DEFAULT);

        $query = "INSERT INTO users (name, email, password, headline) VALUES (:name, :email, :password, :headline)";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':name', $data->name);
        $stmt->bindParam(':email', $data->email);
        $stmt->bindParam(':password', $hashed_password);
        $stmt->bindParam(':headline', $data->headline);

        if ($stmt->execute()) {
            $user_id = $db->lastInsertId();
            
            // Generate simple API key
            $token = Auth::generateApiKey($user_id, $data->email);

            $user_data = [
                'id' => (string)$user_id,
                'name' => $data->name,
                'email' => $data->email,
                'headline' => $data->headline,
                'profileImage' => null,
                'coverImage' => null,
                'location' => null,
                'about' => null,
                'connections' => 0,
                'experience' => [],
                'education' => [],
                'skills' => []
            ];

            http_response_code(201);
            echo json_encode(['success' => true, 'token' => $token, 'user' => $user_data]);
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Failed to create user']);
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Signup failed: ' . $e->getMessage()]);
    }
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
}
?>
