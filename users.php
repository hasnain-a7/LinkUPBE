<?php
require_once 'cors.php';
require_once 'database.php';
require_once 'auth.php';

$database = new Database();
$db = $database->getConnection();
$method = $_SERVER['REQUEST_METHOD'];
$token_data = Auth::getUserFromToken($db);

function getUserData($db, $user_id) {
    $query = "SELECT id, name, email, headline, profile_image, cover_image, 
              location, about, connections FROM users WHERE id = :user_id LIMIT 1";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':user_id', $user_id);
    $stmt->execute();
    
    if ($stmt->rowCount() === 0) return null;
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    $exp_query = "SELECT * FROM experience WHERE user_id = :user_id ORDER BY is_current_role DESC";
    $exp_stmt = $db->prepare($exp_query);
    $exp_stmt->bindParam(':user_id', $user_id);
    $exp_stmt->execute();
    $experience = $exp_stmt->fetchAll(PDO::FETCH_ASSOC);

    $edu_query = "SELECT * FROM education WHERE user_id = :user_id ORDER BY start_year DESC";
    $edu_stmt = $db->prepare($edu_query);
    $edu_stmt->bindParam(':user_id', $user_id);
    $edu_stmt->execute();
    $education = $edu_stmt->fetchAll(PDO::FETCH_ASSOC);

    $skill_query = "SELECT skill_name FROM skills WHERE user_id = :user_id";
    $skill_stmt = $db->prepare($skill_query);
    $skill_stmt->bindParam(':user_id', $user_id);
    $skill_stmt->execute();
    $skills = $skill_stmt->fetchAll(PDO::FETCH_COLUMN);

    $formatted_experience = array_map(function($exp) {
        return [
            'title' => $exp['title'],
            'company' => $exp['company'],
            'startDate' => $exp['start_date'],
            'endDate' => $exp['end_date'],
            'description' => $exp['description'],
            'isCurrentRole' => (bool)$exp['is_current_role']
        ];
    }, $experience);

    $formatted_education = array_map(function($edu) {
        return [
            'school' => $edu['school'],
            'degree' => $edu['degree'],
            'fieldOfStudy' => $edu['field_of_study'],
            'startYear' => $edu['start_year'],
            'endYear' => $edu['end_year'],
            'description' => $edu['description']
        ];
    }, $education);

    return [
        'id' => (string)$user['id'],
        'name' => $user['name'],
        'email' => $user['email'],
        'headline' => $user['headline'],
        'profileImage' => $user['profile_image'],
        'coverImage' => $user['cover_image'],
        'location' => $user['location'],
        'about' => $user['about'],
        'connections' => (int)$user['connections'],
        'experience' => $formatted_experience,
        'education' => $formatted_education,
        'skills' => $skills
    ];
}

// Get current user
if ($method === 'GET' && isset($_GET['action']) && $_GET['action'] === 'me') {
    if (!$token_data) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit();
    }
    $user_data = getUserData($db, $token_data['user_id']);
    if ($user_data) {
        http_response_code(200);
        echo json_encode(['success' => true, 'user' => $user_data]);
    } else {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'User not found']);
    }
}

// Get user by ID
else if ($method === 'GET' && isset($_GET['id'])) {
    $user_id = $_GET['id'];
    $user_data = getUserData($db, $user_id);
    if ($user_data) {
        http_response_code(200);
        echo json_encode(['success' => true, 'user' => $user_data]);
    } else {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'User not found']);
    }
}

// Update profile
// Update profile with optional profile/cover images
else if ($method === 'POST' && isset($_GET['action']) && $_GET['action'] === 'profile') {
    if (!$token_data) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit();
    }

    // Check if multipart/form-data
    $content = isset($_POST['content']) ? $_POST['content'] : null;
    $headline = isset($_POST['headline']) ? $_POST['headline'] : null;
    $location = isset($_POST['location']) ? $_POST['location'] : null;
    $about = isset($_POST['about']) ? $_POST['about'] : null;
    $skills = isset($_POST['skills']) ? json_decode($_POST['skills'], true) : null;

    $profileImageUrl = null;
    $coverImageUrl = null;

    // Upload profile image
    if (isset($_FILES['profileImage']) && $_FILES['profileImage']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = __DIR__ . '/uploads/users/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

        $file_tmp = $_FILES['profileImage']['tmp_name'];
        $file_name = 'profile_' . uniqid() . '_' . basename($_FILES['profileImage']['name']);
        $target_file = $upload_dir . $file_name;

        if (move_uploaded_file($file_tmp, $target_file)) {
            $profileImageUrl = 'uploads/users/' . $file_name;
        }
    }

    // Upload cover image
    if (isset($_FILES['coverImage']) && $_FILES['coverImage']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = __DIR__ . '/uploads/users/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

        $file_tmp = $_FILES['coverImage']['tmp_name'];
        $file_name = 'cover_' . uniqid() . '_' . basename($_FILES['coverImage']['name']);
        $target_file = $upload_dir . $file_name;

        if (move_uploaded_file($file_tmp, $target_file)) {
            $coverImageUrl = 'uploads/users/' . $file_name;
        }
    }

    try {
        $db->beginTransaction();

        // Update text fields
        $updates = [];
        $params = [':user_id' => $token_data['user_id']];

        if ($content !== null) { $updates[] = "about = :about"; $params[':about'] = $content; }
        if ($headline !== null) { $updates[] = "headline = :headline"; $params[':headline'] = $headline; }
        if ($location !== null) { $updates[] = "location = :location"; $params[':location'] = $location; }
        if ($profileImageUrl !== null) { $updates[] = "profile_image = :profile_image"; $params[':profile_image'] = $profileImageUrl; }
        if ($coverImageUrl !== null) { $updates[] = "cover_image = :cover_image"; $params[':cover_image'] = $coverImageUrl; }

        if (!empty($updates)) {
            $query = "UPDATE users SET " . implode(', ', $updates) . " WHERE id = :user_id";
            $stmt = $db->prepare($query);
            $stmt->execute($params);
        }

        // Update skills
        if ($skills && is_array($skills)) {
            $delete_query = "DELETE FROM skills WHERE user_id = :user_id";
            $delete_stmt = $db->prepare($delete_query);
            $delete_stmt->bindParam(':user_id', $token_data['user_id']);
            $delete_stmt->execute();

            if (!empty($skills)) {
                $insert_query = "INSERT INTO skills (user_id, skill_name) VALUES (:user_id, :skill_name)";
                $insert_stmt = $db->prepare($insert_query);

                foreach ($skills as $skill) {
                    $insert_stmt->bindParam(':user_id', $token_data['user_id']);
                    $insert_stmt->bindParam(':skill_name', $skill);
                    $insert_stmt->execute();
                }
            }
        }

        $db->commit();

        $user_data = getUserData($db, $token_data['user_id']);
        http_response_code(200);
        echo json_encode(['success' => true, 'user' => $user_data]);

    } catch (Exception $e) {
        $db->rollBack();
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Update failed: ' . $e->getMessage()]);
    }
}

// Get user posts
else if ($method === 'GET' && isset($_GET['action']) && $_GET['action'] === 'posts' && isset($_GET['id'])) {
    $user_id = $_GET['id'];
    
    try {
        $query = "SELECT p.*, u.name, u.email, u.headline, u.profile_image,
                  (SELECT COUNT(*) FROM post_likes WHERE post_id = p.id) as likes_count,
                  (SELECT COUNT(*) FROM comments WHERE post_id = p.id) as comments_count
                  FROM posts p JOIN users u ON p.user_id = u.id
                  WHERE p.user_id = :user_id ORDER BY p.created_at DESC";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->execute();
        
        $posts = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $likes_query = "SELECT user_id FROM post_likes WHERE post_id = :post_id";
            $likes_stmt = $db->prepare($likes_query);
            $likes_stmt->bindParam(':post_id', $row['id']);
            $likes_stmt->execute();
            $liked_by = $likes_stmt->fetchAll(PDO::FETCH_COLUMN);
            
            $posts[] = [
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
        
        http_response_code(200);
        echo json_encode(['success' => true, 'posts' => $posts]);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed: ' . $e->getMessage()]);
    }
}
// Search users by name or headline
else if ($method === 'GET' && isset($_GET['action']) && $_GET['action'] === 'search' && isset($_GET['query'])) {
    $query_text = '%' . $_GET['query'] . '%'; // Wildcard search
    try {
        $query = "SELECT id, name, headline, profile_image, location 
                  FROM users 
                  WHERE name LIKE :query OR headline LIKE :query
                  LIMIT 10"; // limit results for performance
        
        $stmt = $db->prepare($query);
        $stmt->bindValue(':query', $query_text); // <-- use bindValue here
        $stmt->execute();
        
        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = [
                'id' => (string)$row['id'],
                'name' => $row['name'],
                'headline' => $row['headline'],
                'profileImage' => $row['profile_image'],
                'location' => $row['location'],
            ];
        }

        http_response_code(200);
        echo json_encode(['success' => true, 'users' => $results]);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Search failed: ' . $e->getMessage()]);
    }
}

else {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Endpoint not found']);
}
?>
