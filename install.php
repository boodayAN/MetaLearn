<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include 'dbconnect.php';

echo "<html><head><title>Installation</title><style>body{font-family:sans-serif;padding:2em;background:#f8f9fa;color:#343a40;}h2{color:#17B198;}p{padding:0.5em;border-radius:5px;font-family:monospace;} .success{background:#d4edda;color:#155724;border:1px solid #c3e6cb;} .error{background:#f8d7da;color:#721c24;border:1px solid #f5c6cb;}</style></head><body>";
echo "<h2>Database Installation & Migration</h2>";

$queries = [
    "notifications" => "CREATE TABLE IF NOT EXISTS `notifications` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `user_id` INT NOT NULL COMMENT 'User who receives the notification',
        `initiator_id` INT NOT NULL COMMENT 'User who caused the notification',
        `type` VARCHAR(50) NOT NULL COMMENT 'e.g., friend_request, friend_accept',
        `related_id` INT NULL COMMENT 'e.g., the ID from the friends table',
        `is_read` TINYINT(1) NOT NULL DEFAULT 0,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE,
        FOREIGN KEY (`initiator_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;"
];

foreach ($queries as $tableName => $query) {
    // Проверяем, существует ли таблица
    $result = $conn->query("SHOW TABLES LIKE '$tableName'");
    if ($result->num_rows == 0) {
        if ($conn->query($query) === TRUE) {
            echo "<p class='success'>Table <b>'$tableName'</b> created successfully.</p>";
        } else {
            echo "<p class='error'>Error creating table <b>'$tableName'</b>: " . $conn->error . "</p>";
        }
    } else {
        echo "<p>Table <b>'$tableName'</b> already exists. Skipped.</p>";
    }
}

echo "<h4>Installation process complete. You can now delete this file.</h4>";
echo "</body></html>";

$conn->close();
?> 