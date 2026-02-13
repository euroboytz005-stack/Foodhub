<?php
require "./db.php";
session_start();

header('Content-Type: application/json');

try {
    // GET - current user info
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        if (isset($_SESSION['user_id'])) {
            $user_id = intval($_SESSION['user_id']);
            
            $stmt = $conn->prepare("SELECT id, name, email, phone, address, role FROM users WHERE id = ? LIMIT 1");
            
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            
            if ($user) {
                http_response_code(200);
                echo json_encode([
                    'status' => 'success',
                    'logged_in' => true,
                    'user' => $user
                ]);
            } else {
                http_response_code(404);
                echo json_encode([
                    'status' => 'error',
                    'logged_in' => false,
                    'message' => 'User not found'
                ]);
            }
            
            $stmt->close();
        } else {
            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'logged_in' => false,
                'user' => null
            ]);
        }
    } else {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["error" => "Server error", "message" => $e->getMessage()]);
}
?>
