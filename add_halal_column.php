<?php
// Add halal_status column to market_data table
$conn = new mysqli('localhost', 'root', '', 'saham');

echo "=== ADDING HALAL_STATUS COLUMN ===\n\n";

// Check if column exists
$result = $conn->query("SHOW COLUMNS FROM market_data LIKE 'halal_status'");
if ($result->num_rows > 0) {
    echo "✅ Column 'halal_status' already exists!\n";
} else {
    echo "Adding column 'halal_status'...\n";
    $sql = "ALTER TABLE market_data ADD COLUMN halal_status VARCHAR(20) DEFAULT 'SYUBHAT' AFTER category";
    if ($conn->query($sql)) {
        echo "✅ Column 'halal_status' added successfully!\n";
    } else {
        echo "❌ Error: " . $conn->error . "\n";
        exit;
    }
}

echo "\n";

// Now update existing data with halal status
echo "=== UPDATING EXISTING DATA ===\n\n";

require_once 'halal_checker.php';

$result = $conn->query("SELECT DISTINCT symbol FROM market_data");
$symbols = [];
while($row = $result->fetch_assoc()) {
    $symbols[] = $row['symbol'];
}

echo "Found " . count($symbols) . " unique symbols\n";
echo "Updating halal status...\n\n";

$updated = 0;
$halal = 0;
$haram = 0;
$syubhat = 0;

foreach ($symbols as $symbol) {
    $halalCheck = HalalChecker::checkStock($symbol, $symbol);
    $status = $halalCheck['status'];
    
    $conn->query("UPDATE market_data SET halal_status = '$status' WHERE symbol = '$symbol'");
    $updated++;
    
    if ($status === 'HALAL') $halal++;
    elseif ($status === 'HARAM') $haram++;
    else $syubhat++;
    
    if ($updated % 100 == 0) {
        echo "Processed $updated symbols...\n";
    }
}

echo "\n✅ Update complete!\n\n";
echo "Statistics:\n";
echo "  🟢 HALAL: $halal stocks\n";
echo "  🔴 HARAM: $haram stocks\n";
echo "  🟡 SYUBHAT: $syubhat stocks\n";
echo "  📊 Total: $updated stocks\n";

$conn->close();
?>
