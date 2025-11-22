<?php
require_once 'halal_checker.php';
$conn = new mysqli('localhost', 'root', '', 'saham');

echo "=== EXACT QUERY TEST ===\n\n";

$focus_category = 'all';
$halal_filter = 'halal_only';

// Build filters
$categoryFilter = "";
if ($focus_category && $focus_category !== 'all') {
    $categoryFilter = " AND category = '$focus_category'";
}

$halalFilter = "";
if ($halal_filter === 'halal_only') {
    $halalFilter = " AND halal_status = 'HALAL'";
} elseif ($halal_filter === 'exclude_haram') {
    $halalFilter = " AND halal_status IN ('HALAL', 'SYUBHAT')";
}

// Execute query
$sql = "
    SELECT symbol, price, change_percent, category, halal_status, scraped_at
    FROM market_data 
    WHERE scraped_at > DATE_SUB(NOW(), INTERVAL 5 MINUTE) 
    $categoryFilter
    $halalFilter
    ORDER BY scraped_at DESC, ABS(CAST(REPLACE(REPLACE(change_percent, '%', ''), '+', '') AS DECIMAL(10,2))) DESC 
    LIMIT 20
";

echo "SQL Query:\n" . $sql . "\n\n";

$result = $conn->query($sql);

echo "Results: " . $result->num_rows . " rows\n\n";

if ($result->num_rows > 0) {
    echo "✅ FOUND STOCKS:\n";
    while($row = $result->fetch_assoc()) {
        echo sprintf("  %-10s | %15s | %10s | %-15s | %s\n", 
            $row['symbol'],
            $row['price'],
            $row['change_percent'],
            $row['halal_status'],
            $row['scraped_at']
        );
    }
} else {
    echo "❌ NO RESULTS!\n\n";
    echo "Troubleshooting:\n";
    
    // Check if removing time filter helps
    $sql2 = "SELECT COUNT(*) as count FROM market_data WHERE 1=1 $categoryFilter $halalFilter";
    $result2 = $conn->query($sql2);
    $row2 = $result2->fetch_assoc();
    echo "  Without time filter: " . $row2['count'] . " stocks\n";
    
    // Check if removing halal filter helps
    $sql3 = "SELECT COUNT(*) as count FROM market_data WHERE scraped_at > DATE_SUB(NOW(), INTERVAL 5 MINUTE) $categoryFilter";
    $result3 = $conn->query($sql3);
    $row3 = $result3->fetch_assoc();
    echo "  Without halal filter: " . $row3['count'] . " stocks\n";
    
    // Check data age
    $sql4 = "SELECT MAX(scraped_at) as newest, TIMESTAMPDIFF(SECOND, MAX(scraped_at), NOW()) as age_sec FROM market_data";
    $result4 = $conn->query($sql4);
    $row4 = $result4->fetch_assoc();
    echo "  Data age: " . $row4['age_sec'] . " seconds (limit is 300 seconds)\n";
}

$conn->close();
?>
