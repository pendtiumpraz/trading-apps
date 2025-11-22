<?php
// backend.php
// Suppress warnings/notices from breaking JSON output
error_reporting(0);
ini_set('display_errors', 0);

// SET TIME LIMIT TO PREVENT TIMEOUT ON HEAVY SCRAPING
set_time_limit(300); 
header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");

// Include Halal Checker
require_once 'halal_checker.php';

$host = 'localhost';
$user = 'root';
$pass = '';
$dbname = 'saham';
$apiKey = trim(file_get_contents('API.txt')); 

$conn = new mysqli($host, $user, $pass, $dbname);
if ($conn->connect_error) { die(json_encode(["error" => "DB Connection failed"])); }

$action = isset($_GET['action']) ? $_GET['action'] : '';
$category = isset($_GET['category']) ? $_GET['category'] : 'indexes';

// Mapping URL Google Finance
$urls = [
    'indexes' => 'https://www.google.com/finance/markets/indexes',
    'most-active' => 'https://www.google.com/finance/markets/most-active',
    'gainers' => 'https://www.google.com/finance/markets/gainers',
    'losers' => 'https://www.google.com/finance/markets/losers',
    'climate-leaders' => 'https://www.google.com/finance/markets/climate-leaders',
    'cryptocurrencies' => 'https://www.google.com/finance/markets/cryptocurrencies',
    'currencies' => 'https://www.google.com/finance/markets/currencies'
];

if ($action == 'scrape') {
    // OPTIMIZATION: Check DB first!
    // If we have fresh data (< 60 seconds old), return it directly.
    // This prevents scraping spam and timeouts.
    $check = $conn->query("SELECT * FROM market_data WHERE category = '$category' AND scraped_at > DATE_SUB(NOW(), INTERVAL 60 SECOND) ORDER BY id DESC LIMIT 50");
    
    if ($check->num_rows > 0) {
        $cached_results = [];
        while($row = $check->fetch_assoc()) {
            // Re-check Halal status for cached data
            $halalStatus = HalalChecker::checkStock($row['symbol'], $row['symbol']);
            
            // Normalize keys to match scrape output
            $cached_results[] = [
                'symbol' => $row['symbol'],
                'name' => $row['symbol'], // We might not have name in DB if schema didn't store it, but fallback is ok
                'price' => $row['price'],
                'change_percent' => $row['change_percent'],
                'category' => $row['category'],
                'scraped_at' => $row['scraped_at'],
                'halal_status' => $halalStatus['status'],
                'halal_reason' => $halalStatus['reason']
            ];
        }
        echo json_encode(["status" => "success", "count" => count($cached_results), "data" => $cached_results, "source" => "database_cache"]);
        exit;
    }

    // If no fresh data, proceed to scrape
    if (!array_key_exists($category, $urls)) {
        echo json_encode(["error" => "Invalid category"]);
        exit;
    }

    $url = $urls[$category];
    $html = fetchUrl($url);
    
    if (!$html) {
        echo json_encode(["error" => "Failed to fetch data from Google Finance"]);
        exit;
    }

    // Parse HTML using DOMDocument to find the market table
    $dom = new DOMDocument();
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);

    // Generic XPath query for Google Finance tables
    // Usually rows are in lists or divs with specific classes. 
    // We look for elements that contain symbol and price patterns.
    // Google Finance class names change, so we rely on structure: ul.sbnBtf li OR div.SxcTic
    
    $results = [];
    
    // Try to find the main list items
    $nodes = $xpath->query("//ul[contains(@class, 'sbnBtf')]//li");
    
    if ($nodes->length == 0) {
        // Fallback for table layout (gainers/losers often use this)
        $nodes = $xpath->query("//tr[@class='R706Jf']"); // Common row class, might change
        if ($nodes->length == 0) {
             // Super generic fallback: look for elements with specific data attributes or typical structure
             // For now, let's try a robust Regex extraction if DOM fails specific classes
             $results = regexExtract($html, $category);
        }
    }

    if (empty($results) && $nodes->length > 0) {
        foreach ($nodes as $node) {
            $text = $node->textContent;
            // Extract structured data from the node text or children
            // Normalized extraction logic
            $symbolNode = $xpath->query(".//div[contains(@class, 'COaKTb')]", $node)->item(0);
            $nameNode = $xpath->query(".//div[contains(@class, 'ZvmM7')]", $node)->item(0);
            $priceNode = $xpath->query(".//div[contains(@class, 'YMlKec')]", $node)->item(0);
            $changeNode = $xpath->query(".//span[contains(@class, 'P2Luy')]", $node)->item(0) ?? $xpath->query(".//span[contains(@class, 'JwB6zf')]", $node)->item(0);
            // Market Cap is often the 4th or 5th column in the grid, or sometimes hidden in list view.
            // Google Finance List View often has columns: Name, Price, Change, Change %, Market Cap, Volume
            // Let's try to find a div that looks like Market Cap (e.g. "1.5T", "500B")
            // It's usually a sibling div with class 'P2Luy' or just generic text div.
            // In the new UI, it's hard to pinpoint by class alone.
            // Fallback: We will leave it empty or try to find the last div.
            // For now, let's stick to basic data or use a placeholder if scraping is too fragile without specific class.
            $marketCap = "N/A"; 

            if ($symbolNode && $priceNode) {
                $symbol = trim($symbolNode->textContent);
                $name = $nameNode ? trim($nameNode->textContent) : $symbol;
                
                // FIX FOR CURRENCIES: Google shows 'CCY' as symbol, actual pair is in name
                if ($category == 'currencies' || $symbol == 'CCY') {
                    $symbol = $name; // Use "USD / IDR" as symbol
                }

                $price = trim($priceNode->textContent);
                $change = $changeNode ? trim($changeNode->textContent) : '0%';
                
                // Clean Change Data too (remove 'A', 'Â')
                $change = str_replace(['A', 'Â'], '', $change);
                $change = trim($change);
                
                // Clean Data
                // Fix for weird characters like "A" or hidden spaces in Google Finance HTML
                // Only keep digits, dots, commas, and minus sign
                $price_clean_val = preg_replace('/[^0-9.,-]/', '', $price);
                
                // Normalize display format: Remove 'A', 'Â' (encoding artifact), and trim
                $price_display = str_replace(['A', 'Â'], '', $price); 
                $price_display = trim($price_display);

                // Check Halal/Haram status
                $halalStatus = HalalChecker::checkStock($symbol, $name);
                
                $results[] = [
                    'symbol' => $symbol,
                    'name' => $name,
                    'price' => $price_display, // Use the cleaned display string
                    'change_percent' => $change,
                    'category' => $category,
                    'scraped_at' => date('Y-m-d H:i:s'),
                    'halal_status' => $halalStatus['status'],
                    'halal_reason' => $halalStatus['reason']
                ];
            }
        }
    }
    
    // If DOM Parsing failed entirely, use Regex Extraction
    if (empty($results)) {
        $results = regexExtract($html, $category);
    }

    // Save to Database
    foreach ($results as $item) {
        $s = $conn->real_escape_string($item['symbol']);
        $c = $conn->real_escape_string($item['category']);
        $p = $conn->real_escape_string($item['price']);
        $ch = $conn->real_escape_string($item['change_percent']);
        
        // Insert into history
        // We use a single table for both history and current state (retrieved via latest timestamp)
        $sql_history = "INSERT INTO market_data (symbol, category, price, change_percent, scraped_at) VALUES ('$s', '$c', '$p', '$ch', NOW())";
        $conn->query($sql_history);
    }

    echo json_encode(["status" => "success", "count" => count($results), "data" => $results]);

} elseif ($action == 'get_snapshot') {
    // Get latest snapshot from database (last scrape for each symbol)
    $cat = isset($_GET['category']) ? $conn->real_escape_string($_GET['category']) : 'most-active';
    
    $sql = "SELECT symbol, price, change_percent, halal_status, scraped_at
            FROM market_data
            WHERE category = '$cat'
            AND scraped_at = (
                SELECT MAX(scraped_at)
                FROM market_data m2
                WHERE m2.symbol = market_data.symbol
                AND m2.category = '$cat'
            )
            ORDER BY id DESC";
    
    $result = $conn->query($sql);
    
    $snapshot = [];
    while ($row = $result->fetch_assoc()) {
        $snapshot[] = [
            'symbol' => $row['symbol'],
            'name' => $row['symbol'],  // Use symbol as name (we don't store name separately)
            'price' => $row['price'],
            'change' => $row['change_percent'],
            'halal_status' => $row['halal_status'] ?? 'SYUBHAT',
            'scraped_at' => $row['scraped_at']
        ];
    }
    
    echo json_encode($snapshot);
    exit;

} elseif ($action == 'analyze') {
    // Get latest data for the category
    $cat_filter = $category ? "WHERE category = '$category'" : "";
    // Get latest entry per symbol
    $sql = "SELECT symbol, price, change_percent FROM market_data 
            $cat_filter 
            AND scraped_at > DATE_SUB(NOW(), INTERVAL 5 MINUTE)
            GROUP BY symbol";
            
    $result = $conn->query($sql);
    $data_points = [];
    while($row = $result->fetch_assoc()) {
        $data_points[] = $row;
    }

    if (empty($data_points)) {
        echo json_encode(["error" => "No recent data to analyze. Scrape first."]);
        exit;
    }

    // GEMINI PROMPT ENGINEERING
    $json_data = json_encode($data_points);
    $prompt = "Act as a professional stock trader. Analyze this real-time market data (JSON): $json_data. 
    Identify the TOP 3 opportunities with the highest potential.
    Criteria:
    1. Entry Point: specific price to buy.
    2. Exit Point: specific price to sell (take profit).
    3. Stop Loss: specific price to cut loss.
    4. Timeframe: Short-term (Scalping) or Mid-term (Swing).
    
    Output STRICT JSON format only:
    {
        \"market_sentiment\": \"Bullish/Bearish/Neutral\",
        \"volatility_index\": \"High/Medium/Low\",
        \"recommendations\": [
            {
                \"symbol\": \"BTC\",
                \"action\": \"STRONG BUY\",
                \"entry\": \"95000\",
                \"target\": \"98000\",
                \"stop_loss\": \"94000\",
                \"reason\": \"Breakout detected...\"
            }
        ]
    }";

    $gemini_response = callGemini($prompt, $apiKey);
    echo $gemini_response;

} elseif ($action == 'get_history') {
    // Get history for ALL symbols in a category or specific symbol
    $cat = isset($_GET['category']) ? $conn->real_escape_string($_GET['category']) : '';
    $sym = isset($_GET['symbol']) ? $conn->real_escape_string($_GET['symbol']) : '';
    $range = isset($_GET['range']) ? $_GET['range'] : '1H';
    $chartType = isset($_GET['chart_type']) ? $_GET['chart_type'] : 'line';
    
    $where = "";
    if ($sym) {
        $where = "WHERE symbol = '$sym'";
    } elseif ($cat) {
        $where = "WHERE category = '$cat'";
    } else {
        echo json_encode([]); exit;
    }

    // Time Range Filter
    $timeFilter = "AND scraped_at >= DATE_SUB(NOW(), INTERVAL 60 MINUTE)";
    if ($range === '1D') $timeFilter = "AND scraped_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
    if ($range === '1W') $timeFilter = "AND scraped_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
    if ($range === '1M') $timeFilter = "AND scraped_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
    if ($range === '1Y') $timeFilter = "AND scraped_at >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";

    if ($sym) {
        // Detail view: Get ALL points for specific symbol
        $sql = "SELECT symbol, price, change_percent, scraped_at FROM market_data 
                $where 
                $timeFilter
                ORDER BY scraped_at ASC";
    } else {
        $sql = "SELECT symbol, price, change_percent, scraped_at 
                FROM market_data 
                $where 
                $timeFilter
                ORDER BY scraped_at ASC";
    }
            
    $result = $conn->query($sql);
    
    // Process data: Extract price and change values
    $rawData = [];
    
    while($row = $result->fetch_assoc()) {
        $priceVal = preg_replace('/[^0-9.]/', '', str_replace(',', '', $row['price']));
        $priceFloat = (float)$priceVal;
        
        $symbol = $row['symbol'];
        
        // Parse change_percent to get change value
        $changePct = $row['change_percent'];
        $changeRupiah = 0;
        
        if (strpos($changePct, 'Rp') !== false) {
            // Indonesian stocks: "+Rp 420.00" or "-Rp 50.00"
            $changeStr = str_replace(',', '', $changePct);
            if (strpos($changeStr, '-') !== false) {
                $changeStr = str_replace(['-', 'Rp', ' '], '', $changeStr);
                $changeRupiah = -(float)$changeStr;
            } else {
                $changeStr = preg_replace('/[^0-9.]/', '', $changeStr);
                $changeRupiah = (float)$changeStr;
            }
        } elseif (strpos($changePct, '%') !== false) {
            // Percentage format: "+2.5%" - calculate from price
            $changeStr = preg_replace('/[^0-9.-]/', '', $changePct);
            $changePctFloat = (float)$changeStr;
            if ($priceFloat > 0 && $changePctFloat != 0) {
                $baseline = $priceFloat / (1 + ($changePctFloat / 100));
                $changeRupiah = $priceFloat - $baseline;
            }
        } else {
            // Absolute value: "-1,124.15" or "+500.50" (crypto, forex)
            $changeStr = str_replace(',', '', $changePct);
            $changeRupiah = (float)$changeStr;
        }
        
        if (!isset($rawData[$symbol])) {
            $rawData[$symbol] = [];
        }
        
        $rawData[$symbol][] = [
            'time' => $row['scraped_at'],
            'price' => $priceFloat,
            'change' => $changeRupiah
        ];
    }
    
    $finalOutput = [];
    
    if ($chartType === 'candlestick') {
        // Candlestick: Show range from price to price+change
        foreach ($rawData as $symbol => $points) {
            $candleData = [];
            
            // Group by minute
            $grouped = [];
            foreach ($points as $p) {
                $minute = substr($p['time'], 0, 16); // YYYY-MM-DD HH:MM
                if (!isset($grouped[$minute])) {
                    $grouped[$minute] = [];
                }
                // Store both price and total (price + change)
                $total = $p['price'] + $p['change'];
                $grouped[$minute][] = [
                    'price' => $p['price'],
                    'total' => $total
                ];
            }
            
            // Calculate OHLC for each minute
            foreach ($grouped as $minute => $data) {
                $prices = array_column($data, 'price');
                $totals = array_column($data, 'total');
                
                // Candlestick OHLC format:
                // Open = first price (base price at start of period)
                $open = $data[0]['price'];
                // Close = last total (price + change at end of period)
                $close = $data[count($data) - 1]['total'];
                // High = highest value (max of all prices and totals)
                $high = max(array_merge($prices, $totals));
                // Low = lowest value (min of all prices and totals)
                $low = min(array_merge($prices, $totals));
                
                $candleData[] = [
                    'x' => $minute . ':00',
                    'y' => [$open, $high, $low, $close]
                ];
            }
            
            $finalOutput[] = [
                'name' => $symbol,
                'data' => $candleData,
                'type' => 'candlestick'
            ];
        }
    } else {
        // Line chart format (change values)
        foreach ($rawData as $symbol => $points) {
            $lineData = [];
            foreach ($points as $p) {
                $lineData[] = [
                    'x' => $p['time'],
                    'y' => $p['change']
                ];
            }
            
            $finalOutput[] = [
                'name' => $symbol,
                'data' => $lineData
            ];
        }
    }
    
    echo json_encode($finalOutput);
}

$conn->close();

// === HELPER FUNCTIONS ===

function fetchUrl($url) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    // Imitate real browser to avoid standard bot detection
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $output = curl_exec($ch);
    curl_close($ch);
    return $output;
}

function regexExtract($html, $cat) {
    $data = [];
    // Matches patterns like: ["BTC-USD","Bitcoin",96000.50, ...] which Google often uses in JS data
    // Or HTML structure extraction
    // This is a simple fallback pattern for common list structures
    // Looking for Symbol followed strictly by price pattern
    
    // Very aggressive regex to find anything looking like a symbol and a price nearby
    // Matches: <div class="... text">BTC</div> ... <div class="...">$95,000</div>
    // Note: This is 'dirty' scraping.
    
    // Let's try to match the specific "stock list" items
    // Pattern: Class for symbol text (often 5-6 chars uppercase)
    
    // 1. Extract Grid Items
    preg_match_all('/<div[^>]*class="[^"]*SxcTic[^"]*"[^>]*>(.*?)<\/div>/s', $html, $cards);
    
    if (!empty($cards[0])) {
        foreach ($cards[1] as $cardInner) {
            preg_match('/<div[^>]*class="[^"]*COaKTb[^"]*"[^>]*>(.*?)<\/div>/', $cardInner, $symM);
            preg_match('/<div[^>]*class="[^"]*YMlKec[^"]*"[^>]*>(.*?)<\/div>/', $cardInner, $priceM);
            preg_match('/<span[^>]*class="[^"]*(P2Luy|JwB6zf)[^"]*"[^>]*>(.*?)<\/span>/', $cardInner, $chgM);
            
            if (isset($symM[1]) && isset($priceM[1])) {
                $raw_price = strip_tags($priceM[1]);
                $clean_price = str_replace(['A', 'Â'], '', $raw_price); // Remove 'A' and encoding artifacts
                
                $symbol = strip_tags($symM[1]);
                $name = strip_tags($symM[1]); // fallback
                
                // Check Halal status
                $halalStatus = HalalChecker::checkStock($symbol, $name);
                
                $data[] = [
                    'symbol' => $symbol,
                    'name' => $name,
                    'price' => trim($clean_price),
                    'change_percent' => isset($chgM[2]) ? trim(str_replace(['A', 'Â'], '', strip_tags($chgM[2]))) : '0%',
                    'category' => $cat,
                    'scraped_at' => date('Y-m-d H:i:s'),
                    'halal_status' => $halalStatus['status'],
                    'halal_reason' => $halalStatus['reason']
                ];
            }
        }
    }
    
    return $data;
}

function callGemini($prompt, $key) {
    $api_url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash-exp:generateContent?key=" . $key;
    $data = ["contents" => [["parts" => [["text" => $prompt]]]]];
    
    $ch = curl_init($api_url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    $response = curl_exec($ch);
    curl_close($ch);
    
    $decoded = json_decode($response, true);
    return isset($decoded['candidates'][0]['content']['parts'][0]['text']) 
        ? $decoded['candidates'][0]['content']['parts'][0]['text'] 
        : json_encode(["error" => "Gemini API Error"]);
}
?>
