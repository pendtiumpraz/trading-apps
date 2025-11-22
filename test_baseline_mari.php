<?php
$conn = new mysqli('localhost', 'root', '', 'saham');

$symbol = 'MARI';

echo "=== TESTING BASELINE FOR $symbol ===\n\n";

// Test 1: Check if we have data for MARI today
$sql1 = "SELECT COUNT(*) as count, MIN(scraped_at) as first, MAX(scraped_at) as last 
         FROM market_data 
         WHERE symbol = '$symbol' 
         AND DATE(scraped_at) = CURDATE()";

$result1 = $conn->query($sql1);
$row1 = $result1->fetch_assoc();

echo "MARI data today:\n";
echo "  Count: {$row1['count']} records\n";
echo "  First: {$row1['first']}\n";
echo "  Last: {$row1['last']}\n\n";

if ($row1['count'] == 0) {
    echo "❌ NO DATA FOR TODAY! This is why baseline fails.\n\n";
    
    // Check when was the last scrape
    $sql2 = "SELECT scraped_at, price FROM market_data WHERE symbol = '$symbol' ORDER BY scraped_at DESC LIMIT 1";
    $result2 = $conn->query($sql2);
    if ($result2->num_rows > 0) {
        $row2 = $result2->fetch_assoc();
        echo "Last scrape was: {$row2['scraped_at']}\n";
        echo "Price: {$row2['price']}\n";
    }
    exit;
}

// Test 2: Run the baseline query
echo "=== BASELINE QUERY ===\n";
$baselineQuery = "SELECT symbol, price, scraped_at 
                  FROM (
                      SELECT symbol, price, scraped_at,
                             ROW_NUMBER() OVER (PARTITION BY symbol ORDER BY scraped_at ASC) as rn
                      FROM market_data
                      WHERE DATE(scraped_at) = CURDATE()
                      AND symbol = '$symbol'
                  ) sub 
                  WHERE rn = 1";

echo "Query:\n$baselineQuery\n\n";

$baselineResult = $conn->query($baselineQuery);
if ($baselineResult && $baselineResult->num_rows > 0) {
    $row = $baselineResult->fetch_assoc();
    echo "✅ Baseline found:\n";
    echo "  Symbol: {$row['symbol']}\n";
    echo "  Price: {$row['price']}\n";
    echo "  Time: {$row['scraped_at']}\n";
    
    $baselinePrice = (float)preg_replace('/[^0-9.]/', '', str_replace(',', '', $row['price']));
    echo "  Parsed: $baselinePrice\n\n";
    
    // Test 3: Get recent data and calculate changes
    echo "=== RECENT DATA (Last 5 points) ===\n";
    $sql3 = "SELECT price, scraped_at FROM market_data 
             WHERE symbol = '$symbol' 
             AND scraped_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
             ORDER BY scraped_at DESC LIMIT 5";
    
    $result3 = $conn->query($sql3);
    while ($row3 = $result3->fetch_assoc()) {
        $currentPrice = (float)preg_replace('/[^0-9.]/', '', str_replace(',', '', $row3['price']));
        $change = $currentPrice - $baselinePrice;
        
        echo "Time: {$row3['scraped_at']}\n";
        echo "  Price: {$row3['price']} → $currentPrice\n";
        echo "  Change: " . ($change >= 0 ? '+' : '') . "$change\n\n";
    }
    
} else {
    echo "❌ Baseline query returned no results!\n";
    if ($conn->error) {
        echo "SQL Error: {$conn->error}\n";
    }
}

// Test 4: Check if ROW_NUMBER() is supported
echo "\n=== TESTING ROW_NUMBER() SUPPORT ===\n";
$testQuery = "SELECT symbol, ROW_NUMBER() OVER (ORDER BY scraped_at ASC) as rn 
              FROM market_data 
              WHERE symbol = '$symbol' 
              LIMIT 1";

$testResult = $conn->query($testQuery);
if ($testResult) {
    echo "✅ ROW_NUMBER() is supported\n";
} else {
    echo "❌ ROW_NUMBER() NOT supported! Error: {$conn->error}\n";
    echo "This means MySQL/MariaDB version is too old (< 8.0 / < 10.2)\n\n";
    
    echo "=== ALTERNATIVE QUERY (without ROW_NUMBER) ===\n";
    $altQuery = "SELECT symbol, price, scraped_at 
                 FROM market_data 
                 WHERE symbol = '$symbol' 
                 AND DATE(scraped_at) = CURDATE()
                 ORDER BY scraped_at ASC 
                 LIMIT 1";
    
    echo "Query:\n$altQuery\n\n";
    
    $altResult = $conn->query($altQuery);
    if ($altResult && $altResult->num_rows > 0) {
        $row = $altResult->fetch_assoc();
        echo "✅ Baseline found (alternative method):\n";
        echo "  Price: {$row['price']}\n";
        echo "  Time: {$row['scraped_at']}\n";
    }
}
?>
