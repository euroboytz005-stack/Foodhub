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
    
    // GET cart
    if ($request_method === 'GET') {
        $stmt = $conn->prepare("SELECT c.id, c.restaurant_id, c.subtotal, 
                               GROUP_CONCAT(JSON_OBJECT('id', ci.id, 'menu_item_id', ci.menu_item_id, 
                               'name', m.name, 'quantity', ci.quantity, 'price', m.price) SEPARATOR ',') as items
                               FROM carts c 
                               LEFT JOIN cart_items ci ON c.id = ci.cart_id 
                               LEFT JOIN menu_items m ON ci.menu_item_id = m.id 
                               WHERE c.user_id = ? 
                               GROUP BY c.id");
        
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $cart = $result->fetch_assoc();
        
        if ($cart && $cart['items']) {
            $cart['items'] = json_decode('[' . $cart['items'] . ']', true);
        } else {
            $cart = null;
        }
        
        http_response_code(200);
        echo json_encode(['status' => 'success', 'data' => $cart]);
        $stmt->close();
    }
    
    // POST - add to cart
    elseif ($request_method === 'POST') {
        $data = json_decode(file_get_contents("php://input"), true);
        
        if (!$data) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Invalid JSON input']);
            exit;
        }
        
        if (!isset($data['restaurant_id'], $data['menu_item_id'], $data['quantity'])) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Missing required fields']);
            exit;
        }
        
        $restaurant_id = intval($data['restaurant_id']);
        $menu_item_id = intval($data['menu_item_id']);
        $quantity = intval($data['quantity']);
        
        // Validation
        if ($restaurant_id <= 0 || $menu_item_id <= 0) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Invalid restaurant or menu item ID']);
            exit;
        }
        
        if ($quantity < 1 || $quantity > 999) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Quantity must be between 1 and 999']);
            exit;
        }
        
        // Get menu item price and availability
        $stmt = $conn->prepare("SELECT price FROM menu_items WHERE id = ? AND restaurant_id = ? AND is_available = 1");
        
        $stmt->bind_param('ii', $menu_item_id, $restaurant_id);
        $stmt->execute();
        $item = $stmt->get_result()->fetch_assoc();
        
        if (!$item) {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'error' => 'Menu item not found or unavailable']);
            $stmt->close();
            exit;
        }
        
        $price = floatval($item['price']);
        $stmt->close();
        
        // Get or create cart
        $stmt = $conn->prepare("SELECT id FROM carts WHERE user_id = ? AND restaurant_id = ?");
        
        $stmt->bind_param('ii', $user_id, $restaurant_id);
        $stmt->execute();
        $cart = $stmt->get_result()->fetch_assoc();
        
        if (!$cart) {
            $stmt = $conn->prepare("INSERT INTO carts (user_id, restaurant_id, subtotal) VALUES (?, ?, 0)");
            $stmt->bind_param('ii', $user_id, $restaurant_id);
            $stmt->execute();
            $cart_id = $conn->insert_id;
            $stmt->close();
        } else {
            $cart_id = $cart['id'];
            $stmt->close();
        }
        
        // Add/update cart item with unique constraint
        $stmt = $conn->prepare("INSERT INTO cart_items (cart_id, menu_item_id, quantity, price) 
                               VALUES (?, ?, ?, ?) 
                               ON DUPLICATE KEY UPDATE quantity = quantity + ?, updated_at = NOW");
        
        $stmt->bind_param('iiidi', $cart_id, $menu_item_id, $quantity, $price, $quantity);
        $stmt->execute();
        $stmt->close();
        
        // Update cart subtotal
        $stmt = $conn->prepare("UPDATE carts SET subtotal = (SELECT COALESCE(SUM(quantity * price), 0) FROM cart_items WHERE cart_id = ?) WHERE id = ?");
        
        $stmt->bind_param('ii', $cart_id, $cart_id);
        $stmt->execute();
        $stmt->close();
        
        http_response_code(201);
        echo json_encode(['status' => 'success', 'message' => 'Item added to cart']);
    }
    
    // PUT - update cart item quantity
    elseif ($request_method === 'PUT') {
        $data = json_decode(file_get_contents("php://input"), true);
        
        if (!$data) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Invalid JSON input']);
            exit;
        }
        
        if (!isset($data['cart_item_id'], $data['quantity'])) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Missing required fields']);
            exit;
        }
        
        $cart_item_id = intval($data['cart_item_id']);
        $quantity = intval($data['quantity']);
        
        // Validation
        if ($cart_item_id <= 0) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Invalid cart item ID']);
            exit;
        }
        
        if ($quantity < 0 || $quantity > 999) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Quantity must be between 0 and 999']);
            exit;
        }
        
        if ($quantity === 0) {
            // Delete item
            $stmt = $conn->prepare("DELETE FROM cart_items WHERE id = ?");
        } else {
            // Update quantity
            $stmt = $conn->prepare("UPDATE cart_items SET quantity = ?, updated_at = NOW() WHERE id = ?");
        }
        
        if ($quantity === 0) {
            $stmt->bind_param('i', $cart_item_id);
        } else {
            $stmt->bind_param('ii', $quantity, $cart_item_id);
        }
        $stmt->execute();
        $stmt->close();
        
        // Update cart subtotal
        $stmt = $conn->prepare("UPDATE carts SET subtotal = (SELECT COALESCE(SUM(quantity * price), 0) FROM cart_items WHERE cart_id = (SELECT cart_id FROM cart_items WHERE id = ? LIMIT 1)) WHERE id = (SELECT cart_id FROM cart_items WHERE id = ? LIMIT 1)");
        
        $stmt->bind_param('ii', $cart_item_id, $cart_item_id);
        $stmt->execute();
        $stmt->close();
        
        http_response_code(200);
        echo json_encode(['status' => 'success', 'message' => 'Cart updated']);
    }
    
    // DELETE - clear cart
    elseif ($request_method === 'DELETE') {
        $restaurant_id = isset($_GET['restaurant_id']) ? intval($_GET['restaurant_id']) : null;
        
        if ($restaurant_id && $restaurant_id <= 0) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'error' => 'Invalid restaurant ID']);
            exit;
        }
        
        if ($restaurant_id) {
            $stmt = $conn->prepare("DELETE FROM carts WHERE user_id = ? AND restaurant_id = ?");
            $stmt->bind_param('ii', $user_id, $restaurant_id);
        } else {
            $stmt = $conn->prepare("DELETE FROM carts WHERE user_id = ?");
            $stmt->bind_param('i', $user_id);
        }
        
        $stmt->execute();
        $stmt->close();
        
        http_response_code(200);
        echo json_encode(['status' => 'success', 'message' => 'Cart cleared']);
    }
    
    else {
        http_response_code(405);
        echo json_encode(['status' => 'error', 'error' => 'Method not allowed']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'error' => 'Server error', 'message' => $e->getMessage()]);
}
