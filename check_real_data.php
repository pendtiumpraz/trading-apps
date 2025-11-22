<?php
$conn = new mysqli('localhost', 'root', '', 'saham');

// Check actual data in database
$sql = "SELECT symbol, price, change_percent, scraped_at 
        FROM market_data 
        ORDER BY scraped_at DESC 
        LIMIT 20";

$result = $conn->query($sql);

echo "=== REAL DATABASE DATA (Last 20 rows) ===\n\n";
echo str_repeat("=", 100) . "\n";
printf("%-10s | %-15s | %-20s | %-25s\n", "Symbol", "Price", "Change Percent", "Time");
echo str_repeat("=", 100) . "\n";

while ($row = $result->fetch_assoc()) {
    printf("%-10s | %-15s | %-20s | %-25s\n",
        $row['symbol'],
        $row['price'] ?? 'NULL',
        $row['change_percent'] ?? 'NULL',
        $row['scraped_at']
    );
}

echo "\n\n=== SAMPLE VALUES DETAIL ===\n";
$sql2 = "SELECT symbol, price, change_percent FROM market_data LIMIT 5";
$result2 = $conn->query($sql2);

while ($row = $result2->fetch_assoc()) {
    echo "\nSymbol: {$row['symbol']}\n";
    echo "  Price raw: '{$row['price']}'\n";
    echo "  Change raw: '{$row['change_percent']}'\n";
    
    // Test parsing
    $priceClean = preg_replace('/[^0-9.]/', '', str_replace(',', '', $row['price']));
    $changeClean = preg_replace('/[^0-9.\-+%]/', '', $row['change_percent']);
    
    echo "  Price cleaned: '$priceClean' = " . (float)$priceClean . "\n";
    echo "  Change cleaned: '$changeClean'\n";
    
    // Check if it has % or starts with +/-
    if (strpos($changeClean, '%') !== false) {
        echo "  → Contains % (percentage format)\n";
    }
    if (preg_match('/^[+-]/', $changeClean)) {
        echo "  → Starts with +/- (signed number)\n";
    }
}
?>
