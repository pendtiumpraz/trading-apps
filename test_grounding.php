<?php
// Test Google Search Grounding feature
error_reporting(E_ALL);
ini_set('display_errors', 1);

$apiKey = trim(file_get_contents('API.txt'));

echo "=== Testing Google Search Grounding ===\n\n";

// Test 1: Without Grounding (Training data only)
echo "Test 1: Regular Gemini (NO grounding)\n";
echo "Query: What is the latest stock price of GOTO in Indonesia?\n";

$data1 = [
    "contents" => [
        ["role" => "user", "parts" => [["text" => "What is the latest stock price of GOTO (GoTo Group) in Indonesian stock market?"]]]
    ],
    "generationConfig" => [
        "temperature" => 0.3,
        "maxOutputTokens" => 200
    ]
];

$ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key=" . $apiKey);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data1));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_TIMEOUT, 15);

$response1 = curl_exec($ch);
$result1 = json_decode($response1, true);
curl_close($ch);

if (isset($result1['candidates'][0]['content']['parts'][0]['text'])) {
    echo "Result: " . $result1['candidates'][0]['content']['parts'][0]['text'] . "\n";
} else {
    echo "Error: " . json_encode($result1) . "\n";
}

echo "\n" . str_repeat("=", 70) . "\n\n";

// Test 2: WITH Google Search Grounding
echo "Test 2: Gemini WITH Google Search Grounding\n";
echo "Query: What is the latest stock price of GOTO in Indonesia?\n";

$data2 = [
    "contents" => [
        ["role" => "user", "parts" => [["text" => "What is the latest stock price of GOTO (GoTo Group) in Indonesian stock market? Include recent news and price movements."]]]
    ],
    "tools" => [
        ["google_search" => new stdClass()] // Correct format!
    ],
    "generationConfig" => [
        "temperature" => 0.3,
        "maxOutputTokens" => 500
    ]
];

$ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash-exp:generateContent?key=" . $apiKey);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data2));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_TIMEOUT, 15);

$response2 = curl_exec($ch);
$result2 = json_decode($response2, true);
curl_close($ch);

if (isset($result2['candidates'][0]['content']['parts'][0]['text'])) {
    echo "Result: " . $result2['candidates'][0]['content']['parts'][0]['text'] . "\n";
    
    // Check if grounding was used
    if (isset($result2['candidates'][0]['groundingMetadata'])) {
        echo "\n🔍 Grounding Metadata Found!\n";
        echo "Web Search Queries: " . json_encode($result2['candidates'][0]['groundingMetadata']['webSearchQueries'] ?? 'None') . "\n";
        echo "Search Entry Point: " . json_encode($result2['candidates'][0]['groundingMetadata']['searchEntryPoint'] ?? 'None') . "\n";
    }
} else {
    echo "Error: " . json_encode($result2, JSON_PRETTY_PRINT) . "\n";
}

echo "\n" . str_repeat("=", 70) . "\n\n";

// Test 3: News Search
echo "Test 3: Latest News Search with Grounding\n";
echo "Query: Latest news about Bank BCA Indonesia\n";

$data3 = [
    "contents" => [
        ["role" => "user", "parts" => [["text" => "What is the latest news about Bank BCA (BBCA) in Indonesian stock market? Include earnings, analyst ratings, and recent announcements."]]]
    ],
    "tools" => [
        ["google_search" => new stdClass()]
    ],
    "generationConfig" => [
        "temperature" => 0.3,
        "maxOutputTokens" => 500
    ]
];

$ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash-exp:generateContent?key=" . $apiKey);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data3));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_TIMEOUT, 15);

$response3 = curl_exec($ch);
$result3 = json_decode($response3, true);
curl_close($ch);

if (isset($result3['candidates'][0]['content']['parts'][0]['text'])) {
    echo "Result: " . $result3['candidates'][0]['content']['parts'][0]['text'] . "\n";
} else {
    echo "Error: " . json_encode($result3) . "\n";
}

echo "\n" . str_repeat("=", 70) . "\n\n";
echo "✅ Test completed!\n\n";

echo "Key Differences:\n";
echo "1. WITHOUT Grounding: Uses training data (may be outdated)\n";
echo "2. WITH Grounding: Searches Google for real-time information\n\n";

echo "How to enable:\n";
echo "  \"tools\": [{\"google_search\": {}}]\n";
echo "  Model: gemini-2.0-flash-exp\n\n";

echo "Benefits:\n";
echo "✅ Real-time news and data\n";
echo "✅ No extra API key needed (uses same Gemini key)\n";
echo "✅ Free in Gemini free tier\n";
echo "✅ Automatic source attribution\n";
?>
