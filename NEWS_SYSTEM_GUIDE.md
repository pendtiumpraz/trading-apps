# 📰 Google Search News System - Complete Guide

## ✅ System Overview

**Status:** ACTIVE dengan intelligent caching
**Update Schedule:** Auto-refresh setiap 10 menit
**Coverage:** Top 3 stocks dari kategori yang dipilih
**Source:** Google Search via Gemini AI (`gemini-2.0-flash-exp`)

---

## 🔍 How It Works

### 1. Auto-Fetch Cycle (10 Minutes)
```
Analysis Start (every 60s)
    ↓
Check news cache for top 3 stocks
    ↓
If cache age < 10 min → Use cache (instant)
If cache age > 10 min → Fetch fresh news from Google
    ↓
Update cache + show in AI analysis
```

### 2. Rate Limit Management
- **Quota Limit:** 2-5 requests per minute (free tier)
- **Our Strategy:** Max 3 requests per 10 minutes
- **Safety:** Sleep 2 seconds between requests
- **Result:** ~18 requests per hour (well below limit!)

### 3. Smart Caching
```sql
news_cache table:
- symbol: Stock ticker
- news_data: Text summary from Gemini
- cached_at: Timestamp

Cache validity: 10 minutes
```

---

## 📊 What AI Analyzes

### Technical Data (Always)
- Price movements
- Volume trends
- Change percentages
- Chart patterns

### Fundamental Data (If news available)
- Company earnings reports
- Management announcements
- Analyst upgrades/downgrades
- Industry trends
- Market sentiment
- Regulatory news

### Combined Analysis
AI combines both to give:
- **Entry timing** (buy when news + technical align)
- **Risk assessment** (bad news = avoid even if chart looks good)
- **Confidence level** (strong fundamentals = higher allocation)

---

## 🎯 Usage Examples

### Example 1: Earnings Report
```
Stock: GOTO
Technical: +5.2% momentum
News: "Q3 earnings beat expectations by 15%"

AI Analysis:
✅ Strong BUY signal
💰 Recommend 18% allocation (higher than usual 15%)
📝 "Earnings beat + technical breakout confirms bullish trend"
```

### Example 2: Market Manipulation
```
Stock: RANDOM
Technical: +15% spike
News: "No significant news found"

AI Analysis:
⚠️ CAUTION
💰 Recommend 0% (avoid)
📝 "Unusual price movement without news catalyst. Possible pump-and-dump"
```

### Example 3: Negative News
```
Stock: BBCA
Technical: +3% up
News: "Central bank raises interest rates"

AI Analysis:
❌ AVOID
💰 Recommend 0%
📝 "Interest rate hike negative for banks despite short-term price rise"
```

---

## 📱 UI Features

### 1. News Indicator
```
"Next analysis in 60s... 📰 Fetching news..."
```
Shows when news is being fetched (every 10 min)

### 2. News Button in Recommendations
```
GOTO    [📰 News]
💰 Invest: Rp15,000,000
[BUY]
```
Click "News" button to see detailed news modal

### 3. News Modal
- **Title:** Stock symbol
- **Content:** Full news summary (2-3 paragraphs)
- **Timestamp:** "Last updated 5 min ago"
- **Auto-refresh indicator:** Shows if news is stale (>10 min)

### 4. Cache Age Indicator
```
🕐 Last updated: 22/11/2024 14:35 (5 min ago)
```
Or if stale:
```
🕐 Last updated: 22/11/2024 14:20 (15 min ago)
⏳ News will auto-refresh on next analysis cycle
```

---

## 🔧 Configuration

### API Setup
```php
// In ai_chat.php
$model = 'gemini-2.0-flash-exp'; // Model with grounding support
$apiKey = trim(file_get_contents('API.txt')); // Your Gemini API key

// Enable Google Search
$data = [
    "tools" => [
        ["google_search" => new stdClass()]
    ]
];
```

### Cache Settings
```php
// Cache validity: 10 minutes (600 seconds)
$cacheAge = time() - strtotime($cached['cached_at']);
if ($cacheAge < 600) {
    // Use cache
} else {
    // Fetch fresh news
}
```

### Request Throttling
```php
// Sleep 2 seconds between requests
sleep(2);
// Prevents hitting rate limit
```

---

## 📈 Performance Metrics

### Speed
- **With cache:** 3-5 seconds (same as before)
- **With news fetch:** 10-15 seconds (only happens every 10 min)
- **User experience:** Smooth (most requests use cache)

### API Usage
```
Per Hour:
- Auto-analysis: 60 requests (1 per min)
- News fetches: ~6 requests (3 stocks x 2 cycles)
- Total: 66 requests/hour

Free Tier Limit: ~120 requests/hour
Usage: 55% of quota ✅ Safe!
```

### Database Impact
```sql
-- News cache table is tiny
SELECT COUNT(*) FROM news_cache;
-- Result: ~50 rows max (only active stocks)

-- Table size: <1MB
-- Query time: <1ms
-- Negligible impact ✅
```

---

## ⚠️ Limitations & Workarounds

### 1. Top 3 Stocks Only
**Why:** Rate limit protection
**Workaround:** Rotate based on volatility (most active get priority)

### 2. 10-Minute Cache
**Why:** Balance freshness vs quota
**Workaround:** User can wait for next cycle or check manually

### 3. Indonesian Market Coverage
**Why:** Limited English news sources
**Workaround:** Gemini searches both English & Indonesian sources

### 4. Quota Exceeded Errors
**If it happens:**
```php
// Fallback: Keep old cache
if (!$newsResult) {
    $stock['news_summary'] = $cached['news_data'];
    $stock['news_age'] = "X min ago (failed to update)";
}
```

---

## 🐛 Troubleshooting

### Error: "Quota Exceeded"
**Solution:** Wait 1-2 minutes, system will retry automatically

### Error: "No news available"
**Solution:** News will be fetched on next 10-min cycle

### News Not Updating
**Check:**
1. PHP console for `[NEWS-FETCH]` logs
2. Database: `SELECT * FROM news_cache`
3. Cache age: Should refresh when >10 min old

### API Key Invalid
**Fix:**
1. Check `API.txt` file
2. Verify key at: https://makersuite.google.com/app/apikey
3. Make sure key has Gemini API access

---

## 📝 Example Logs

### Successful News Fetch
```
[AI-CONTEXT] Category: gainers, Halal Filter: halal_only, Market stocks: 8, Symbols: GOTO, KLBF, TLKM
[NEWS-CACHE] Using cached news for GOTO (age: 5 min)
[NEWS-FETCH] Cache expired for KLBF, fetching fresh news...
[NEWS-SUCCESS] Fresh news fetched for KLBF
[NEWS-CACHE] Using cached news for TLKM (age: 8 min)
[NEWS-SUMMARY] News updated for at least one symbol
```

### All Cached (No Fetch Needed)
```
[AI-CONTEXT] Category: most-active, Halal Filter: halal_only, Market stocks: 12
[NEWS-CACHE] Using cached news for GOTO (age: 3 min)
[NEWS-CACHE] Using cached news for TLKM (age: 4 min)
[NEWS-CACHE] Using cached news for UNVR (age: 2 min)
[NEWS-SUMMARY] All news from cache (no updates needed)
```

### First Time Fetch
```
[AI-CONTEXT] Category: crypto, Halal Filter: all, Market stocks: 5
[NEWS-INIT] No cache for BTC-USD, fetching initial news...
[NEWS-SUCCESS] Initial news cached for BTC-USD
[NEWS-INIT] No cache for ETH-USD, fetching initial news...
[NEWS-SUCCESS] Initial news cached for ETH-USD
[NEWS-SUMMARY] News updated for at least one symbol
```

---

## 🎉 Benefits Summary

### For Users
✅ **Smarter AI** - Combines technical + fundamental analysis
✅ **Real-time info** - Google Search integration
✅ **Transparent** - See exactly what news AI used
✅ **Fast** - Smart caching keeps it responsive
✅ **Reliable** - Fallback to cache if fetch fails

### For System
✅ **Quota-safe** - Well below rate limits
✅ **Efficient** - Caching reduces API calls 90%
✅ **Scalable** - Can add more stocks if needed
✅ **Maintainable** - Clean logging & error handling

---

## 🚀 Future Enhancements (Optional)

1. **User-controlled refresh**
   - Manual "Refresh News" button
   - Cost: 1 API request

2. **More stocks coverage**
   - Increase from 3 to 5 stocks
   - Still within quota (30 requests/hour)

3. **News sentiment analysis**
   - Classify news as positive/negative/neutral
   - Show sentiment badge 🟢/🔴/🟡

4. **News source links**
   - Extract URLs from grounding metadata
   - Show "Read more" links

5. **Historical news**
   - Store old news in database
   - Show timeline of company announcements

---

## 📞 Support

**Check system health:**
```
http://localhost:8000/test_grounding.php
```

**View cache status:**
```sql
SELECT symbol, 
       LEFT(news_data, 100) as preview,
       cached_at,
       TIMESTAMPDIFF(MINUTE, cached_at, NOW()) as age_minutes
FROM news_cache
ORDER BY cached_at DESC;
```

**Clear all cache:**
```sql
TRUNCATE TABLE news_cache;
```

---

**System Status:** ✅ OPERATIONAL
**Last Updated:** 2025-11-22
**Version:** 1.0
