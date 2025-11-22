# 🚀 Gemini Trader - AI-Powered Stock Trading Simulator

Gemini Trader is a web-based stock trading simulator that scrapes real-time market data from Google Finance and uses Google's Gemini AI to provide personalized trading advice. It features a comprehensive dashboard for monitoring markets, simulating trades with virtual currency, and analyzing performance.

## ✨ Features

### 1. Real-Time Market Data
- **Live Scraping**: Fetches data for Indexes, Most Active, Gainers, Losers, Crypto, Currencies, and Climate Leaders.
- **Background Scraper**: A dedicated background process (`auto_scrape.php`) continuously updates the database, building a historical timeline even when you are logged out.
- **Smart Caching**: The system serves cached data from the database if it's fresh (< 60s) to avoid hitting rate limits.

### 2. Interactive Dashboard
- **Dynamic Charts**: 
  - **Bar Chart**: Visualizes market performance (Change %) for all listed companies.
  - **Line Chart**: Shows historical price trends with time range filters (1H, 1D, 1W, 1M).
- **Sortable Data**: Click table headers to sort by Symbol, Price, or Change %.
- **Visual Indicators**: Color-coded prices (Green for gains, Red for losses, Gold for selection).

### 3. User System & Trading Simulation
- **Virtual Wallet**: Users register with a chosen starting capital (e.g., 100 Million IDR).
- **Buy/Sell Execution**: Real-time trading interface to buy or sell stocks at current market prices.
- **Portfolio Management**: 
  - Tracks holdings, average buy price, and current value.
  - Calculates Real-time Profit/Loss (P/L).
  - Updates account balance instantly upon trading.

### 4. 🧠 AI Assistant (Gemini)
- **Context-Aware Chat**: The AI advisor knows your **Balance**, **Portfolio Holdings**, and the **Current Market Leaders**.
- **Strategic Advice**: You can ask "What should I buy?" and Gemini will analyze your specific financial situation against live market data to give concrete suggestions.
- **Auto-Advisor**: The system automatically checks for new AI insights every minute.
- **Chat History**: All conversations are saved to the database.

---

## 🛠️ Tech Stack
- **Frontend**: HTML5, CSS3 (Custom Dark Theme), JavaScript (Vanilla), ApexCharts.js
- **Backend**: PHP 8.x
- **Database**: MySQL / MariaDB
- **AI**: Google Gemini 2.0 Flash API
- **Data Source**: Google Finance (via DOM Scraping)

---

## 🚀 Installation & Setup

### Prerequisites
- PHP installed and added to system PATH.
- MySQL Server (e.g., XAMPP, Laragon) running.
- Internet connection (for Scraping and Gemini API).

### Step 1: Database Setup
1. Create a file named `API.txt` in the root directory and paste your Google Gemini API Key inside it.
2. Ensure your MySQL server is running (Default: `localhost`, user: `root`, pass: ``).
3. Run the setup script to create the database and tables:
   ```bash
   php setup_db.php
   ```

### Step 2: Start the Background Scraper
This process must keep running to build price history.
1. Double-click **`run_scraper.bat`**.
   - A terminal window will open and start fetching data. Keep this open.

### Step 3: Start the Web Server
1. Double-click **`start_server.bat`**.
   - A terminal window will open starting the PHP server at `http://localhost:8000`.

### Step 4: Access the App
1. Open your browser and go to: **[http://localhost:8000/index.html](http://localhost:8000/index.html)**
2. Click **"Register"** to create a new account with virtual money.
3. Login and start trading!

---

## 📂 Project Structure

- **`index.html`**: Main dashboard UI.
- **`app.js`**: Frontend logic (Charts, Auth, Trading, Chat).
- **`backend.php`**: Handles frontend data requests and on-demand scraping.
- **`auth.php`**: Handles User Registration, Login, and Trading transactions.
- **`ai_chat.php`**: Interacts with the Gemini API, passing user context.
- **`auto_scrape.php`**: CLI script for continuous background data fetching.
- **`setup_db.php`**: Initializes MySQL database schema.
- **`style.css`**: Application styling.

## ⚠️ Note on Scraping
This project scrapes data from Google Finance for educational and simulation purposes. If the scraper stops working (e.g., Google changes their UI), you may need to update the XPath selectors in `backend.php` and `auto_scrape.php`.
