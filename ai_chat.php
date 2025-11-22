<?php
// ai_chat.php
session_start();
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
$input = json_decode(file_get_contents('php://input'), true);

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["error" => "Unauthorized"]);
    exit;
}

$user_id = $_SESSION['user_id'];

if ($action == 'clear_cache') {
    // Delete all AI chats for this user
    $result = $conn->query("DELETE FROM ai_chats WHERE user_id = $user_id");
    
    if ($result) {
        echo json_encode([
            "status" => "success", 
            "message" => "Cache cleared successfully",
            "deleted" => $conn->affected_rows
        ]);
    } else {
        echo json_encode([
            "status" => "error",
            "message" => $conn->error
        ]);
    }
    $conn->close();
    exit;

} elseif ($action == 'get_chat_history') {
    // Get all chat messages for chat mode (no pagination, chronological order)
    $sql = "SELECT * FROM ai_chats WHERE user_id = $user_id ORDER BY created_at ASC";
    $result = $conn->query($sql);
    $chats = [];
    while($row = $result->fetch_assoc()) {
        $chats[] = $row;
    }
    echo json_encode($chats);

} elseif ($action == 'get_history') {
    // Pagination parameters
    $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
    $limit = isset($_GET['limit']) ? max(1, min(50, intval($_GET['limit']))) : 10; // Max 50 per page
    $offset = ($page - 1) * $limit;
    
    // Get total count
    $countSql = "SELECT COUNT(*) as total FROM ai_chats WHERE user_id = $user_id AND sender = 'AI'";
    $countResult = $conn->query($countSql);
    $totalItems = $countResult->fetch_assoc()['total'];
    $totalPages = ceil($totalItems / $limit);
    
    // Get paginated data (AI messages only, DESC order for latest first)
    $sql = "SELECT * FROM ai_chats 
            WHERE user_id = $user_id AND sender = 'AI' 
            ORDER BY created_at DESC 
            LIMIT $limit OFFSET $offset";
    $result = $conn->query($sql);
    
    $chats = [];
    while($row = $result->fetch_assoc()) {
        $chats[] = $row;
    }
    
    echo json_encode([
        'data' => $chats,
        'pagination' => [
            'current_page' => $page,
            'total_pages' => $totalPages,
            'total_items' => $totalItems,
            'items_per_page' => $limit,
            'has_next' => $page < $totalPages,
            'has_prev' => $page > 1
        ]
    ]);

} elseif ($action == 'send_message') {
    $message = $conn->real_escape_string($input['message']);
    
    // 1. Save User Message
    $conn->query("INSERT INTO ai_chats (user_id, sender, message) VALUES ($user_id, 'USER', '$message')");
    
    // 2. Get Context (Balance, Portfolio, Market)
    $context = getContextData($conn, $user_id);
    
    // 3. Call Gemini
    $aiResponse = callGeminiChat($message, $context, $apiKey);
    
    // 4. Save AI Response
    $safeResponse = $conn->real_escape_string($aiResponse);
    $conn->query("INSERT INTO ai_chats (user_id, sender, message, context_data) VALUES ($user_id, 'AI', '$safeResponse', '" . json_encode($context) . "')");
    
    echo json_encode(["status" => "success", "reply" => $aiResponse]);

} elseif ($action == 'get_news') {
    // Get cached news for a specific symbol
    $symbol = isset($_GET['symbol']) ? $_GET['symbol'] : '';
    
    if (empty($symbol)) {
        echo json_encode(["error" => "Symbol required"]);
        exit;
    }
    
    // Check cache
    $newsCache = $conn->query("SELECT news_data, cached_at FROM news_cache WHERE symbol = '$symbol' LIMIT 1");
    
    if ($newsCache && $newsCache->num_rows > 0) {
        $cached = $newsCache->fetch_assoc();
        echo json_encode([
            "status" => "success",
            "symbol" => $symbol,
            "news" => $cached['news_data'],
            "cached_at" => $cached['cached_at']
        ]);
    } else {
        echo json_encode([
            "status" => "success",
            "symbol" => $symbol,
            "news" => "No news available for this symbol yet. News will be fetched during next AI analysis.",
            "cached_at" => null
        ]);
    }
    exit;

} elseif ($action == 'auto_analyze') {
    $force = isset($_GET['force']) && $_GET['force'] === 'true';
    $focus_category = isset($_GET['focus_category']) ? $_GET['focus_category'] : 'all';
    $halal_filter = isset($_GET['halal_filter']) ? $_GET['halal_filter'] : 'halal_only';
    
    // Check last AI message time to prevent spamming (reduce to 30 seconds)
    if (!$force) {
        $last = $conn->query("SELECT created_at FROM ai_chats WHERE user_id = $user_id AND sender = 'AI' ORDER BY created_at DESC LIMIT 1");
        if ($last->num_rows > 0) {
            $row = $last->fetch_assoc();
            $diff = time() - strtotime($row['created_at']);
            if ($diff < 30) { // Reduced from 60 to 30 seconds
                // Return last analysis instead of skipping
                $lastAnalysis = $conn->query("SELECT message FROM ai_chats WHERE user_id = $user_id AND sender = 'AI' ORDER BY created_at DESC LIMIT 1")->fetch_assoc();
                echo json_encode(["status" => "success", "reply" => $lastAnalysis['message'], "cached" => true]);
                exit;
            }
        }
    }

    // Enhanced Prompt for Auto Analysis with VARIETY + NEWS
    // First get basic context
    $context = getContextData($conn, $user_id, $focus_category, $halal_filter);
    $balance = $context['user']['balance'];
    
    // Debug: Log market_hot_list count and symbols
    $marketCount = count($context['market_hot_list']);
    $marketSymbols = array_column($context['market_hot_list'], 'symbol');
    error_log("[AI-CONTEXT] Category: $focus_category, Halal Filter: $halal_filter, Market stocks: $marketCount, Symbols: " . implode(', ', $marketSymbols));
    
    // If no stocks available, return early with explanation
    if ($marketCount === 0) {
        error_log("[AI-ERROR] No stocks found! Check database and filters.");
        $emptyResponse = [
            "summary" => "No stocks available in the selected category and filter combination. Try adjusting your filters.",
            "sentiment" => "Neutral",
            "warnings" => [
                "No stocks found matching your criteria",
                "Category: $focus_category",
                "Halal Filter: $halal_filter",
                "Try selecting 'All Markets' or adjusting the Syariah filter"
            ],
            "recommendations" => []
        ];
        
        // Save to chat history
        $safeResponse = $conn->real_escape_string(json_encode($emptyResponse));
        $conn->query("INSERT INTO ai_chats (user_id, sender, message, context_data) VALUES ($user_id, 'AI', '$safeResponse', '" . json_encode($context) . "')");
        
        echo json_encode(["status" => "success", "reply" => json_encode($emptyResponse)]);
        exit;
    }
    
    // Fetch news for top 3 stocks using Gemini's Google Search (LIMITED: 1x per 10 min per symbol)
    if ($marketCount > 0) {
        $topStocks = array_slice($context['market_hot_list'], 0, 3);
        $newsUpdated = false;
        
        foreach ($topStocks as &$stock) {
            $symbol = $stock['symbol'];
            
            // Check news cache (10 minute validity)
            $newsCache = $conn->query("SELECT news_data, cached_at FROM news_cache WHERE symbol = '$symbol' LIMIT 1");
            
            if ($newsCache && $newsCache->num_rows > 0) {
                $cached = $newsCache->fetch_assoc();
                $cacheAge = time() - strtotime($cached['cached_at']);
                
                if ($cacheAge < 600) { // 10 minutes = 600 seconds
                    // Use cached news
                    $stock['news_summary'] = $cached['news_data'];
                    $stock['news_age'] = round($cacheAge / 60) . " min ago";
                    error_log("[NEWS-CACHE] Using cached news for $symbol (age: " . round($cacheAge/60) . " min)");
                } else {
                    // Cache expired, fetch new news
                    error_log("[NEWS-FETCH] Cache expired for $symbol, fetching fresh news...");
                    
                    $newsQuery = "Latest news and analysis for $symbol stock in Indonesian market. Summarize in 2-3 paragraphs: recent price movements, company announcements, analyst ratings, market sentiment.";
                    
                    // Call Gemini with Google Search grounding
                    $newsResult = callGeminiWithGrounding($newsQuery, $apiKey);
                    
                    if ($newsResult && !empty($newsResult)) {
                        $stock['news_summary'] = $newsResult;
                        $stock['news_age'] = "Just now";
                        
                        // Update cache
                        $safeNews = $conn->real_escape_string($newsResult);
                        $conn->query("UPDATE news_cache SET news_data = '$safeNews', cached_at = NOW() WHERE symbol = '$symbol'");
                        
                        $newsUpdated = true;
                        error_log("[NEWS-SUCCESS] Fresh news fetched for $symbol");
                        
                        // Sleep 2 seconds between requests to avoid rate limit
                        sleep(2);
                    } else {
                        // Keep old cached news if fetch fails
                        $stock['news_summary'] = $cached['news_data'];
                        $stock['news_age'] = round($cacheAge / 60) . " min ago (failed to update)";
                        error_log("[NEWS-ERROR] Failed to fetch news for $symbol, keeping old cache");
                    }
                }
            } else {
                // No cache exists, fetch first time
                error_log("[NEWS-INIT] No cache for $symbol, fetching initial news...");
                
                $newsQuery = "Latest news and analysis for $symbol stock in Indonesian market. Summarize in 2-3 paragraphs: recent price movements, company announcements, analyst ratings, market sentiment.";
                
                $newsResult = callGeminiWithGrounding($newsQuery, $apiKey);
                
                if ($newsResult && !empty($newsResult)) {
                    $stock['news_summary'] = $newsResult;
                    $stock['news_age'] = "Just now";
                    
                    // Create cache
                    $safeNews = $conn->real_escape_string($newsResult);
                    $conn->query("INSERT INTO news_cache (symbol, news_data, cached_at) VALUES ('$symbol', '$safeNews', NOW())");
                    
                    $newsUpdated = true;
                    error_log("[NEWS-SUCCESS] Initial news cached for $symbol");
                    
                    sleep(2);
                } else {
                    $stock['news_summary'] = "No recent news available. News will be fetched on next cycle.";
                    $stock['news_age'] = "N/A";
                    error_log("[NEWS-ERROR] Failed to fetch initial news for $symbol");
                }
            }
        }
        
        // Merge back with full list
        $context['market_hot_list'] = array_merge($topStocks, array_slice($context['market_hot_list'], 3));
        
        // Log summary
        if ($newsUpdated) {
            error_log("[NEWS-SUMMARY] News updated for at least one symbol");
        } else {
            error_log("[NEWS-SUMMARY] All news from cache (no updates needed)");
        }
    }
    
    // Get category display name
    $categoryNames = [
        'all' => 'All Markets',
        'most-active' => 'Most Active Stocks',
        'gainers' => 'Top Gainers',
        'losers' => 'Top Losers',
        'cryptocurrencies' => 'Cryptocurrencies',
        'indexes' => 'Global Indexes',
        'currencies' => 'Forex Currencies',
        'climate-leaders' => 'Climate Leaders'
    ];
    $categoryName = isset($categoryNames[$focus_category]) ? $categoryNames[$focus_category] : 'All Markets';
    
    // Get halal filter display name
    $halalFilterNames = [
        'halal_only' => 'Halal Only',
        'exclude_haram' => 'Exclude Haram',
        'all' => 'Show All (No Filter)'
    ];
    $halalFilterName = isset($halalFilterNames[$halal_filter]) ? $halalFilterNames[$halal_filter] : 'Halal Only';
    
    // Generate random elements for variety
    $strategies = [
        "scalping strategy - quick in and out",
        "swing trading - hold 3-7 days",
        "momentum trading - ride the trend",
        "breakout strategy - catch the pump",
        "mean reversion - buy the dip",
        "trend following - the trend is your friend",
        "support/resistance - technical levels matter"
    ];
    
    $quotes = [
        "💎 'Cut your losses short, let your profits run' - Jesse Livermore",
        "🧠 'The market is a device for transferring money from the impatient to the patient' - Warren Buffett",
        "⚡ 'Don't be greedy. Take profits when you can!' - Trader's Wisdom",
        "🎯 'Plan your trade, trade your plan. Discipline beats emotion!'",
        "💪 'Fear and greed will destroy you. Stay rational!'",
        "🚀 'Buy the rumor, sell the news. Don't chase pumps!'",
        "🧘 'Calm mind = Clear decisions. Don't trade on emotions!'",
        "💰 'Risk management > Being right. Protect your capital!'",
        "📊 'The market doesn't care about your feelings. Stay objective!'",
        "🎲 'Never risk more than 2% on a single trade!'",
        "⏰ 'Patience is the trader's greatest virtue!'",
        "🔥 'FOMO kills accounts. Stick to your strategy!'"
    ];
    
    $timeOfDay = date('H');
    $timeContext = "";
    if ($timeOfDay >= 5 && $timeOfDay < 12) {
        $timeContext = "Morning session - Fresh market open, watch for gaps!";
    } elseif ($timeOfDay >= 12 && $timeOfDay < 17) {
        $timeContext = "Afternoon session - Mid-day consolidation typical.";
    } else {
        $timeContext = "Evening/Night - Asian markets closing, prepare for tomorrow.";
    }
    
    $randomStrategy = $strategies[array_rand($strategies)];
    $randomQuote = $quotes[array_rand($quotes)];
    
    $prompt = "CRITICAL: Return ONLY valid JSON (NO markdown, NO backticks, NO extra text).

🕌 SYARIAH FILTER: **$halalFilterName** - STRICTLY follow this filter! User has chosen this compliance level.

🎯 MARKET FOCUS: **$categoryName** - User wants recommendations specifically from this category!

📊 USER FINANCIAL DATA:
- Balance: Rp " . number_format($balance, 0, ',', '.') . "
- Portfolio Value: Rp " . number_format($context['user']['portfolio_value'], 0, ',', '.') . "
- Total P/L: Rp " . number_format($context['user']['total_pl'], 0, ',', '.') . "

⏰ TIME CONTEXT: $timeContext
💡 SUGGESTED STRATEGY: $randomStrategy
📖 WISDOM: $randomQuote

🎯 ANALYSIS REQUIREMENTS:
1. BE CREATIVE & VARIED - Don't repeat same analysis!

2. 🚨 **CRITICAL STOCK SELECTION RULE**: 
   - You MUST ONLY recommend symbols that EXIST in the 'market_hot_list' array provided in context!
   - DO NOT recommend stocks from your training knowledge (like AAPL, TSLA, GOOGL, etc)
   - DO NOT invent or hallucinate stock symbols
   - ANALYZE the actual data: symbol, price, change_percent, halal_status, news_summary from market_hot_list
   - Use 'news_summary' field for FUNDAMENTAL ANALYSIS (company news, earnings, analyst ratings, market sentiment)
   - Combine TECHNICAL analysis (price, change_percent) with FUNDAMENTAL analysis (news) for better recommendations
   - If market_hot_list is empty, say so in warnings: \"No stocks available in selected filters\"

3. 🕌 **SYARIAH COMPLIANCE RULE**: Check 'halal_status' field in market_hot_list!
   - Filter: '$halalFilterName'
   - If 'halal_only': Recommend ONLY symbols with halal_status = 'HALAL'
   - If 'exclude_haram': Recommend symbols with halal_status = 'HALAL' OR 'SYUBHAT' (NOT HARAM!)
   - If 'all': You may recommend any stock from list (but warn if HARAM)

4. 📊 **MARKET CATEGORY**: '$categoryName' - Focus on this sector characteristics

5. 💰 **DEEP ANALYSIS (Technical + Fundamental)**:
   - TECHNICAL: Analyze price, change_percent, volatility
   - FUNDAMENTAL: Analyze news_summary for:
     * Company earnings reports
     * Management announcements
     * Analyst upgrades/downgrades
     * Industry trends
     * Market sentiment
     * Regulatory news
   - Balance HIGH (>50% available): Suggest 2-3 BUY opportunities
   - Portfolio P/L < -5%: Warn + check if news justifies holding or selling
   - Portfolio P/L > +10%: Suggest profit taking (check if news supports continued growth)
   - Volatility > 8%: Alert + check news for cause (good news = opportunity, bad news = risk)

6. 🎨 **CREATIVE VARIETY**:
   - Include 1 random trading wisdom/quote in summary
   - Vary analysis style: sometimes aggressive, sometimes conservative
   - Use different strategies each time (scalping, swing, momentum, etc)

7. 💵 **AMOUNT CALCULATION**:
   - Recommend 10-20% of balance per trade (proper risk management)
   - Adjust based on: volatility, price, strategy
   - Higher risk = lower % allocation

8. ⚠️ **ERROR HANDLING**:
   - If market_hot_list is empty: Explain in warnings
   - If no stocks pass halal filter: Explain in warnings
   - NEVER recommend symbols not in market_hot_list!

📋 JSON OUTPUT STRUCTURE (MUST BE VALID JSON):
{
  \"summary\": \"Creative market analysis with trading wisdom quote. Make it unique each time! Include current market mood.\",
  \"sentiment\": \"Bullish\" OR \"Bearish\" OR \"Neutral\",
  \"warnings\": [\"Psychology tips, risk warnings, emotion control advice\"],
  \"recommendations\": [
    {
      \"symbol\": \"GOTO\",  // <-- MUST exist in market_hot_list array!
      \"action\": \"BUY\", 
      \"amount\": 15000000,
      \"reason\": \"Tech momentum + breakout strategy\"
    }
  ]
}

📝 EXAMPLE ANALYSIS FLOW:
1. Check market_hot_list → Found: [{symbol: GOTO, price: 120, change_percent: +5%, halal_status: HALAL, news_summary: \"GoTo reports Q3 earnings beat expectations...\"}, ...]
2. Apply filters → halal_only selected, only pick halal_status = 'HALAL'
3. DEEP ANALYSIS for each stock:
   - TECHNICAL: GOTO price 120, up 5% (bullish momentum)
   - FUNDAMENTAL: News shows earnings beat + new partnership announced (positive catalyst)
   - HALAL: Status HALAL (syariah compliant)
   - SECTOR: Tech sector showing strength
4. Calculate amount → Balance 100M, strong fundamentals + technicals = 18% allocation = 18000000
5. Generate recommendation → symbol: GOTO, action: BUY, amount: 18000000, 
   reason: \"Earnings beat expectations + 5% momentum breakout. News confirms strong fundamentals.\"

🚫 WRONG EXAMPLES (DO NOT DO THIS):
❌ Recommending AAPL when market_hot_list only has Indonesian stocks
❌ Recommending TSLA when market_hot_list = [GOTO, TLKM, BBCA]
❌ Making up symbols like \"TECH1\" or \"STOCK-A\"
❌ Recommending symbols not present in the provided market_hot_list array

🚨 CRITICAL RULES FOR 'amount' FIELD:
1. MUST be pure INTEGER number (NO quotes, NO commas, NO currency symbols)
2. Calculate based on user's balance and risk management:
   - User Balance: Rp " . number_format($balance, 0, ',', '.') . "
   - Recommend 10-20% per trade (diversification)
   - Suggested amounts: " . intval($balance * 0.10) . " to " . intval($balance * 0.20) . "
3. Examples:
   ✅ CORRECT: \"amount\": 15000000
   ❌ WRONG: \"amount\": \"15,000,000\"
   ❌ WRONG: \"amount\": \"Rp 15 juta\"
   ❌ WRONG: \"amount\": null
4. Adjust amount based on:
   - Stock volatility (higher risk = lower amount)
   - Price per share (expensive stocks = lower quantity)
   - Portfolio diversification needs
5. EVERY recommendation MUST have valid amount!

Example calculation for Rp " . number_format($balance, 0, ',', '.') . " balance:
- Conservative (10%): " . intval($balance * 0.10) . "
- Moderate (15%): " . intval($balance * 0.15) . "
- Aggressive (20%): " . intval($balance * 0.20) . "

⚠️ REMEMBER: Be creative! Add personality! Mix strategies! Include wisdom quotes! Make each analysis UNIQUE!

🔴 CRITICAL: Return ONLY the JSON object above, nothing else. NO markdown, NO backticks, NO text outside JSON!";
    
    $aiResponse = callGeminiChat($prompt, $context, $apiKey);
    
    // Aggressive cleaning of markdown
    $cleanResponse = trim($aiResponse);
    $cleanResponse = preg_replace('/^```json\s*/i', '', $cleanResponse);
    $cleanResponse = preg_replace('/\s*```$/i', '', $cleanResponse);
    $cleanResponse = trim($cleanResponse);
    
    // Validate JSON before saving
    $testDecode = json_decode($cleanResponse, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        // Fallback if parsing fails
        $cleanResponse = json_encode([
            "summary" => "Unable to generate analysis at this time.",
            "sentiment" => "Neutral",
            "warnings" => ["AI response format error"],
            "recommendations" => []
        ]);
    }
    
    $safeResponse = $conn->real_escape_string($cleanResponse);
    $conn->query("INSERT INTO ai_chats (user_id, sender, message, context_data) VALUES ($user_id, 'AI', '$safeResponse', '" . json_encode($context) . "')");
    
    echo json_encode(["status" => "success", "reply" => $cleanResponse]);
}

$conn->close();

// === HELPERS ===

function getContextData($conn, $uid, $focus_category = 'all', $halal_filter = 'halal_only') {
    // User Balance
    $u = $conn->query("SELECT username, balance FROM users WHERE id = $uid")->fetch_assoc();
    
    // Portfolio with Calculations
    $p_query = "SELECT p.symbol, p.quantity, p.average_price, 
                (SELECT price FROM market_data m WHERE m.symbol = p.symbol ORDER BY m.scraped_at DESC LIMIT 1) as current_price
                FROM portfolio p WHERE user_id = $uid AND quantity > 0";
    $p_result = $conn->query($p_query);
    
    $portfolio = [];
    $total_portfolio_val = 0;
    $total_pl = 0;
    
    while($row = $p_result->fetch_assoc()) {
        $curr = (float)preg_replace('/[^0-9.]/', '', str_replace(',', '', $row['current_price']));
        $avg = (float)$row['average_price'];
        $qty = (int)$row['quantity'];
        
        $val = $curr * $qty;
        $pl = ($curr - $avg) * $qty;
        $pl_pct = ($avg > 0) ? ($pl / ($avg * $qty)) * 100 : 0;
        
        $total_portfolio_val += $val;
        $total_pl += $pl;
        
        $portfolio[] = [
            "symbol" => $row['symbol'],
            "qty" => $qty,
            "avg" => $avg,
            "curr" => $curr,
            "pl" => $pl,
            "pl_pct" => round($pl_pct, 2) . "%"
        ];
    }
    
    // Latest Market Data - FILTERED by focus category AND halal status
    $categoryFilter = "";
    if ($focus_category && $focus_category !== 'all') {
        $categoryFilter = " AND category = '$focus_category'";
    }
    
    // Apply halal filter in SQL for performance
    $halalFilter = "";
    if ($halal_filter === 'halal_only') {
        $halalFilter = " AND halal_status = 'HALAL'";
    } elseif ($halal_filter === 'exclude_haram') {
        $halalFilter = " AND halal_status IN ('HALAL', 'SYUBHAT')";
    }
    // If 'all', no halal filter
    
    // Get latest data from focused category (last 5 minutes)
    $m = $conn->query("
        SELECT symbol, price, change_percent, category, halal_status
        FROM market_data 
        WHERE scraped_at > DATE_SUB(NOW(), INTERVAL 5 MINUTE) 
        $categoryFilter
        $halalFilter
        ORDER BY scraped_at DESC, ABS(CAST(REPLACE(REPLACE(change_percent, '%', ''), '+', '') AS DECIMAL(10,2))) DESC 
        LIMIT 20
    ");
    
    $market = [];
    while($row = $m->fetch_assoc()) {
        $market[] = [
            'symbol' => $row['symbol'],
            'name' => $row['symbol'], // Use symbol as name fallback
            'price' => $row['price'],
            'change_percent' => $row['change_percent'],
            'category' => $row['category'],
            'halal_status' => $row['halal_status'] ?? 'SYUBHAT'
        ];
    }
    
    return [
        "user" => [
            "balance" => (float)$u['balance'],
            "portfolio_value" => $total_portfolio_val,
            "total_net_worth" => $u['balance'] + $total_portfolio_val,
            "total_pl" => $total_pl
        ],
        "portfolio" => $portfolio,
        "market_hot_list" => $market
    ];
}

function callGeminiWithGrounding($query, $key) {
    // Use Gemini with Google Search grounding for news
    $model = 'gemini-2.0-flash-exp'; // Use exp model that supports grounding
    $api_url = "https://generativelanguage.googleapis.com/v1beta/models/" . $model . ":generateContent?key=" . $key;
    
    $data = [
        "contents" => [
            ["role" => "user", "parts" => [["text" => $query]]]
        ],
        "tools" => [
            ["google_search" => new stdClass()] // Correct format!
        ],
        "generationConfig" => [
            "temperature" => 0.3,
            "maxOutputTokens" => 500
        ]
    ];
    
    $ch = curl_init($api_url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    
    $response = curl_exec($ch);
    $error = curl_error($ch);
    curl_close($ch);
    
    if ($error || !$response) {
        return null;
    }
    
    $result = json_decode($response, true);
    
    if (isset($result['candidates'][0]['content']['parts'][0]['text'])) {
        return trim($result['candidates'][0]['content']['parts'][0]['text']);
    }
    
    return null;
}

function callGeminiChat($msg, $context, $key) {
    // Use Gemini 2.0 Flash as requested
    $model = 'gemini-2.0-flash';
    $api_url = "https://generativelanguage.googleapis.com/v1beta/models/" . $model . ":generateContent?key=" . $key;
    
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
            ["role" => "user", "parts" => [["text" => $systemInstruction . "\n\n=== USER CONTEXT ===\n" . json_encode($context, JSON_PRETTY_PRINT) . "\n\n=== USER REQUEST ===\n" . $msg]]]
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
    curl_setopt($ch, CURLOPT_TIMEOUT, 30); // Increase timeout to 30 seconds
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);
    
    // Log errors for debugging
    if ($curl_error) {
        error_log("[GEMINI] cURL Error: " . $curl_error);
        return json_encode([
            "summary" => "Network error: " . $curl_error,
            "sentiment" => "Neutral",
            "warnings" => ["Failed to connect to AI service"],
            "recommendations" => []
        ]);
    }
    
    if ($http_code !== 200) {
        error_log("[GEMINI] HTTP Error: " . $http_code . " | Response: " . $response);
        $decoded = json_decode($response, true);
        $errorMsg = isset($decoded['error']['message']) ? $decoded['error']['message'] : "HTTP $http_code";
        return json_encode([
            "summary" => "API Error: " . $errorMsg,
            "sentiment" => "Neutral",
            "warnings" => ["AI service returned error code $http_code"],
            "recommendations" => []
        ]);
    }
    
    $decoded = json_decode($response, true);
    
    if (isset($decoded['candidates'][0]['content']['parts'][0]['text'])) {
        return $decoded['candidates'][0]['content']['parts'][0]['text'];
    } else {
        error_log("[GEMINI] No text in response: " . $response);
        return json_encode([
            "summary" => "AI response format error",
            "sentiment" => "Neutral",
            "warnings" => ["AI returned unexpected response format"],
            "recommendations" => []
        ]);
    }
}
?>
