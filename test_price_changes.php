<?php
$conn = new mysqli('localhost', 'root', '', 'saham');

echo "=== PRICE MOVEMENT TEST ===\n\n";

// Test 1: Find symbols with actual price changes
echo "Test 1: Symbols with REAL price movements (Last 1 Hour)\n";
$result = $conn->query("
    SELECT symbol,
           MIN(CAST(REPLACE(REPLACE(price, ',', ''), 'Rp', '') AS DECIMAL(20,2))) as min_price,
           MAX(CAST(REPLACE(REPLACE(price, ',', ''), 'Rp', '') AS DECIMAL(20,2))) as max_price,
           COUNT(*) as data_points,
           (MAX(CAST(REPLACE(REPLACE(price, ',', ''), 'Rp', '') AS DECIMAL(20,2))) - 
            MIN(CAST(REPLACE(REPLACE(price, ',', ''), 'Rp', '') AS DECIMAL(20,2)))) as price_range
    FROM market_data
    WHERE scraped_at >= DATE_SUB(NOW(), INTERVAL 60 MINUTE)
    GROUP BY symbol
    HAVING price_range > 0
    ORDER BY price_range DESC
    LIMIT 10
");

if ($result->num_rows > 0) {
    echo "✅ Found symbols with price changes:\n\n";
    printf("%-15s | %-12s | %-12s | %-10s | %s\n", "Symbol", "Min Price", "Max Price", "Range", "Points");
    echo str_repeat("-", 80) . "\n";
    
    while($row = $result->fetch_assoc()) {
        printf("%-15s | %12.2f | %12.2f | %10.2f | %d\n",
            $row['symbol'],
            $row['min_price'],
            $row['max_price'],
            $row['price_range'],
            $row['data_points']
        );
    }
    
    echo "\n✅ CANDLESTICK CHART AKAN WORK untuk symbol-symbol di atas!\n";
} else {
    echo "❌ NO PRICE CHANGES detected!\n";
    echo "Possible reasons:\n";
    echo "1. Market is CLOSED (Weekend/After Hours)\n";
    echo "2. No volatile stocks in database\n";
    echo "3. Google Finance showing cached/stale data\n";
}

echo "\n";

// Test 2: Sample candlestick data for symbol with movement
echo "Test 2: Sample Candlestick Data (Symbol with most movement)\n";
$mostVolatile = $conn->query("
    SELECT symbol
    FROM (
        SELECT symbol,
               (MAX(CAST(REPLACE(REPLACE(price, ',', ''), 'Rp', '') AS DECIMAL(20,2))) - 
                MIN(CAST(REPLACE(REPLACE(price, ',', ''), 'Rp', '') AS DECIMAL(20,2)))) as price_range
        FROM market_data
        WHERE scraped_at >= DATE_SUB(NOW(), INTERVAL 60 MINUTE)
        GROUP BY symbol
        HAVING price_range > 0
        ORDER BY price_range DESC
        LIMIT 1
    ) as volatile
")->fetch_assoc();

if ($mostVolatile) {
    $symbol = $mostVolatile['symbol'];
    echo "Most volatile: $symbol\n\n";
    
    // Get last 5 minutes of data to show OHLC
    $result = $conn->query("
        SELECT 
            DATE_FORMAT(scraped_at, '%Y-%m-%d %H:%i') as minute,
            GROUP_CONCAT(CAST(REPLACE(REPLACE(price, ',', ''), 'Rp', '') AS DECIMAL(20,2)) ORDER BY scraped_at) as prices
        FROM market_data
        WHERE symbol = '$symbol'
        AND scraped_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
        GROUP BY minute
        ORDER BY minute DESC
        LIMIT 5
    ");
    
    echo "Last 5 minutes OHLC:\n";
    printf("%-16s | %-8s | %-8s | %-8s | %-8s\n", "Time", "Open", "High", "Low", "Close");
    echo str_repeat("-", 70) . "\n";
    
    while($row = $result->fetch_assoc()) {
        $prices = array_map('floatval', explode(',', $row['prices']));
        $open = $prices[0];
        $close = $prices[count($prices) - 1];
        $high = max($prices);
        $low = min($prices);
        
        $color = $close >= $open ? '🟢' : '🔴';
        printf("%s %-16s | %8.2f | %8.2f | %8.2f | %8.2f\n",
            $color,
            $row['minute'],
            $open, $high, $low, $close
        );
    }
    
    echo "\n✅ This data will render as GREEN/RED candles!\n";
} else {
    echo "❌ No volatile symbols found!\n";
}

echo "\n";

// Test 3: Check if scraper is running
echo "Test 3: Scraper Status Check\n";
$latest = $conn->query("
    SELECT MAX(scraped_at) as last_scrape,
           TIMESTAMPDIFF(SECOND, MAX(scraped_at), NOW()) as seconds_ago
    FROM market_data
")->fetch_assoc();

if ($latest) {
    echo "Last scrape: " . $latest['last_scrape'] . "\n";
    echo "Time ago: " . $latest['seconds_ago'] . " seconds\n\n";
    
    if ($latest['seconds_ago'] < 120) {
        echo "✅ Scraper is RUNNING (last scrape < 2 minutes ago)\n";
    } else {
        echo "⚠️ Scraper might be STOPPED (last scrape > 2 minutes ago)\n";
        echo "Run: php auto_scrape.php\n";
    }
}

echo "\n";

// Solution
echo "=== RECOMMENDATIONS ===\n";
$hasMovement = $conn->query("
    SELECT COUNT(DISTINCT symbol) as count 
    FROM (
        SELECT symbol
        FROM market_data
        WHERE scraped_at >= DATE_SUB(NOW(), INTERVAL 60 MINUTE)
        GROUP BY symbol
        HAVING (MAX(CAST(REPLACE(REPLACE(price, ',', ''), 'Rp', '') AS DECIMAL(20,2))) - 
                MIN(CAST(REPLACE(REPLACE(price, ',', ''), 'Rp', '') AS DECIMAL(20,2)))) > 0
    ) as moving
")->fetch_assoc()['count'];

if ($hasMovement > 0) {
    echo "✅ GOOD! You have $hasMovement symbols with price movements.\n";
    echo "🕯️ Candlestick chart should work perfectly!\n\n";
    echo "HOW TO TEST:\n";
    echo "1. Refresh your browser\n";
    echo "2. Click '📈 Show Realtime Graph' button (cycles to Candlestick)\n";
    echo "3. Select a volatile symbol from the list above\n";
    echo "4. You'll see GREEN candles (price up) and RED candles (price down)\n";
} else {
    echo "⚠️ NO PRICE MOVEMENTS detected.\n\n";
    echo "This is normal if:\n";
    echo "- Market is CLOSED (Weekend, After Hours, Holidays)\n";
    echo "- All stocks are in freeze/halt\n";
    echo "- Google Finance is showing stale data\n\n";
    echo "WAIT FOR:\n";
    echo "- Market opening hours (Mon-Fri 9:00-16:00 local time)\n";
    echo "- Or test with CRYPTO (24/7 trading)\n";
}

$conn->close();
?>
