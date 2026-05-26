<?php
require dirname(__DIR__) . '/db.php';

$sid = $_SESSION['browser_id'];
$sql = "DELETE FROM tracker WHERE session_id=?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $sid);
if ($stmt->execute()) {
     header("Location: ../index.php");
}
