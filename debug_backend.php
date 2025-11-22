<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

$_GET['action'] = 'get_history';
$_GET['category'] = 'cryptocurrencies';
$_GET['range'] = '1H';
$_GET['chart_type'] = 'candlestick';

echo "=== DEBUG BACKEND API ===\n\n";

// Capture output
ob_start();
include 'backend.php';
$output = ob_get_clean();

echo "=== RAW OUTPUT ===\n";
echo $output;
echo "\n\n";

$data = json_decode($output, true);

if ($data && count($data) > 0) {
    echo "=== PARSED DATA ===\n\n";
    foreach ($data as $series) {
        echo "Symbol: {$series['name']}\n";
        echo "Points: " . count($series['data']) . "\n";
        
        if (count($series['data']) > 0) {
            $first = $series['data'][0];
            echo "First candle:\n";
            echo "  Time: {$first['x']}\n";
            echo "  OHLC: [{$first['y'][0]}, {$first['y'][1]}, {$first['y'][2]}, {$first['y'][3]}]\n";
            
            // Check if all values are zero
            $allVals = [];
            foreach ($series['data'] as $candle) {
                $allVals = array_merge($allVals, $candle['y']);
            }
            
            $nonZero = array_filter($allVals, function($v) { return abs($v) > 0.01; });
            
            echo "  Non-zero values: " . count($nonZero) . " / " . count($allVals) . "\n";
            
            if (count($nonZero) > 0) {
                echo "  Min: " . min($allVals) . "\n";
                echo "  Max: " . max($allVals) . "\n";
            }
        }
        echo "\n";
    }
}
?>
