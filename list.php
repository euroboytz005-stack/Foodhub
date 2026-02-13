<?php
require "./db.php";

header('Content-Type: application/json');

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $search = isset($_GET['search']) ? trim($_GET['search']) : '';
        $area = isset($_GET['area']) ? trim($_GET['area']) : '';
        
        // Validate input lengths
        if (strlen($search) > 255) {
            http_response_code(400);
            echo json_encode(["error" => "Search term too long"]);
            exit;
        }
        
        if (strlen($area) > 100) {
            http_response_code(400);
            echo json_encode(["error" => "Area too long"]);
            exit;
        }
        
        $query = "SELECT id, name, description, cuisine, area, rating, delivery_time, phone, address, image_url 
                  FROM restaurants WHERE status = 'open'";
        
        $params = [];
        $types = '';
        
        if ($search) {
            $query .= " AND (name LIKE ? OR cuisine LIKE ? OR description LIKE ?)";
            $searchTerm = "%$search%";
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $types .= 'sss';
        }
        
        if ($area) {
            $query .= " AND area LIKE ?";
            $params[] = "%$area%";
            $types .= 's';
        }
        
        $query .= " ORDER BY rating DESC LIMIT 50";
        
        $stmt = $conn->prepare($query);
        
        if ($types) {
            $stmt->bind_param($types, ...$params);
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        http_response_code(200);
        echo json_encode(["status" => "success", "data" => $result->fetch_all(MYSQLI_ASSOC)]);
        
        $stmt->close();
    } else {
        http_response_code(405);
        echo json_encode(["error" => "Method not allowed"]);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["error" => "Server error", "message" => $e->getMessage()]);
}
?>
