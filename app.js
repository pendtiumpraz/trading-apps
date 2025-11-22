const API_URL = 'backend.php';
let currentCategory = 'indexes';
let selectedSymbol = null; 
let chartInstance = null;
let chartMode = 'bar'; // 'bar' or 'candlestick' (toggle only)
let chartRange = '1H';
let lastSnapshotData = []; 
let currentSort = { key: null, direction: 'desc' }; 
let tradeType = 'BUY';
let currentUser = null;
let aiMode = 'auto'; // 'auto' or 'chat'
let autoAnalyzeTimer = null;
let countdownTimer = null;
let secondsLeft = 60;
let aiFocusCategory = 'all'; // Category for AI analysis focus
let aiHalalFilter = 'exclude_haram'; // Halal filter: halal_only, exclude_haram, all (DEFAULT: exclude_haram for more data)
let portfolioRefreshInterval = null; // Auto-refresh portfolio
let chartRefreshInterval = null; // Auto-refresh chart
let historyCurrentPage = 1; // Pagination for analysis history
let historyTotalPages = 1;

document.addEventListener('DOMContentLoaded', () => {
    // Ensure modals are hidden on load
    const modals = document.querySelectorAll('.modal');
    modals.forEach(m => m.classList.add('hidden'));
    
    checkSession();
    const btnMode = document.getElementById('btn-chart-mode');
    if(btnMode) btnMode.innerText = '📈 Show Realtime Graph';
    
    initChart();
    fetchData();
    
    // Periodic Updates (every 5 minutes since Google Finance is not real-time)
    setInterval(fetchData, 300000); // 5 minutes
    
    // Start Auto-Analyze Mode
    startAutoAnalyze();
});

// === AUTH ===
async function checkSession() {
    try {
        const res = await fetch('auth.php?action=check_session');
        const data = await res.json();
        if (data.status === 'logged_in') {
            currentUser = data.user;
            const uDisplay = document.getElementById('username-display');
            const uBalance = document.getElementById('user-balance');
            if(uDisplay) uDisplay.innerText = currentUser.username;
            if(uBalance) uBalance.innerText = formatCurrency(currentUser.balance);
        } else {
            window.location.href = 'login.html';
        }
    } catch (e) { console.error("Session check failed", e); }
}

function logout() {
    fetch('auth.php?action=logout').then(() => window.location.href = 'login.html');
}

function formatCurrency(val) {
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR' }).format(val);
}

// === NAVIGATION & UI ===
function switchCategory(cat) {
    currentCategory = cat;
    selectedSymbol = null;
    document.getElementById('btn-trade').classList.add('hidden'); // Hide trade button on switch
    
    document.querySelectorAll('.nav-btn').forEach(btn => btn.classList.remove('active'));
    const activeBtn = document.querySelector(`button[onclick="switchCategory('${cat}')"]`);
    if(activeBtn) activeBtn.classList.add('active');

    document.getElementById('current-view-title').innerText = cat.replace('-', ' ').toUpperCase();
    
    // Stop chart auto-refresh when switching category
    if (chartRefreshInterval) {
        clearInterval(chartRefreshInterval);
        chartRefreshInterval = null;
    }
    
    // Reset to Bar Mode
    chartMode = 'bar';
    document.getElementById('btn-chart-mode').innerText = '📈 Show Realtime Graph';
    document.getElementById('time-filters').classList.add('hidden');
    
    initChart();
    updateChartTitle();
    document.querySelector('#market-table tbody').innerHTML = '<tr><td colspan="3" class="loading-text">Loading data...</td></tr>';
    fetchData();
}

function toggleChartMode() {
    const btn = document.getElementById('btn-chart-mode');
    const filters = document.getElementById('time-filters');
    const liveIndicator = document.getElementById('chart-live-indicator');
    
    // Stop previous auto-refresh
    if (chartRefreshInterval) {
        clearInterval(chartRefreshInterval);
        chartRefreshInterval = null;
    }
    
    // Simple toggle: bar <-> candlestick
    if (chartMode === 'bar') {
        // Switch to Candlestick mode
        chartMode = 'candlestick';
        btn.innerText = '📊 Show Bar Chart';
        filters.classList.remove('hidden');
        if (liveIndicator) liveIndicator.classList.remove('hidden');
        
        if (!selectedSymbol && lastSnapshotData.length > 0) {
            selectedSymbol = lastSnapshotData[0].symbol;
            setTimeout(() => highlightRow(selectedSymbol), 100);
        }
        initChart();
        fetchChartHistory();
        
        // Start auto-refresh for realtime chart
        startChartAutoRefresh();
        
    } else {
        // Switch back to Bar mode
        chartMode = 'bar';
        btn.innerText = '🕯️ Show Realtime Graph';
        filters.classList.add('hidden');
        if (liveIndicator) liveIndicator.classList.add('hidden');
        initChart();
        updateBarChart(lastSnapshotData);
    }
    updateChartTitle();
}

function startChartAutoRefresh() {
    // Clear existing interval
    if (chartRefreshInterval) clearInterval(chartRefreshInterval);
    
    // Refresh every 5 minutes (data updates every 20 minutes)
    chartRefreshInterval = setInterval(() => {
        console.log('[CHART] Auto-refreshing chart data...');
        fetchChartHistory();
    }, 300000); // 5 minutes
    
    console.log('[CHART] Auto-refresh started (5 min interval)');
}

function setChartRange(range) {
    chartRange = range;
    document.querySelectorAll('.btn-time').forEach(b => b.classList.remove('active'));
    const active = Array.from(document.querySelectorAll('.btn-time')).find(b => b.innerText === range);
    if(active) active.classList.add('active');
    
    if (chartMode === 'line') fetchChartHistory();
}

function updateChartTitle() {
    const titleEl = document.getElementById('chart-title');
    if (!titleEl) return;
    
    if (chartMode === 'bar') {
        titleEl.innerText = 'Market Snapshot (Current Prices)';
    } else {
        const symbol = selectedSymbol || 'All';
        const rangeText = chartRange;
        titleEl.innerText = `${symbol} - ${rangeText} Price Movements (Rp)`;
    }
}

// === DATA FETCHING ===
async function fetchData() {
    const statusEl = document.getElementById('connection-status');
    if (statusEl) statusEl.innerText = 'Syncing...';
    try {
        const res = await fetch(`${API_URL}?action=scrape&category=${currentCategory}`);
        const result = await res.json();
        
        if (!result.error && result.data && result.data.length > 0) {
            lastSnapshotData = result.data;
            if (currentSort.key) {
                applySort();
            } else {
                updateTable(result.data);
                if (chartMode === 'bar') updateBarChart(result.data);
            }
            if (statusEl) statusEl.innerText = 'Connected';
            const lastUp = document.getElementById('last-updated');
            if(lastUp) lastUp.innerText = `Last synced: ${new Date().toLocaleTimeString()}`;
        } else {
            if (statusEl) statusEl.innerText = 'Sync Error / No Data';
        }
        
        if (chartMode === 'candlestick') await fetchChartHistory();
        
    } catch (e) {
        console.error("Fetch Error:", e);
        if (statusEl) statusEl.innerText = 'Connection Lost';
    }
}

async function fetchChartHistory() {
    try {
        let url = `${API_URL}?action=get_history&range=${chartRange}&chart_type=${chartMode}`;
        if (selectedSymbol) url += `&symbol=${encodeURIComponent(selectedSymbol)}`;
        else url += `&category=${currentCategory}`;
        
        const res = await fetch(url);
        const historyData = await res.json();
        
        console.log('[CHART] Fetched candlestick history');
        
        updateCandlestickChart(historyData);
    } catch(e) { console.error("History Error", e); }
}

// === CHARTS ===
function initChart() {
    if (chartInstance) chartInstance.destroy();
    let options = {
        chart: { 
            height: '100%', 
            background: 'transparent', 
            toolbar: { 
                show: true,
                tools: {
                    download: true,
                    selection: true,
                    zoom: true,
                    zoomin: true,
                    zoomout: true,
                    pan: true,
                    reset: true
                }
            }, 
            animations: { enabled: true, speed: 800 },
            zoom: {
                enabled: true,
                type: 'x',
                autoScaleYaxis: false  // Keep Y-axis fixed for candlestick
            }
        },
        theme: { mode: 'dark' },
        grid: { borderColor: '#2b3139', strokeDashArray: 4 },
        colors: ['#2962ff', '#00e396', '#feb019', '#ff4560', '#775dd0'],
        tooltip: { theme: 'dark' }
    };

    if (chartMode === 'bar') {
        options.series = [{ name: 'Change %', data: [] }];
        options.chart.type = 'bar';
        options.plotOptions = { bar: { borderRadius: 4, columnWidth: '45%' } };
        options.xaxis = { categories: [], labels: { style: { colors: '#848e9c' } } };
        options.dataLabels = { enabled: false };
    } else {
        // Candlestick mode
        options.series = [];
        options.chart.type = 'candlestick';
        options.chart.animations.enabled = true;
        options.xaxis = { 
            type: 'datetime',
            labels: { 
                style: { colors: '#848e9c' },
                datetimeUTC: false,
                format: 'HH:mm'
            }
        };
        options.yaxis = { 
            decimalsInFloat: 2,
            min: 0,  // Always start from 0
            labels: { 
                style: { colors: '#848e9c' },
                formatter: function(value) {
                    return value.toFixed(0);
                }
            },
            tooltip: { enabled: true },
            title: {
                text: 'Price (Rp)',
                style: { color: '#848e9c' }
            }
        };
        options.plotOptions = {
            candlestick: {
                colors: {
                    upward: '#26a69a',   // Teal green for bullish
                    downward: '#ef5350'  // Red for bearish
                },
                wick: {
                    useFillColor: true
                }
            }
        };
        options.chart.zoom.autoScaleYaxis = false;
        
        options.legend = { position: 'top' };
        options.tooltip = {
            theme: 'dark',
            x: {
                format: 'dd MMM HH:mm'
            },
            custom: function({seriesIndex, dataPointIndex, w}) {
                if (!w.globals.seriesCandleO[seriesIndex]) return '';
                
                const o = w.globals.seriesCandleO[seriesIndex][dataPointIndex];
                const h = w.globals.seriesCandleH[seriesIndex][dataPointIndex];
                const l = w.globals.seriesCandleL[seriesIndex][dataPointIndex];
                const c = w.globals.seriesCandleC[seriesIndex][dataPointIndex];
                
                if (!o || !h || !l || !c) return '';
                
                const change = c - o;
                const color = change >= 0 ? '#0ECB81' : '#F6465D';
                const priceGain = h - l; // Total gain from base price
                
                return `<div style="padding: 10px; background: #1e222d; border: 1px solid #2b3139;">
                    <div style="margin-bottom: 5px;"><strong>${w.globals.seriesNames[seriesIndex]}</strong></div>
                    <div style="font-size: 0.85rem; color: #848e9c; margin-bottom: 8px;">Price Range (Rupiah)</div>
                    <div style="color: #848e9c;">Open: <span style="color: #F0B90B">Rp${o.toFixed(0)}</span></div>
                    <div style="color: #848e9c;">High: <span style="color: #0ECB81">Rp${h.toFixed(0)}</span></div>
                    <div style="color: #848e9c;">Low: <span style="color: #F6465D">Rp${l.toFixed(0)}</span></div>
                    <div style="color: #848e9c;">Close: <span style="color: #F0B90B">Rp${c.toFixed(0)}</span></div>
                    <div style="color: ${color}; margin-top: 5px; font-weight: bold;">
                        Movement: ${change >= 0 ? '▲' : '▼'} Rp${Math.abs(change).toFixed(0)}
                    </div>
                    <div style="color: #848e9c; font-size: 0.85rem;">
                        Range: Rp${priceGain.toFixed(0)}
                    </div>
                </div>`;
            }
        };
    }
    
    const chartEl = document.querySelector("#mainChart");
    if(chartEl) {
        chartInstance = new ApexCharts(chartEl, options);
        chartInstance.render();
    }
}

function updateBarChart(data) {
    if (!chartInstance || chartMode !== 'bar') return;
    const chartData = data; 
    const categories = chartData.map(d => d.symbol);
    
    const seriesData = chartData.map(d => {
        const isNegative = d.change_percent.includes('-');
        let val = parseFloat(d.change_percent.replace(/[^0-9.]/g, ''));
        if (isNaN(val)) val = 0;
        if (isNegative) val = -val;
        
        const isSelected = (d.symbol === selectedSymbol);
        let color = isSelected ? '#F0B90B' : (val >= 0 ? '#0ECB81' : '#F6465D');
        
        return { x: d.symbol, y: val, fillColor: color, strokeColor: color };
    });

    chartInstance.updateOptions({ xaxis: { categories: categories }, colors: undefined });
    chartInstance.updateSeries([{ name: 'Change %', data: seriesData }]);
}

function updateCandlestickChart(historyData) {
    if (!chartInstance || chartMode !== 'candlestick') return;
    
    // Calculate max value from all candles to set Y-axis range
    let maxValue = 0;
    historyData.forEach(series => {
        if (series.data && series.data.length > 0) {
            series.data.forEach(candle => {
                // candle.y = [open, high, low, close]
                const high = candle.y[1]; // High value
                if (high > maxValue) maxValue = high;
            });
        }
    });
    
    // Set Y-axis max to 2x the highest price
    const yAxisMax = maxValue > 0 ? Math.ceil(maxValue * 2) : 100;
    
    // Update Y-axis options
    chartInstance.updateOptions({
        yaxis: {
            min: 0,
            max: yAxisMax,
            decimalsInFloat: 2,
            labels: {
                style: { colors: '#848e9c' },
                formatter: function(value) {
                    return value.toFixed(0);
                }
            },
            tooltip: { enabled: true },
            title: {
                text: 'Price (Rp)',
                style: { color: '#848e9c' }
            }
        }
    });
    
    // Update series with animation
    chartInstance.updateSeries(historyData, true);
    
    console.log('[CHART] Candlestick updated:', historyData.length, 'series, Y-axis: 0 -', yAxisMax);
}

// === TABLE & SORTING ===
function updateTable(data) {
    const tbody = document.querySelector('#market-table tbody');
    if(!tbody) return;
    
    tbody.innerHTML = '';
    if (!data || data.length === 0) {
        tbody.innerHTML = '<tr><td colspan="3" class="text-center">No data available</td></tr>';
        return;
    }
    data.forEach(item => {
        const tr = document.createElement('tr');
        tr.dataset.symbol = item.symbol;
        if (selectedSymbol === item.symbol) tr.classList.add('active-row');
        tr.onclick = () => toggleSymbolFocus(item.symbol);
        const isNegative = item.change_percent.includes('-');
        const changeClass = isNegative ? 'text-red' : 'text-green';
        
        // Halal badge
        const halalBadge = item.halal_status ? 
            `<span class="halal-badge ${item.halal_status.toLowerCase()}" title="${item.halal_reason || ''}">${item.halal_status}</span>` : '';
        
        tr.innerHTML = `
            <td><div class="symbol-wrapper"><strong>${item.symbol}</strong>${halalBadge}<br><span style="font-size:0.8em; opacity:0.7">${item.name}</span></div></td>
            <td>${item.price}</td>
            <td class="${changeClass}">${item.change_percent}</td>
        `;
        tbody.appendChild(tr);
    });
}

function toggleSymbolFocus(symbol) {
    if (selectedSymbol === symbol) {
        if (chartMode === 'line') return; 
        selectedSymbol = null;
    } else {
        selectedSymbol = symbol;
    }
    
    // Show/Hide Trade Button
    const tradeBtn = document.getElementById('btn-trade');
    if (selectedSymbol) {
        tradeBtn.classList.remove('hidden');
        tradeBtn.innerHTML = `💰 Trade <strong>${selectedSymbol}</strong>`;
    } else {
        tradeBtn.classList.add('hidden');
    }

    updateChartTitle();
    highlightRow(selectedSymbol || '');
    if (chartMode === 'line') fetchChartHistory();
    else updateBarChart(lastSnapshotData);
}

function highlightRow(symbol) {
    document.querySelectorAll('#market-table tbody tr').forEach(tr => {
        tr.classList.remove('active-row');
        if (tr.dataset.symbol === symbol) {
            tr.classList.add('active-row');
            tr.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    });
}

function toggleSort(key) {
    if (currentSort.key === key) {
        currentSort.direction = currentSort.direction === 'asc' ? 'desc' : 'asc';
    } else {
        currentSort.key = key;
        currentSort.direction = 'desc';
    }
    applySort();
}

function applySort() {
    if (!lastSnapshotData || lastSnapshotData.length === 0) return;
    const key = currentSort.key;
    const dir = currentSort.direction === 'asc' ? 1 : -1;

    lastSnapshotData.sort((a, b) => {
        let valA, valB;
        if (key === 'price') {
            valA = parseFloat(a.price.replace(/[^0-9.-]/g, ''));
            valB = parseFloat(b.price.replace(/[^0-9.-]/g, ''));
        } else if (key === 'change') {
            valA = parseFloat(a.change_percent.replace(/[^0-9.-]/g, ''));
            valB = parseFloat(b.change_percent.replace(/[^0-9.-]/g, ''));
            if(a.change_percent.includes('-')) valA = -Math.abs(valA);
            if(b.change_percent.includes('-')) valB = -Math.abs(valB);
        } else {
            valA = a[key]; valB = b[key];
            return valA.localeCompare(valB) * dir;
        }
        if (isNaN(valA)) valA = 0; if (isNaN(valB)) valB = 0;
        return (valA - valB) * dir;
    });
    updateSortIcons();
    updateTable(lastSnapshotData);
    if (chartMode === 'bar') updateBarChart(lastSnapshotData);
}

function updateSortIcons() {
    document.getElementById('header-symbol').innerText = 'Symbol';
    document.getElementById('header-price').innerText = 'Price';
    document.getElementById('header-change').innerText = 'Change';
    const arrow = currentSort.direction === 'asc' ? '↑' : '↓';
    if (currentSort.key) document.getElementById(`header-${currentSort.key}`).innerText += ` ${arrow}`;
}

// === TRADING & PORTFOLIO ===
function openTradeModal() {
    if (!selectedSymbol) {
        alert('Please select a company from the list first!');
        return;
    }
    const item = lastSnapshotData.find(d => d.symbol === selectedSymbol);
    if (!item) return;
    document.getElementById('trade-symbol-title').innerText = `Trade ${selectedSymbol}`;
    const priceRaw = parseFloat(item.price.replace(/[^0-9.-]/g, ''));
    document.getElementById('trade-price').innerText = item.price;
    document.getElementById('trade-price').dataset.val = priceRaw;
    document.getElementById('trade-modal').classList.remove('hidden');
    calculateTotal();
}

function closeModal(id) { 
    document.getElementById(id).classList.add('hidden'); 
    
    // Stop portfolio auto-refresh when modal closed
    if (id === 'portfolio-modal' && portfolioRefreshInterval) {
        clearInterval(portfolioRefreshInterval);
        console.log('[PORTFOLIO] Auto-refresh stopped');
    }
}

function setTradeType(type) {
    tradeType = type;
    document.querySelectorAll('.trade-tab').forEach(b => b.classList.remove('active'));
    document.getElementById(type === 'BUY' ? 'tab-buy' : 'tab-sell').classList.add('active');
}

function calculateTotal() {
    const qtyLot = parseInt(document.getElementById('trade-qty').value) || 0;
    const qtyLembar = qtyLot * 100; // 1 lot = 100 lembar
    const price = parseFloat(document.getElementById('trade-price').dataset.val) || 0;
    
    // Update lembar display
    const lembarEl = document.getElementById('trade-lembar');
    if (lembarEl) {
        lembarEl.innerText = qtyLembar.toLocaleString('id-ID') + ' lembar';
    }
    
    // Calculate total
    document.getElementById('trade-total').innerText = formatCurrency(qtyLembar * price);
}

async function executeTrade() {
    const qtyLot = parseInt(document.getElementById('trade-qty').value);
    const qtyLembar = qtyLot * 100; // Convert lot to lembar (1 lot = 100 lembar)
    const price = parseFloat(document.getElementById('trade-price').dataset.val);
    
    if (!selectedSymbol || qtyLot <= 0) {
        alert('Please enter valid quantity (minimum 1 lot)');
        return;
    }

    const btn = document.querySelector('#trade-modal .btn-glow');
    const originalText = btn.innerText;
    btn.innerText = 'Processing...'; btn.disabled = true;

    try {
        const res = await fetch('auth.php?action=trade', {
            method: 'POST',
            body: JSON.stringify({ 
                type: tradeType, 
                symbol: selectedSymbol, 
                quantity: qtyLembar,  // Send in lembar (lot * 100)
                price: price 
            })
        });
        const data = await res.json();
        if (data.status === 'success') {
            alert(`Success: ${data.message}\nTrade: ${tradeType} ${qtyLot} lot (${qtyLembar} lembar) @ ${formatCurrency(price)}`);
            closeModal('trade-modal');
            checkSession();
        } else {
            alert(`Error: ${data.message}`);
        }
    } catch (e) { console.error(e); alert('Trade failed'); }
    btn.innerText = originalText; btn.disabled = false;
}

async function showPortfolio() {
    const modal = document.getElementById('portfolio-modal');
    const tbody = document.querySelector('#portfolio-table tbody');
    
    // Summary Elements
    const elCash = document.getElementById('summary-cash');
    const elAssets = document.getElementById('summary-assets');
    const elNet = document.getElementById('summary-net');
    const elPl = document.getElementById('summary-pl');
    
    if(!tbody) return; // Safety check
    tbody.innerHTML = '<tr><td colspan="6">Loading...</td></tr>';
    modal.classList.remove('hidden');
    
    // Start auto-refresh (every 2 minutes while modal open)
    if (portfolioRefreshInterval) clearInterval(portfolioRefreshInterval);
    portfolioRefreshInterval = setInterval(() => {
        if (!modal.classList.contains('hidden')) {
            console.log('[PORTFOLIO] Auto-refreshing...');
            updatePortfolioData();
        } else {
            clearInterval(portfolioRefreshInterval);
        }
    }, 120000); // 2 minutes
    
    try {
        await checkSession(); 
        const res = await fetch('auth.php?action=get_portfolio');
        const data = await res.json();
        
        let totalAssets = 0;
        let totalPL = 0;
        
        tbody.innerHTML = '';
        
        if (data.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center">No assets owned.</td></tr>';
        } else {
            data.forEach(row => {
                const currentPrice = parseFloat(row.current_price);
                const avgPrice = parseFloat(row.average_price);
                const qty = parseInt(row.quantity);
                
                const totalVal = currentPrice * qty;
                const pl = (currentPrice - avgPrice) * qty;
                
                totalAssets += totalVal;
                totalPL += pl;
                
                const plClass = pl >= 0 ? 'text-green' : 'text-red';
                const plSign = pl >= 0 ? '+' : '';
                
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td><strong>${row.symbol}</strong></td>
                    <td>${qty}</td>
                    <td>${formatCurrency(avgPrice)}</td>
                    <td>${formatCurrency(currentPrice)}</td>
                    <td class="${plClass}">${plSign}${formatCurrency(pl)}</td>
                    <td><strong>${formatCurrency(totalVal)}</strong></td>
                `;
                tbody.appendChild(tr);
            });
        }
        
        const cash = parseFloat(currentUser.balance);
        const netWorth = cash + totalAssets;
        
        if(elCash) elCash.innerText = formatCurrency(cash);
        if(elAssets) elAssets.innerText = formatCurrency(totalAssets);
        if(elNet) elNet.innerText = formatCurrency(netWorth);
        if(elPl) {
            elPl.innerText = (totalPL >= 0 ? '+' : '') + formatCurrency(totalPL);
            elPl.className = totalPL >= 0 ? 'text-green' : 'text-red';
        }
        
    } catch (e) {
        console.error(e);
        tbody.innerHTML = '<tr><td colspan="6" class="text-red">Error loading portfolio</td></tr>';
    }
}

// === AI MODE SWITCHING ===
function switchAIMode(mode) {
    aiMode = mode;
    
    // Update button states
    document.getElementById('btn-auto-mode').classList.toggle('active', mode === 'auto');
    document.getElementById('btn-chat-mode').classList.toggle('active', mode === 'chat');
    
    // Toggle containers
    document.getElementById('ai-auto-mode').classList.toggle('hidden', mode !== 'auto');
    document.getElementById('ai-chat-mode').classList.toggle('hidden', mode !== 'chat');
    
    // Show/hide category and syariah filters
    const categoryFilter = document.getElementById('ai-category-filter');
    const syariahFilter = document.getElementById('ai-syariah-filter');
    if (categoryFilter) categoryFilter.style.display = mode === 'auto' ? 'block' : 'none';
    if (syariahFilter) syariahFilter.style.display = mode === 'auto' ? 'block' : 'none';
    
    if (mode === 'auto') {
        startAutoAnalyze();
    } else {
        stopAutoAnalyze();
        loadChatHistory();
    }
}

function updateAIFocus() {
    const categorySelect = document.getElementById('ai-focus-category');
    const halalSelect = document.getElementById('ai-halal-filter');
    
    aiFocusCategory = categorySelect.value;
    aiHalalFilter = halalSelect.value;
    
    console.log('[AI-FOCUS] Category:', aiFocusCategory, 'Halal Filter:', aiHalalFilter);
    
    // Show warning if "Show All" selected
    const warningDiv = document.querySelector('#ai-syariah-filter > div');
    if (aiHalalFilter === 'all') {
        warningDiv.style.background = 'rgba(246, 70, 93, 0.15)';
        warningDiv.style.borderColor = 'var(--red)';
        warningDiv.innerHTML = '⚠️ Warning: Haram stocks may appear in recommendations!';
    } else if (aiHalalFilter === 'exclude_haram') {
        warningDiv.style.background = 'rgba(240, 185, 11, 0.15)';
        warningDiv.style.borderColor = 'var(--gold)';
        warningDiv.innerHTML = '🟡 Syubhat stocks included - requires further research';
    } else {
        warningDiv.style.background = 'rgba(14, 203, 129, 0.1)';
        warningDiv.style.borderColor = 'var(--green)';
        warningDiv.innerHTML = '✓ AI will ONLY recommend from filtered stocks';
    }
    
    // Show loading indicator
    const categoryText = categorySelect.options[categorySelect.selectedIndex].text;
    const halalText = halalSelect.options[halalSelect.selectedIndex].text;
    
    document.getElementById('ai-recommendations').innerHTML = 
        '<div class="loading-placeholder">🔄 Updating: ' + categoryText + ' + ' + halalText + '...</div>';
    
    // Run fresh analysis with new filters
    setTimeout(() => runAutoAnalysis(true), 500);
}

function startAutoAnalyze() {
    stopAutoAnalyze(); // Clear any existing timers
    
    // Run first analysis immediately with force=true
    runAutoAnalysis(true);
    
    // Set interval for future analyses (every 60 seconds)
    autoAnalyzeTimer = setInterval(() => runAutoAnalysis(false), 60000);
    
    // Start countdown
    startCountdown();
}

function stopAutoAnalyze() {
    if (autoAnalyzeTimer) {
        clearInterval(autoAnalyzeTimer);
        autoAnalyzeTimer = null;
    }
    if (countdownTimer) {
        clearInterval(countdownTimer);
        countdownTimer = null;
    }
}

function startCountdown() {
    secondsLeft = 60;
    const countdownEl = document.getElementById('countdown');
    
    if (countdownTimer) clearInterval(countdownTimer);
    
    countdownTimer = setInterval(() => {
        secondsLeft--;
        if (countdownEl) countdownEl.innerText = secondsLeft;
        
        if (secondsLeft <= 0) {
            secondsLeft = 60;
        }
    }, 1000);
}

async function runAutoAnalysis(force = false) {
    try {
        // Show news indicator
        const newsIndicator = document.getElementById('news-indicator');
        if (newsIndicator) newsIndicator.style.display = 'inline';
        
        console.log('[AUTO-ANALYSIS] Starting analysis... (force:', force, 'category:', aiFocusCategory, 'halal:', aiHalalFilter, ')');
        let url = force ? 'ai_chat.php?action=auto_analyze&force=true' : 'ai_chat.php?action=auto_analyze';
        
        // Add category filter
        if (aiFocusCategory && aiFocusCategory !== 'all') {
            url += `&focus_category=${aiFocusCategory}`;
        }
        
        // Add halal filter
        if (aiHalalFilter) {
            url += `&halal_filter=${aiHalalFilter}`;
        }
        
        const res = await fetch(url);
        const data = await res.json();
        
        console.log('[AUTO-ANALYSIS] Response:', data);
        
        if (data.status === 'success') {
            console.log('[AUTO-ANALYSIS] Reply:', data.reply);
            if (data.cached) {
                console.log('[AUTO-ANALYSIS] Using cached result');
            }
            updateAIDashboard(data.reply);
            
            // Hide news indicator
            const newsIndicator = document.getElementById('news-indicator');
            if (newsIndicator) newsIndicator.style.display = 'none';
            
            startCountdown(); // Reset countdown
        } else if (data.status === 'skipped') {
            console.log('[AUTO-ANALYSIS] Skipped - too soon');
            // Try to get last analysis (page 1, only 1 item)
            const histRes = await fetch('ai_chat.php?action=get_history&page=1&limit=1');
            const histData = await histRes.json();
            if (histData.data && histData.data.length > 0) {
                console.log('[AUTO-ANALYSIS] Using last analysis from history');
                updateAIDashboard(histData.data[0].message);
            }
        } else {
            console.error('[AUTO-ANALYSIS] Unknown status:', data);
        }
    } catch (e) {
        console.error("[AUTO-ANALYSIS] Error:", e);
        
        // Show error in UI
        document.getElementById('ai-recommendations').innerHTML = 
            '<div class="loading-placeholder" style="color: var(--red);">Analysis failed. Retrying in 60s...</div>';
    }
}

function updateAIDashboard(jsonString) {
    try {
        console.log('[UPDATE-DASHBOARD] Input:', jsonString);
        
        if (!jsonString) {
            throw new Error('Empty response from AI');
        }
        
        const data = typeof jsonString === 'string' ? JSON.parse(jsonString) : jsonString;
        console.log('[UPDATE-DASHBOARD] Parsed data:', data);
        
        // Check if this is an error response
        if (data.summary && (
            data.summary.includes('unavailable') || 
            data.summary.includes('error') ||
            data.summary.includes('Error')
        )) {
            throw new Error(data.summary);
        }
        
        if (!data.summary && !data.recommendations && !data.warnings) {
            throw new Error('Invalid AI response structure');
        }
        
        // Panel 1: Recommendations
        const recEl = document.getElementById('ai-recommendations');
        if (data.recommendations && data.recommendations.length > 0) {
            const validRecs = data.recommendations.filter(rec => {
                // Validate amount from AI - MUST be valid number
                if (!rec.amount) {
                    console.error('[AI-ERROR] Missing amount for', rec.symbol);
                    return false;
                }
                const numAmount = typeof rec.amount === 'string' ? parseFloat(rec.amount) : rec.amount;
                if (isNaN(numAmount) || numAmount <= 0) {
                    console.error('[AI-ERROR] Invalid amount for', rec.symbol, ':', rec.amount);
                    return false;
                }
                return true;
            });
            
            if (validRecs.length > 0) {
                recEl.innerHTML = validRecs.map(rec => {
                    const numAmount = typeof rec.amount === 'string' ? parseFloat(rec.amount) : rec.amount;
                    const amount = formatCurrency(numAmount);
                    
                    return `
                        <div class="rec-item">
                            <div class="rec-info">
                                <div class="rec-symbol">
                                    ${rec.symbol}
                                    <button onclick="viewStockNews('${rec.symbol}')" class="btn-icon" style="margin-left: 8px; padding: 2px 8px; font-size: 0.7rem; background: rgba(240, 185, 11, 0.2);" title="View market news & analysis">
                                        📰 News
                                    </button>
                                </div>
                                <div class="rec-amount">💰 ${rec.action === 'BUY' ? 'Invest' : 'Liquidate'}: ${amount}</div>
                                <div class="rec-reason">${rec.reason}</div>
                            </div>
                            <div class="rec-action">
                                <button onclick="executeAIRecommendation('${rec.symbol}', '${rec.action}')">${rec.action}</button>
                            </div>
                        </div>
                    `;
                }).join('');
            } else {
                recEl.innerHTML = '<div class="loading-placeholder" style="color: var(--red);">⚠️ AI returned invalid amounts. Please clear cache and retry.</div>';
            }
        } else {
            recEl.innerHTML = '<div class="loading-placeholder">No recommendations at this time</div>';
        }
        
        // Panel 2: Warnings
        const warnEl = document.getElementById('ai-warnings');
        if (data.warnings && data.warnings.length > 0) {
            warnEl.innerHTML = data.warnings.map(warn => `
                <div class="warning-item">
                    <div class="warning-icon">⚠️</div>
                    <div>${warn}</div>
                </div>
            `).join('');
        } else {
            warnEl.innerHTML = '<div class="loading-placeholder" style="color: var(--green);">✅ All systems normal</div>';
        }
        
        // Panel 3: Market Analysis
        const analysisEl = document.getElementById('ai-analysis');
        const sentiment = data.sentiment || 'Neutral';
        const sentimentClass = `sentiment-${sentiment.toLowerCase()}`;
        analysisEl.innerHTML = `
            <div class="analysis-summary">
                <div class="sentiment-badge ${sentimentClass}">${sentiment}</div>
                <div class="analysis-text">${data.summary || 'Analyzing market conditions...'}</div>
            </div>
        `;
        
        // Panel 4: Quick Actions
        const actionsEl = document.getElementById('ai-actions');
        actionsEl.innerHTML = `
            <div class="action-btn-grid">
                <button class="quick-action-btn" onclick="showPortfolio()">
                    💼 View Portfolio
                </button>
                <button class="quick-action-btn" onclick="forceRefresh()">
                    ↻ Refresh Data
                </button>
                <button class="quick-action-btn action-btn-full" onclick="showAnalysisHistory()">
                    📋 View Analysis History
                </button>
            </div>
        `;
        
    } catch (e) {
        console.error("[UPDATE-DASHBOARD] Failed to parse AI response:", e);
        console.error("[UPDATE-DASHBOARD] Error details:", e.message);
        
        // Show user-friendly error message
        const errorHtml = `
            <div style="text-align: center; padding: 20px; color: var(--text-muted);">
                <div style="font-size: 3rem; margin-bottom: 10px;">⚠️</div>
                <div style="font-size: 1.1rem; font-weight: 600; color: var(--red); margin-bottom: 8px;">AI Service Error</div>
                <div style="font-size: 0.85rem; line-height: 1.5; margin-bottom: 15px;">
                    ${e.message}
                </div>
                <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                    <button onclick="clearAICache()" class="btn-glow" style="padding: 8px 16px; background: var(--red);">
                        🧹 Clear Cache
                    </button>
                    <button onclick="window.open('fix_api.php', '_blank')" class="btn-glow" style="padding: 8px 16px;">
                        🔧 Fix API Key
                    </button>
                </div>
            </div>
        `;
        
        document.getElementById('ai-recommendations').innerHTML = errorHtml;
        document.getElementById('ai-warnings').innerHTML = 
            '<div class="loading-placeholder" style="color: var(--text-muted);">Waiting for AI connection...</div>';
        document.getElementById('ai-analysis').innerHTML = 
            '<div class="analysis-summary"><div class="sentiment-badge sentiment-neutral">Error</div><div class="analysis-text">Unable to connect to AI service. Please check your API key.</div></div>';
        document.getElementById('ai-actions').innerHTML = 
            '<button class="quick-action-btn action-btn-full" onclick="window.open(\'test_ai.php\', \'_blank\')">🔧 Test API Connection</button>';
    }
}

async function executeAIRecommendation(symbol, action) {
    console.log('[AI-TRADE] Executing recommendation:', symbol, action);
    
    // Set selected symbol and trade type
    selectedSymbol = symbol;
    setTradeType(action);
    
    // Try to find in current view first
    let item = lastSnapshotData.find(d => d.symbol === symbol);
    
    if (!item) {
        console.log('[AI-TRADE] Symbol not in current view, fetching from all categories...');
        
        // Try to fetch from all categories
        const categories = ['indexes', 'most-active', 'gainers', 'losers', 'cryptocurrencies', 'currencies', 'climate-leaders'];
        
        for (const cat of categories) {
            try {
                const res = await fetch(`${API_URL}?action=scrape&category=${cat}`);
                const result = await res.json();
                
                if (result.data) {
                    item = result.data.find(d => d.symbol === symbol);
                    if (item) {
                        console.log('[AI-TRADE] Found symbol in category:', cat);
                        break;
                    }
                }
            } catch (e) {
                console.error('[AI-TRADE] Error fetching category:', cat, e);
            }
        }
        
        if (!item) {
            alert(`❌ Symbol ${symbol} not found in any market category.\n\nPlease try manually searching for it first.`);
            return;
        }
    }
    
    // Open trade modal with the found item
    document.getElementById('trade-symbol-title').innerText = `Trade ${symbol}`;
    const priceRaw = parseFloat(item.price.replace(/[^0-9.-]/g, ''));
    document.getElementById('trade-price').innerText = item.price;
    document.getElementById('trade-price').dataset.val = priceRaw;
    document.getElementById('trade-qty').value = 1;
    
    // Highlight the action
    setTradeType(action);
    
    // Calculate total
    calculateTotal();
    
    // Show modal
    document.getElementById('trade-modal').classList.remove('hidden');
    
    console.log('[AI-TRADE] Trade modal opened for', symbol, 'at price', priceRaw);
}

async function showAnalysisHistory(page = 1) {
    const modal = document.getElementById('history-modal');
    const container = document.getElementById('history-container');
    
    modal.classList.remove('hidden');
    container.innerHTML = '<div class="loading-placeholder">Loading history...</div>';
    
    historyCurrentPage = page;
    
    try {
        const res = await fetch(`ai_chat.php?action=get_history&page=${page}&limit=10`);
        const response = await res.json();
        
        if (!response.data || response.data.length === 0) {
            container.innerHTML = '<div class="loading-placeholder">No analysis history yet</div>';
            return;
        }
        
        const analyses = response.data;
        const pagination = response.pagination;
        historyTotalPages = pagination.total_pages;
        
        container.innerHTML = `
            <div class="history-pagination" style="margin-bottom: 15px; display: flex; justify-content: space-between; align-items: center;">
                <div style="color: var(--text-muted); font-size: 0.85rem;">
                    Page ${pagination.current_page} of ${pagination.total_pages} 
                    (${pagination.total_items} total analyses)
                </div>
                <div style="display: flex; gap: 5px;">
                    <button 
                        onclick="showAnalysisHistory(1)" 
                        ${!pagination.has_prev ? 'disabled' : ''}
                        style="padding: 5px 10px; background: var(--bg-light); border: 1px solid var(--border); border-radius: 4px; cursor: ${pagination.has_prev ? 'pointer' : 'not-allowed'}; color: var(--text-main);"
                    >⏮️</button>
                    <button 
                        onclick="showAnalysisHistory(${pagination.current_page - 1})" 
                        ${!pagination.has_prev ? 'disabled' : ''}
                        style="padding: 5px 12px; background: var(--bg-light); border: 1px solid var(--border); border-radius: 4px; cursor: ${pagination.has_prev ? 'pointer' : 'not-allowed'}; color: var(--text-main);"
                    >◀️ Prev</button>
                    <button 
                        onclick="showAnalysisHistory(${pagination.current_page + 1})" 
                        ${!pagination.has_next ? 'disabled' : ''}
                        style="padding: 5px 12px; background: var(--bg-light); border: 1px solid var(--border); border-radius: 4px; cursor: ${pagination.has_next ? 'pointer' : 'not-allowed'}; color: var(--text-main);"
                    >Next ▶️</button>
                    <button 
                        onclick="showAnalysisHistory(${pagination.total_pages})" 
                        ${!pagination.has_next ? 'disabled' : ''}
                        style="padding: 5px 10px; background: var(--bg-light); border: 1px solid var(--border); border-radius: 4px; cursor: ${pagination.has_next ? 'pointer' : 'not-allowed'}; color: var(--text-main);"
                    >⏭️</button>
                </div>
            </div>
            <div class="history-timeline">
                ${analyses.map((analysis, index) => {
                    const timestamp = new Date(analysis.created_at).toLocaleString('id-ID', {
                        day: '2-digit',
                        month: 'short',
                        year: 'numeric',
                        hour: '2-digit',
                        minute: '2-digit'
                    });
                    
                    try {
                        const data = JSON.parse(analysis.message);
                        const sentimentClass = `sentiment-${data.sentiment.toLowerCase()}`;
                        const hasWarnings = data.warnings && data.warnings.length > 0;
                        const hasRecs = data.recommendations && data.recommendations.length > 0;
                        
                        return `
                            <div class="timeline-item" onclick="toggleHistoryDetail(${index})">
                                <div class="timeline-dot ${sentimentClass.replace('sentiment-', '')}"></div>
                                <div class="timeline-content">
                                    <div class="timeline-header">
                                        <div>
                                            <div class="timeline-time">${timestamp}</div>
                                            <div class="sentiment-badge ${sentimentClass}">${data.sentiment}</div>
                                        </div>
                                        <div class="timeline-stats">
                                            ${hasRecs ? `<span class="stat-badge">💡 ${data.recommendations.length} Recs</span>` : ''}
                                            ${hasWarnings ? `<span class="stat-badge warn">⚠️ ${data.warnings.length} Alerts</span>` : ''}
                                        </div>
                                    </div>
                                    
                                    <div class="timeline-summary">${data.summary}</div>
                                    
                                    <!-- Detailed View (collapsed by default) -->
                                    <div id="history-detail-${index}" class="history-detail hidden">
                                        <hr style="border-color: var(--border); margin: 15px 0;">
                                        
                                        <!-- Recommendations -->
                                        ${hasRecs ? `
                                            <div class="history-section">
                                                <div class="history-section-title">💡 Recommendations</div>
                                                ${data.recommendations.map(rec => {
                                                    const amount = rec.amount ? formatCurrency(rec.amount) : 'N/A';
                                                    return `
                                                        <div class="history-rec-item">
                                                            <div>
                                                                <strong style="color: var(--accent);">${rec.symbol}</strong>
                                                                <span class="action-badge ${rec.action.toLowerCase()}">${rec.action}</span>
                                                            </div>
                                                            <div style="font-size: 0.85rem; color: var(--green); font-weight: 600;">${amount}</div>
                                                            <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 4px;">${rec.reason}</div>
                                                        </div>
                                                    `;
                                                }).join('')}
                                            </div>
                                        ` : '<div class="history-section"><div class="loading-placeholder">No recommendations</div></div>'}
                                        
                                        <!-- Warnings -->
                                        ${hasWarnings ? `
                                            <div class="history-section">
                                                <div class="history-section-title">⚠️ Risk Alerts</div>
                                                ${data.warnings.map(warn => `
                                                    <div class="warning-item">
                                                        <div class="warning-icon">⚠️</div>
                                                        <div>${warn}</div>
                                                    </div>
                                                `).join('')}
                                            </div>
                                        ` : ''}
                                        
                                        <!-- Context Data (if available) -->
                                        ${analysis.context_data ? (() => {
                                            try {
                                                const ctx = JSON.parse(analysis.context_data);
                                                return `
                                                    <div class="history-section">
                                                        <div class="history-section-title">📊 Market Context</div>
                                                        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; font-size: 0.85rem;">
                                                            <div>
                                                                <div style="color: var(--text-muted);">Balance</div>
                                                                <div style="font-weight: 600;">${formatCurrency(ctx.user.balance)}</div>
                                                            </div>
                                                            <div>
                                                                <div style="color: var(--text-muted);">Portfolio Value</div>
                                                                <div style="font-weight: 600;">${formatCurrency(ctx.user.portfolio_value)}</div>
                                                            </div>
                                                            <div>
                                                                <div style="color: var(--text-muted);">Total P/L</div>
                                                                <div style="font-weight: 600; color: ${ctx.user.total_pl >= 0 ? 'var(--green)' : 'var(--red)'};">
                                                                    ${formatCurrency(ctx.user.total_pl)}
                                                                </div>
                                                            </div>
                                                            <div>
                                                                <div style="color: var(--text-muted);">Net Worth</div>
                                                                <div style="font-weight: 600;">${formatCurrency(ctx.user.total_net_worth)}</div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                `;
                                            } catch (e) {
                                                return '';
                                            }
                                        })() : ''}
                                    </div>
                                    
                                    <div class="timeline-expand-btn">
                                        <span id="expand-text-${index}">▼ View Details</span>
                                    </div>
                                </div>
                            </div>
                        `;
                    } catch (e) {
                        // Fallback for non-JSON messages
                        return `
                            <div class="timeline-item">
                                <div class="timeline-dot neutral"></div>
                                <div class="timeline-content">
                                    <div class="timeline-time">${timestamp}</div>
                                    <div class="timeline-summary">${analysis.message}</div>
                                </div>
                            </div>
                        `;
                    }
                }).join('')}
            </div>
            
            <div class="history-pagination" style="margin-top: 15px; display: flex; justify-content: center; align-items: center; gap: 5px;">
                ${pagination.total_pages > 1 ? generatePageNumbers(pagination) : ''}
            </div>
        `;
        
    } catch (e) {
        console.error(e);
        container.innerHTML = '<div class="loading-placeholder" style="color: var(--red);">Error loading history</div>';
    }
}

function generatePageNumbers(pagination) {
    const current = pagination.current_page;
    const total = pagination.total_pages;
    let pages = [];
    
    // Show max 7 page numbers
    if (total <= 7) {
        for (let i = 1; i <= total; i++) {
            pages.push(i);
        }
    } else {
        // Always show first page
        pages.push(1);
        
        if (current > 3) pages.push('...');
        
        // Show pages around current
        for (let i = Math.max(2, current - 1); i <= Math.min(total - 1, current + 1); i++) {
            pages.push(i);
        }
        
        if (current < total - 2) pages.push('...');
        
        // Always show last page
        pages.push(total);
    }
    
    return pages.map(p => {
        if (p === '...') {
            return '<span style="padding: 5px 8px; color: var(--text-muted);">...</span>';
        }
        
        const isActive = p === current;
        return `
            <button 
                onclick="showAnalysisHistory(${p})"
                style="
                    padding: 5px 12px;
                    background: ${isActive ? 'var(--accent)' : 'var(--bg-light)'};
                    color: ${isActive ? '#000' : 'var(--text-main)'};
                    border: 1px solid ${isActive ? 'var(--accent)' : 'var(--border)'};
                    border-radius: 4px;
                    cursor: pointer;
                    font-weight: ${isActive ? 'bold' : 'normal'};
                "
            >${p}</button>
        `;
    }).join('');
}

function toggleHistoryDetail(index) {
    const detail = document.getElementById(`history-detail-${index}`);
    const expandText = document.getElementById(`expand-text-${index}`);
    
    if (detail.classList.contains('hidden')) {
        detail.classList.remove('hidden');
        expandText.innerText = '▲ Hide Details';
    } else {
        detail.classList.add('hidden');
        expandText.innerText = '▼ View Details';
    }
}

// === AI CHAT ===
async function loadChatHistory() {
    const container = document.getElementById('chat-container');
    if(!container) return;
    try {
        // Fetch all chat messages (not just AI, for chat mode)
        const res = await fetch('ai_chat.php?action=get_chat_history');
        const chats = await res.json();
        container.innerHTML = '';
        chats.forEach(chat => appendMessage(chat.sender, chat.message));
        scrollToBottom();
    } catch (e) { console.error("Chat Error", e); }
}

async function sendChatMessage() {
    const input = document.getElementById('chat-input');
    const msg = input.value.trim();
    if (!msg) return;
    
    appendMessage('USER', msg);
    input.value = '';
    scrollToBottom();
    
    const loadingId = 'loading-' + Date.now();
    appendMessage('AI', 'Thinking...', loadingId);
    scrollToBottom();
    
    try {
        const res = await fetch('ai_chat.php?action=send_message', {
            method: 'POST', body: JSON.stringify({ message: msg })
        });
        const data = await res.json();
        const loader = document.getElementById(loadingId);
        if(loader) loader.remove();
        
        if (data.status === 'success') appendMessage('AI', data.reply);
        else appendMessage('AI', 'Error: ' + (data.error || 'Unknown error'));
        scrollToBottom();
    } catch (e) {
        const loader = document.getElementById(loadingId);
        if(loader) loader.remove();
        appendMessage('AI', 'Connection Error');
    }
}

function handleChatKey(e) { if (e.key === 'Enter') sendChatMessage(); }

function appendMessage(sender, text, id = null) {
    const container = document.getElementById('chat-container');
    if(!container) return;
    
    const div = document.createElement('div');
    div.className = `chat-msg ${sender.toLowerCase()}`;
    
    if (sender === 'AI') {
        // Try to parse JSON for Rich UI
        try {
            // If text is a string of JSON, parse it. If it's already an object (rare), use it.
            const data = typeof text === 'string' ? JSON.parse(text) : text;
            
            // Check if it has the expected structure
            if (data.summary || data.recommendations || data.warnings) {
                div.innerHTML = renderRichAIResponse(data);
            } else {
                // Fallback to plain text if JSON but unknown structure
                div.innerHTML = text.replace(/\n/g, '<br>');
            }
        } catch (e) {
            // Not JSON, render as text
            div.innerHTML = text.replace(/\n/g, '<br>');
        }
    } else {
        div.innerHTML = text.replace(/\n/g, '<br>');
    }

    if (id) div.id = id;
    container.appendChild(div);
}

function renderRichAIResponse(data) {
    let html = `<div class="ai-rich-card">`;
    
    // Sentiment Badge
    if (data.sentiment) {
        const sentimentClass = `sentiment-${data.sentiment.toLowerCase()}`;
        html += `<div><span class="ai-sentiment ${sentimentClass}">${data.sentiment}</span></div>`;
    }

    // Summary
    if (data.summary) {
        html += `<div style="font-weight:500; margin-bottom:5px;">${data.summary}</div>`;
    }

    // Warnings
    if (data.warnings && data.warnings.length > 0) {
        data.warnings.forEach(w => {
            html += `<div class="ai-alert">⚠️ ${w}</div>`;
        });
    }

    // Recommendations
    if (data.recommendations && data.recommendations.length > 0) {
        html += `<div class="ai-section-title">Action Plan</div>`;
        data.recommendations.forEach(rec => {
            // Only add button if action is actionable (Buy/Sell)
            const btnHtml = (rec.action === 'BUY' || rec.action === 'SELL') 
                ? `<button class="ai-action-btn" onclick="triggerTradeFromAI('${rec.symbol}', '${rec.action}')">${rec.action}</button>` 
                : `<span>${rec.action}</span>`;
                
            html += `
                <div class="ai-rec-card">
                    <div>
                        <strong>${rec.symbol}</strong>
                        <div style="font-size:0.8em; color:#848e9c">${rec.reason}</div>
                    </div>
                    ${btnHtml}
                </div>
            `;
        });
    }

    html += `</div>`;
    return html;
}

function triggerTradeFromAI(symbol, action) {
    // Check if symbol exists in our cache to get price, otherwise might need to fetch or alert
    selectedSymbol = symbol;
    setTradeType(action);
    
    // Try to find item
    const item = lastSnapshotData.find(d => d.symbol === symbol);
    
    if (item) {
        openTradeModal();
    } else {
        // If not in current list, we might need to fetch it or just alert
        // For now, simple alert if not found
        alert(`Symbol ${symbol} not found in current view. Please switch to the relevant category first.`);
    }
}

function scrollToBottom() {
    const container = document.getElementById('chat-container');
    if(container) container.scrollTop = container.scrollHeight;
}

function forceRefresh() {
    fetchData();
    if (aiMode === 'auto') {
        runAutoAnalysis(true); // Force new analysis
    }
}

async function clearAICache() {
    if (!confirm('This will delete all AI analysis history. Continue?')) {
        return;
    }
    
    try {
        // Show loading
        document.getElementById('ai-recommendations').innerHTML = 
            '<div class="loading-placeholder">🧹 Clearing cache...</div>';
        
        const res = await fetch('ai_chat.php?action=clear_cache');
        const data = await res.json();
        
        if (data.status === 'success') {
            alert('✅ Cache cleared! Running fresh analysis...');
            // Run fresh analysis
            await new Promise(resolve => setTimeout(resolve, 500));
            runAutoAnalysis(true);
        } else {
            alert('❌ Failed to clear cache: ' + (data.message || 'Unknown error'));
        }
    } catch (e) {
        console.error('Clear cache error:', e);
        alert('❌ Error: ' + e.message);
    }
}

async function viewStockNews(symbol) {
    const modal = document.getElementById('news-modal');
    const content = document.getElementById('news-content');
    const title = document.getElementById('news-modal-title');
    
    // Show modal with loading
    modal.classList.remove('hidden');
    title.textContent = `📰 Market News: ${symbol}`;
    content.innerHTML = '<div class="loading-placeholder">Fetching latest news from Google...</div>';
    
    try {
        const res = await fetch(`ai_chat.php?action=get_news&symbol=${symbol}`);
        const data = await res.json();
        
        if (data.status === 'success' && data.news) {
            const newsDate = data.cached_at ? new Date(data.cached_at).toLocaleString('id-ID') : 'Just now';
            
            // Calculate age
            let cacheAge = 'Just now';
            if (data.cached_at) {
                const ageMinutes = Math.floor((Date.now() - new Date(data.cached_at).getTime()) / 60000);
                if (ageMinutes < 1) {
                    cacheAge = 'Just now';
                } else if (ageMinutes < 60) {
                    cacheAge = ageMinutes + ' min ago';
                } else {
                    const hours = Math.floor(ageMinutes / 60);
                    cacheAge = hours + ' hour' + (hours > 1 ? 's' : '') + ' ago';
                }
            }
            
            const isStale = data.cached_at && (Date.now() - new Date(data.cached_at).getTime()) > 600000; // > 10 min
            
            content.innerHTML = `
                <div style="background: rgba(240, 185, 11, 0.1); padding: 15px; border-radius: 8px; margin-bottom: 15px; border-left: 4px solid var(--gold);">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <div style="font-size: 0.85rem; color: var(--text-muted);">
                            🕐 Last updated: ${newsDate} <strong>(${cacheAge})</strong>
                            ${isStale ? '<br><span style="color: var(--text-muted); font-size: 0.75rem;">⏳ News will auto-refresh on next analysis cycle</span>' : ''}
                        </div>
                    </div>
                </div>
                <div style="white-space: pre-wrap; line-height: 1.8;">
                    ${data.news}
                </div>
            `;
        } else {
            content.innerHTML = `
                <div style="text-align: center; padding: 40px; color: var(--text-muted);">
                    <div style="font-size: 3rem; margin-bottom: 15px;">📰</div>
                    <div style="font-size: 1.1rem; margin-bottom: 10px;">No news available yet</div>
                    <div style="font-size: 0.9rem; line-height: 1.6;">
                        News will be automatically fetched during the next AI analysis.<br>
                        Wait for the next auto-analysis cycle (every 60 seconds).
                    </div>
                </div>
            `;
        }
    } catch (e) {
        console.error('[NEWS-ERROR]', e);
        content.innerHTML = `
            <div style="text-align: center; padding: 40px; color: var(--red);">
                <div style="font-size: 3rem; margin-bottom: 15px;">⚠️</div>
                <div style="font-size: 1.1rem; margin-bottom: 10px;">Failed to fetch news</div>
                <div style="font-size: 0.9rem;">${e.message}</div>
            </div>
        `;
    }
}

function closeNewsModal() {
    document.getElementById('news-modal').classList.add('hidden');
}
