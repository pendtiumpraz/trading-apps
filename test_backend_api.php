<?php
// Test backend API directly
$_GET['action'] = 'get_history';
$_GET['range'] = '1H';
$_GET['chart_type'] = 'candlestick';
$_GET['metric'] = 'change';
$_GET['symbol'] = 'BTC';

echo "=== TESTING BACKEND API ===\n\n";
echo "Request Parameters:\n";
echo "- Action: get_history\n";
echo "- Range: 1H\n";
echo "- Chart Type: candlestick\n";
echo "- Metric: change\n";
echo "- Symbol: BTC\n\n";

echo "Expected: Candlestick data with change values (not prices)\n\n";
echo str_repeat("=", 80) . "\n\n";

// Capture output
ob_start();
include 'backend.php';
$output = ob_get_clean();

// Parse JSON
$data = json_decode($output, true);

if ($data === null) {
    echo "❌ ERROR: Invalid JSON response\n";
    echo "Raw output:\n";
    echo $output;
    exit;
}

echo "✅ Valid JSON response\n\n";
echo "Number of series: " . count($data) . "\n";

if (count($data) > 0) {
    $series = $data[0];
    echo "Series name: " . $series['name'] . "\n";
    echo "Data points: " . count($series['data']) . "\n";
    echo "Type: " . ($series['type'] ?? 'not set') . "\n\n";
    
    if (count($series['data']) > 0) {
        echo "Sample data (first 5 points):\n";
        echo str_repeat("-", 80) . "\n";
        printf("%-20s | %-10s | %-10s | %-10s | %-10s\n", "Time", "Open", "High", "Low", "Close");
        echo str_repeat("-", 80) . "\n";
        
        $sampleData = array_slice($series['data'], 0, 5);
        foreach ($sampleData as $point) {
            if (isset($point['y']) && is_array($point['y']) && count($point['y']) == 4) {
                printf("%-20s | %+10.2f | %+10.2f | %+10.2f | %+10.2f\n",
                    substr($point['x'], 11),
                    $point['y'][0],
                    $point['y'][1],
                    $point['y'][2],
                    $point['y'][3]
                );
            }
        }
        
        echo "\nAll values in series:\n";
        $allValues = [];
        foreach ($series['data'] as $point) {
            if (isset($point['y']) && is_array($point['y'])) {
                $allValues = array_merge($allValues, $point['y']);
            }
        }
        
        if (count($allValues) > 0) {
            echo "Min: " . number_format(min($allValues), 2) . "\n";
            echo "Max: " . number_format(max($allValues), 2) . "\n";
            echo "Average: " . number_format(array_sum($allValues) / count($allValues), 2) . "\n";
            
            $nonZero = array_filter($allValues, function($v) { return $v != 0; });
            echo "Non-zero values: " . count($nonZero) . " / " . count($allValues) . "\n";
            
            if (count($nonZero) == 0) {
                echo "\n❌ PROBLEM: All values are ZERO!\n";
                echo "This means the change calculation is not working.\n";
            } else if (min($allValues) > 1000 || max($allValues) > 100000) {
                echo "\n⚠️ WARNING: Values look like PRICES, not CHANGES!\n";
                echo "Expected: small values like +50, -100\n";
                echo "Got: large values like " . max($allValues) . "\n";
            } else {
                echo "\n✅ Values look correct (small changes like +/-50 to +/-300)\n";
            }
        }
    }
    
    // Show raw JSON
    echo "\n\nFull JSON Response:\n";
    echo str_repeat("=", 80) . "\n";
    echo json_encode($data, JSON_PRETTY_PRINT);
}
?>
