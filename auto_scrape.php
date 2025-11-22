<?php
// auto_scrape.php
// Continuous Scraper for Background Process

set_time_limit(0); // Infinite execution time
$host = 'localhost';
$user = 'root';
$pass = '';
$dbname = 'saham';

echo "Starting Auto-Scraper Service...\n";
echo "Press Ctrl+C to stop.\n";

while (true) {
    $conn = new mysqli($host, $user, $pass, $dbname);
    if ($conn->connect_error) { 
        echo "DB Connection failed: " . $conn->connect_error . "\n"; 
        sleep(5); 
        continue; 
    }

    $categories = [
        'indexes' => 'https://www.google.com/finance/markets/indexes',
        'most-active' => 'https://www.google.com/finance/markets/most-active',
        'gainers' => 'https://www.google.com/finance/markets/gainers',
        'losers' => 'https://www.google.com/finance/markets/losers',
        'cryptocurrencies' => 'https://www.google.com/finance/markets/cryptocurrencies',
        'currencies' => 'https://www.google.com/finance/markets/currencies',
        'climate-leaders' => 'https://www.google.com/finance/markets/climate-leaders'
    ];

    foreach ($categories as $cat => $url) {
        echo "[" . date('H:i:s') . "] Scraping $cat... ";
        
        $html = fetchUrl($url);
        if (!$html) {
            echo "Failed to fetch.\n";
            continue;
        }

        $results = parseData($html, $cat);
        
        if (!empty($results)) {
            $count = 0;
            foreach ($results as $item) {
                $s = $conn->real_escape_string($item['symbol']);
                $c = $conn->real_escape_string($item['category']);
                $p = $conn->real_escape_string($item['price']);
                $ch = $conn->real_escape_string($item['change_percent']);
                
                // INSERT HISTORY (for graph)
                $sql = "INSERT INTO market_data (symbol, category, price, change_percent, scraped_at) 
                        VALUES ('$s', '$c', '$p', '$ch', NOW())";
                $conn->query($sql);
                $count++;
            }
            echo "Saved $count items.\n";
        } else {
            echo "No data found.\n";
        }
        
        // Be polite to Google
        sleep(2);
    }

    $conn->close();
    
    echo "Cycle complete. Sleeping for 20 minutes...\n";
    sleep(1200); // Run every 20 minutes
}

// === HELPER FUNCTIONS ===

function fetchUrl($url) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $output = curl_exec($ch);
    curl_close($ch);
    return $output;
}

function parseData($html, $cat) {
    $data = [];
    
    // DOM Parsing Logic (Same as backend.php)
    $dom = new DOMDocument();
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);
    
    $nodes = $xpath->query("//ul[contains(@class, 'sbnBtf')]//li");
    if ($nodes->length == 0) $nodes = $xpath->query("//tr[@class='R706Jf']");

    if ($nodes->length > 0) {
        foreach ($nodes as $node) {
            $symbolNode = $xpath->query(".//div[contains(@class, 'COaKTb')]", $node)->item(0);
            $nameNode = $xpath->query(".//div[contains(@class, 'ZvmM7')]", $node)->item(0);
            $priceNode = $xpath->query(".//div[contains(@class, 'YMlKec')]", $node)->item(0);
            $changeNode = $xpath->query(".//span[contains(@class, 'P2Luy')]", $node)->item(0) ?? $xpath->query(".//span[contains(@class, 'JwB6zf')]", $node)->item(0);

            if ($symbolNode && $priceNode) {
                $symbol = trim($symbolNode->textContent);
                $name = $nameNode ? trim($nameNode->textContent) : $symbol;
                
                // FIX FOR CURRENCIES
                if ($cat == 'currencies' || $symbol == 'CCY') {
                    $symbol = $name;
                }

                $price = trim($priceNode->textContent);
                $change = $changeNode ? trim($changeNode->textContent) : '0%';
                
                // Clean Display Data
                $price_display = str_replace(['A', 'Â'], '', $price); 
                $change_display = str_replace(['A', 'Â'], '', $change);
                
                $data[] = [
                    'symbol' => $symbol,
                    'name' => $name,
                    'price' => trim($price_display),
                    'change_percent' => trim($change_display),
                    'category' => $cat
                ];
            }
        }
    } else {
        // Regex Fallback
        return regexExtract($html, $cat);
    }
    
    return $data;
}

function regexExtract($html, $cat) {
    $data = [];
    preg_match_all('/<div[^>]*class="[^"]*SxcTic[^"]*"[^>]*>(.*?)<\/div>/s', $html, $cards);
    
    if (!empty($cards[0])) {
        foreach ($cards[1] as $cardInner) {
            preg_match('/<div[^>]*class="[^"]*COaKTb[^"]*"[^>]*>(.*?)<\/div>/', $cardInner, $symM);
            preg_match('/<div[^>]*class="[^"]*YMlKec[^"]*"[^>]*>(.*?)<\/div>/', $cardInner, $priceM);
            preg_match('/<span[^>]*class="[^"]*(P2Luy|JwB6zf)[^"]*"[^>]*>(.*?)<\/span>/', $cardInner, $chgM);
            
            if (isset($symM[1]) && isset($priceM[1])) {
                $raw_price = strip_tags($priceM[1]);
                $clean_price = str_replace(['A', 'Â'], '', $raw_price);
                
                $data[] = [
                    'symbol' => strip_tags($symM[1]),
                    'name' => strip_tags($symM[1]),
                    'price' => trim($clean_price),
                    'change_percent' => isset($chgM[2]) ? trim(str_replace(['A', 'Â'], '', strip_tags($chgM[2]))) : '0%',
                    'category' => $cat
                ];
            }
        }
    }
    return $data;
}
?>
