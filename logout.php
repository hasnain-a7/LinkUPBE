<?php
require_once 'cors.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'POST') {
    http_response_code(200);
    echo json_encode(['success' => true, 'message' => 'Logged out successfully']);
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
}
?>
