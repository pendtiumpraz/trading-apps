<?php
// Test AI Analysis
session_start();

// Simulate logged in user
$_SESSION['user_id'] = 1; // Change this to your user ID

$host = 'localhost';
$user = 'root';
$pass = '';
$dbname = 'saham';

$conn = new mysqli($host, $user, $pass, $dbname);
if ($conn->connect_error) { 
    die("DB Connection failed: " . $conn->connect_error); 
}

echo "<h2>Testing AI Auto-Analysis</h2>";

// Get API Key
if (!file_exists('API.txt')) {
    die("<h3 style='color: red;'>❌ API.txt file not found!</h3>");
}

$apiKey = trim(file_get_contents('API.txt'));
echo "<p><strong>API Key:</strong> " . substr($apiKey, 0, 20) . "... (length: " . strlen($apiKey) . ")</p>";

// Test API Key validity
echo "<h3>Testing API Key...</h3>";
$test_url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash-exp?key=" . $apiKey;
$test_ch = curl_init($test_url);
curl_setopt($test_ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($test_ch, CURLOPT_TIMEOUT, 10);
$test_response = curl_exec($test_ch);
$test_http_code = curl_getinfo($test_ch, CURLINFO_HTTP_CODE);
$test_error = curl_error($test_ch);
curl_close($test_ch);

if ($test_error) {
    echo "<p style='color: red;'><strong>❌ cURL Error:</strong> $test_error</p>";
} else if ($test_http_code === 200) {
    echo "<p style='color: green;'><strong>✅ API Key is VALID!</strong> (HTTP $test_http_code)</p>";
} else {
    echo "<p style='color: red;'><strong>❌ API Key is INVALID!</strong> (HTTP $test_http_code)</p>";
    echo "<pre>" . htmlspecialchars($test_response) . "</pre>";
    die();
}

// Get Context
$user_id = $_SESSION['user_id'];

// User Balance
$u = $conn->query("SELECT username, balance FROM users WHERE id = $user_id")->fetch_assoc();
echo "<p><strong>User:</strong> " . $u['username'] . "</p>";
echo "<p><strong>Balance:</strong> Rp " . number_format($u['balance'], 0, ',', '.') . "</p>";

// Context
$context = [
    "user" => [
        "balance" => (float)$u['balance'],
        "portfolio_value" => 0,
        "total_net_worth" => (float)$u['balance'],
        "total_pl" => 0
    ],
    "portfolio" => [],
    "market_hot_list" => []
];

echo "<h3>Calling Gemini API...</h3>";

$prompt = "CRITICAL: Return ONLY valid JSON (NO markdown, NO backticks, NO extra text).

USER FINANCIAL DATA:
- Available Balance: Rp " . number_format($u['balance'], 0, ',', '.') . "
- Portfolio Value: Rp 0
- Total P/L: Rp 0

ANALYSIS RULES:
1. If balance is HIGH (>50% of total): Suggest 2-3 BUY opportunities across DIFFERENT markets
2. If any portfolio item has P/L < -5%: Issue WARNING and suggest SELL
3. If any portfolio item has P/L > +10%: Suggest partial profit taking (SELL 50%)
4. If market shows extreme volatility (>8%): Alert immediately
5. Diversification: Don't recommend more than 20% of balance in one symbol

Required JSON structure:
{
  \"summary\": \"1-2 sentence market overview and strategy advice\",
  \"sentiment\": \"Bullish\" OR \"Bearish\" OR \"Neutral\",
  \"warnings\": [\"Warning messages for losses, risks, or high volatility\"],
  \"recommendations\": [
    {
      \"symbol\": \"TICKER\", 
      \"action\": \"BUY\" OR \"SELL\" OR \"HOLD\", 
      \"amount\": suggested_amount_in_rupiah (number only, e.g., 5000000 for 5 juta),
      \"reason\": \"brief 1 sentence reason\"
    }
  ]
}

CRITICAL: Return ONLY the JSON object above, nothing else.";

// Call Gemini
$api_url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash-exp:generateContent?key=" . $apiKey;

$systemInstruction = "You are Gemini 2.0 Pro Trader, an elite financial AI assistant.

TRADING RULES:
1. Portfolio is EMPTY → Suggest 2-3 BUY opportunities from market_hot_list
2. Portfolio has losses > 5% on any symbol → Warn user and suggest SELL or HOLD
3. Portfolio has gains > 10% → Suggest taking partial profit
4. Market shows extreme volatility (>8% change) → Alert user immediately

CONTEXT DATA GUIDE:
- user.balance: Available cash
- user.portfolio_value: Total assets value
- user.total_pl: Unrealized Profit/Loss
- portfolio[]: Array of holdings with P/L percentages
- market_hot_list[]: Recent high-volatility symbols

OUTPUT FORMAT RULES (CRITICAL):
- For auto-analysis requests: Return ONLY valid JSON (no markdown, no backticks, no extra text)
- For conversational queries: Return plain text
- JSON structure must have: summary, sentiment, warnings[], recommendations[]";

$data = [
    "contents" => [
        ["role" => "user", "parts" => [["text" => $systemInstruction . "\n\n=== USER CONTEXT ===\n" . json_encode($context, JSON_PRETTY_PRINT) . "\n\n=== USER REQUEST ===\n" . $prompt]]]
    ],
    "generationConfig" => [
        "temperature" => 0.7,
        "topP" => 0.9,
        "maxOutputTokens" => 1000
    ]
];

$ch = curl_init($api_url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_TIMEOUT, 15);
$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "<p><strong>HTTP Code:</strong> $http_code</p>";
echo "<h3>Raw Response:</h3>";
echo "<pre>" . htmlspecialchars($response) . "</pre>";

$decoded = json_decode($response, true);

if (isset($decoded['candidates'][0]['content']['parts'][0]['text'])) {
    $aiResponse = $decoded['candidates'][0]['content']['parts'][0]['text'];
    
    echo "<h3>AI Response:</h3>";
    echo "<pre>" . htmlspecialchars($aiResponse) . "</pre>";
    
    // Clean response
    $cleanResponse = trim($aiResponse);
    $cleanResponse = preg_replace('/^```json\s*/i', '', $cleanResponse);
    $cleanResponse = preg_replace('/\s*```$/i', '', $cleanResponse);
    $cleanResponse = trim($cleanResponse);
    
    echo "<h3>Cleaned Response:</h3>";
    echo "<pre>" . htmlspecialchars($cleanResponse) . "</pre>";
    
    // Try to parse
    $testDecode = json_decode($cleanResponse, true);
    if (json_last_error() === JSON_ERROR_NONE) {
        echo "<h3 style='color: green;'>✅ JSON VALID!</h3>";
        echo "<pre>" . print_r($testDecode, true) . "</pre>";
    } else {
        echo "<h3 style='color: red;'>❌ JSON INVALID!</h3>";
        echo "<p>Error: " . json_last_error_msg() . "</p>";
    }
} else {
    echo "<h3 style='color: red;'>❌ No AI response found in API result</h3>";
    if (isset($decoded['error'])) {
        echo "<p><strong>Error:</strong> " . $decoded['error']['message'] . "</p>";
    }
}

$conn->close();
?>
