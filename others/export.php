<?php
require dirname(__DIR__) . '/db.php';

header("Content-Type: application/vnd.ms-excel");
header("Content-Disposition: attachment; filename=expense_report.xls");

echo "SrNo\tAmount\tDebit\tCredit\tDate\tRemark\tCategory\n";

$sid = $_SESSION['browser_id'];
$sql = "SELECT * FROM tracker WHERE session_id=?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $sid);
$stmt->execute();
$result = $stmt->get_result();
$srNo = 1;

while ($row = $result->fetch_assoc()) {
    echo $srNo++ . "\t" .
        $row['amt'] . "\t" .
        $row['debit'] . "\t" .
        $row['credit'] . "\t" .
        $row['date'] . "\t" .
        $row['remark'] . "\t" .
        $row['proof'] . "\n";
}
