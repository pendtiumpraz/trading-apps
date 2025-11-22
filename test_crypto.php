<?php
header('Content-Type: text/html; charset=UTF-8');
error_reporting(0);
ini_set('display_errors', 0);

echo "<h2>Testing Crypto Scraping</h2>";
echo "<style>body{font-family:Arial;background:#0b0e11;color:#eaecef;padding:20px;}pre{background:#151a21;padding:15px;border-radius:8px;overflow-x:auto;}</style>";

$category = 'cryptocurrencies';
$url = "https://www.google.com/finance/markets/$category";

echo "<p><strong>URL:</strong> $url</p>";

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
curl_setopt($ch, CURLOPT_TIMEOUT, 15);
$html = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "<p><strong>HTTP Code:</strong> $http_code</p>";

if ($http_code !== 200) {
    echo "<p style='color:red;'>Failed to fetch data!</p>";
    exit;
}

echo "<h3>Raw HTML Length:</h3>";
echo "<p>" . strlen($html) . " characters</p>";

// Try to parse
$dom = new DOMDocument();
@$dom->loadHTML($html);
$xpath = new DOMXPath($dom);

// Find all crypto entries
$rows = $xpath->query("//ul[@class='sbnBtf']/li");

echo "<h3>Found Items: " . $rows->length . "</h3>";

if ($rows->length === 0) {
    echo "<p style='color:orange;'>No items found. Trying alternative selector...</p>";
    
    // Alternative selector
    $rows = $xpath->query("//div[contains(@class, 'SxcTic')]");
    echo "<h3>Alternative Search Result: " . $rows->length . "</h3>";
}

$results = [];

foreach ($rows as $row) {
    $symbolEl = $xpath->query(".//div[contains(@class, 'COaKTb')]", $row);
    $nameEl = $xpath->query(".//div[contains(@class, 'ZvmM7')]", $row);
    $priceEl = $xpath->query(".//div[@class='YMlKec fxKbKc']", $row);
    $changeEl = $xpath->query(".//span[contains(@class, 'P2Luy')]", $row);
    
    $symbol = $symbolEl->length > 0 ? trim($symbolEl->item(0)->textContent) : 'N/A';
    $name = $nameEl->length > 0 ? trim($nameEl->item(0)->textContent) : 'N/A';
    $price = $priceEl->length > 0 ? trim($priceEl->item(0)->textContent) : 'N/A';
    $change = $changeEl->length > 0 ? trim($changeEl->item(0)->textContent) : 'N/A';
    
    $results[] = [
        'symbol' => $symbol,
        'name' => $name,
        'price' => $price,
        'change' => $change
    ];
    
    // Only show first 10
    if (count($results) >= 10) break;
}

echo "<h3>Parsed Data (First 10):</h3>";
echo "<table border='1' style='border-collapse:collapse; width:100%;'>";
echo "<tr><th>Symbol</th><th>Name</th><th>Price</th><th>Change</th></tr>";

foreach ($results as $item) {
    $color = strpos($item['change'], '-') !== false ? '#F6465D' : '#0ECB81';
    echo "<tr>";
    echo "<td><strong>{$item['symbol']}</strong></td>";
    echo "<td>{$item['name']}</td>";
    echo "<td>{$item['price']}</td>";
    echo "<td style='color:$color;'>{$item['change']}</td>";
    echo "</tr>";
}

echo "</table>";

// Check if BTC exists
$btcFound = false;
foreach ($results as $item) {
    if (stripos($item['symbol'], 'BTC') !== false || stripos($item['name'], 'Bitcoin') !== false) {
        $btcFound = true;
        echo "<p style='color:#0ECB81; font-weight:bold; margin-top:20px;'>✅ BTC/Bitcoin FOUND!</p>";
        break;
    }
}

if (!$btcFound) {
    echo "<p style='color:#F6465D; font-weight:bold; margin-top:20px;'>❌ BTC/Bitcoin NOT FOUND in results</p>";
    echo "<p>This could mean:</p>";
    echo "<ul>";
    echo "<li>Google Finance changed their HTML structure</li>";
    echo "<li>BTC is not in the default list</li>";
    echo "<li>Need to scroll or load more items</li>";
    echo "</ul>";
}

echo "<hr>";
echo "<h3>JSON Output (for backend.php):</h3>";
echo "<pre>" . json_encode($results, JSON_PRETTY_PRINT) . "</pre>";
?>

<hr>
<a href="index.html" style="color:#F0B90B;">← Back to App</a>
