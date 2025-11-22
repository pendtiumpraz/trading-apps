<?php
$conn = new mysqli('localhost', 'root', '', 'saham');

echo "=== CHART DATA TEST ===\n\n";

// Test 1: Check if we have historical data
echo "Test 1: Historical Data Count (Last 1 Hour)\n";
$result = $conn->query("
    SELECT symbol, COUNT(*) as count, 
           MIN(scraped_at) as oldest, 
           MAX(scraped_at) as newest,
           TIMESTAMPDIFF(MINUTE, MIN(scraped_at), MAX(scraped_at)) as duration_minutes
    FROM market_data 
    WHERE scraped_at >= DATE_SUB(NOW(), INTERVAL 60 MINUTE)
    GROUP BY symbol 
    ORDER BY count DESC 
    LIMIT 10
");

if ($result->num_rows > 0) {
    echo "Top 10 symbols with most data points:\n";
    while($row = $result->fetch_assoc()) {
        echo sprintf("  %-10s | %4d points | Duration: %d min | %s to %s\n", 
            $row['symbol'],
            $row['count'],
            $row['duration_minutes'],
            $row['oldest'],
            $row['newest']
        );
    }
} else {
    echo "❌ NO DATA in last hour! Scraper not running?\n";
}

echo "\n";

// Test 2: Sample chart data for specific symbol
echo "Test 2: Sample Chart Data for GOTO (Last 10 points)\n";
$result2 = $conn->query("
    SELECT symbol, price, scraped_at 
    FROM market_data 
    WHERE symbol = 'GOTO' 
    AND scraped_at >= DATE_SUB(NOW(), INTERVAL 60 MINUTE)
    ORDER BY scraped_at ASC 
    LIMIT 10
");

if ($result2->num_rows > 0) {
    echo "GOTO price history:\n";
    while($row = $result2->fetch_assoc()) {
        $priceClean = preg_replace('/[^0-9.]/', '', str_replace(',', '', $row['price']));
        echo sprintf("  %s | Rp %s\n", 
            $row['scraped_at'],
            $priceClean
        );
    }
} else {
    echo "❌ NO DATA for GOTO!\n";
}

echo "\n";

// Test 3: Check scraper frequency
echo "Test 3: Scraper Frequency (Time gaps between records)\n";
$result3 = $conn->query("
    SELECT 
        a.symbol,
        a.scraped_at as time1,
        b.scraped_at as time2,
        TIMESTAMPDIFF(SECOND, a.scraped_at, b.scraped_at) as gap_seconds
    FROM market_data a
    JOIN market_data b ON a.symbol = b.symbol AND b.id = (
        SELECT MIN(id) FROM market_data 
        WHERE symbol = a.symbol AND id > a.id
    )
    WHERE a.scraped_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
    ORDER BY a.scraped_at DESC
    LIMIT 5
");

if ($result3->num_rows > 0) {
    echo "Recent scrape intervals:\n";
    while($row = $result3->fetch_assoc()) {
        echo sprintf("  %s | Gap: %d seconds\n", 
            $row['symbol'],
            $row['gap_seconds']
        );
    }
    echo "\n✅ Ideal gap: 60 seconds (auto_scrape.php runs every minute)\n";
} else {
    echo "❌ Not enough data to calculate gaps!\n";
}

echo "\n";

// Test 4: Generate sample JSON for ApexCharts
echo "Test 4: Sample ApexCharts JSON Output\n";
$result4 = $conn->query("
    SELECT symbol, price, scraped_at 
    FROM market_data 
    WHERE symbol = 'GOTO'
    AND scraped_at >= DATE_SUB(NOW(), INTERVAL 60 MINUTE)
    ORDER BY scraped_at ASC
");

$chartData = [];
while($row = $result4->fetch_assoc()) {
    $priceVal = preg_replace('/[^0-9.]/', '', str_replace(',', '', $row['price']));
    $chartData[] = [
        'x' => $row['scraped_at'],
        'y' => (float)$priceVal
    ];
}

if (count($chartData) > 0) {
    $output = [
        [
            'name' => 'GOTO',
            'data' => $chartData
        ]
    ];
    echo json_encode($output, JSON_PRETTY_PRINT);
    echo "\n\n✅ This format is correct for ApexCharts line chart!\n";
} else {
    echo "❌ No data to generate chart JSON!\n";
}

echo "\n";

// Solution recommendation
echo "=== RECOMMENDATIONS ===\n";
$dataCount = $conn->query("SELECT COUNT(*) as c FROM market_data WHERE scraped_at >= DATE_SUB(NOW(), INTERVAL 60 MINUTE)")->fetch_assoc()['c'];

if ($dataCount < 50) {
    echo "⚠️ LOW DATA! Only $dataCount records in last hour.\n";
    echo "\nSOLUTION:\n";
    echo "1. Start auto_scrape.php in background:\n";
    echo "   php auto_scrape.php\n";
    echo "   OR\n";
    echo "   run_scraper.bat\n\n";
    echo "2. Wait 5-10 minutes for data to accumulate\n";
    echo "3. Refresh chart to see price movements over time\n";
} else {
    echo "✅ Good data! $dataCount records in last hour.\n";
    echo "Chart should work properly!\n";
}

$conn->close();
?>
