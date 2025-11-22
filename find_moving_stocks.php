<?php
$conn = new mysqli('localhost', 'root', '', 'saham');

$sql = "SELECT symbol, 
               COUNT(DISTINCT price) as price_changes,
               MIN(price) as min_price,
               MAX(price) as max_price
        FROM market_data 
        WHERE DATE(scraped_at) = CURDATE() 
        AND category = 'most-active'
        GROUP BY symbol 
        HAVING price_changes > 1
        ORDER BY price_changes DESC 
        LIMIT 10";

$result = $conn->query($sql);

echo "=== STOCKS WITH MOVEMENT TODAY ===\n\n";
echo str_repeat("=", 80) . "\n";
printf("%-10s | %-15s | %-20s | %-20s\n", "Symbol", "Price Changes", "Min Price", "Max Price");
echo str_repeat("=", 80) . "\n";

while ($row = $result->fetch_assoc()) {
    printf("%-10s | %15d | %-20s | %-20s\n",
        $row['symbol'],
        $row['price_changes'],
        $row['min_price'],
        $row['max_price']
    );
}

echo "\n\nTry one of these symbols in the chart to see actual candlestick movement!\n";
?>
