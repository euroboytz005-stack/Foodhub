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
    
    $data = json_decode(file_get_contents("php://input"), true);
    
    if (!$data) {
        http_response_code(400);
        echo json_encode(["error" => "Invalid JSON input"]);
        exit;
    }
    
    if (!isset($data['order_id'], $data['menu_item_id'], $data['quantity'], $data['price'])) {
        http_response_code(400);
        echo json_encode(["error" => "Missing required fields"]);
        exit;
    }
    
    $order_id = intval($data['order_id']);
    $menu_item_id = intval($data['menu_item_id']);
    $quantity = intval($data['quantity']);
    $price = floatval($data['price']);
    
    // Validation
    if ($order_id <= 0 || $menu_item_id <= 0) {
        http_response_code(400);
        echo json_encode(["error" => "Invalid order or menu item ID"]);
        exit;
    }
    
    if ($quantity < 1 || $quantity > 999) {
        http_response_code(400);
        echo json_encode(["error" => "Quantity must be between 1 and 999"]);
        exit;
    }
    
    if ($price <= 0 || $price > 999999.99) {
        http_response_code(400);
        echo json_encode(["error" => "Invalid price"]);
        exit;
    }
    
    $stmt = $conn->prepare(
        "INSERT INTO order_items (order_id, menu_item_id, quantity, price_at_order) 
         VALUES (?, ?, ?, ?)"
    );
    
    $stmt->bind_param("iiid", $order_id, $menu_item_id, $quantity, $price);
    
    if ($stmt->execute()) {
        http_response_code(201);
        echo json_encode(["status" => "success", "message" => "Item added to order"]);
    } else {
        throw new Exception("Execute failed: " . $stmt->error);
    }
    
    $stmt->close();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["error" => "Server error", "message" => $e->getMessage()]);
}
?>