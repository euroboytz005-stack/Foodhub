<?php
// FoodHub Ordering System - Main Entry Point
// This file serves the main frontend application

// Read and output the HTML file
$html_file = __DIR__ . '/FOODHUB ORDERING SYSTEM (1).html';

if (file_exists($html_file)) {
    // Set the content type to HTML
    header('Content-Type: text/html; charset=utf-8');
    readfile($html_file);
} else {
    // If the HTML file doesn't exist, show an error
    header("HTTP/1.0 404 Not Found");
    echo "<h1>404 - FoodHub Application Not Found</h1>";
    echo "<p>The application file could not be located.</p>";
}
?>
