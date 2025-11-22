<!DOCTYPE html>
<html>
<head>
    <title>Test Pagination</title>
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
        .pagination-btn {
            padding: 8px 15px;
            margin: 5px;
            background: #F0B90B;
            color: #000;
            border: none;
            border-radius: 4px;
            cursor: pointer;
        }
        .pagination-btn:disabled {
            opacity: 0.3;
            cursor: not-allowed;
        }
        .success { color: #0ECB81; }
        .error { color: #F6465D; }
    </style>
</head>
<body>
    <h1>📋 Analysis History Pagination Test</h1>
    
    <div class="test-section">
        <h2>Database Stats</h2>
        <?php
        $conn = new mysqli('localhost', 'root', '', 'saham');
        
        // Get total AI messages
        $totalAI = $conn->query("SELECT COUNT(*) as c FROM ai_chats WHERE sender = 'AI'")->fetch_assoc()['c'];
        $totalUser = $conn->query("SELECT COUNT(*) as c FROM ai_chats WHERE sender = 'USER'")->fetch_assoc()['c'];
        $totalAll = $totalAI + $totalUser;
        
        echo "<p><strong>Total AI Analyses:</strong> <span class='success'>$totalAI</span></p>";
        echo "<p><strong>Total User Messages:</strong> <span style='color: #2962ff'>$totalUser</span></p>";
        echo "<p><strong>Total Messages:</strong> $totalAll</p>";
        
        $perPage = 10;
        $totalPages = ceil($totalAI / $perPage);
        echo "<p><strong>Pages (10 per page):</strong> $totalPages</p>";
        ?>
    </div>
    
    <div class="test-section">
        <h2>Pagination Test</h2>
        <div id="pagination-controls">
            <button class="pagination-btn" onclick="loadPage(1)">⏮️ First</button>
            <button class="pagination-btn" onclick="loadPage(currentPage - 1)" id="btn-prev">◀️ Prev</button>
            <span id="page-info" style="margin: 0 15px;">Page 1</span>
            <button class="pagination-btn" onclick="loadPage(currentPage + 1)" id="btn-next">Next ▶️</button>
            <button class="pagination-btn" onclick="loadPage(totalPages)" id="btn-last">Last ⏭️</button>
        </div>
        
        <div id="results" style="margin-top: 20px;">
            <p style="color: #848e9c;">Click a button to load data...</p>
        </div>
    </div>
    
    <div class="test-section">
        <h2>Raw Response (Latest Page)</h2>
        <pre id="raw-response">Waiting...</pre>
    </div>
    
    <script>
        let currentPage = 1;
        let totalPages = <?php echo $totalPages; ?>;
        
        // Auto-load first page
        window.onload = () => loadPage(1);
        
        async function loadPage(page) {
            if (page < 1 || page > totalPages) return;
            
            currentPage = page;
            updateButtons();
            
            document.getElementById('results').innerHTML = '<p style="color: #F0B90B;">Loading...</p>';
            
            try {
                const response = await fetch(`ai_chat.php?action=get_history&page=${page}&limit=10`);
                const data = await response.json();
                
                // Show raw response
                document.getElementById('raw-response').textContent = JSON.stringify(data, null, 2);
                
                // Display results
                displayResults(data);
                
            } catch (e) {
                document.getElementById('results').innerHTML = `<p class="error">Error: ${e.message}</p>`;
            }
        }
        
        function displayResults(response) {
            const pagination = response.pagination;
            const data = response.data;
            
            let html = `
                <p class="success">✅ Fetched ${data.length} items</p>
                <p>Page ${pagination.current_page} of ${pagination.total_pages} (${pagination.total_items} total)</p>
                
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>ID</th>
                            <th>Timestamp</th>
                            <th>Sentiment</th>
                            <th>Recommendations</th>
                            <th>Preview</th>
                        </tr>
                    </thead>
                    <tbody>
            `;
            
            data.forEach((item, index) => {
                try {
                    const parsed = JSON.parse(item.message);
                    const sentiment = parsed.sentiment || 'N/A';
                    const recCount = parsed.recommendations ? parsed.recommendations.length : 0;
                    const preview = parsed.summary ? parsed.summary.substring(0, 50) + '...' : 'N/A';
                    
                    html += `
                        <tr>
                            <td>${(pagination.current_page - 1) * 10 + index + 1}</td>
                            <td>${item.id}</td>
                            <td>${item.created_at}</td>
                            <td>${sentiment}</td>
                            <td>${recCount}</td>
                            <td style="font-size: 0.85rem; color: #848e9c;">${preview}</td>
                        </tr>
                    `;
                } catch (e) {
                    html += `
                        <tr>
                            <td>${index + 1}</td>
                            <td>${item.id}</td>
                            <td>${item.created_at}</td>
                            <td colspan="3" class="error">Parse Error: ${e.message}</td>
                        </tr>
                    `;
                }
            });
            
            html += `
                    </tbody>
                </table>
            `;
            
            document.getElementById('results').innerHTML = html;
        }
        
        function updateButtons() {
            document.getElementById('page-info').textContent = `Page ${currentPage} of ${totalPages}`;
            document.getElementById('btn-prev').disabled = currentPage <= 1;
            document.getElementById('btn-next').disabled = currentPage >= totalPages;
        }
    </script>
</body>
</html>
