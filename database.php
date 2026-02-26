<?php
/**
 * Database Configuration
 */

class Database {
    private $host = "localhost";
    private $db_name = "pkbgnu_linkedin_clone";
    private $username = "pkbgnu_linkedin_clone";
    private $password = "linkedin_clone";
    private $charset = "utf8mb4";
    
    public $conn;

    public function getConnection() {
        $this->conn = null;
        try {
            $dsn = "mysql:host=" . $this->host . ";dbname=" . $this->db_name . ";charset=" . $this->charset;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];
            $this->conn = new PDO($dsn, $this->username, $this->password, $options);
        } catch(PDOException $exception) {
            echo json_encode(['success' => false, 'message' => 'Connection error: ' . $exception->getMessage()]);
            exit();
        }
        return $this->conn;
    }
}
?>
