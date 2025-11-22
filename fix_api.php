<!DOCTYPE html>
<html>
<head>
    <title>API Key Troubleshooter</title>
    <style>
        body { font-family: Arial; max-width: 800px; margin: 50px auto; padding: 20px; background: #0b0e11; color: #eaecef; }
        .card { background: #151a21; border: 1px solid #2b3139; border-radius: 8px; padding: 20px; margin: 20px 0; }
        .success { color: #0ECB81; }
        .error { color: #F6465D; }
        .warning { color: #F0B90B; }
        button { background: #F0B90B; color: #000; border: none; padding: 10px 20px; border-radius: 6px; cursor: pointer; font-weight: bold; }
        button:hover { opacity: 0.8; }
        pre { background: #0b0e11; padding: 15px; border-radius: 5px; overflow-x: auto; }
        h2 { color: #F0B90B; }
    </style>
</head>
<body>
    <h1>🔧 Gemini API Key Troubleshooter</h1>

    <?php
    if (!file_exists('API.txt')) {
        echo '<div class="card error"><h2>❌ API.txt Not Found</h2><p>Please create API.txt file with your Gemini API key.</p></div>';
        exit;
    }

    $apiKey = trim(file_get_contents('API.txt'));
    
    echo '<div class="card">';
    echo '<h2>📋 Current API Key</h2>';
    echo '<p><strong>Key:</strong> ' . substr($apiKey, 0, 20) . '... <span class="warning">(Length: ' . strlen($apiKey) . ')</span></p>';
    
    if (strlen($apiKey) < 30) {
        echo '<p class="error">⚠️ API Key seems too short. A valid Gemini API key should be around 39 characters.</p>';
    }
    echo '</div>';

    // Test only Gemini 2.0 Flash
    $model = 'gemini-2.0-flash';
    $name = 'Gemini 2.0 Flash';

    echo '<div class="card">';
    echo '<h2>🧪 Testing ' . $name . '</h2>';

    {
        $api_url = "https://generativelanguage.googleapis.com/v1beta/models/$model:generateContent?key=" . $apiKey;
        
        $data = [
            "contents" => [
                ["role" => "user", "parts" => [["text" => "Say 'OK' if you can read this."]]]
            ]
        ];
        
        $ch = curl_init($api_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);
        
        echo '<p><strong>' . $name . '</strong>: ';
        
        if ($curl_error) {
            echo '<span class="error">❌ Network Error: ' . $curl_error . '</span></p>';
            echo '<p style="color: var(--text-muted); margin-top: 10px;">This usually means:</p>';
            echo '<ul style="color: var(--text-muted);">';
            echo '<li>No internet connection</li>';
            echo '<li>Firewall blocking HTTPS requests</li>';
            echo '<li>DNS issues</li>';
            echo '</ul>';
        } else if ($http_code === 200) {
            echo '<span class="success">✅ MODEL IS WORKING! (HTTP ' . $http_code . ')</span></p>';
            echo '<p style="color: var(--green); margin-top: 10px;">✓ API Key is valid</p>';
            echo '<p style="color: var(--green);">✓ Model is accessible</p>';
            echo '<p style="color: var(--green);">✓ Ready to use</p>';
        } else {
            $decoded = json_decode($response, true);
            $error_msg = isset($decoded['error']['message']) ? $decoded['error']['message'] : 'Unknown error';
            echo '<span class="error">❌ HTTP ' . $http_code . ': ' . $error_msg . '</span></p>';
            
            if ($http_code === 404) {
                echo '<p style="color: var(--warning); margin-top: 10px;">⚠️ Model not found. This could mean:</p>';
                echo '<ul style="color: var(--text-muted);">';
                echo '<li>The model name is incorrect</li>';
                echo '<li>Your API key doesn\'t have access to this model</li>';
                echo '<li>The model has been deprecated by Google</li>';
                echo '</ul>';
            } else if ($http_code === 400) {
                echo '<p style="color: var(--warning); margin-top: 10px;">⚠️ Bad request. Check your API key format.</p>';
            } else if ($http_code === 403) {
                echo '<p style="color: var(--warning); margin-top: 10px;">⚠️ API Key is invalid or expired.</p>';
            }
        }
    }
    echo '</div>';

    // Get new API key instructions
    echo '<div class="card">';
    echo '<h2>🔑 How to Get a Valid API Key</h2>';
    echo '<ol>';
    echo '<li>Go to <a href="https://aistudio.google.com/app/apikey" target="_blank" style="color: #F0B90B;">Google AI Studio</a></li>';
    echo '<li>Sign in with your Google account</li>';
    echo '<li>Click "Create API Key" or "Get API Key"</li>';
    echo '<li>Copy the key (should be ~39 characters)</li>';
    echo '<li>Paste it into <code>API.txt</code> file (replace the old key)</li>';
    echo '<li>Refresh this page to test again</li>';
    echo '</ol>';
    echo '</div>';
    ?>

    <div class="card">
        <h2>🔄 Quick Actions</h2>
        <a href="index.html"><button>🏠 Back to App</button></a>
        <button onclick="location.reload()">🔄 Refresh Test</button>
    </div>

</body>
</html>
