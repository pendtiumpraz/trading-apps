<?php
$conn = new mysqli('localhost', 'root', '', 'saham');

echo "=== MARKET_DATA TABLE STRUCTURE ===\n\n";

$result = $conn->query("DESCRIBE market_data");

echo "Columns:\n";
echo str_repeat("=", 80) . "\n";
printf("%-20s | %-15s | %-10s | %-10s\n", "Field", "Type", "Null", "Key");
echo str_repeat("=", 80) . "\n";

while ($row = $result->fetch_assoc()) {
    printf("%-20s | %-15s | %-10s | %-10s\n",
        $row['Field'],
        $row['Type'],
        $row['Null'],
        $row['Key']
    );
}

echo "\n\n=== SAMPLE DATA (5 rows) ===\n\n";

$sql = "SELECT * FROM market_data WHERE category = 'cryptocurrencies' ORDER BY scraped_at DESC LIMIT 5";
$result2 = $conn->query($sql);

if ($result2->num_rows > 0) {
    $first = $result2->fetch_assoc();
    
    echo "Column names in data:\n";
    foreach ($first as $key => $val) {
        echo "  - $key\n";
    }
    
    echo "\n\nFirst row:\n";
    print_r($first);
} else {
    echo "No data found in cryptocurrencies category\n";
}

// Check if BTC exists
echo "\n\n=== SEARCHING FOR BTC ===\n\n";

$sql3 = "SELECT * FROM market_data WHERE symbol = 'BTC' ORDER BY scraped_at DESC LIMIT 1";
$result3 = $conn->query($sql3);

if ($result3->num_rows > 0) {
    echo "✅ BTC found in database:\n";
    $btc = $result3->fetch_assoc();
    print_r($btc);
} else {
    echo "❌ BTC NOT found in database!\n";
    
    // Check what symbols exist
    echo "\nChecking what crypto symbols exist:\n";
    $sql4 = "SELECT DISTINCT symbol FROM market_data WHERE category = 'cryptocurrencies' LIMIT 20";
    $result4 = $conn->query($sql4);
    
    while ($row = $result4->fetch_assoc()) {
        echo "  - {$row['symbol']}\n";
    }
}
?>
