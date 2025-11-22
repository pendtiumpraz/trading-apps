<?php
$conn = new mysqli('localhost', 'root', '', 'saham');

// Test: Ambil data BTC untuk 1H terakhir
$symbol = 'BTC';
$sql = "SELECT symbol, price, scraped_at 
        FROM market_data 
        WHERE symbol = '$symbol' 
        AND scraped_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
        ORDER BY scraped_at ASC 
        LIMIT 10";

$result = $conn->query($sql);

echo "=== DATA BTC (First 10 points in 1H) ===\n\n";
echo str_repeat("=", 80) . "\n";
printf("%-10s | %-20s | %-15s | %-15s\n", "Symbol", "Time", "Price", "Change from 1st");
echo str_repeat("=", 80) . "\n";

$baseline = null;
while ($row = $result->fetch_assoc()) {
    $price = (float)preg_replace('/[^0-9.]/', '', str_replace(',', '', $row['price']));
    
    if ($baseline === null) {
        $baseline = $price;
    }
    
    $change = $price - $baseline;
    
    printf("%-10s | %-20s | Rp %12.2f | %+15.2f\n",
        $row['symbol'],
        $row['scraped_at'],
        $price,
        $change
    );
}

echo str_repeat("=", 80) . "\n";
echo "Baseline (first price): Rp " . number_format($baseline, 2) . "\n";

// Now check what happens if we query again (simulate auto-refresh)
echo "\n\n=== SIMULATE AUTO-REFRESH (10 seconds later) ===\n";
echo "If oldest data is deleted/out of range, baseline changes!\n\n";

$sql2 = "SELECT MIN(scraped_at) as oldest, MAX(scraped_at) as newest 
         FROM market_data 
         WHERE symbol = '$symbol'";
$result2 = $conn->query($sql2);
$row2 = $result2->fetch_assoc();

echo "Oldest data: " . $row2['oldest'] . "\n";
echo "Newest data: " . $row2['newest'] . "\n";

// Check if we have data from market open today
$sql3 = "SELECT price, scraped_at 
         FROM market_data 
         WHERE symbol = '$symbol' 
         AND DATE(scraped_at) = CURDATE()
         ORDER BY scraped_at ASC 
         LIMIT 1";

$result3 = $conn->query($sql3);
if ($result3->num_rows > 0) {
    $row3 = $result3->fetch_assoc();
    $todayOpen = (float)preg_replace('/[^0-9.]/', '', str_replace(',', '', $row3['price']));
    
    echo "\n=== TODAY'S MARKET OPEN ===\n";
    echo "First price today: Rp " . number_format($todayOpen, 2) . "\n";
    echo "Time: " . $row3['scraped_at'] . "\n";
    echo "\nThis should be the BASELINE for change calculation!\n";
} else {
    echo "\n⚠️ No data from today's market open!\n";
}
?>
