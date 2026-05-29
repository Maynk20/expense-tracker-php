<?php
require 'db.php';

/**
 * Validate YYYY-MM-DD date string.
 */
function isValidTxnDate(?string $date): bool
{
     if (!$date || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
          return false;
     }
     $dt = DateTime::createFromFormat('Y-m-d', $date);
     return $dt && $dt->format('Y-m-d') === $date;
}

/**
 * Sanitize category against allowed list.
 */
function sanitizeCategory(?string $cat, array $allowed): string
{
     $val = trim((string) $cat);
     return in_array($val, $allowed, true) ? $val : '';
}

$categories = [
     'Grocery'  => 'bi-bag',
     'Shopping' => 'bi-cart3',
     'Food'     => 'bi-cup-straw',
     'Travel'   => 'bi-airplane',
     'Bills'    => 'bi-receipt-cutoff',
     'Other'    => 'bi-three-dots',
];
$allowedCategoryNames = array_keys($categories);

$sid = $_SESSION['browser_id'];
$todayIso = date('Y-m-d');
$today = date('d M Y');
$formError = '';

// Add transaction
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_transaction'])) {
     $amt    = isset($_POST['amt']) ? (int) $_POST['amt'] : 0;
     $choice = isset($_POST['choice']) ? (string) $_POST['choice'] : '';
     $date   = isset($_POST['date']) && isValidTxnDate($_POST['date']) ? $_POST['date'] : $todayIso;
     $remark = mb_substr(trim((string) ($_POST['remark'] ?? '')), 0, 200);
     $img    = sanitizeCategory($_POST['img'] ?? '', $allowedCategoryNames);

     if ($amt <= 0) {
          $formError = 'Please enter an amount greater than ₹0.';
     } elseif (!in_array($choice, ['credit', 'debit'], true)) {
          $formError = 'Please select Credit or Debit.';
     } else {
          $credit = ($choice === 'credit') ? $amt : 0;
          $debit  = ($choice === 'debit')  ? $amt : 0;
          $stmt   = mysqli_prepare($conn, "INSERT INTO tracker (amt,credit,debit,date,remark,proof,session_id) VALUES(?,?,?,?,?,?,?)");
          if ($stmt) {
               mysqli_stmt_bind_param($stmt, "iiissss", $amt, $credit, $debit, $date, $remark, $img, $sid);
               mysqli_stmt_execute($stmt);
               mysqli_stmt_close($stmt);
               header("Location: index.php");
               exit();
          }
          $formError = 'Could not save transaction. Please try again.';
     }
}

// Update transaction
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_transaction'])) {
     $uid     = isset($_POST['id']) ? (int) $_POST['id'] : 0;
     $uamt    = isset($_POST['amt']) ? (int) $_POST['amt'] : 0;
     $uchoice = isset($_POST['choice']) ? (string) $_POST['choice'] : '';
     $udate   = isset($_POST['date']) && isValidTxnDate($_POST['date']) ? $_POST['date'] : $todayIso;
     $uremark = mb_substr(trim((string) ($_POST['remark'] ?? '')), 0, 200);
     $uimg    = sanitizeCategory($_POST['img'] ?? '', $allowedCategoryNames);

     if ($uid <= 0 || $uamt <= 0) {
          $formError = 'Please enter a valid amount greater than ₹0.';
     } elseif (!in_array($uchoice, ['credit', 'debit'], true)) {
          $formError = 'Please select Credit or Debit.';
     } else {
          $ucredit = ($uchoice === 'credit') ? $uamt : 0;
          $udebit  = ($uchoice === 'debit')  ? $uamt : 0;
          $stmtU   = mysqli_prepare($conn, "UPDATE tracker SET amt=?,credit=?,debit=?,date=?,remark=?,proof=? WHERE id=? AND session_id=?");
          if ($stmtU) {
               mysqli_stmt_bind_param($stmtU, "iiisssis", $uamt, $ucredit, $udebit, $udate, $uremark, $uimg, $uid, $sid);
               mysqli_stmt_execute($stmtU);
               mysqli_stmt_close($stmtU);
               header("Location: index.php");
               exit();
          }
          $formError = 'Could not update transaction. Please try again.';
     }
}

// Overall Summary (unfiltered hero balance)
$stmt = $conn->prepare("SELECT COUNT(id) AS t, SUM(credit) AS c, SUM(debit) AS d FROM tracker WHERE session_id=?");
$stmt->bind_param("s", $sid);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();
$ecredit = (float) ($row['c'] ?? 0);
$edebit = (float) ($row['d'] ?? 0);
$etransaction = (int) ($row['t'] ?? 0);
$total_bal = $ecredit - $edebit;

// Read & sanitize list filters + pagination
$filterQ = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
$filterType = isset($_GET['type']) && in_array($_GET['type'], ['credit', 'debit'], true) ? (string) $_GET['type'] : '';
$filterCat = sanitizeCategory($_GET['category'] ?? '', $allowedCategoryNames);
$filterMonth = isset($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', (string) $_GET['month']) ? (string) $_GET['month'] : '';
$hasFilters = ($filterQ !== '' || $filterType !== '' || $filterCat !== '' || $filterMonth !== '');

$perPage = 10;
$page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;

$whereSql = "session_id = ?";
$whereTypes = "s";
$whereParams = [$sid];

if ($filterQ !== '') {
     $whereSql .= " AND remark LIKE ?";
     $whereTypes .= "s";
     $whereParams[] = '%' . $filterQ . '%';
}
if ($filterType === 'credit') {
     $whereSql .= " AND credit > 0";
} elseif ($filterType === 'debit') {
     $whereSql .= " AND debit > 0";
}
if ($filterCat !== '') {
     $whereSql .= " AND proof = ?";
     $whereTypes .= "s";
     $whereParams[] = $filterCat;
}
if ($filterMonth !== '') {
     $whereSql .= " AND date LIKE ?";
     $whereTypes .= "s";
     $whereParams[] = $filterMonth . '-%';
}

// Count matching rows
$countStmt = $conn->prepare("SELECT COUNT(id) AS cnt FROM tracker WHERE $whereSql");
$filteredTotal = 0;
if ($countStmt) {
     $countStmt->bind_param($whereTypes, ...$whereParams);
     $countStmt->execute();
     $cntRow = $countStmt->get_result()->fetch_assoc();
     $filteredTotal = (int) ($cntRow['cnt'] ?? 0);
     $countStmt->close();
}

$totalPages = max(1, (int) ceil($filteredTotal / $perPage));
if ($page > $totalPages) {
     $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

// Fetch current page rows
$listSql = "SELECT * FROM tracker WHERE $whereSql ORDER BY date DESC, id DESC LIMIT ? OFFSET ?";
$listTypes = $whereTypes . "ii";
$listParams = array_merge($whereParams, [$perPage, $offset]);
$transactions = [];
$stmtR = $conn->prepare($listSql);
if ($stmtR) {
     $stmtR->bind_param($listTypes, ...$listParams);
     $stmtR->execute();
     $res = $stmtR->get_result();
     while ($r = $res->fetch_assoc()) {
          $transactions[] = $r;
     }
     $stmtR->close();
}

// Helper for preserving filter query params in pagination & export URLs
$filterQueryArr = array_filter([
     'q'        => $filterQ,
     'type'     => $filterType,
     'category' => $filterCat,
     'month'    => $filterMonth,
], fn($v) => $v !== '');

function buildPageUrl(int $targetPage, array $baseQuery): string
{
     $params = $baseQuery;
     if ($targetPage > 1) {
          $params['page'] = $targetPage;
     }
     return 'index.php' . (!empty($params) ? '?' . http_build_query($params) : '');
}

$exportUrl = 'others/export.php' . (!empty($filterQueryArr) ? '?' . http_build_query($filterQueryArr) : '');

// Edit record
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$rowUpdate = null;
if ($id) {
     $se = $conn->prepare("SELECT * FROM tracker WHERE id=? AND session_id=?");
     $se->bind_param("is", $id, $sid);
     $se->execute();
     $rowUpdate = $se->get_result()->fetch_assoc();
     $se->close();
}
$editIsCredit = $rowUpdate && ((float) $rowUpdate['credit']) > 0;
$editIsDebit = $rowUpdate && !$editIsCredit;
$editCategory = $rowUpdate ? trim((string) ($rowUpdate['proof'] ?? '')) : '';
?>
<!DOCTYPE html>
<html lang="en">

<head>
     <meta charset="UTF-8">
     <meta name="viewport" content="width=device-width, initial-scale=1.0">
     <meta name="description" content="Track your daily income and expenses easily.">
     <title>Expense Tracker</title>
     <script>
          (function () {
               try {
                    var t = localStorage.getItem('et-theme');
                    if (t === 'dark' || (!t && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                         document.documentElement.setAttribute('data-theme', 'dark');
                    }
               } catch (e) {}
          })();
     </script>
     <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='10' fill='%23111'/><text x='50%25' y='56%25' font-size='18' text-anchor='middle' dominant-baseline='middle' fill='white'>₹</text></svg>">
     <link rel="preconnect" href="https://fonts.googleapis.com">
     <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
     <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
     <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
     <link rel="stylesheet" href="assets/styles.css?v=<?php echo filemtime(__DIR__ . '/assets/styles.css'); ?>">
</head>

<body>

     <!-- ── Navbar ── -->
     <nav class="navbar">
          <div class="nav-inner">
               <div class="nav-left">
                    <span class="logo">₹</span>
                    <span class="logo-text">Expense Tracker</span>
               </div>
               <div class="nav-right">
                    <a href="others/analysis.php" class="nav-chip"><i class="bi bi-bar-chart-line"></i><span>Analysis</span></a>
                    <span class="date-chip"><i class="bi bi-calendar3"></i><?php echo $today; ?></span>
                    <button type="button" class="theme-toggle" id="themeToggle" aria-label="Toggle dark mode" title="Toggle dark mode">
                         <i class="bi bi-moon-stars"></i>
                    </button>
               </div>
          </div>
     </nav>

     <!-- ── Balance Bar ── -->
     <section class="balance-bar">
          <div class="balance-inner">
               <div class="bal-main">
                    <span class="bal-label">Balance</span>
                    <h1 class="bal-amount" id="hero-balance"><?php echo $total_bal < 0 ? '−' : ''; ?>₹<?php echo number_format(abs($total_bal)); ?></h1>
               </div>
               <div class="bal-chips" id="hero-pills">
                    <div class="bal-chip">
                         <span class="dot dot-green"></span>
                         <span class="chip-text">Income</span>
                         <strong>₹<?php echo number_format($ecredit); ?></strong>
                    </div>
                    <div class="bal-chip">
                         <span class="dot dot-red"></span>
                         <span class="chip-text">Expense</span>
                         <strong>₹<?php echo number_format($edebit); ?></strong>
                    </div>
                    <div class="bal-chip">
                         <span class="dot dot-blue"></span>
                         <span class="chip-text">Records</span>
                         <strong><?php echo $etransaction; ?></strong>
                    </div>
               </div>
          </div>
     </section>

     <!-- Hidden stats-row for AJAX compatibility -->
     <div id="stats-row" style="display:none;">
          <span>₹<?php echo number_format($total_bal); ?></span>
          <span>₹<?php echo number_format($ecredit); ?></span>
          <span>₹<?php echo number_format($edebit); ?></span>
          <span><?php echo $etransaction; ?></span>
     </div>

     <!-- ── Main Content ── -->
     <main class="page">
          <div class="page-grid">

               <!-- Add Transaction Form -->
               <div class="card" id="add-section">
                    <div class="card-head">
                         <h2 class="card-title"><i class="bi bi-plus-circle"></i> New Transaction</h2>
                    </div>
                    <div class="card-body">
                         <div id="form-error" class="form-alert" style="display:<?php echo $formError !== '' ? 'flex' : 'none'; ?>;">
                              <i class="bi bi-exclamation-circle"></i>
                              <span><?php echo htmlspecialchars($formError, ENT_QUOTES, 'UTF-8'); ?></span>
                         </div>
                         <form id="addForm" action="index.php" method="post">

                              <div class="field">
                                   <label class="field-label" for="amt">Amount</label>
                                   <div class="input-wrap">
                                        <span class="input-prefix">₹</span>
                                        <input type="number" id="amt" name="amt" class="input" placeholder="0" min="1" step="1" required>
                                   </div>
                              </div>

                              <div class="field">
                                   <label class="field-label">Type</label>
                                   <div class="seg-group">
                                        <input type="radio" id="credit" name="choice" value="credit" required>
                                        <label for="credit" class="seg-btn credit-seg">
                                             <i class="bi bi-arrow-down-left"></i> Credit
                                        </label>
                                        <input type="radio" id="debit" name="choice" value="debit">
                                        <label for="debit" class="seg-btn debit-seg">
                                             <i class="bi bi-arrow-up-right"></i> Debit
                                        </label>
                                   </div>
                              </div>

                              <div class="field-row">
                                   <div class="field">
                                        <label class="field-label" for="date">Date</label>
                                        <input type="date" id="date" name="date" class="input" value="<?php echo $todayIso; ?>" required>
                                   </div>
                                   <div class="field">
                                        <label class="field-label" for="remark">Remark</label>
                                        <input type="text" id="remark" name="remark" class="input" maxlength="200" placeholder="e.g. Salary, UPI…">
                                   </div>
                              </div>

                              <div class="field">
                                   <label class="field-label">Category <span class="label-opt">(optional)</span></label>
                                   <div class="chip-row">
                                        <?php foreach ($categories as $catName => $iconClass):
                                             $cid = 'cat-' . strtolower($catName);
                                        ?>
                                             <input type="radio" id="<?php echo $cid; ?>" name="img" value="<?php echo $catName; ?>" class="cat-radio">
                                             <label for="<?php echo $cid; ?>" class="chip"><i class="bi <?php echo $iconClass; ?>"></i> <?php echo $catName; ?></label>
                                        <?php endforeach; ?>
                                   </div>
                              </div>

                              <button type="submit" name="add_transaction" class="btn-primary">
                                   Add Transaction <i class="bi bi-arrow-right"></i>
                              </button>
                         </form>
                    </div>
               </div>

               <!-- Transactions Table -->
               <div class="card" id="txn-section">
                    <div class="card-head">
                         <h2 class="card-title"><i class="bi bi-clock-history"></i> Transactions <span class="count-pill" id="txn-count"><?php echo $filteredTotal; ?></span></h2>
                         <div class="card-actions">
                              <a href="<?php echo htmlspecialchars($exportUrl, ENT_QUOTES, 'UTF-8'); ?>" class="action-btn" id="export-btn" title="Export CSV"><i class="bi bi-download"></i> <span>CSV</span></a>
                              <a href="others/truncate.php" class="action-btn danger" id="truncate-btn" title="Clear All"><i class="bi bi-trash3"></i> <span>Clear</span></a>
                         </div>
                    </div>

                    <!-- Search & Filters -->
                    <form method="get" action="index.php" class="txn-filters" id="filterForm">
                         <div class="search-wrap">
                              <i class="bi bi-search"></i>
                              <input type="search" name="q" id="filter-q" class="filter-input" placeholder="Search remark…" value="<?php echo htmlspecialchars($filterQ, ENT_QUOTES, 'UTF-8'); ?>" autocomplete="off">
                         </div>
                         <select name="type" id="filter-type" class="filter-select" aria-label="Filter by type">
                              <option value="">All Types</option>
                              <option value="credit" <?php echo $filterType === 'credit' ? 'selected' : ''; ?>>Credit</option>
                              <option value="debit" <?php echo $filterType === 'debit' ? 'selected' : ''; ?>>Debit</option>
                         </select>
                         <select name="category" id="filter-cat" class="filter-select" aria-label="Filter by category">
                              <option value="">All Categories</option>
                              <?php foreach ($allowedCategoryNames as $cName): ?>
                                   <option value="<?php echo $cName; ?>" <?php echo $filterCat === $cName ? 'selected' : ''; ?>><?php echo $cName; ?></option>
                              <?php endforeach; ?>
                         </select>
                         <input type="month" name="month" id="filter-month" class="filter-select filter-month" value="<?php echo htmlspecialchars($filterMonth, ENT_QUOTES, 'UTF-8'); ?>" aria-label="Filter by month">
                         <?php if ($hasFilters): ?>
                              <a href="index.php" class="filter-reset" id="filter-reset" title="Clear filters"><i class="bi bi-x-lg"></i></a>
                         <?php else: ?>
                              <a href="index.php" class="filter-reset" id="filter-reset" title="Clear filters" style="display:none;"><i class="bi bi-x-lg"></i></a>
                         <?php endif; ?>
                    </form>

                    <div class="table-wrap">
                         <table>
                              <thead>
                                   <tr>
                                        <th>#</th>
                                        <th>Amount</th>
                                        <th>Type</th>
                                        <th>Date</th>
                                        <th>Remark</th>
                                        <th>Category</th>
                                        <th></th>
                                   </tr>
                              </thead>
                              <tbody id="txn-body">
                                   <?php
                                   $srNo = $offset + 1;
                                   foreach ($transactions as $r):
                                        $isCredit = ((float) $r['credit']) > 0;
                                   ?>
                                        <tr>
                                             <td data-label="#"><?php echo $srNo++; ?></td>
                                             <td data-label="Amount">
                                                  <span class="amt <?php echo $isCredit ? 'amt-green' : 'amt-red'; ?>">
                                                       <?php echo $isCredit ? '+' : '−'; ?>₹<?php echo number_format((float) $r['amt']); ?>
                                                  </span>
                                             </td>
                                             <td data-label="Type">
                                                  <span class="badge <?php echo $isCredit ? 'badge-green' : 'badge-red'; ?>">
                                                       <?php echo $isCredit ? 'Credit' : 'Debit'; ?>
                                                  </span>
                                             </td>
                                             <td data-label="Date" class="muted"><?php echo date('d M Y', strtotime($r['date'])); ?></td>
                                             <td data-label="Remark"><?php echo htmlspecialchars($r['remark'], ENT_QUOTES, 'UTF-8') ?: '—'; ?></td>
                                             <td data-label="Category">
                                                  <?php if (!empty($r['proof'])): ?>
                                                       <span class="cat-tag"><?php echo htmlspecialchars($r['proof'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                  <?php else: ?>
                                                       <span class="muted">—</span>
                                                  <?php endif; ?>
                                             </td>
                                             <td class="row-actions">
                                                  <a href="index.php?id=<?php echo (int) $r['id']; ?>" class="icon-btn btn-edit" title="Edit"><i class="bi bi-pencil"></i></a>
                                                  <a href="danger/delete.php?id=<?php echo (int) $r['id']; ?>" class="icon-btn icon-btn-danger btn-delete" title="Delete"><i class="bi bi-trash3"></i></a>
                                             </td>
                                        </tr>
                                   <?php endforeach; ?>
                                   <?php if (empty($transactions)): ?>
                                        <tr class="empty-row">
                                             <td colspan="7">
                                                  <div class="empty-state">
                                                       <i class="bi <?php echo $hasFilters ? 'bi-search' : 'bi-inbox'; ?>"></i>
                                                       <p><?php echo $hasFilters ? 'No matching transactions' : 'No transactions yet'; ?></p>
                                                       <span><?php echo $hasFilters ? 'Try clearing or changing your filters' : 'Add your first transaction above'; ?></span>
                                                  </div>
                                             </td>
                                        </tr>
                                   <?php endif; ?>
                              </tbody>
                         </table>
                    </div>

                    <!-- Pagination -->
                    <div id="txn-pagination">
                         <?php if ($totalPages > 1):
                              $startItem = $filteredTotal > 0 ? $offset + 1 : 0;
                              $endItem = min($filteredTotal, $offset + count($transactions));
                              $pStart = max(1, $page - 2);
                              $pEnd = min($totalPages, $page + 2);
                         ?>
                              <div class="pager-bar">
                                   <span class="pager-info">Showing <?php echo $startItem; ?>–<?php echo $endItem; ?> of <?php echo $filteredTotal; ?></span>
                                   <div class="pager-links">
                                        <?php if ($page > 1): ?>
                                             <a href="<?php echo htmlspecialchars(buildPageUrl($page - 1, $filterQueryArr), ENT_QUOTES, 'UTF-8'); ?>" class="pager-btn" aria-label="Previous page"><i class="bi bi-chevron-left"></i></a>
                                        <?php else: ?>
                                             <span class="pager-btn is-disabled"><i class="bi bi-chevron-left"></i></span>
                                        <?php endif; ?>

                                        <?php for ($p = $pStart; $p <= $pEnd; $p++): ?>
                                             <a href="<?php echo htmlspecialchars(buildPageUrl($p, $filterQueryArr), ENT_QUOTES, 'UTF-8'); ?>" class="pager-btn <?php echo $p === $page ? 'is-active' : ''; ?>"><?php echo $p; ?></a>
                                        <?php endfor; ?>

                                        <?php if ($page < $totalPages): ?>
                                             <a href="<?php echo htmlspecialchars(buildPageUrl($page + 1, $filterQueryArr), ENT_QUOTES, 'UTF-8'); ?>" class="pager-btn" aria-label="Next page"><i class="bi bi-chevron-right"></i></a>
                                        <?php else: ?>
                                             <span class="pager-btn is-disabled"><i class="bi bi-chevron-right"></i></span>
                                        <?php endif; ?>
                                   </div>
                              </div>
                         <?php endif; ?>
                    </div>
               </div>

          </div>
     </main>

     <!-- Footer -->
     <?php include 'assets/footer.php'; ?>

     <!-- Dismissible Privacy Toast (replaces blocking alert) -->
     <div class="privacy-toast" id="privacyToast" role="status" aria-live="polite" style="display:none;">
          <span class="toast-ico"><i class="bi bi-shield-check"></i></span>
          <div class="toast-body">
               <strong>Welcome to Expense Tracker</strong>
               <p>Your records stay private to your browser session and are handled securely.</p>
          </div>
          <button type="button" class="toast-close" id="toastClose" aria-label="Dismiss notice"><i class="bi bi-x-lg"></i></button>
     </div>

     <!-- Edit Modal -->
     <div class="modal-overlay" id="editModal" style="display:<?php echo $rowUpdate ? 'flex' : 'none'; ?>;">
          <div class="modal-box">
               <div class="modal-head">
                    <h2><i class="bi bi-pencil-square"></i> Edit Transaction</h2>
                    <button class="modal-close" id="modal-close" type="button" aria-label="Close"><i class="bi bi-x-lg"></i></button>
               </div>
               <div class="modal-body">
                    <form id="editForm" action="index.php" method="post">
                         <input type="hidden" name="id" value="<?php echo (int) ($rowUpdate['id'] ?? 0); ?>">

                         <div class="field">
                              <label class="field-label" for="edit-amt">Amount</label>
                              <div class="input-wrap">
                                   <span class="input-prefix">₹</span>
                                   <input type="number" id="edit-amt" name="amt" class="input" value="<?php echo htmlspecialchars((string) ($rowUpdate['amt'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="0" min="1" step="1" required>
                              </div>
                         </div>

                         <div class="field">
                              <label class="field-label">Type</label>
                              <div class="seg-group">
                                   <input type="radio" id="edit-credit" name="choice" value="credit" <?php echo $editIsCredit ? 'checked' : ''; ?> required>
                                   <label for="edit-credit" class="seg-btn credit-seg"><i class="bi bi-arrow-down-left"></i> Credit</label>
                                   <input type="radio" id="edit-debit" name="choice" value="debit" <?php echo $editIsDebit ? 'checked' : ''; ?>>
                                   <label for="edit-debit" class="seg-btn debit-seg"><i class="bi bi-arrow-up-right"></i> Debit</label>
                              </div>
                         </div>

                         <div class="field-row">
                              <div class="field">
                                   <label class="field-label" for="edit-date">Date</label>
                                   <input type="date" id="edit-date" name="date" class="input" value="<?php echo htmlspecialchars((string) ($rowUpdate['date'] ?? $todayIso), ENT_QUOTES, 'UTF-8'); ?>" required>
                              </div>
                              <div class="field">
                                   <label class="field-label" for="edit-remark">Remark</label>
                                   <input type="text" id="edit-remark" name="remark" class="input" maxlength="200" value="<?php echo htmlspecialchars((string) ($rowUpdate['remark'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g. UPI…">
                              </div>
                         </div>

                         <div class="field">
                              <label class="field-label">Category <span class="label-opt">(optional)</span></label>
                              <div class="chip-row">
                                   <?php foreach ($categories as $catName => $iconClass):
                                        $ecid = 'e-' . strtolower($catName);
                                   ?>
                                        <input type="radio" id="<?php echo $ecid; ?>" name="img" value="<?php echo $catName; ?>" class="cat-radio" <?php echo $editCategory === $catName ? 'checked' : ''; ?>>
                                        <label for="<?php echo $ecid; ?>" class="chip"><i class="bi <?php echo $iconClass; ?>"></i> <?php echo $catName; ?></label>
                                   <?php endforeach; ?>
                              </div>
                         </div>

                         <button type="submit" name="update_transaction" class="btn-primary">
                              Save Changes <i class="bi bi-check-lg"></i>
                         </button>
                    </form>
               </div>
          </div>
     </div>

     <script>
          // Theme toggle (persisted in localStorage)
          function syncThemeIcon() {
               const btn = document.getElementById('themeToggle');
               if (!btn) return;
               const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
               btn.innerHTML = isDark ? '<i class="bi bi-sun"></i>' : '<i class="bi bi-moon-stars"></i>';
               btn.title = isDark ? 'Switch to light mode' : 'Switch to dark mode';
          }
          syncThemeIcon();
          document.getElementById('themeToggle')?.addEventListener('click', () => {
               const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
               if (isDark) {
                    document.documentElement.removeAttribute('data-theme');
                    try { localStorage.setItem('et-theme', 'light'); } catch (e) {}
               } else {
                    document.documentElement.setAttribute('data-theme', 'dark');
                    try { localStorage.setItem('et-theme', 'dark'); } catch (e) {}
               }
               syncThemeIcon();
          });

          // Dismissible welcome toast (replaces blocking alert)
          const toast = document.getElementById('privacyToast');
          if (toast && sessionStorage.getItem('visited') !== 'true') {
               toast.style.display = 'flex';
               const hideToast = () => {
                    toast.style.display = 'none';
                    sessionStorage.setItem('visited', 'true');
               };
               document.getElementById('toastClose')?.addEventListener('click', hideToast);
               setTimeout(hideToast, 7000);
          }

          // Allow unchecking selected category radio by clicking it again
          document.addEventListener('mousedown', e => {
               const label = e.target.closest('.chip-row label.chip');
               if (!label) return;
               const radio = document.getElementById(label.getAttribute('for'));
               if (radio && radio.classList.contains('cat-radio')) {
                    radio.dataset.wasChecked = radio.checked ? '1' : '0';
               }
          });
          document.addEventListener('click', e => {
               const label = e.target.closest('.chip-row label.chip');
               if (!label) return;
               const radio = document.getElementById(label.getAttribute('for'));
               if (radio && radio.classList.contains('cat-radio') && radio.dataset.wasChecked === '1') {
                    setTimeout(() => { radio.checked = false; }, 0);
               }
          });

          // Helpers for AJAX partial updates preserving filters
          function currentFilterURL(pageOverride) {
               const form = document.getElementById('filterForm');
               const params = new URLSearchParams();
               if (form) {
                    ['q', 'type', 'category', 'month'].forEach(k => {
                         const el = form.elements[k];
                         if (el && el.value.trim() !== '') params.set(k, el.value.trim());
                    });
               }
               if (pageOverride && pageOverride > 1) params.set('page', pageOverride);
               const qs = params.toString();
               return 'index.php' + (qs ? '?' + qs : '');
          }

          function syncFilterUI() {
               const form = document.getElementById('filterForm');
               const resetBtn = document.getElementById('filter-reset');
               const exportBtn = document.getElementById('export-btn');
               if (!form) return;
               const params = new URLSearchParams();
               ['q', 'type', 'category', 'month'].forEach(k => {
                    const el = form.elements[k];
                    if (el && el.value.trim() !== '') params.set(k, el.value.trim());
               });
               const qs = params.toString();
               if (resetBtn) resetBtn.style.display = qs ? 'inline-flex' : 'none';
               if (exportBtn) exportBtn.href = 'others/export.php' + (qs ? '?' + qs : '');
          }

          function updateDOM(html) {
               const doc = new DOMParser().parseFromString(html, 'text/html');
               ['stats-row', 'txn-body', 'hero-balance', 'hero-pills', 'txn-pagination', 'txn-count'].forEach(id => {
                    const srcEl = doc.getElementById(id);
                    const dstEl = document.getElementById(id);
                    if (srcEl && dstEl) dstEl.innerHTML = srcEl.innerHTML;
               });
               const errSrc = doc.getElementById('form-error');
               const errDst = document.getElementById('form-error');
               if (errSrc && errDst) {
                    errDst.innerHTML = errSrc.innerHTML;
                    errDst.style.display = errSrc.style.display;
               }
          }

          async function refreshList(url) {
               const html = await (await fetch(url)).text();
               updateDOM(html);
               syncFilterUI();
               if (window.history && window.history.replaceState) {
                    window.history.replaceState(null, '', url);
               }
          }

          // Live search & filters
          let searchTimer = null;
          document.getElementById('filter-q')?.addEventListener('input', () => {
               clearTimeout(searchTimer);
               searchTimer = setTimeout(() => refreshList(currentFilterURL(1)), 250);
          });
          ['filter-type', 'filter-cat', 'filter-month'].forEach(id => {
               document.getElementById(id)?.addEventListener('change', () => refreshList(currentFilterURL(1)));
          });
          document.getElementById('filter-reset')?.addEventListener('click', e => {
               e.preventDefault();
               document.getElementById('filterForm')?.reset();
               ['filter-q', 'filter-type', 'filter-cat', 'filter-month'].forEach(id => {
                    const el = document.getElementById(id);
                    if (el) el.value = '';
               });
               refreshList('index.php');
          });
          document.getElementById('filterForm')?.addEventListener('submit', e => {
               e.preventDefault();
               refreshList(currentFilterURL(1));
          });

          // Add / Edit form submits
          document.addEventListener('submit', async e => {
               const add = e.target.closest('#addForm');
               const edit = e.target.closest('#editForm');
               if (add) {
                    e.preventDefault();
                    const fd = new FormData(add);
                    fd.append('add_transaction', '1');
                    const res = await fetch('index.php', { method: 'POST', body: fd });
                    const html = await res.text();
                    const doc = new DOMParser().parseFromString(html, 'text/html');
                    const errEl = doc.getElementById('form-error');
                    if (errEl && errEl.style.display !== 'none') {
                         updateDOM(html);
                         return;
                    }
                    const dateVal = add.querySelector('#date')?.value || '<?php echo $todayIso; ?>';
                    add.reset();
                    const dateInput = add.querySelector('#date');
                    if (dateInput) dateInput.value = dateVal;
                    await refreshList(currentFilterURL(1));
               }
               if (edit) {
                    e.preventDefault();
                    const fd = new FormData(edit);
                    fd.append('update_transaction', '1');
                    const html = await (await fetch('index.php', { method: 'POST', body: fd })).text();
                    updateDOM(html);
                    const doc = new DOMParser().parseFromString(html, 'text/html');
                    const errEl = doc.getElementById('form-error');
                    if (!errEl || errEl.style.display === 'none') {
                         document.getElementById('editModal').style.display = 'none';
                         await refreshList(currentFilterURL());
                    }
               }
          });

          // Click delegation
          document.addEventListener('click', async e => {
               const pageLink = e.target.closest('.pager-links a.pager-btn');
               if (pageLink) {
                    e.preventDefault();
                    await refreshList(pageLink.getAttribute('href'));
                    return;
               }
               const del = e.target.closest('.btn-delete');
               if (del) {
                    e.preventDefault();
                    if (confirm('Delete this transaction?')) {
                         await fetch(del.href);
                         await refreshList(currentFilterURL());
                    }
                    return;
               }
               const trunc = e.target.closest('#truncate-btn');
               if (trunc) {
                    e.preventDefault();
                    if (confirm('Clear ALL records? This cannot be undone.')) {
                         await fetch(trunc.href);
                         await refreshList('index.php');
                    }
                    return;
               }
               const editBtn = e.target.closest('.btn-edit');
               if (editBtn) {
                    e.preventDefault();
                    const html = await (await fetch(editBtn.href)).text();
                    const doc = new DOMParser().parseFromString(html, 'text/html');
                    const nm = doc.getElementById('editModal');
                    if (nm) {
                         document.getElementById('editModal').innerHTML = nm.innerHTML;
                         document.getElementById('editModal').style.display = 'flex';
                    }
                    return;
               }
               if (e.target.closest('#modal-close') || e.target === document.getElementById('editModal')) {
                    document.getElementById('editModal').style.display = 'none';
               }
          });
     </script>

</body>

</html>
