<?php
$conn = new mysqli('localhost', 'root', '', 'saham');

echo "=== DATABASE CHECK ===\n\n";

// Check total rows
$result = $conn->query('SELECT COUNT(*) as count FROM market_data');
$row = $result->fetch_assoc();
echo "Total market_data rows: " . $row['count'] . "\n\n";

// Check halal status distribution
$result2 = $conn->query("SELECT halal_status, COUNT(*) as count FROM market_data GROUP BY halal_status");
echo "Halal Status Distribution:\n";
while($r = $result2->fetch_assoc()) {
    $status = $r['halal_status'] ?? 'NULL';
    echo "  " . $status . ": " . $r['count'] . " stocks\n";
}

echo "\n";

// Check sample data
$result3 = $conn->query('SELECT symbol, category, halal_status, scraped_at FROM market_data ORDER BY scraped_at DESC LIMIT 10');
echo "Recent Data (last 10):\n";
while($r = $result3->fetch_assoc()) {
    echo sprintf("  %-10s | %-20s | %-10s | %s\n", 
        $r['symbol'], 
        $r['category'], 
        $r['halal_status'] ?? 'NULL',
        $r['scraped_at']
    );
}

echo "\n";

// Check oldest data
$result4 = $conn->query('SELECT MAX(scraped_at) as newest, MIN(scraped_at) as oldest FROM market_data');
$r = $result4->fetch_assoc();
if ($r['newest']) {
    echo "Data Age:\n";
    echo "  Newest: " . $r['newest'] . "\n";
    echo "  Oldest: " . $r['oldest'] . "\n";
    
    $age = time() - strtotime($r['newest']);
    echo "  Latest data age: " . round($age/60) . " minutes old\n";
} else {
    echo "❌ NO DATA IN DATABASE!\n";
}

$conn->close();
?>
