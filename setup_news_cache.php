<?php
// Setup news cache table
$host = 'localhost';
$user = 'root';
$pass = '';
$dbname = 'saham';

$conn = new mysqli($host, $user, $pass, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Create news_cache table
$sql = "CREATE TABLE IF NOT EXISTS news_cache (
    id INT PRIMARY KEY AUTO_INCREMENT,
    symbol VARCHAR(20) NOT NULL,
    news_data TEXT,
    cached_at DATETIME NOT NULL,
    UNIQUE KEY unique_symbol (symbol),
    INDEX idx_cached_at (cached_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql)) {
    echo "✅ news_cache table created successfully!\n";
} else {
    echo "❌ Error creating table: " . $conn->error . "\n";
}

$conn->close();

echo "\n📰 News caching system ready!\n";
echo "News will be cached for 10 minutes to avoid repeated API calls.\n";
?>
