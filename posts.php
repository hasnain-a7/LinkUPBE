<?php
require_once 'cors.php';
require_once 'database.php';
require_once 'auth.php';
require_once 'fcm.php';

$database = new Database();
$db = $database->getConnection();
$method = $_SERVER['REQUEST_METHOD'];
$token_data = Auth::getUserFromToken($db);

function formatPost($db, $row) {
    $likes_query = "SELECT user_id FROM post_likes WHERE post_id = :post_id";
    $likes_stmt = $db->prepare($likes_query);
    $likes_stmt->bindParam(':post_id', $row['id']);
    $likes_stmt->execute();
    $liked_by = $likes_stmt->fetchAll(PDO::FETCH_COLUMN);
    
    return [
        'id' => (string)$row['id'],
        'author' => [
            'id' => (string)$row['user_id'],
            'name' => $row['name'],
            'email' => $row['email'],
            'headline' => $row['headline'],
            'profileImage' => $row['profile_image']
        ],
        'content' => $row['content'],
        'imageUrl' => $row['image_url'],
        'timestamp' => $row['created_at'],
        'likes' => (int)$row['likes_count'],
        'comments' => (int)$row['comments_count'],
        'shares' => (int)$row['shares_count'],
        'likedBy' => array_map('strval', $liked_by)
    ];
}

// Get all posts
if ($method === 'GET' && !isset($_GET['action'])) {
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 20;
    $offset = ($page - 1) * $limit;
    
    try {
        $query = "SELECT p.*, u.name, u.email, u.headline, u.profile_image,
                  (SELECT COUNT(*) FROM post_likes WHERE post_id = p.id) as likes_count,
                  (SELECT COUNT(*) FROM comments WHERE post_id = p.id) as comments_count
                  FROM posts p JOIN users u ON p.user_id = u.id
                  ORDER BY p.created_at DESC LIMIT :limit OFFSET :offset";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindParam(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        
        $posts = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $posts[] = formatPost($db, $row);
        }
        
        http_response_code(200);
        echo json_encode(['success' => true, 'posts' => $posts]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed: ' . $e->getMessage()]);
    }
}
// get specific user's prost 
// Get posts of a specific user
else if ($method === 'GET' && isset($_GET['action']) && $_GET['action'] === 'user_posts' && isset($_GET['user_id'])) {

    $user_id = $_GET['user_id'];

    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 20;
    $offset = ($page - 1) * $limit;

    try {
        $query = "SELECT p.*, u.name, u.email, u.headline, u.profile_image,
                  (SELECT COUNT(*) FROM post_likes WHERE post_id = p.id) as likes_count,
                  (SELECT COUNT(*) FROM comments WHERE post_id = p.id) as comments_count
                  FROM posts p 
                  JOIN users u ON p.user_id = u.id
                  WHERE p.user_id = :user_id
                  ORDER BY p.created_at DESC
                  LIMIT :limit OFFSET :offset";

        $stmt = $db->prepare($query);
        $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
        $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindParam(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $posts = [];

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $posts[] = formatPost($db, $row);
        }

        http_response_code(200);
        echo json_encode([
            'success' => true,
            'user_id' => (int)$user_id,
            'posts' => $posts
        ]);

    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Failed: ' . $e->getMessage()
        ]);
    }
}

// Create post
// Create post with optional image upload
else if ($method === 'POST' && !isset($_GET['action'])) {
    if (!$token_data) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit();
    }

    // Check if multipart/form-data
    if (!isset($_POST['content'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Content is required']);
        exit();
    }

    $content = $_POST['content'];
    $image_url = null;

    // Handle image upload
    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = __DIR__ . '/uploads/posts/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }

        $file_tmp = $_FILES['image']['tmp_name'];
        $file_name = uniqid() . '_' . basename($_FILES['image']['name']);
        $target_file = $upload_dir . $file_name;

        if (move_uploaded_file($file_tmp, $target_file)) {
            // Save relative URL for API
            $image_url = 'uploads/posts/' . $file_name;
        }
    }

    try {
        $query = "INSERT INTO posts (user_id, content, image_url) VALUES (:user_id, :content, :image_url)";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':user_id', $token_data['user_id']);
        $stmt->bindParam(':content', $content);
        $stmt->bindParam(':image_url', $image_url);

        if ($stmt->execute()) {
            $post_id = $db->lastInsertId();
            $get_query = "SELECT p.*, u.name, u.email, u.headline, u.profile_image,
                          0 as likes_count, 0 as comments_count
                          FROM posts p JOIN users u ON p.user_id = u.id WHERE p.id = :post_id";
            $get_stmt = $db->prepare($get_query);
            $get_stmt->bindParam(':post_id', $post_id);
            $get_stmt->execute();

            $post = formatPost($db, $get_stmt->fetch(PDO::FETCH_ASSOC));
            http_response_code(201);
            echo json_encode(['success' => true, 'post' => $post]);
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Failed to create post']);
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed: ' . $e->getMessage()]);
    }
}

// Like/Unlike post
else if ($method === 'POST' && isset($_GET['action']) && $_GET['action'] === 'like' && isset($_GET['id'])) {
    if (!$token_data) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit();
    }

    $post_id = $_GET['id'];

    try {
        // Check if already liked
        $check_query = "SELECT id FROM post_likes WHERE post_id = :post_id AND user_id = :user_id";
        $check_stmt = $db->prepare($check_query);
        $check_stmt->bindParam(':post_id', $post_id);
        $check_stmt->bindParam(':user_id', $token_data['user_id']);
        $check_stmt->execute();

        if ($check_stmt->rowCount() > 0) {
            // Unlike
            $delete_query = "DELETE FROM post_likes WHERE post_id = :post_id AND user_id = :user_id";
            $delete_stmt = $db->prepare($delete_query);
            $delete_stmt->bindParam(':post_id', $post_id);
            $delete_stmt->bindParam(':user_id', $token_data['user_id']);
            $delete_stmt->execute();

            $update_query = "UPDATE posts SET likes_count = likes_count - 1 WHERE id = :post_id";
            $update_stmt = $db->prepare($update_query);
            $update_stmt->bindParam(':post_id', $post_id);
            $update_stmt->execute();

            $liked = false;
        } else {
            // Like
            $insert_query = "INSERT INTO post_likes (post_id, user_id) VALUES (:post_id, :user_id)";
            $insert_stmt = $db->prepare($insert_query);
            $insert_stmt->bindParam(':post_id', $post_id);
            $insert_stmt->bindParam(':user_id', $token_data['user_id']);
            $insert_stmt->execute();

            $update_query = "UPDATE posts SET likes_count = likes_count + 1 WHERE id = :post_id";
            $update_stmt = $db->prepare($update_query);
            $update_stmt->bindParam(':post_id', $post_id);
            $update_stmt->execute();

            $liked = true;

            // =========================
            // SEND FCM NOTIFICATION
            // =========================
            $post_owner_query = "SELECT u.id, u.name, f.token 
                                 FROM users u 
                                 LEFT JOIN device_tokens f ON u.id = f.user_id 
                                 WHERE u.id = (SELECT user_id FROM posts WHERE id = :post_id)";
            $stmt_owner = $db->prepare($post_owner_query);
            $stmt_owner->bindParam(':post_id', $post_id);
            $stmt_owner->execute();
            $post_owner = $stmt_owner->fetch(PDO::FETCH_ASSOC);

            if ($post_owner && !empty($post_owner['token']) && $post_owner['id'] != $token_data['user_id']) {
                sendFCMNotification(
                    $post_owner['token'],
                    'New Like!',
                    $token_data['name'] . ' liked your post',
                    ['post_id' => $post_id, 'type' => 'like']
                );
            }
        }

        // Return updated likes count
        $count_query = "SELECT likes_count FROM posts WHERE id = :post_id";
        $count_stmt = $db->prepare($count_query);
        $count_stmt->bindParam(':post_id', $post_id);
        $count_stmt->execute();
        $count = $count_stmt->fetch(PDO::FETCH_ASSOC)['likes_count'];

        http_response_code(200);
        echo json_encode(['success' => true, 'liked' => $liked, 'likesCount' => (int)$count]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed: ' . $e->getMessage()]);
    }
}

// GET NOTIFICATIONS (likes)
// ================================
else if ($method === 'GET' && isset($_GET['action']) && $_GET['action'] === 'notifications') {

    if (!$token_data) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit();
    }

    try {
        $query = "
            SELECT l.id AS like_id, l.post_id, l.user_id, l.created_at,
                   u.name, u.profile_image
            FROM post_likes l
            JOIN users u ON l.user_id = u.id
            JOIN posts p ON l.post_id = p.id
            WHERE p.user_id = :my_id
            ORDER BY l.created_at DESC
            LIMIT 50
        ";

        $stmt = $db->prepare($query);
        $stmt->bindParam(':my_id', $token_data['user_id'], PDO::PARAM_INT);
        $stmt->execute();

        $notifications = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $notifications[] = [
                'like_id' => (string)$row['like_id'],
                'post_id' => (string)$row['post_id'],
                'user_id' => (string)$row['user_id'],
                'name' => $row['name'],
                'profile_image' => $row['profile_image'],
                'timestamp' => $row['created_at'],
            ];
        }

        echo json_encode(['success' => true, 'notifications' => $notifications]);

    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }

    exit();
}

// Add comment
else if ($method === 'POST' && isset($_GET['action']) && $_GET['action'] === 'comment' && isset($_GET['id'])) {
    if (!$token_data) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit();
    }
    
    $post_id = $_GET['id'];
    $data = json_decode(file_get_contents("php://input"));
    
    if (empty($data->content)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Content is required']);
        exit();
    }
    
    try {
        $query = "INSERT INTO comments (post_id, user_id, content) VALUES (:post_id, :user_id, :content)";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':post_id', $post_id);
        $stmt->bindParam(':user_id', $token_data['user_id']);
        $stmt->bindParam(':content', $data->content);
        
        if ($stmt->execute()) {
            $comment_id = $db->lastInsertId();
            $update_query = "UPDATE posts SET comments_count = comments_count + 1 WHERE id = :post_id";
            $update_stmt = $db->prepare($update_query);
            $update_stmt->bindParam(':post_id', $post_id);
            $update_stmt->execute();
            
            $get_query = "SELECT c.*, u.name, u.email, u.headline, u.profile_image
                          FROM comments c JOIN users u ON c.user_id = u.id WHERE c.id = :comment_id";
            $get_stmt = $db->prepare($get_query);
            $get_stmt->bindParam(':comment_id', $comment_id);
            $get_stmt->execute();
            $comment_row = $get_stmt->fetch(PDO::FETCH_ASSOC);
            
            $comment = [
                'id' => (string)$comment_row['id'],
                'author' => [
                    'id' => (string)$comment_row['user_id'],
                    'name' => $comment_row['name'],
                    'email' => $comment_row['email'],
                    'headline' => $comment_row['headline'],
                    'profileImage' => $comment_row['profile_image']
                ],
                'content' => $comment_row['content'],
                'timestamp' => $comment_row['created_at'],
                'likes' => 0
            ];
            
            http_response_code(201);
            echo json_encode(['success' => true, 'comment' => $comment]);
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Failed to add comment']);
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed: ' . $e->getMessage()]);
    }
}

// Get comments
else if ($method === 'GET' && isset($_GET['action']) && $_GET['action'] === 'comments' && isset($_GET['id'])) {
    $post_id = $_GET['id'];
    
    try {
        $query = "SELECT c.*, u.name, u.email, u.headline, u.profile_image
                  FROM comments c JOIN users u ON c.user_id = u.id
                  WHERE c.post_id = :post_id ORDER BY c.created_at DESC";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':post_id', $post_id);
        $stmt->execute();
        
        $comments = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $comments[] = [
                'id' => (string)$row['id'],
                'author' => [
                    'id' => (string)$row['user_id'],
                    'name' => $row['name'],
                    'email' => $row['email'],
                    'headline' => $row['headline'],
                    'profileImage' => $row['profile_image']
                ],
                'content' => $row['content'],
                'timestamp' => $row['created_at'],
                'likes' => (int)$row['likes_count']
            ];
        }
        
        http_response_code(200);
        echo json_encode(['success' => true, 'comments' => $comments]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed: ' . $e->getMessage()]);
    }
}

// Share post
else if ($method === 'POST' && isset($_GET['action']) && $_GET['action'] === 'share' && isset($_GET['id'])) {
    if (!$token_data) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit();
    }
    
    $post_id = $_GET['id'];
    
    try {
        $insert_query = "INSERT INTO post_shares (post_id, user_id) VALUES (:post_id, :user_id)";
        $insert_stmt = $db->prepare($insert_query);
        $insert_stmt->bindParam(':post_id', $post_id);
        $insert_stmt->bindParam(':user_id', $token_data['user_id']);
        $insert_stmt->execute();
        
        $update_query = "UPDATE posts SET shares_count = shares_count + 1 WHERE id = :post_id";
        $update_stmt = $db->prepare($update_query);
        $update_stmt->bindParam(':post_id', $post_id);
        $update_stmt->execute();
        
        $count_query = "SELECT shares_count FROM posts WHERE id = :post_id";
        $count_stmt = $db->prepare($count_query);
        $count_stmt->bindParam(':post_id', $post_id);
        $count_stmt->execute();
        $count = $count_stmt->fetch(PDO::FETCH_ASSOC)['shares_count'];
        
        http_response_code(200);
        echo json_encode(['success' => true, 'sharesCount' => (int)$count]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed: ' . $e->getMessage()]);
    }
}

// Delete post
else if ($method === 'DELETE' && isset($_GET['id'])) {
    if (!$token_data) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit();
    }
    
    $post_id = $_GET['id'];
    
    try {
        $check_query = "SELECT user_id FROM posts WHERE id = :post_id";
        $check_stmt = $db->prepare($check_query);
        $check_stmt->bindParam(':post_id', $post_id);
        $check_stmt->execute();
        
        if ($check_stmt->rowCount() === 0) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Post not found']);
            exit();
        }
        
        $owner_id = $check_stmt->fetch(PDO::FETCH_ASSOC)['user_id'];
        
        if ($owner_id != $token_data['user_id']) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Forbidden']);
            exit();
        }
        
        $delete_query = "DELETE FROM posts WHERE id = :post_id";
        $delete_stmt = $db->prepare($delete_query);
        $delete_stmt->bindParam(':post_id', $post_id);
        $delete_stmt->execute();
        
        http_response_code(200);
        echo json_encode(['success' => true, 'message' => 'Deleted successfully']);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed: ' . $e->getMessage()]);
    }
}

else {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Endpoint not found']);
}
?>
