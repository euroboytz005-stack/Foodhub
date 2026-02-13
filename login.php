<?php
require "./db.php";
session_start();

header('Content-Type: application/json');

try {
    $data = json_decode(file_get_contents("php://input"), true);
    
    if (!$data) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Invalid JSON input"]);
        exit;
    }
    
    if (!isset($data['email'], $data['password'])) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Email and password required"]);
        exit;
    }
    
    $email = filter_var(trim($data['email']), FILTER_VALIDATE_EMAIL);
    $password = $data['password'];
    
    if (!$email) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Invalid email format"]);
        exit;
    }
    
    if (strlen($password) < 1) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Password required"]);
        exit;
    }
    
    $stmt = $conn->prepare(
        "SELECT id, password, role, status FROM users WHERE email = ? LIMIT 1"
    );
    
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $res = $stmt->get_result();
    
    if ($user = $res->fetch_assoc()) {
        if ($user['status'] !== 'active') {
            http_response_code(403);
            echo json_encode(["status" => "error", "message" => "Account is inactive or suspended"]);
            $stmt->close();
            exit;
        }
        
        if (password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['role'] = $user['role'];
            
            http_response_code(200);
            echo json_encode([
                "status" => "success",
                "message" => "Login successful",
                "role" => $user['role']
            ]);
        } else {
            http_response_code(401);
            echo json_encode(["status" => "error", "message" => "Invalid password"]);
        }
    } else {
        http_response_code(404);
        echo json_encode(["status" => "error", "message" => "User not found"]);
    }
    
    $stmt->close();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Server error"]);
}
