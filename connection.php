<?php
// Database settings. Defaults suit XAMPP (localhost, root, no password).
// Docker sets DB_HOST / DB_PASSWORD through docker-compose.yml.
$servername = getenv("DB_HOST") ?: "localhost";
$username   = getenv("DB_USER") ?: "root";
$password   = getenv("DB_PASSWORD") !== false ? getenv("DB_PASSWORD") : "";
$dbname     = getenv("DB_NAME") ?: "edoc";

$database = new mysqli($servername, $username, $password, $dbname);

if ($database->connect_error) {
    die("Database connection failed: " . $database->connect_error);
}

// Shared helpers (notifications, booking limits, availability).
require_once __DIR__ . "/includes/functions.php";
require_once __DIR__ . "/includes/layout.php";
?>
