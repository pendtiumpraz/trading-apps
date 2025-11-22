<?php
// auth.php
session_start();
header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");

$host = 'localhost';
$user = 'root';
$pass = '';
$dbname = 'saham';

$conn = new mysqli($host, $user, $pass, $dbname);
if ($conn->connect_error) { die(json_encode(["error" => "DB Connection failed"])); }

$action = isset($_GET['action']) ? $_GET['action'] : '';
$input = json_decode(file_get_contents('php://input'), true);

if ($action == 'register') {
    $username = $conn->real_escape_string($input['username']);
    $password = password_hash($input['password'], PASSWORD_DEFAULT);
    $balance = floatval($input['initial_capital']); // 10000000, etc.

    $sql = "INSERT INTO users (username, password, balance) VALUES ('$username', '$password', '$balance')";
    
    if ($conn->query($sql) === TRUE) {
        echo json_encode(["status" => "success", "message" => "Registration successful"]);
    } else {
        echo json_encode(["status" => "error", "message" => "Username already exists or error: " . $conn->error]);
    }

} elseif ($action == 'login') {
    $username = $conn->real_escape_string($input['username']);
    $password = $input['password'];

    $sql = "SELECT id, username, password, balance FROM users WHERE username = '$username'";
    $result = $conn->query($sql);

    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        if (password_verify($password, $row['password'])) {
            $_SESSION['user_id'] = $row['id'];
            $_SESSION['username'] = $row['username'];
            echo json_encode(["status" => "success", "user" => ["username" => $row['username'], "balance" => $row['balance']]]);
        } else {
            echo json_encode(["status" => "error", "message" => "Invalid password"]);
        }
    } else {
        echo json_encode(["status" => "error", "message" => "User not found"]);
    }

} elseif ($action == 'check_session') {
    if (isset($_SESSION['user_id'])) {
        // Fetch fresh balance
        $uid = $_SESSION['user_id'];
        $res = $conn->query("SELECT balance FROM users WHERE id = $uid");
        $row = $res->fetch_assoc();
        echo json_encode(["status" => "logged_in", "user" => ["username" => $_SESSION['username'], "balance" => $row['balance']]]);
    } else {
        echo json_encode(["status" => "not_logged_in"]);
    }

} elseif ($action == 'logout') {
    session_destroy();
    echo json_encode(["status" => "success"]);

} elseif ($action == 'get_portfolio') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(["error" => "Unauthorized"]); exit;
    }
    $uid = $_SESSION['user_id'];
    
    // Fetch Portfolio + Latest Market Price
    // We use a subquery to get the absolute latest price for each symbol from market_data
    $sql = "SELECT p.*, 
            (SELECT price FROM market_data m WHERE m.symbol = p.symbol ORDER BY m.scraped_at DESC LIMIT 1) as current_price
            FROM portfolio p 
            WHERE p.user_id = $uid AND p.quantity > 0";
            
    $result = $conn->query($sql);
    
    $portfolio = [];
    while($row = $result->fetch_assoc()) {
        // Clean the fetched price
        if ($row['current_price']) {
            $row['current_price'] = preg_replace('/[^0-9.]/', '', str_replace(',', '', $row['current_price']));
        } else {
            $row['current_price'] = $row['average_price']; // Fallback if no market data
        }
        $portfolio[] = $row;
    }
    echo json_encode($portfolio);

} elseif ($action == 'trade') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(["error" => "Unauthorized"]); exit;
    }
    
    $uid = $_SESSION['user_id'];
    $type = $input['type']; // 'BUY' or 'SELL'
    $symbol = $conn->real_escape_string($input['symbol']);
    $qty = intval($input['quantity']); // Quantity in lembar (should be multiple of 100)
    $price = floatval($input['price']); // Unit price per lembar
    
    // Validate quantity
    if ($qty <= 0) { 
        echo json_encode(["error" => "Invalid quantity"]); 
        exit; 
    }
    
    // Validate lot system (1 lot = 100 lembar)
    if ($qty % 100 !== 0) {
        echo json_encode(["error" => "Quantity must be in lots (100 lembar = 1 lot)"]); 
        exit; 
    }

    $total_amount = $qty * $price;
    
    // Transaction
    $conn->begin_transaction();

    try {
        // Check Balance for BUY
        if ($type == 'BUY') {
            $res = $conn->query("SELECT balance FROM users WHERE id = $uid FOR UPDATE");
            $user = $res->fetch_assoc();
            
            if ($user['balance'] < $total_amount) {
                throw new Exception("Insufficient funds");
            }
            
            // Deduct Balance
            $conn->query("UPDATE users SET balance = balance - $total_amount WHERE id = $uid");
            
            // Update Portfolio
            // Check if exists
            $check = $conn->query("SELECT quantity, average_price FROM portfolio WHERE user_id = $uid AND symbol = '$symbol'");
            if ($check->num_rows > 0) {
                $curr = $check->fetch_assoc();
                $new_qty = $curr['quantity'] + $qty;
                // Calculate new weighted average price
                $current_total_val = $curr['quantity'] * $curr['average_price'];
                $new_total_val = $current_total_val + $total_amount;
                $new_avg = $new_total_val / $new_qty;
                
                $conn->query("UPDATE portfolio SET quantity = $new_qty, average_price = $new_avg WHERE user_id = $uid AND symbol = '$symbol'");
            } else {
                $conn->query("INSERT INTO portfolio (user_id, symbol, quantity, average_price) VALUES ($uid, '$symbol', $qty, $price)");
            }
            
        } elseif ($type == 'SELL') {
            // Check Holdings
            $check = $conn->query("SELECT quantity FROM portfolio WHERE user_id = $uid AND symbol = '$symbol' FOR UPDATE");
            if ($check->num_rows == 0) throw new Exception("You do not own this stock");
            
            $curr = $check->fetch_assoc();
            if ($curr['quantity'] < $qty) throw new Exception("Insufficient quantity to sell");
            
            // Add Balance
            $conn->query("UPDATE users SET balance = balance + $total_amount WHERE id = $uid");
            
            // Update Portfolio
            $new_qty = $curr['quantity'] - $qty;
            $conn->query("UPDATE portfolio SET quantity = $new_qty WHERE user_id = $uid AND symbol = '$symbol'");
        }

        // Log Transaction
        $sql_log = "INSERT INTO transactions (user_id, symbol, type, quantity, price, total_amount) 
                    VALUES ($uid, '$symbol', '$type', $qty, $price, $total_amount)";
        $conn->query($sql_log);

        $conn->commit();
        $lot = $qty / 100;
        $action = ($type == 'BUY') ? 'Bought' : 'Sold';
        echo json_encode(["status" => "success", "message" => "$action $lot lot ($qty lembar) @ Rp" . number_format($price, 0, ',', '.')]);

    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(["status" => "error", "message" => $e->getMessage()]);
    }
}

$conn->close();
?>
