<?php
require dirname(__DIR__) . '/db.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

$sid = $_SESSION['browser_id'];
$sql = "DELETE FROM tracker WHERE id = ? AND session_id = ?";
$stmt = $conn->prepare($sql);
if ($stmt && $stmt->bind_param("is", $id, $sid) && $stmt->execute()) {
     header("Location: ../index.php");
}
