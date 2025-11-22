<?php
$conn = new mysqli('localhost', 'root', '', 'saham');

// Check BTC specifically
$symbol = 'BTC';
echo "=== TESTING $symbol MOVEMENT ===\n\n";

// Get first and last price today
$sql = "SELECT 
            (SELECT price FROM market_data WHERE symbol = '$symbol' AND DATE(scraped_at) = CURDATE() ORDER BY scraped_at ASC LIMIT 1) as first_price,
            (SELECT scraped_at FROM market_data WHERE symbol = '$symbol' AND DATE(scraped_at) = CURDATE() ORDER BY scraped_at ASC LIMIT 1) as first_time,
            (SELECT price FROM market_data WHERE symbol = '$symbol' AND DATE(scraped_at) = CURDATE() ORDER BY scraped_at DESC LIMIT 1) as last_price,
            (SELECT scraped_at FROM market_data WHERE symbol = '$symbol' AND DATE(scraped_at) = CURDATE() ORDER BY scraped_at DESC LIMIT 1) as last_time";

$result = $conn->query($sql);
$row = $result->fetch_assoc();

$firstPrice = (float)preg_replace('/[^0-9.]/', '', str_replace(',', '', $row['first_price']));
$lastPrice = (float)preg_replace('/[^0-9.]/', '', str_replace(',', '', $row['last_price']));
$change = $lastPrice - $firstPrice;

echo "First (baseline): {$row['first_price']} at {$row['first_time']}\n";
echo "  Parsed: $firstPrice\n\n";

echo "Last (current): {$row['last_price']} at {$row['last_time']}\n";
echo "  Parsed: $lastPrice\n\n";

echo "Change: " . ($change >= 0 ? '+' : '') . "$change\n";
echo "Change %: " . ($firstPrice > 0 ? round(($change / $firstPrice) * 100, 2) : 0) . "%\n\n";

// Sample 10 points from last hour
echo "=== SAMPLE POINTS (Last Hour) ===\n\n";
$sql2 = "SELECT price, scraped_at 
         FROM market_data 
         WHERE symbol = '$symbol' 
         AND scraped_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
         ORDER BY scraped_at ASC 
         LIMIT 10";

$result2 = $conn->query($sql2);

echo str_repeat("=", 80) . "\n";
printf("%-20s | %-20s | %-15s | %-15s\n", "Time", "Price (raw)", "Price (parsed)", "Change from baseline");
echo str_repeat("=", 80) . "\n";

while ($row2 = $result2->fetch_assoc()) {
    $price = (float)preg_replace('/[^0-9.]/', '', str_replace(',', '', $row2['price']));
    $chg = $price - $firstPrice;
    
    printf("%-20s | %-20s | %15.2f | %+15.2f\n",
        $row2['scraped_at'],
        $row2['price'],
        $price,
        $chg
    );
}

echo "\nIf changes are NOT zero, then code is working correctly!\n";
echo "If ALL zero, then price hasn't moved today.\n";
?>
