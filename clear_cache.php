<?php
session_start();

// Simulate logged in user
if (!isset($_SESSION['user_id'])) {
    $_SESSION['user_id'] = 1; // Change to your user ID if needed
}

$host = 'localhost';
$user = 'root';
$pass = '';
$dbname = 'saham';

$conn = new mysqli($host, $user, $pass, $dbname);
if ($conn->connect_error) { 
    die("Connection failed: " . $conn->connect_error); 
}

$user_id = $_SESSION['user_id'];

echo "<h2>🧹 Clearing AI Cache</h2>";

// Delete all AI chat history for this user
$result = $conn->query("DELETE FROM ai_chats WHERE user_id = $user_id");

if ($result) {
    echo "<p style='color: green;'>✅ Successfully deleted all AI chat history</p>";
    echo "<p>Deleted rows: " . $conn->affected_rows . "</p>";
} else {
    echo "<p style='color: red;'>❌ Error: " . $conn->error . "</p>";
}

$conn->close();
?>

<!DOCTYPE html>
<html>
<head>
    <title>Clear Cache</title>
    <style>
        body { font-family: Arial; max-width: 600px; margin: 50px auto; padding: 20px; background: #0b0e11; color: #eaecef; }
        button { background: #F0B90B; color: #000; border: none; padding: 10px 20px; border-radius: 6px; cursor: pointer; font-weight: bold; margin: 5px; }
        button:hover { opacity: 0.8; }
        a { color: #F0B90B; text-decoration: none; }
    </style>
</head>
<body>
    <h3>Next Steps:</h3>
    <ol>
        <li>Make sure your API key is valid (check <a href="fix_api.php">fix_api.php</a>)</li>
        <li>Go back to the app and AI will run fresh analysis</li>
    </ol>
    
    <div style="margin-top: 20px;">
        <a href="fix_api.php"><button>🔧 Test API Key</button></a>
        <a href="index.html"><button>🏠 Back to App</button></a>
        <button onclick="location.reload()">🔄 Clear Again</button>
    </div>
</body>
</html>
