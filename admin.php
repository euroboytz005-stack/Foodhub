<?php
require "./db.php";
session_start();

header('Content-Type: application/json');

try {
    // Verify user is logged in
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode(["error" => "Unauthorized - Please login"]);
        exit;
    }
    
    // Verify admin role
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode(["error" => "Forbidden - Admin access required"]);
        exit;
    }
    
    $stmt = $conn->prepare("SELECT id, name, email, role, status FROM users ORDER BY created_at DESC");
    
    $stmt->execute();
    $result = $stmt->get_result();
    $users = $result->fetch_all(MYSQLI_ASSOC);
    
    http_response_code(200);
    echo json_encode(["status" => "success", "data" => $users]);
    
    $stmt->close();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["error" => "Server error", "message" => $e->getMessage()]);
}
