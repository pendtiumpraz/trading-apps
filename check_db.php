<?php
$conn = new mysqli('localhost', 'root', '', 'saham');
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

echo "<h3>Database Check</h3>";

// Check Row Count
$result = $conn->query("SELECT COUNT(*) as count FROM market_data");
$row = $result->fetch_assoc();
echo "Total Rows in market_data: " . $row['count'] . "<br>";

// Check Recent Data
$result = $conn->query("SELECT * FROM market_data ORDER BY scraped_at DESC LIMIT 5");
echo "<h4>Recent 5 Entries:</h4>";
if ($result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        echo "Symbol: " . $row['symbol'] . " | Price: " . $row['price'] . " | Time: " . $row['scraped_at'] . "<br>";
    }
} else {
    echo "No data found.<br>";
}

// Check Cache Query Logic
echo "<h4>Cache Logic Test (Last 60 Seconds):</h4>";
$sql = "SELECT * FROM market_data WHERE scraped_at > DATE_SUB(NOW(), INTERVAL 60 SECOND)";
$result = $conn->query($sql);
echo "Rows found in last 60s: " . $result->num_rows . "<br>";

$conn->close();
?>
