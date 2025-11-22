<?php
$conn = new mysqli('localhost', 'root', '', 'saham');

// Check what's in the database
$sql = "SELECT symbol, price, change_amount, change_percent, scraped_at 
        FROM market_data 
        WHERE scraped_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
        ORDER BY scraped_at DESC 
        LIMIT 10";

$result = $conn->query($sql);

echo "=== DATABASE FORMAT CHECK ===\n\n";
echo str_repeat("=", 100) . "\n";
printf("%-10s | %-15s | %-20s | %-15s | %-20s\n", "Symbol", "Price", "Change Amount", "Change %", "Time");
echo str_repeat("=", 100) . "\n";

while ($row = $result->fetch_assoc()) {
    printf("%-10s | %-15s | %-20s | %-15s | %-20s\n",
        $row['symbol'],
        $row['price'],
        $row['change_amount'] ?? 'NULL',
        $row['change_percent'] ?? 'NULL',
        $row['scraped_at']
    );
}

echo "\n\n=== PARSING TEST ===\n";
$testValues = [
    '+Rp 2.00',
    '-Rp 4.00',
    'Rp 10.50',
    '+50',
    '-100',
    '0'
];

foreach ($testValues as $val) {
    // Remove Rp, spaces, commas, keep only number and sign
    $parsed = preg_replace('/[^0-9.\-+]/', '', str_replace(',', '', $val));
    $float = (float)$parsed;
    
    echo "Original: '$val' → Parsed: '$parsed' → Float: $float\n";
}
?>
