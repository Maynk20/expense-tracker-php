<?php
require dirname(__DIR__) . '/db.php';

/**
 * Neutralize CSV formula injection (Excel/Sheets) while keeping numbers numeric.
 */
function csvSafe($value): string
{
     $str = (string) $value;
     if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str)) {
          return "'" . $str;
     }
     return $str;
}

/**
 * Validate YYYY-MM-DD date string.
 */
function isValidExportDate(?string $date): bool
{
     if (!$date || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
          return false;
     }
     $dt = DateTime::createFromFormat('Y-m-d', $date);
     return $dt && $dt->format('Y-m-d') === $date;
}

$sid = $_SESSION['browser_id'];
$allowedCategories = ['Grocery', 'Shopping', 'Food', 'Travel', 'Bills', 'Other'];

$q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
$type = isset($_GET['type']) && in_array($_GET['type'], ['credit', 'debit'], true) ? $_GET['type'] : '';
$category = isset($_GET['category']) && in_array($_GET['category'], $allowedCategories, true) ? $_GET['category'] : '';
$month = isset($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', (string) $_GET['month']) ? (string) $_GET['month'] : '';
$from = isset($_GET['from']) && isValidExportDate($_GET['from']) ? $_GET['from'] : '';
$to = isset($_GET['to']) && isValidExportDate($_GET['to']) ? $_GET['to'] : '';

$sql = "SELECT amt, credit, debit, date, remark, proof FROM tracker WHERE session_id = ?";
$types = "s";
$params = [$sid];

if ($q !== '') {
     $sql .= " AND remark LIKE ?";
     $types .= "s";
     $params[] = '%' . $q . '%';
}
if ($type === 'credit') {
     $sql .= " AND credit > 0";
} elseif ($type === 'debit') {
     $sql .= " AND debit > 0";
}
if ($category !== '') {
     $sql .= " AND proof = ?";
     $types .= "s";
     $params[] = $category;
}
if ($month !== '') {
     $sql .= " AND date LIKE ?";
     $types .= "s";
     $params[] = $month . '-%';
}
if ($from !== '') {
     $sql .= " AND date >= ?";
     $types .= "s";
     $params[] = $from;
}
if ($to !== '') {
     $sql .= " AND date <= ?";
     $types .= "s";
     $params[] = $to;
}
$sql .= " ORDER BY date DESC, id DESC";

$stmt = $conn->prepare($sql);
$filename = 'expense_report_' . date('Y-m-d') . '.csv';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

$out = fopen('php://output', 'w');
// UTF-8 BOM so Microsoft Excel renders ₹ and Unicode remarks correctly
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['SrNo', 'Date', 'Type', 'Amount', 'Credit', 'Debit', 'Category', 'Remark']);

if ($stmt) {
     $stmt->bind_param($types, ...$params);
     $stmt->execute();
     $result = $stmt->get_result();
     $srNo = 1;
     while ($row = $result->fetch_assoc()) {
          $isCredit = ((float) $row['credit']) > 0;
          fputcsv($out, [
               $srNo++,
               csvSafe($row['date']),
               $isCredit ? 'Credit' : 'Debit',
               (float) $row['amt'],
               (float) $row['credit'],
               (float) $row['debit'],
               csvSafe($row['proof'] ?? ''),
               csvSafe($row['remark'] ?? ''),
          ]);
     }
     $stmt->close();
}

fclose($out);
exit();
