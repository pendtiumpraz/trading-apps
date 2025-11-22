<?php
$conn = new mysqli('localhost', 'root', '', 'saham');

echo "=== CHANGE VALUES TEST ===\n\n";

// Test: Get BTC data and calculate change
$sql = "SELECT symbol, price, scraped_at 
        FROM market_data 
        WHERE symbol = 'BTC'
        AND scraped_at >= DATE_SUB(NOW(), INTERVAL 30 MINUTE)
        ORDER BY scraped_at ASC 
        LIMIT 20";

$result = $conn->query($sql);

echo "BTC Price Movement (Last 20 points):\n";
echo str_repeat("-", 80) . "\n";
printf("%-20s | %-15s | %-15s | %s\n", "Time", "Price", "Change", "Change %");
echo str_repeat("-", 80) . "\n";

$previousPrice = null;
$baselinePrice = null;
$data = [];

while($row = $result->fetch_assoc()) {
    $priceVal = preg_replace('/[^0-9.]/', '', str_replace(',', '', $row['price']));
    $priceFloat = (float)$priceVal;
    
    if ($baselinePrice === null) {
        $baselinePrice = $priceFloat;
    }
    
    $change = 0;
    $changePct = 0;
    $cumulativeChange = $priceFloat - $baselinePrice;
    
    if ($previousPrice !== null) {
        $change = $priceFloat - $previousPrice;
        $changePct = ($change / $previousPrice) * 100;
    }
    
    $data[] = [
        'time' => $row['scraped_at'],
        'price' => $priceFloat,
        'change' => $change,
        'cumulative' => $cumulativeChange,
        'pct' => $changePct
    ];
    
    printf("%-20s | %15.2f | %+15.2f | %+8.4f%%\n", 
        substr($row['scraped_at'], 11), 
        $priceFloat,
        $change,
        $changePct
    );
    
    $previousPrice = $priceFloat;
}

echo "\n" . str_repeat("=", 80) . "\n\n";

// Analysis
echo "ANALYSIS:\n";
$changes = array_column($data, 'change');
$nonZeroChanges = array_filter($changes, function($v) { return $v != 0; });

if (count($nonZeroChanges) > 0) {
    $maxChange = max($changes);
    $minChange = min($changes);
    $avgChange = array_sum($nonZeroChanges) / count($nonZeroChanges);
    
    echo "Max Change: " . number_format($maxChange, 2) . "\n";
    echo "Min Change: " . number_format($minChange, 2) . "\n";
    echo "Avg Change: " . number_format($avgChange, 2) . "\n";
    
    if (abs($maxChange) < 10 && abs($minChange) < 10) {
        echo "\n⚠️ PROBLEM: Changes are TOO SMALL (< 10)\n";
        echo "Candles will appear FLAT because values are too close to zero!\n\n";
        echo "SOLUTION OPTIONS:\n";
        echo "1. Use CUMULATIVE change (change from baseline/start price)\n";
        echo "2. Use PERCENTAGE change (more visible)\n";
        echo "3. Scale the values (multiply by factor)\n";
    } else {
        echo "\n✅ Changes are visible (> 10)\n";
    }
} else {
    echo "⚠️ NO PRICE CHANGES detected!\n";
}

echo "\n" . str_repeat("=", 80) . "\n\n";

// Show cumulative change
echo "CUMULATIVE CHANGE (from baseline):\n";
echo str_repeat("-", 80) . "\n";
printf("%-20s | %-15s | %-20s\n", "Time", "Price", "Cumulative Change");
echo str_repeat("-", 80) . "\n";

foreach($data as $d) {
    printf("%-20s | %15.2f | %+20.2f\n",
        substr($d['time'], 11),
        $d['price'],
        $d['cumulative']
    );
}

echo "\n" . str_repeat("=", 80) . "\n\n";

echo "RECOMMENDATION:\n";
echo "If interval changes are too small, use CUMULATIVE CHANGE instead.\n";
echo "This shows total change from start of time period, making movement visible!\n";

$conn->close();
?>
