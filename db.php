<?php
if (session_status() == PHP_SESSION_NONE) {
     session_start();
}
if (!isset($_SESSION['browser_id'])) {
     $_SESSION['browser_id'] = bin2hex(random_bytes(16)); // Unique ID har browser ke liye
}

$db_server = "localhost";
$db_user = "root";
$db_pass = "";
$db_name = "expense_tracker";

//Make Connection
$conn = mysqli_connect($db_server, $db_user, $db_pass, $db_name);

//Check Conn
if (!$conn) {
     die("Failed");
}

// Automatically add 'session_id' column in database if it doesn't exist
$checkCol = mysqli_query($conn, "SHOW COLUMNS FROM tracker LIKE 'session_id'");
if (mysqli_num_rows($checkCol) == 0) {
     mysqli_query($conn, "ALTER TABLE tracker ADD COLUMN session_id VARCHAR(100) DEFAULT 'default'");
}

// ==========================================
// AUTOMATIC BROWSER & ACTIVITY TRACKING
// ==========================================

// 1. Create tracking tables automatically if they don't exist
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `browser_tracking` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `session_id` varchar(255) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `user_agent` text NOT NULL,
  `page_visited` varchar(255) NOT NULL,
  `action_type` varchar(100) NOT NULL,
  `timestamp` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
)");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `unique_sessions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `session_id` varchar(255) NOT NULL UNIQUE,
  `first_seen_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_active_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `ip_address` varchar(45) NOT NULL,
  `total_actions` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`)
)");

// 2. Gather data
$t_session = $_SESSION['browser_id'];
$t_ip = $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN';
$t_ua = $_SERVER['HTTP_USER_AGENT'] ?? 'UNKNOWN';
$t_page = $_SERVER['REQUEST_URI'] ?? 'UNKNOWN';
$t_action = 'page_view';

// Determine specific action based on request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_transaction'])) $t_action = 'add_transaction';
    elseif (isset($_POST['update_transaction'])) $t_action = 'update_transaction';
    else $t_action = 'form_submit';
} else {
    // Check if it's a delete or truncate action based on URL
    if (strpos($t_page, 'delete.php') !== false) $t_action = 'delete_transaction';
    elseif (strpos($t_page, 'truncate.php') !== false) $t_action = 'truncate_transactions';
}

// 3. Update Unique Sessions
$stmtSess = $conn->prepare("INSERT INTO unique_sessions (session_id, ip_address, total_actions) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE last_active_at=CURRENT_TIMESTAMP, total_actions=total_actions+1");
if ($stmtSess) {
    $stmtSess->bind_param("ss", $t_session, $t_ip);
    $stmtSess->execute();
}

// 4. Log the detailed action
$stmtTrack = $conn->prepare("INSERT INTO browser_tracking (session_id, ip_address, user_agent, page_visited, action_type) VALUES (?, ?, ?, ?, ?)");
if ($stmtTrack) {
    $stmtTrack->bind_param("sssss", $t_session, $t_ip, $t_ua, $t_page, $t_action);
    $stmtTrack->execute();
}
