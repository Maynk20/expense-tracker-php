<?php
require 'db.php';

// Add transaction
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_transaction'])) {
     $amt    = $_POST['amt'];
     $choice = isset($_POST['choice']) ? $_POST['choice'] : '';
     $date   = $_POST['date'];
     $remark = $_POST['remark'];
     $img    = isset($_POST['img']) ? $_POST['img'] : '';
     $credit = ($choice == 'credit') ? $amt : 0;
     $debit  = ($choice == 'debit')  ? $amt : 0;
     $sid    = $_SESSION['browser_id'];
     $stmt   = mysqli_prepare($conn, "INSERT INTO tracker (amt,credit,debit,date,remark,proof,session_id) VALUES(?,?,?,?,?,?,?)");
     if ($stmt) {
          mysqli_stmt_bind_param($stmt, "iiissss", $amt, $credit, $debit, $date, $remark, $img, $sid);
          mysqli_stmt_execute($stmt);
          header("Location: index.php");
          exit();
     }
}


// Update transaction
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_transaction'])) {
     $uid = $_POST['id'];
     $uamt = $_POST['amt'];
     $uchoice = isset($_POST['choice']) ? $_POST['choice'] : '';
     $udate = $_POST['date'];
     $uremark = $_POST['remark'];
     $uimg = isset($_POST['img']) ? $_POST['img'] : '';
     $ucredit = ($uchoice == 'credit') ? $uamt : 0;
     $udebit = ($uchoice == 'debit') ? $uamt : 0;
     $sid = $_SESSION['browser_id'];
     $stmtU = mysqli_prepare($conn, "UPDATE tracker SET amt=?,credit=?,debit=?,date=?,remark=?,proof=? WHERE id=? AND session_id=?");
     if ($stmtU) {
          mysqli_stmt_bind_param($stmtU, "iiisssis", $uamt, $ucredit, $udebit, $udate, $uremark, $uimg, $uid, $sid);
          mysqli_stmt_execute($stmtU);
          header("Location: index.php");
          exit();
     }
}

// Summary
$sid = $_SESSION['browser_id'];
$stmt = $conn->prepare("SELECT COUNT(id) AS t, SUM(credit) AS c, SUM(debit) AS d FROM tracker WHERE session_id=?");
$stmt->bind_param("s", $sid);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$ecredit = $row['c'] ?? 0;
$edebit = $row['d'] ?? 0;
$etransaction = $row['t'] ?? 0;
$total_bal = $ecredit - $edebit;

// Edit record
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$rowUpdate = null;
if ($id) {
     $se = $conn->prepare("SELECT * FROM tracker WHERE id=? AND session_id=?");
     $se->bind_param("is", $id, $sid);
     $se->execute();
     $rowUpdate = $se->get_result()->fetch_assoc();
}

$today = date('d M Y');
?>
<!DOCTYPE html>
<html lang="en">

<head>
     <meta charset="UTF-8">
     <meta name="viewport" content="width=device-width, initial-scale=1.0">
     <meta name="description" content="Track your daily income and expenses easily.">
     <title>Expense Tracker</title>
     <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='10' fill='%23111'/><text x='50%25' y='56%25' font-size='18' text-anchor='middle' dominant-baseline='middle' fill='white'>₹</text></svg>">
     <link rel="preconnect" href="https://fonts.googleapis.com">
     <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
     <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
     <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
     <link rel="stylesheet" href="assets/styles.css">
</head>

<body>

     <!-- ── Navbar ── -->
     <nav class="navbar">
          <div class="nav-inner">
               <div class="nav-left">
                    <span class="logo">₹</span>
                    <span class="logo-text">Expense Tracker</span>
               </div>
               <div class="nav-right nav-right-gap">
                    <a href="others/analysis.php" class="nav-link"><i class="bi bi-bar-chart-line"></i> <span>Analysis</span></a>
                    <span class="date-chip"><i class="bi bi-calendar3"></i> <?php echo $today; ?></span>
               </div>
          </div>
     </nav>

     <!-- ── Balance Bar ── -->
     <section class="balance-bar">
          <div class="balance-inner">
               <div class="bal-main">
                    <span class="bal-label">Balance</span>
                    <h1 class="bal-amount" id="hero-balance">₹<?php echo number_format($total_bal); ?></h1>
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
                         <form id="addForm" action="index.php" method="post">

                              <div class="field">
                                   <label class="field-label" for="amt">Amount</label>
                                   <div class="input-wrap">
                                        <span class="input-prefix">₹</span>
                                        <input type="number" id="amt" name="amt" class="input" placeholder="0" min="0">
                                   </div>
                              </div>

                              <div class="field">
                                   <label class="field-label">Type</label>
                                   <div class="seg-group">
                                        <input type="radio" id="credit" name="choice" value="credit">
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
                                        <input type="date" id="date" name="date" class="input">
                                   </div>
                                   <div class="field">
                                        <label class="field-label" for="remark">Remark</label>
                                        <input type="text" id="remark" name="remark" class="input" placeholder="e.g. Salary, UPI…">
                                   </div>
                              </div>

                              <div class="field">
                                   <label class="field-label">Category</label>
                                   <div class="chip-row">
                                        <input type="checkbox" id="grocery" name="img" value="Grocery">
                                        <label for="grocery" class="chip"><i class="bi bi-bag"></i> Grocery</label>

                                        <input type="checkbox" id="shopping" name="img" value="Shopping">
                                        <label for="shopping" class="chip"><i class="bi bi-cart3"></i> Shopping</label>

                                        <input type="checkbox" id="food" name="img" value="Food">
                                        <label for="food" class="chip"><i class="bi bi-cup-straw"></i> Food</label>

                                        <input type="checkbox" id="travel" name="img" value="Travel">
                                        <label for="travel" class="chip"><i class="bi bi-airplane"></i> Travel</label>

                                        <input type="checkbox" id="bills" name="img" value="Bills">
                                        <label for="bills" class="chip"><i class="bi bi-receipt-cutoff"></i> Bills</label>

                                        <input type="checkbox" id="other" name="img" value="Other">
                                        <label for="other" class="chip"><i class="bi bi-three-dots"></i> Other</label>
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
                         <h2 class="card-title"><i class="bi bi-clock-history"></i> Transactions</h2>
                         <div class="card-actions">
                              <a href="others/analysis.php" class="action-btn" title="Analysis"><i class="bi bi-bar-chart-line"></i> <span>Analysis</span></a>
                              <a href="others/export.php" class="action-btn" title="Export"><i class="bi bi-download"></i> <span>Export</span></a>
                              <a href="others/truncate.php" class="action-btn danger" id="truncate-btn" title="Clear All"><i class="bi bi-trash3"></i> <span>Clear</span></a>
                         </div>
                    </div>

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
                                   $stmtR = $conn->prepare("SELECT * FROM tracker WHERE session_id=? ORDER BY date DESC, id DESC");
                                   $stmtR->bind_param("s", $sid);
                                   $stmtR->execute();
                                   $res = $stmtR->get_result();
                                   $hasRows = false;
                                   $srNo = 1;
                                   while ($r = $res->fetch_assoc()):
                                        $hasRows = true;
                                        $isCredit = $r['credit'] > 0;
                                   ?>
                                        <tr>
                                             <td data-label="#"><?php echo $srNo++ ?></td>
                                             <td data-label="Amount">
                                                  <span class="amt <?php echo $isCredit ? 'amt-green' : 'amt-red'; ?>">
                                                       <?php echo $isCredit ? '+' : '−'; ?>₹<?php echo number_format($r['amt']); ?>
                                                  </span>
                                             </td>
                                             <td data-label="Type">
                                                  <span class="badge <?php echo $isCredit ? 'badge-green' : 'badge-red'; ?>">
                                                       <?php echo $isCredit ? 'Credit' : 'Debit'; ?>
                                                  </span>
                                             </td>
                                             <td data-label="Date" class="muted"><?php echo date('d M Y', strtotime($r['date'])); ?></td>
                                             <td data-label="Remark"><?php echo htmlspecialchars($r['remark']) ?: '—'; ?></td>
                                             <td data-label="Category">
                                                  <?php if ($r['proof']): ?>
                                                       <span class="cat-tag"><?php echo htmlspecialchars($r['proof']); ?></span>
                                                  <?php else: echo '<span class="muted">—</span>';
                                                  endif; ?>
                                             </td>
                                             <td class="row-actions">
                                                  <a href="index.php?id=<?php echo $r['id']; ?>" class="icon-btn btn-edit" title="Edit"><i class="bi bi-pencil"></i></a>
                                                  <a href="danger/delete.php?id=<?php echo $r['id']; ?>" class="icon-btn icon-btn-danger btn-delete" title="Delete"><i class="bi bi-trash3"></i></a>
                                             </td>
                                        </tr>
                                   <?php endwhile; ?>
                                   <?php if (!$hasRows): ?>
                                        <tr class="empty-row">
                                             <td colspan="7">
                                                  <div class="empty-state">
                                                       <i class="bi bi-inbox"></i>
                                                       <p>No transactions yet</p>
                                                       <span>Add your first transaction above</span>
                                                  </div>
                                             </td>
                                        </tr>
                                   <?php endif; ?>
                              </tbody>
                         </table>
                    </div>
               </div>

          </div>
     </main>

     <!-- Footer -->
     <?php include 'assets/footer.php'; ?>

     <!-- Edit Modal -->
     <div class="modal-overlay" id="editModal" style="display:<?php echo $id ? 'flex' : 'none'; ?>;">
          <div class="modal-box">
               <div class="modal-head">
                    <h2><i class="bi bi-pencil-square"></i> Edit Transaction</h2>
                    <button class="modal-close" id="modal-close"><i class="bi bi-x-lg"></i></button>
               </div>
               <div class="modal-body">
                    <form id="editForm" action="index.php" method="post">
                         <input type="hidden" name="id" value="<?php echo $rowUpdate['id'] ?? ''; ?>">

                         <div class="field">
                              <label class="field-label">Amount</label>
                              <div class="input-wrap">
                                   <span class="input-prefix">₹</span>
                                   <input type="number" name="amt" class="input" value="<?php echo $rowUpdate['amt'] ?? ''; ?>" placeholder="0">
                              </div>
                         </div>

                         <div class="field">
                              <label class="field-label">Type</label>
                              <div class="seg-group">
                                   <input type="radio" id="edit-credit" name="choice" value="credit">
                                   <label for="edit-credit" class="seg-btn credit-seg"><i class="bi bi-arrow-down-left"></i> Credit</label>
                                   <input type="radio" id="edit-debit" name="choice" value="debit">
                                   <label for="edit-debit" class="seg-btn debit-seg"><i class="bi bi-arrow-up-right"></i> Debit</label>
                              </div>
                         </div>

                         <div class="field-row">
                              <div class="field">
                                   <label class="field-label">Date</label>
                                   <input type="date" name="date" class="input" value="<?php echo $rowUpdate['date'] ?? ''; ?>">
                              </div>
                              <div class="field">
                                   <label class="field-label">Remark</label>
                                   <input type="text" name="remark" class="input" value="<?php echo htmlspecialchars($rowUpdate['remark'] ?? ''); ?>" placeholder="e.g. UPI…">
                              </div>
                         </div>

                         <div class="field">
                              <label class="field-label">Category</label>
                              <div class="chip-row">
                                   <input type="checkbox" id="e-grocery" name="img" value="Grocery"><label for="e-grocery" class="chip"><i class="bi bi-bag"></i> Grocery</label>
                                   <input type="checkbox" id="e-shopping" name="img" value="Shopping"><label for="e-shopping" class="chip"><i class="bi bi-cart3"></i> Shopping</label>
                                   <input type="checkbox" id="e-food" name="img" value="Food"><label for="e-food" class="chip"><i class="bi bi-cup-straw"></i> Food</label>
                                   <input type="checkbox" id="e-travel" name="img" value="Travel"><label for="e-travel" class="chip"><i class="bi bi-airplane"></i> Travel</label>
                                   <input type="checkbox" id="e-bills" name="img" value="Bills"><label for="e-bills" class="chip"><i class="bi bi-receipt-cutoff"></i> Bills</label>
                                   <input type="checkbox" id="e-other" name="img" value="Other"><label for="e-other" class="chip"><i class="bi bi-three-dots"></i> Other</label>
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
          //One time msg.
          if (sessionStorage.getItem("visited") !== "true") {
               alert("💰 Welcome to Mayank's World!\n\nThis is your personal Financial Tracker.\nYour financial records are securely protected under privacy and digital data protection standards, including secure handling practices inspired by Section 43A of the Information Technology Act, 2000 🔒\n\nTrack your expenses, manage your records, and stay financially organized with confidence 🚀");
               sessionStorage.setItem("visited", "true");
          }

          // AJAX: update stats + table + hero
          function updateDOM(html) {
               const doc = new DOMParser().parseFromString(html, 'text/html');
               ['stats-row', 'txn-body', 'hero-balance', 'hero-pills'].forEach(id => {
                    const el = doc.getElementById(id);
                    if (el && document.getElementById(id)) document.getElementById(id).innerHTML = el.innerHTML;
               });
          }

          // Form submit
          document.addEventListener('submit', async e => {
               const add = e.target.closest('#addForm');
               const edit = e.target.closest('#editForm');
               if (add) {
                    e.preventDefault();
                    const fd = new FormData(add);
                    fd.append('add_transaction', '1');
                    updateDOM(await (await fetch('index.php', {
                         method: 'POST',
                         body: fd
                    })).text());
                    add.reset();
               }
               if (edit) {
                    e.preventDefault();
                    const fd = new FormData(edit);
                    fd.append('update_transaction', '1');
                    updateDOM(await (await fetch('index.php', {
                         method: 'POST',
                         body: fd
                    })).text());
                    document.getElementById('editModal').style.display = 'none';
               }
          });

          // Click delegation
          document.addEventListener('click', async e => {
               // Delete
               const del = e.target.closest('.btn-delete');
               if (del) {
                    e.preventDefault();
                    if (confirm('Delete this transaction?')) updateDOM(await (await fetch(del.href)).text());
                    return;
               }
               // Truncate
               const trunc = e.target.closest('#truncate-btn');
               if (trunc) {
                    e.preventDefault();
                    if (confirm('Clear ALL records? This cannot be undone.')) updateDOM(await (await fetch(trunc.href)).text());
                    return;
               }
               // Open edit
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
               // Close modal
               if (e.target.closest('#modal-close') || e.target === document.getElementById('editModal')) {
                    document.getElementById('editModal').style.display = 'none';
               }
          });
     </script>

</body>

</html>