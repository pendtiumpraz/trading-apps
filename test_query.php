<?php
require_once 'halal_checker.php';

$conn = new mysqli('localhost', 'root', '', 'saham');

echo "=== DEBUG QUERY ===\n\n";

// Test 1: Check data freshness
echo "Test 1: Data Freshness\n";
$result = $conn->query("SELECT MAX(scraped_at) as newest, TIMESTAMPDIFF(MINUTE, MAX(scraped_at), NOW()) as age_minutes FROM market_data");
$row = $result->fetch_assoc();
echo "  Newest data: " . $row['newest'] . "\n";
echo "  Age: " . $row['age_minutes'] . " minutes old\n";

if ($row['age_minutes'] > 5) {
    echo "  ⚠️ WARNING: Data is older than 5 minutes! Query will return 0 results.\n";
}

echo "\n";

// Test 2: Count by halal status (all data)
echo "Test 2: Total stocks by halal status (all time)\n";
$result = $conn->query("SELECT halal_status, COUNT(*) as count FROM market_data GROUP BY halal_status");
while($row = $result->fetch_assoc()) {
    echo "  " . $row['halal_status'] . ": " . $row['count'] . "\n";
}

echo "\n";

// Test 3: Check fresh data with halal filter
echo "Test 3: Fresh data (< 5 min) with HALAL filter\n";
$result = $conn->query("
    SELECT symbol, price, change_percent, category, halal_status, scraped_at
    FROM market_data 
    WHERE scraped_at > DATE_SUB(NOW(), INTERVAL 5 MINUTE)
    AND halal_status = 'HALAL'
    LIMIT 10
");
echo "  Found: " . $result->num_rows . " rows\n";
if ($result->num_rows > 0) {
    echo "  Sample:\n";
    while($row = $result->fetch_assoc()) {
        echo sprintf("    %-10s | %15s | %10s | %s\n", 
            $row['symbol'], 
            $row['price'], 
            $row['halal_status'],
            $row['scraped_at']
        );
    }
} else {
    echo "  ❌ NO FRESH HALAL DATA!\n";
}

echo "\n";

// Test 4: Check if scraper is running
echo "Test 4: Check scraper status\n";
$result = $conn->query("SELECT category, MAX(scraped_at) as last_scrape, TIMESTAMPDIFF(MINUTE, MAX(scraped_at), NOW()) as age FROM market_data GROUP BY category ORDER BY last_scrape DESC LIMIT 5");
echo "  Recent scrapes by category:\n";
while($row = $result->fetch_assoc()) {
    echo sprintf("    %-20s | %s (%d min ago)\n", 
        $row['category'], 
        $row['last_scrape'],
        $row['age']
    );
}

echo "\n";

// Test 5: Suggest solution
$result = $conn->query("SELECT TIMESTAMPDIFF(MINUTE, MAX(scraped_at), NOW()) as age FROM market_data");
$row = $result->fetch_assoc();

if ($row['age'] > 5) {
    echo "🔧 SOLUTION:\n";
    echo "  Data is too old! Need to run scraper.\n";
    echo "  Options:\n";
    echo "  1. Run: php test_scrape.php\n";
    echo "  2. Or change query to use last 60 minutes instead of 5 minutes\n";
    echo "  3. Or start auto_scrape.php in background\n";
}

$conn->close();
?>
