<?php
require "./db.php";

header('Content-Type: application/json');

try {
    $data = json_decode(file_get_contents("php://input"), true);
    
    if (!$data) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Invalid JSON input"]);
        exit;
    }
    
    // Input validation
    if (!isset($data['name'], $data['email'], $data['password'], $data['role'])) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Missing required fields"]);
        exit;
    }
    
    $name = trim($data['name']);
    $email = filter_var(trim($data['email']), FILTER_VALIDATE_EMAIL);
    $password = $data['password'];
    $role = trim($data['role']);
    
    // Validation
    if (!$email) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Invalid email format"]);
        exit;
    }
    
    if (strlen($password) < 6) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Password must be at least 6 characters"]);
        exit;
    }
    
    if (strlen($name) < 2 || strlen($name) > 100) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Name must be between 2 and 100 characters"]);
        exit;
    }
    
    if (!in_array($role, ['admin', 'owner', 'customer'])) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Invalid role"]);
        exit;
    }
    
    $hash = password_hash($password, PASSWORD_DEFAULT);
    
    $stmt = $conn->prepare(
        "INSERT INTO users (name, email, password, role, status) VALUES (?, ?, ?, ?, 'active')"
    );
    

    $stmt->bind_param("ssss", $name, $email, $hash, $role);
    
    if ($stmt->execute()) {
        http_response_code(201);
        echo json_encode(["status" => "success", "message" => "User registered successfully"]);
    } else {
        if (strpos($stmt->error, 'Duplicate entry') !== false) {
            http_response_code(409);
            echo json_encode(["status" => "error", "message" => "Email already registered"]);
        } else {
            throw new Exception("Execute failed: " . $stmt->error);
        }
    }
    
    $stmt->close();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Server error: " . $e->getMessage()]);
}
