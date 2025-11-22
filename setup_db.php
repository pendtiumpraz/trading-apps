<?php
// setup_db.php
$host = 'localhost';
$user = 'root';
$pass = '';
$dbname = 'saham';

// Create connection
$conn = new mysqli($host, $user, $pass);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Create database if not exists
$sql = "CREATE DATABASE IF NOT EXISTS $dbname";
if ($conn->query($sql) === TRUE) {
    echo "Database created successfully or already exists.<br>";
} else {
    die("Error creating database: " . $conn->error);
}

$conn->select_db($dbname);

// Table for Market Data
$sql_market = "CREATE TABLE IF NOT EXISTS market_data (
    id INT(6) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    symbol VARCHAR(30) NOT NULL,
    category VARCHAR(50) NOT NULL,
    price VARCHAR(50),
    change_percent VARCHAR(50),
    market_cap VARCHAR(50),
    scraped_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)";

if ($conn->query($sql_market) === TRUE) {
    echo "Table 'market_data' created successfully.<br>";
} else {
    echo "Error creating table: " . $conn->error;
}

// Table for AI Analysis
$sql_analysis = "CREATE TABLE IF NOT EXISTS ai_analysis (
    id INT(6) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    symbol VARCHAR(30) NOT NULL,
    analysis_text TEXT,
    recommendation VARCHAR(20), -- BUY, SELL, HOLD
    entry_price VARCHAR(50),
    exit_price VARCHAR(50),
    analyzed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)";

if ($conn->query($sql_analysis) === TRUE) {
    echo "Table 'ai_analysis' created successfully.<br>";
} else {
    echo "Error creating table: " . $conn->error;
}

// Table for Users
$sql_users = "CREATE TABLE IF NOT EXISTS users (
    id INT(6) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    balance DECIMAL(20, 2) DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)";

if ($conn->query($sql_users) === TRUE) {
    echo "Table 'users' created successfully.<br>";
} else {
    echo "Error creating table users: " . $conn->error;
}

// Table for Portfolio
$sql_portfolio = "CREATE TABLE IF NOT EXISTS portfolio (
    id INT(6) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT(6) UNSIGNED NOT NULL,
    symbol VARCHAR(30) NOT NULL,
    quantity INT(10) NOT NULL DEFAULT 0,
    average_price DECIMAL(20, 2) DEFAULT 0.00,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_holding (user_id, symbol)
)";

if ($conn->query($sql_portfolio) === TRUE) {
    echo "Table 'portfolio' created successfully.<br>";
} else {
    echo "Error creating table portfolio: " . $conn->error;
}

// Table for Transactions
$sql_transactions = "CREATE TABLE IF NOT EXISTS transactions (
    id INT(6) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT(6) UNSIGNED NOT NULL,
    symbol VARCHAR(30) NOT NULL,
    type VARCHAR(10) NOT NULL, -- BUY or SELL
    quantity INT(10) NOT NULL,
    price DECIMAL(20, 2) NOT NULL,
    total_amount DECIMAL(20, 2) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
)";

if ($conn->query($sql_transactions) === TRUE) {
    echo "Table 'transactions' created successfully.<br>";
} else {
    echo "Error creating table transactions: " . $conn->error;
}

// Table for AI Chat History
$sql_chats = "CREATE TABLE IF NOT EXISTS ai_chats (
    id INT(6) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT(6) UNSIGNED NOT NULL,
    sender VARCHAR(10) NOT NULL, -- 'USER' or 'AI'
    message TEXT NOT NULL,
    context_data TEXT, -- JSON snapshot of portfolio/market at that time
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
)";

if ($conn->query($sql_chats) === TRUE) {
    echo "Table 'ai_chats' created successfully.<br>";
} else {
    echo "Error creating table ai_chats: " . $conn->error;
}

$conn->close();
?>
