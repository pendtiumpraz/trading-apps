<!DOCTYPE html>
<html>
<head>
    <title>Test Change % Data</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 1200px;
            margin: 20px auto;
            padding: 20px;
            background: #1a1d29;
            color: #fff;
        }
        .test-section {
            background: #262936;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        h2 { color: #F0B90B; }
        pre {
            background: #1a1d29;
            padding: 15px;
            border-radius: 4px;
            overflow-x: auto;
            color: #0ECB81;
            font-size: 0.9rem;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        th, td {
            padding: 10px;
            border: 1px solid #3a3d4a;
            text-align: left;
        }
        th {
            background: #1a1d29;
            color: #F0B90B;
        }
        .up { color: #0ECB81; }
        .down { color: #F6465D; }
    </style>
</head>
<body>
    <h1>📊 Change % Data Test</h1>
    
    <div class="test-section">
        <h2>Database Sample (Last 10 Records)</h2>
        <?php
        $conn = new mysqli('localhost', 'root', '', 'saham');
        
        $sql = "SELECT symbol, price, change_percent, scraped_at 
                FROM market_data 
                WHERE scraped_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
                ORDER BY scraped_at DESC 
                LIMIT 10";
        $result = $conn->query($sql);
        
        echo '<table>';
        echo '<tr><th>Symbol</th><th>Price</th><th>Change %</th><th>Parsed Value</th><th>Time</th></tr>';
        
        while($row = $result->fetch_assoc()) {
            $priceVal = preg_replace('/[^0-9.]/', '', str_replace(',', '', $row['price']));
            $changeVal = preg_replace('/[^0-9.\-]/', '', $row['change_percent']);
            $changeFloat = floatval($changeVal);
            
            $colorClass = $changeFloat >= 0 ? 'up' : 'down';
            
            echo '<tr>';
            echo '<td><strong>' . $row['symbol'] . '</strong></td>';
            echo '<td>' . $row['price'] . '</td>';
            echo '<td>' . $row['change_percent'] . '</td>';
            echo '<td class="' . $colorClass . '"><strong>' . $changeFloat . '%</strong></td>';
            echo '<td style="font-size: 0.85rem; color: #848e9c;">' . $row['scraped_at'] . '</td>';
            echo '</tr>';
        }
        
        echo '</table>';
        ?>
    </div>
    
    <div class="test-section">
        <h2>API Response Test (Price Metric)</h2>
        <div id="price-response"></div>
    </div>
    
    <div class="test-section">
        <h2>API Response Test (Change Metric)</h2>
        <div id="change-response"></div>
    </div>
    
    <script>
        async function testAPI() {
            // Test Price Metric
            try {
                const priceRes = await fetch('backend.php?action=get_history&range=1H&chart_type=line&metric=price&symbol=BTC');
                const priceData = await priceRes.json();
                
                let priceHTML = '<h3 class="up">✅ Price Metric (BTC - Last 5 points)</h3>';
                if (priceData.length > 0 && priceData[0].data) {
                    const last5 = priceData[0].data.slice(-5);
                    priceHTML += '<pre>' + JSON.stringify(last5, null, 2) + '</pre>';
                } else {
                    priceHTML += '<p class="down">No data available</p>';
                }
                
                document.getElementById('price-response').innerHTML = priceHTML;
            } catch (e) {
                document.getElementById('price-response').innerHTML = '<p class="down">Error: ' + e.message + '</p>';
            }
            
            // Test Change Metric
            try {
                const changeRes = await fetch('backend.php?action=get_history&range=1H&chart_type=line&metric=change&symbol=BTC');
                const changeData = await changeRes.json();
                
                let changeHTML = '<h3 class="up">✅ Change Metric (BTC - Last 5 points)</h3>';
                if (changeData.length > 0 && changeData[0].data) {
                    const last5 = changeData[0].data.slice(-5);
                    changeHTML += '<pre>' + JSON.stringify(last5, null, 2) + '</pre>';
                    
                    // Verify values are different from price
                    const avgChange = last5.reduce((sum, p) => sum + p.y, 0) / last5.length;
                    if (avgChange > -10 && avgChange < 10) {
                        changeHTML += '<p class="up">✅ Values look like percentage changes (avg: ' + avgChange.toFixed(2) + '%)</p>';
                    } else {
                        changeHTML += '<p class="down">⚠️ Values might be incorrect (avg: ' + avgChange.toFixed(2) + ')</p>';
                    }
                } else {
                    changeHTML += '<p class="down">No data available</p>';
                }
                
                document.getElementById('change-response').innerHTML = changeHTML;
            } catch (e) {
                document.getElementById('change-response').innerHTML = '<p class="down">Error: ' + e.message + '</p>';
            }
        }
        
        // Auto-run test
        window.onload = testAPI;
    </script>
</body>
</html>
