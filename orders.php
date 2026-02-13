<?php
require "./db.php";
session_start();

header('Content-Type: application/json');

try {
    // Verify user is logged in
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode(['status' => 'error', 'error' => 'Unauthorized - Please login']);
        exit;
    }
    
    // Verify owner role
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'owner') {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'error' => 'Forbidden - Owner access required']);
        exit;
    }
    
    $user_id = intval($_SESSION['user_id']);
    $request_method = $_SERVER['REQUEST_METHOD'];
    
    // Get owner's restaurant
    $stmt = $conn->prepare("SELECT id FROM restaurants WHERE owner_id = ? LIMIT 1");
    
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $restaurant = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if (!$restaurant) {
        http_response_code(404);
        echo json_encode(['status' => 'error', 'error' => 'Restaurant not found']);
        exit;
    }
    
    $restaurant_id = $restaurant['id'];
    
    // GET - fetch restaurant orders
    if ($request_method === 'GET') {
        $status = isset($_GET['status']) ? trim($_GET['status']) : '';
        
        // Validate status
        if ($status && !in_array($status, ['pending', 'preparing', 'ready', 'delivered', 'cancelled'])) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Invalid status']);
            exit;
        }
        
        $query = "SELECT o.id, o.order_number, o.user_id, u.name as customer_name, u.phone, o.total_amount, o.status, 
                  o.delivery_address, o.created_at 
                  FROM orders o 
                  JOIN users u ON o.user_id = u.id 
                  WHERE o.restaurant_id = ?";
        $types = 'i';
        $params = [$restaurant_id];
        
        if ($status) {
            $query .= " AND o.status = ?";
            $types .= 's';
            $params[] = $status;
        }
        
        $query .= " ORDER BY o.created_at DESC LIMIT 100";
        
        $stmt = $conn->prepare($query);
        
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        
        http_response_code(200);
        echo json_encode(['status' => 'success', 'data' => $stmt->get_result()->fetch_all(MYSQLI_ASSOC)]);
        $stmt->close();
    }
    
    // PUT - update order status
    elseif ($request_method === 'PUT') {
        $data = json_decode(file_get_contents("php://input"), true);
        
        if (!$data) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Invalid JSON input']);
            exit;
        }
        
        if (!isset($data['order_id'], $data['status'])) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Missing required fields']);
            exit;
        }
        
        $order_id = intval($data['order_id']);
        $status = trim($data['status']);
        
        // Validation
        if ($order_id <= 0) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Invalid order ID']);
            exit;
        }
        
        $valid_statuses = ['pending', 'preparing', 'ready', 'delivered', 'cancelled'];
        if (!in_array($status, $valid_statuses)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Invalid status']);
            exit;
        }
        
        // Verify order belongs to this restaurant
        $stmt = $conn->prepare("SELECT id FROM orders WHERE id = ? AND restaurant_id = ? LIMIT 1");
        
        $stmt->bind_param('ii', $order_id, $restaurant_id);
        $stmt->execute();
        
        if (!$stmt->get_result()->fetch_assoc()) {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'error' => 'Order not found']);
            $stmt->close();
            exit;
        }
        $stmt->close();
        
        // Update order status
        $stmt = $conn->prepare("UPDATE orders SET status = ?, updated_at = NOW() WHERE id = ?");
        
        $stmt->bind_param('si', $status, $order_id);
        $stmt->execute();
        $stmt->close();
        
        http_response_code(200);
        echo json_encode(['status' => 'success', 'message' => 'Order status updated']);
    }
    
    else {
        http_response_code(405);
        echo json_encode(['status' => 'error', 'error' => 'Method not allowed']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'error' => 'Server error', 'message' => $e->getMessage()]);
}
