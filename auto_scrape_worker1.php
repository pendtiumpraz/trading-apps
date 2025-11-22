<?php
// Worker 1: Scrapes categories 1-4 (most-active, gainers, losers, cryptocurrencies)
error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE);
require_once 'backend.php';
require_once 'halal_checker.php';

$categories = [
    'most-active',
    'gainers',
    'losers',
    'cryptocurrencies'
];

echo "[WORKER 1] Starting continuous scraper for categories: " . implode(', ', $categories) . "\n";
echo str_repeat("=", 80) . "\n\n";

$iteration = 0;

while(true) {
    $iteration++;
    $startTime = microtime(true);
    
    echo "[WORKER 1] Iteration #$iteration - " . date('Y-m-d H:i:s') . "\n";
    
    foreach ($categories as $cat) {
        echo "  Scraping: $cat...";
        
        $data = scrapeGoogleFinance($cat);
        
        if (!empty($data)) {
            $saved = 0;
            foreach ($data as $stock) {
                // Check halal status
                $halalStatus = HalalChecker::checkStock($stock['symbol'], $stock['name']);
                
                // Fix CCY symbols
                if ($cat === 'currencies') {
                    list($stock['symbol'], $stock['name']) = [$stock['name'], $stock['symbol']];
                }
                
                $conn = new mysqli('localhost', 'root', '', 'saham');
                
                $sym = $conn->real_escape_string($stock['symbol']);
                $name = $conn->real_escape_string($stock['name']);
                $price = $conn->real_escape_string($stock['price']);
                $change = $conn->real_escape_string($stock['change']);
                $halalStat = $conn->real_escape_string($halalStatus['status']);
                
                $sql = "INSERT INTO market_data (symbol, name, price, change_percent, category, halal_status, scraped_at) 
                        VALUES ('$sym', '$name', '$price', '$change', '$cat', '$halalStat', NOW())";
                
                if ($conn->query($sql)) $saved++;
                $conn->close();
            }
            echo " ✓ Saved $saved stocks\n";
        } else {
            echo " ✗ No data\n";
        }
    }
    
    $duration = round(microtime(true) - $startTime, 2);
    echo "[WORKER 1] Completed in {$duration}s. Sleeping 20 minutes...\n";
    echo str_repeat("-", 80) . "\n\n";
    
    sleep(1200); // Run every 20 minutes
}
?>
