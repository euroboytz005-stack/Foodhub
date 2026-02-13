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
    
    // Verify owner role
    if ($_SESSION['role'] !== 'owner') {
        http_response_code(403);
        echo json_encode(["error" => "Forbidden - Owner access required"]);
        exit;
    }
    
    $data = json_decode(file_get_contents("php://input"), true);
    
    if (!$data) {
        http_response_code(400);
        echo json_encode(["error" => "Invalid JSON input"]);
        exit;
    }
    
    if (!isset($data['restaurant_id'], $data['name'], $data['price'])) {
        http_response_code(400);
        echo json_encode(["error" => "Missing required fields"]);
        exit;
    }
    
    $restaurant_id = intval($data['restaurant_id']);
    $name = trim($data['name']);
    $price = floatval($data['price']);
    $description = isset($data['description']) ? trim($data['description']) : '';
    $category = isset($data['category']) ? trim($data['category']) : '';
    
    // Validation
    if ($restaurant_id <= 0) {
        http_response_code(400);
        echo json_encode(["error" => "Invalid restaurant ID"]);
        exit;
    }
    
    if (strlen($name) < 2 || strlen($name) > 100) {
        http_response_code(400);
        echo json_encode(["error" => "Name must be between 2 and 100 characters"]);
        exit;
    }
    
    if ($price <= 0 || $price > 999999.99) {
        http_response_code(400);
        echo json_encode(["error" => "Price must be greater than 0"]);
        exit;
    }
    
    if (strlen($description) > 500) {
        http_response_code(400);
        echo json_encode(["error" => "Description cannot exceed 500 characters"]);
        exit;
    }
    
    if (strlen($category) > 50) {
        http_response_code(400);
        echo json_encode(["error" => "Category cannot exceed 50 characters"]);
        exit;
    }
    
    $stmt = $conn->prepare(
        "INSERT INTO menu_items (restaurant_id, name, description, price, category) 
         VALUES (?, ?, ?, ?, ?)"
    );
    
    $stmt->bind_param("issds", $restaurant_id, $name, $description, $price, $category);
    
    if ($stmt->execute()) {
        http_response_code(201);
        echo json_encode(["status" => "success", "message" => "Menu item added"]);
    } else {
        throw new Exception("Execute failed: " . $stmt->error);
    }
    
    $stmt->close();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["error" => "Server error", "message" => $e->getMessage()]);
}
?>