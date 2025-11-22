<?php
$conn = new mysqli('localhost', 'root', '', 'saham');

echo "=== CHECKING CRYPTOCURRENCIES CATEGORY ===\n\n";

// Check what's in the database for cryptocurrencies
$sql = "SELECT symbol, name, price, change_percent, scraped_at 
        FROM market_data 
        WHERE category = 'cryptocurrencies' 
        AND scraped_at = (
            SELECT MAX(scraped_at) 
            FROM market_data m2 
            WHERE m2.symbol = market_data.symbol 
            AND m2.category = 'cryptocurrencies'
        )
        ORDER BY symbol ASC 
        LIMIT 20";

$result = $conn->query($sql);

echo "Crypto symbols in database (latest scrape):\n";
echo str_repeat("=", 100) . "\n";
printf("%-15s | %-30s | %-15s | %-20s\n", "Symbol", "Name", "Price", "Last Scraped");
echo str_repeat("=", 100) . "\n";

$count = 0;
while ($row = $result->fetch_assoc()) {
    printf("%-15s | %-30s | %-15s | %-20s\n",
        $row['symbol'],
        substr($row['name'], 0, 30),
        substr($row['price'], 0, 15),
        $row['scraped_at']
    );
    $count++;
}

echo "\nTotal: $count cryptos found\n\n";

// Now test the API endpoint
echo "=== TESTING API ENDPOINT ===\n\n";

$_GET['action'] = 'get_snapshot';
$_GET['category'] = 'cryptocurrencies';

ob_start();
include 'backend.php';
$output = ob_get_clean();

$data = json_decode($output, true);

if ($data && is_array($data)) {
    echo "API returned " . count($data) . " cryptos\n\n";
    
    echo "First 10 from API:\n";
    echo str_repeat("-", 80) . "\n";
    
    $first10 = array_slice($data, 0, 10);
    foreach ($first10 as $crypto) {
        echo "{$crypto['symbol']} | {$crypto['name']} | {$crypto['price']}\n";
    }
    
    // Check if BTC is in the response
    $btcFound = false;
    foreach ($data as $crypto) {
        if ($crypto['symbol'] === 'BTC') {
            $btcFound = true;
            echo "\n✅ BTC FOUND in API response:\n";
            echo "  Symbol: {$crypto['symbol']}\n";
            echo "  Name: {$crypto['name']}\n";
            echo "  Price: {$crypto['price']}\n";
            echo "  Change: {$crypto['change']}\n";
            break;
        }
    }
    
    if (!$btcFound) {
        echo "\n❌ BTC NOT FOUND in API response!\n";
        echo "This means it's filtered out or not in the query result.\n";
    }
    
} else {
    echo "❌ API returned invalid data\n";
    echo "Raw output:\n$output\n";
}
?>
