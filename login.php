<?php
require_once 'cors.php';
require_once 'database.php';
require_once 'auth.php';

$database = new Database();
$db = $database->getConnection();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'POST') {
    $data = json_decode(file_get_contents("php://input"));

    if (empty($data->email) || empty($data->password)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Email and password are required']);
        exit();
    }

    try {
        $query = "SELECT id, name, email, password, headline, profile_image, cover_image, 
                  location, about, connections FROM users WHERE email = :email LIMIT 1";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':email', $data->email);
        $stmt->execute();

        if ($stmt->rowCount() > 0) {
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (password_verify($data->password, $row['password'])) {
                // Get experience
                $exp_query = "SELECT * FROM experience WHERE user_id = :user_id ORDER BY is_current_role DESC";
                $exp_stmt = $db->prepare($exp_query);
                $exp_stmt->bindParam(':user_id', $row['id']);
                $exp_stmt->execute();
                $experience = $exp_stmt->fetchAll(PDO::FETCH_ASSOC);

                // Get education
                $edu_query = "SELECT * FROM education WHERE user_id = :user_id ORDER BY start_year DESC";
                $edu_stmt = $db->prepare($edu_query);
                $edu_stmt->bindParam(':user_id', $row['id']);
                $edu_stmt->execute();
                $education = $edu_stmt->fetchAll(PDO::FETCH_ASSOC);

                // Get skills
                $skill_query = "SELECT skill_name FROM skills WHERE user_id = :user_id";
                $skill_stmt = $db->prepare($skill_query);
                $skill_stmt->bindParam(':user_id', $row['id']);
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

                // Generate simple API key
                $token = Auth::generateApiKey($row['id'], $row['email']);

                $user_data = [
                    'id' => (string)$row['id'],
                    'name' => $row['name'],
                    'email' => $row['email'],
                    'headline' => $row['headline'],
                    'profileImage' => $row['profile_image'],
                    'coverImage' => $row['cover_image'],
                    'location' => $row['location'],
                    'about' => $row['about'],
                    'connections' => (int)$row['connections'],
                    'experience' => $formatted_experience,
                    'education' => $formatted_education,
                    'skills' => $skills
                ];

                http_response_code(200);
                echo json_encode(['success' => true, 'token' => $token, 'user' => $user_data]);
            } else {
                http_response_code(401);
                echo json_encode(['success' => false, 'message' => 'Invalid credentials']);
            }
        } else {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'User not found']);
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Login failed: ' . $e->getMessage()]);
    }
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
}
?>
