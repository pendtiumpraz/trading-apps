<?php
$conn = new mysqli('localhost', 'root', '', 'saham');

echo "=== CANDLESTICK GROUPING DEBUG ===\n\n";

// Simulate what backend does
$symbol = 'BTC';
$sql = "SELECT symbol, price, scraped_at 
        FROM market_data 
        WHERE symbol = '$symbol'
        AND scraped_at >= DATE_SUB(NOW(), INTERVAL 30 MINUTE)
        ORDER BY scraped_at ASC";

$result = $conn->query($sql);

echo "Step 1: RAW DATA\n";
echo str_repeat("-", 100) . "\n";

$rawData = [];
$baseline = null;

while($row = $result->fetch_assoc()) {
    $priceVal = preg_replace('/[^0-9.]/', '', str_replace(',', '', $row['price']));
    $priceFloat = (float)$priceVal;
    
    if ($baseline === null) {
        $baseline = $priceFloat;
    }
    
    $changeCumulative = $priceFloat - $baseline;
    
    $rawData[] = [
        'time' => $row['scraped_at'],
        'price' => $priceFloat,
        'change' => $changeCumulative
    ];
    
    printf("%-20s | Price: %10.2f | Change: %+8.2f\n", 
        substr($row['scraped_at'], 11), 
        $priceFloat,
        $changeCumulative
    );
}

echo "\nBaseline: " . number_format($baseline, 2) . "\n";
echo "Total data points: " . count($rawData) . "\n\n";

// Group by minute (what backend does)
echo str_repeat("=", 100) . "\n";
echo "Step 2: GROUP BY MINUTE (for candlestick)\n";
echo str_repeat("-", 100) . "\n";

$grouped = [];
foreach ($rawData as $p) {
    $minute = substr($p['time'], 0, 16); // YYYY-MM-DD HH:MM
    if (!isset($grouped[$minute])) {
        $grouped[$minute] = [];
    }
    $grouped[$minute][] = $p['change']; // Use cumulative change
}

echo "Grouped into " . count($grouped) . " minutes\n\n";

printf("%-20s | %-15s | %-10s | %-10s | %-10s | %-10s | %s\n", 
    "Minute", "Data Points", "Open", "High", "Low", "Close", "Status");
echo str_repeat("-", 100) . "\n";

$flatCount = 0;
$visibleCount = 0;

foreach ($grouped as $minute => $values) {
    $open = $values[0];
    $close = $values[count($values) - 1];
    $high = max($values);
    $low = min($values);
    
    $range = $high - $low;
    $bodySize = abs($close - $open);
    
    $status = '';
    if ($range < 1 && $bodySize < 1) {
        $status = '⚠️ FLAT (no movement)';
        $flatCount++;
    } else if ($bodySize < 1) {
        $status = '⚠️ THIN (small body)';
        $flatCount++;
    } else {
        $status = '✅ VISIBLE';
        $visibleCount++;
    }
    
    printf("%-20s | %15d | %+10.2f | %+10.2f | %+10.2f | %+10.2f | %s\n",
        substr($minute, 11),
        count($values),
        $open, $high, $low, $close,
        $status
    );
}

echo "\n";
echo "SUMMARY:\n";
echo "✅ Visible candles: $visibleCount\n";
echo "⚠️ Flat/Thin candles: $flatCount\n";

if ($flatCount > $visibleCount) {
    echo "\n⚠️ PROBLEM: Most candles are FLAT!\n";
    echo "This happens when:\n";
    echo "1. Only 1 data point per minute (O=H=L=C)\n";
    echo "2. Price doesn't change within minute\n\n";
    echo "SOLUTION:\n";
    echo "- Don't group by minute for CHANGE chart\n";
    echo "- Show every data point (no grouping)\n";
    echo "- Or use larger time window (5 min)\n";
}

echo "\n" . str_repeat("=", 100) . "\n";
echo "Step 3: WITHOUT GROUPING (show all points)\n";
echo str_repeat("-", 100) . "\n";

// Count how many points would be visible without grouping
$changes = array_column($rawData, 'change');
$distinctChanges = count(array_unique($changes));

echo "Total data points: " . count($rawData) . "\n";
echo "Distinct change values: " . $distinctChanges . "\n";
echo "Min change: " . number_format(min($changes), 2) . "\n";
echo "Max change: " . number_format(max($changes), 2) . "\n";
echo "Range: " . number_format(max($changes) - min($changes), 2) . "\n";

if ($distinctChanges > count($grouped) * 2) {
    echo "\n✅ RECOMMENDATION: Don't group for change chart!\n";
    echo "You have " . count($rawData) . " data points but only " . count($grouped) . " minutes.\n";
    echo "Many data points are lost in grouping!\n";
}

$conn->close();
?>
