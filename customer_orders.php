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
    
    $user_id = intval($_SESSION['user_id']);
    $request_method = $_SERVER['REQUEST_METHOD'];
    
    // POST - create order
    if ($request_method === 'POST') {
        $data = json_decode(file_get_contents("php://input"), true);
        
        if (!$data) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Invalid JSON input']);
            exit;
        }
        
        if (!isset($data['restaurant_id'], $data['delivery_address'])) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Missing required fields']);
            exit;
        }
        
        $restaurant_id = intval($data['restaurant_id']);
        $delivery_address = trim($data['delivery_address']);
        $delivery_phone = isset($data['delivery_phone']) ? trim($data['delivery_phone']) : '';
        $notes = isset($data['notes']) ? trim($data['notes']) : '';
        $payment_method = isset($data['payment_method']) ? trim($data['payment_method']) : 'cash';
        
        // Validation
        if ($restaurant_id <= 0) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Invalid restaurant ID']);
            exit;
        }
        
        if (strlen($delivery_address) < 5 || strlen($delivery_address) > 255) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Delivery address must be between 5 and 255 characters']);
            exit;
        }
        
        if (strlen($delivery_phone) > 20) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Phone must not exceed 20 characters']);
            exit;
        }
        
        if (strlen($notes) > 500) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Notes must not exceed 500 characters']);
            exit;
        }
        
        if (!in_array($payment_method, ['mpesa', 'tigo', 'card', 'cash'])) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Invalid payment method']);
            exit;
        }
        
        // Get cart for validation
        $stmt = $conn->prepare("SELECT id, subtotal FROM carts WHERE user_id = ? AND restaurant_id = ?");
        
        $stmt->bind_param('ii', $user_id, $restaurant_id);
        $stmt->execute();
        $cart = $stmt->get_result()->fetch_assoc();
        
        if (!$cart) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Cart not found']);
            $stmt->close();
            exit;
        }
        
        $cart_id = $cart['id'];
        $total_amount = floatval($cart['subtotal']);
        $stmt->close();
        
        if ($total_amount <= 0) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Cart total must be greater than 0']);
            exit;
        }
        
        // Get cart items
        $stmt = $conn->prepare("SELECT menu_item_id, quantity FROM cart_items WHERE cart_id = ?");
        
        $stmt->bind_param('i', $cart_id);
        $stmt->execute();
        $cart_items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        
        if (empty($cart_items)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Cart is empty']);
            exit;
        }
        
        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Generate unique order number
            $order_number = 'ORD-' . date('Ymd') . '-' . uniqid();
            
            // Create order
            $status = 'pending';
            $stmt = $conn->prepare("INSERT INTO orders (order_number, user_id, restaurant_id, total_amount, delivery_address, delivery_phone, special_instructions, payment_method, status) 
                                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            
            $stmt->bind_param('siidssss', $order_number, $user_id, $restaurant_id, $total_amount, $delivery_address, $delivery_phone, $notes, $status);
            $stmt->execute();
            
            $order_id = $conn->insert_id;
            $stmt->close();
            
            // Add order items
            $stmt = $conn->prepare("INSERT INTO order_items (order_id, menu_item_id, quantity, price_at_order) VALUES (?, ?, ?, ?)");
            
            foreach ($cart_items as $item) {
                // Get current price
                $price_stmt = $conn->prepare("SELECT price FROM menu_items WHERE id = ?");
                $price_stmt->bind_param('i', $item['menu_item_id']);
                $price_stmt->execute();
                $price_data = $price_stmt->get_result()->fetch_assoc();
                $price_stmt->close();
                
                $price = floatval($price_data['price']);
                
                $stmt->bind_param('iiid', $order_id, $item['menu_item_id'], $item['quantity'], $price);
                $stmt->execute();
            }
            $stmt->close();
            
            // Create payment record
            $payment_status = 'pending';
            $stmt = $conn->prepare("INSERT INTO payments (order_id, amount, payment_method, payment_status) VALUES (?, ?, ?, ?)");
            
            $stmt->bind_param('idss', $order_id, $total_amount, $payment_method, $payment_status);
            $stmt->execute();
            $stmt->close();
            
            // Clear cart
            $stmt = $conn->prepare("DELETE FROM cart_items WHERE cart_id = ?");
            $stmt->bind_param('i', $cart_id);
            $stmt->execute();
            $stmt->close();
            
            $stmt = $conn->prepare("DELETE FROM carts WHERE id = ?");
            $stmt->bind_param('i', $cart_id);
            $stmt->execute();
            $stmt->close();
            
            $conn->commit();
            
            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => 'Order placed successfully',
                'order_id' => $order_id,
                'order_number' => $order_number,
                'total_amount' => $total_amount
            ]);
            
        } catch (Exception $e) {
            $conn->rollback();
            throw $e;
        }
    }
    
    // GET - fetch orders
    elseif ($request_method === 'GET') {
        $order_id = isset($_GET['id']) ? intval($_GET['id']) : null;
        
        if ($order_id && $order_id <= 0) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Invalid order ID']);
            exit;
        }
        
        if ($order_id) {
            // Get specific order with items
            $stmt = $conn->prepare("SELECT o.id, o.order_number, o.restaurant_id, o.total_amount, o.status, o.delivery_address, o.created_at,
                                   GROUP_CONCAT(JSON_OBJECT('id', oi.id, 'menu_item_id', oi.menu_item_id, 'quantity', oi.quantity, 'price', oi.price_at_order) SEPARATOR ',') as items
                                   FROM orders o 
                                   LEFT JOIN order_items oi ON o.id = oi.order_id 
                                   WHERE o.id = ? AND o.user_id = ?
                                   GROUP BY o.id");
            
            $stmt->bind_param('ii', $order_id, $user_id);
            $stmt->execute();
            $result = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            
            if (!$result) {
                http_response_code(404);
                echo json_encode(['status' => 'error', 'error' => 'Order not found']);
                exit;
            }
            
            if ($result && $result['items']) {
                $result['items'] = json_decode('[' . $result['items'] . ']', true);
            }
            
            http_response_code(200);
            echo json_encode(['status' => 'success', 'data' => $result]);
        } else {
            // Get all orders for user
            $status = isset($_GET['status']) ? trim($_GET['status']) : '';
            
            // Validate status
            if ($status && !in_array($status, ['pending', 'preparing', 'ready', 'delivered', 'cancelled'])) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'error' => 'Invalid status']);
                exit;
            }
            
            $query = "SELECT id, order_number, restaurant_id, total_amount, status, created_at FROM orders WHERE user_id = ?";
            $types = 'i';
            $params = [$user_id];
            
            if ($status) {
                $query .= " AND status = ?";
                $types .= 's';
                $params[] = $status;
            }
            
            $query .= " ORDER BY created_at DESC LIMIT 50";
            
            $stmt = $conn->prepare($query);
            
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            
            http_response_code(200);
            echo json_encode(['status' => 'success', 'data' => $stmt->get_result()->fetch_all(MYSQLI_ASSOC)]);
            $stmt->close();
        }
    }
    
    else {
        http_response_code(405);
        echo json_encode(['status' => 'error', 'error' => 'Method not allowed']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'error' => 'Server error', 'message' => $e->getMessage()]);
}
