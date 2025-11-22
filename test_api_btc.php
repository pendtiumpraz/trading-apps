<?php
$_GET['action'] = 'get_history';
$_GET['symbol'] = 'BTC';
$_GET['range'] = '1H';
$_GET['chart_type'] = 'candlestick';

echo "=== TESTING BACKEND API FOR BTC ===\n\n";

ob_start();
include 'backend.php';
$output = ob_get_clean();

$data = json_decode($output, true);

if ($data === null) {
    echo "❌ ERROR: Invalid JSON\n";
    echo "Raw output:\n$output\n";
    exit;
}

echo "✅ Valid JSON response\n\n";

if (count($data) > 0) {
    $series = $data[0];
    echo "Symbol: {$series['name']}\n";
    echo "Data points: " . count($series['data']) . "\n";
    echo "Type: {$series['type']}\n\n";
    
    // Check first 5 candles
    echo "First 5 candles:\n";
    echo str_repeat("=", 100) . "\n";
    printf("%-20s | %12s | %12s | %12s | %12s\n", "Time", "Open", "High", "Low", "Close");
    echo str_repeat("=", 100) . "\n";
    
    $firstCandles = array_slice($series['data'], 0, 5);
    foreach ($firstCandles as $candle) {
        $time = substr($candle['x'], 11);  // Just time part
        $o = $candle['y'][0];
        $h = $candle['y'][1];
        $l = $candle['y'][2];
        $c = $candle['y'][3];
        
        printf("%-20s | %+12.2f | %+12.2f | %+12.2f | %+12.2f\n", $time, $o, $h, $l, $c);
    }
    
    // Check ALL values
    echo "\n\nAnalyzing ALL candle values:\n";
    $allValues = [];
    foreach ($series['data'] as $candle) {
        $allValues = array_merge($allValues, $candle['y']);
    }
    
    $nonZero = array_filter($allValues, function($v) { return abs($v) > 0.01; });
    
    echo "Total values: " . count($allValues) . "\n";
    echo "Non-zero values: " . count($nonZero) . "\n";
    echo "Min: " . min($allValues) . "\n";
    echo "Max: " . max($allValues) . "\n";
    
    if (count($nonZero) > 0) {
        echo "\n✅ SUCCESS! Chart has actual change values.\n";
        echo "The candlestick should show movement.\n";
    } else {
        echo "\n❌ PROBLEM! All values are zero.\n";
        echo "This means baseline calculation failed.\n";
    }
    
} else {
    echo "❌ No data returned\n";
}
?>
