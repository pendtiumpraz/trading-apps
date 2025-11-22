<?php
$_GET['action'] = 'get_snapshot';
$_GET['category'] = 'cryptocurrencies';

echo "=== TESTING GET_SNAPSHOT API ===\n\n";

ob_start();
include 'backend.php';
$output = ob_get_clean();

// Check if JSON is valid
$data = json_decode($output, true);

if ($data === null) {
    echo "❌ INVALID JSON!\n";
    echo "Raw output:\n$output\n";
    exit;
}

echo "✅ Valid JSON\n";
echo "Total items: " . count($data) . "\n\n";

// Find BTC
$btcFound = false;
foreach ($data as $item) {
    if ($item['symbol'] === 'BTC') {
        $btcFound = true;
        echo "✅ BTC FOUND IN API RESPONSE:\n";
        echo json_encode($item, JSON_PRETTY_PRINT);
        echo "\n\n";
        break;
    }
}

if (!$btcFound) {
    echo "❌ BTC NOT IN API RESPONSE!\n\n";
    
    echo "First 10 items returned:\n";
    echo str_repeat("=", 80) . "\n";
    
    $first10 = array_slice($data, 0, 10);
    foreach ($first10 as $item) {
        echo "{$item['symbol']} | {$item['price']} | {$item['change']}\n";
    }
    
    echo "\n\nAll symbols returned:\n";
    $symbols = array_column($data, 'symbol');
    echo implode(', ', $symbols);
}
?>
