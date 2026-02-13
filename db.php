<?php
$conn = new mysqli("localhost", "root", "", "foodhub_db");

if ($conn->connect_error) {
    die(json_encode(["error" => "DB connection failed", "details" => $conn->connect_error]));
}

// Only show debug info when accessed directly
if (basename($_SERVER['PHP_SELF']) === 'db.php') {
    header("Content-Type: application/json");
    
    // Get list of all databases
    $databases_result = $conn->query("SHOW DATABASES");
    $databases = [];
    while ($row = $databases_result->fetch_assoc()) {
        $databases[] = $row['Database'];
    }

    // Get tables in foodhub_db
    $tables_result = $conn->query("SHOW TABLES FROM foodhub_db");
    $tables = [];
    while ($row = $tables_result->fetch_assoc()) {
        $tables[] = $row['Tables_in_foodhub_db'];
    }

    echo json_encode([
        "status" => "success",
        "message" => "Database connection successful",
        "database" => "foodhub_db",
        "server_info" => $conn->server_info,
        "all_databases" => $databases,
        "tables_in_foodhub_db" => $tables
    ], JSON_PRETTY_PRINT);
}
?>