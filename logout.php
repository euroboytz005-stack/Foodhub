<?php
header('Content-Type: application/json');

try {
    session_start();
    session_destroy();
    
    http_response_code(200);
    echo json_encode(["status" => "success", "message" => "Logged out successfully"]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["error" => "Server error", "message" => $e->getMessage()]);
}
