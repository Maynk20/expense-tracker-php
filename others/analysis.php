<?php
require dirname(__DIR__) . '/db.php';

/**
 * Format rupee amounts concisely for chart axis ticks (e.g. 1.5k, 2.3L).
 */
function formatShortINR(float $value): string
{
     $abs = abs($value);
     $sign = $value < 0 ? '−' : '';
     if ($abs >= 10000000) {
          return $sign . '₹' . rtrim(rtrim(number_format($abs / 10000000, 1), '0'), '.') . 'Cr';
     }
     if ($abs >= 100000) {
          return $sign . '₹' . rtrim(rtrim(number_format($abs / 100000, 1), '0'), '.') . 'L';
     }
     if ($abs >= 1000) {
          return $sign . '₹' . rtrim(rtrim(number_format($abs / 1000, 1), '0'), '.') . 'k';
     }
     return $sign . '₹' . number_format($abs, 0);
}

/**
 * Escape text safely for HTML and SVG contexts.
 */
function e(string $text): string
{
     return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

/**
 * Validate YYYY-MM-DD date string.
 */
function isValidDate(?string $date): bool
{
     if (!$date || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
          return false;
     }
     $dt = DateTime::createFromFormat('Y-m-d', $date);
     return $dt && $dt->format('Y-m-d') === $date;
}

$sid = $_SESSION['browser_id'];
$todayObj = new DateTime('today');
$today = $todayObj->format('d M Y');

// Read & sanitize filter inputs
$allowedRanges = ['all', '7d', '30d', '90d', 'month', 'year', 'custom'];
$range = isset($_GET['range']) && in_array($_GET['range'], $allowedRanges, true) ? $_GET['range'] : 'all';
$fromDate = isset($_GET['from']) && isValidDate($_GET['from']) ? $_GET['from'] : '';
$toDate = isset($_GET['to']) && isValidDate($_GET['to']) ? $_GET['to'] : '';

$periodLabel = 'All Time';
if ($range === '7d') {
     $fromDate = (clone $todayObj)->modify('-6 days')->format('Y-m-d');
     $toDate = $todayObj->format('Y-m-d');
     $periodLabel = 'Last 7 Days';
} elseif ($range === '30d') {
     $fromDate = (clone $todayObj)->modify('-29 days')->format('Y-m-d');
     $toDate = $todayObj->format('Y-m-d');
     $periodLabel = 'Last 30 Days';
} elseif ($range === '90d') {
     $fromDate = (clone $todayObj)->modify('-89 days')->format('Y-m-d');
     $toDate = $todayObj->format('Y-m-d');
     $periodLabel = 'Last 90 Days';
} elseif ($range === 'month') {
     $fromDate = $todayObj->format('Y-m-01');
     $toDate = $todayObj->format('Y-m-d');
     $periodLabel = $todayObj->format('F Y');
} elseif ($range === 'year') {
     $fromDate = $todayObj->format('Y-01-01');
     $toDate = $todayObj->format('Y-m-d');
     $periodLabel = 'Year ' . $todayObj->format('Y');
} elseif ($range === 'custom') {
     if ($fromDate && $toDate && $fromDate > $toDate) {
          $tmp = $fromDate;
          $fromDate = $toDate;
          $toDate = $tmp;
     }
     if ($fromDate && $toDate) {
          $periodLabel = date('d M Y', strtotime($fromDate)) . ' – ' . date('d M Y', strtotime($toDate));
     } elseif ($fromDate) {
          $periodLabel = 'From ' . date('d M Y', strtotime($fromDate));
     } elseif ($toDate) {
          $periodLabel = 'Up to ' . date('d M Y', strtotime($toDate));
     } else {
          $range = 'all';
     }
} else {
     $fromDate = '';
     $toDate = '';
}

// Fetch filtered transactions for current session
$sql = "SELECT id, amt, credit, debit, date, remark, proof FROM tracker WHERE session_id = ?";
$types = "s";
$params = [$sid];

if ($fromDate !== '') {
     $sql .= " AND date >= ?";
     $types .= "s";
     $params[] = $fromDate;
}
if ($toDate !== '') {
     $sql .= " AND date <= ?";
     $types .= "s";
     $params[] = $toDate;
}
$sql .= " ORDER BY date ASC, id ASC";

$stmt = $conn->prepare($sql);
$rows = [];
if ($stmt) {
     $stmt->bind_param($types, ...$params);
     $stmt->execute();
     $result = $stmt->get_result();
     while ($r = $result->fetch_assoc()) {
          $rows[] = $r;
     }
     $stmt->close();
}

// ==========================================
// AGGREGATE ANALYTICS (PURE PHP)
// ==========================================
$totalCount = count($rows);
$totalCredit = 0.0;
$totalDebit = 0.0;
$creditCount = 0;
$debitCount = 0;
$largestCredit = null;
$largestDebit = null;

$monthly = [];      // 'Y-m' => ['label' => ..., 'credit' => ..., 'debit' => ...]
$daily = [];        // 'Y-m-d' => ['credit' => ..., 'debit' => ..., 'net' => ...]
$categories = [];   // 'Category' => ['total' => ..., 'count' => ...]
$incomeCats = [];   // 'Category' => ['total' => ..., 'count' => ...]
$weekdayDebit = [
     1 => ['label' => 'Mon', 'total' => 0.0, 'count' => 0],
     2 => ['label' => 'Tue', 'total' => 0.0, 'count' => 0],
     3 => ['label' => 'Wed', 'total' => 0.0, 'count' => 0],
     4 => ['label' => 'Thu', 'total' => 0.0, 'count' => 0],
     5 => ['label' => 'Fri', 'total' => 0.0, 'count' => 0],
     6 => ['label' => 'Sat', 'total' => 0.0, 'count' => 0],
     7 => ['label' => 'Sun', 'total' => 0.0, 'count' => 0],
];
$expensesOnly = [];

foreach ($rows as $r) {
     $amt = (float) $r['amt'];
     $creditVal = (float) $r['credit'];
     $debitVal = (float) $r['debit'];
     $isCredit = $creditVal > 0;
     $txnAmt = $isCredit ? ($creditVal > 0 ? $creditVal : $amt) : ($debitVal > 0 ? $debitVal : $amt);
     $dateKey = isValidDate($r['date']) ? $r['date'] : $todayObj->format('Y-m-d');
     $ts = strtotime($dateKey);
     $monthKey = date('Y-m', $ts);
     $monthLabel = date('M y', $ts);
     $cat = trim((string) ($r['proof'] ?? ''));
     if ($cat === '') {
          $cat = 'Uncategorized';
     }

     if (!isset($monthly[$monthKey])) {
          $monthly[$monthKey] = ['label' => $monthLabel, 'credit' => 0.0, 'debit' => 0.0];
     }
     if (!isset($daily[$dateKey])) {
          $daily[$dateKey] = ['credit' => 0.0, 'debit' => 0.0, 'net' => 0.0];
     }

     if ($isCredit) {
          $totalCredit += $txnAmt;
          $creditCount++;
          $monthly[$monthKey]['credit'] += $txnAmt;
          $daily[$dateKey]['credit'] += $txnAmt;
          $daily[$dateKey]['net'] += $txnAmt;
          if (!isset($incomeCats[$cat])) {
               $incomeCats[$cat] = ['total' => 0.0, 'count' => 0];
          }
          $incomeCats[$cat]['total'] += $txnAmt;
          $incomeCats[$cat]['count']++;
          if ($largestCredit === null || $txnAmt > $largestCredit['amount']) {
               $largestCredit = [
                    'amount' => $txnAmt,
                    'date' => date('d M Y', $ts),
                    'remark' => trim((string) ($r['remark'] ?? '')) ?: '—',
                    'category' => $cat,
               ];
          }
     } else {
          $totalDebit += $txnAmt;
          $debitCount++;
          $monthly[$monthKey]['debit'] += $txnAmt;
          $daily[$dateKey]['debit'] += $txnAmt;
          $daily[$dateKey]['net'] -= $txnAmt;
          if (!isset($categories[$cat])) {
               $categories[$cat] = ['total' => 0.0, 'count' => 0];
          }
          $categories[$cat]['total'] += $txnAmt;
          $categories[$cat]['count']++;

          $dow = (int) date('N', $ts); // 1 (Mon) to 7 (Sun)
          $weekdayDebit[$dow]['total'] += $txnAmt;
          $weekdayDebit[$dow]['count']++;

          $expensesOnly[] = [
               'amount' => $txnAmt,
               'date' => date('d M Y', $ts),
               'remark' => trim((string) ($r['remark'] ?? '')) ?: '—',
               'category' => $cat,
          ];
          if ($largestDebit === null || $txnAmt > $largestDebit['amount']) {
               $largestDebit = [
                    'amount' => $txnAmt,
                    'date' => date('d M Y', $ts),
                    'remark' => trim((string) ($r['remark'] ?? '')) ?: '—',
                    'category' => $cat,
               ];
          }
     }
}

ksort($monthly);
ksort($daily);

// Keep last 12 months for readable grouped bar chart
$monthlyChart = count($monthly) > 12 ? array_slice($monthly, -12, 12, true) : $monthly;

// Sort categories highest to lowest
uasort($categories, fn($a, $b) => $b['total'] <=> $a['total']);
uasort($incomeCats, fn($a, $b) => $b['total'] <=> $a['total']);

// Top 5 expenses
usort($expensesOnly, fn($a, $b) => $b['amount'] <=> $a['amount']);
$topExpenses = array_slice($expensesOnly, 0, 5);

// Basic stats
$netBalance = $totalCredit - $totalDebit;
$savingsRate = $totalCredit > 0 ? (($totalCredit - $totalDebit) / $totalCredit) * 100 : null;
$expenseRatio = $totalCredit > 0 ? ($totalDebit / $totalCredit) * 100 : null;
$avgTxn = $totalCount > 0 ? ($totalCredit + $totalDebit) / $totalCount : 0.0;
$avgExpense = $debitCount > 0 ? $totalDebit / $debitCount : 0.0;
$avgIncome = $creditCount > 0 ? $totalCredit / $creditCount : 0.0;
$activeDays = count($daily);

// Span days for average daily spend
$spanDays = 1;
if ($totalCount > 0) {
     $dates = array_keys($daily);
     $startDt = new DateTime($fromDate !== '' ? $fromDate : $dates[0]);
     $endDt = new DateTime($toDate !== '' ? $toDate : $dates[count($dates) - 1]);
     $spanDays = max(1, ((int) $startDt->diff($endDt)->days) + 1);
}
$avgDailySpend = $totalDebit / $spanDays;

// Top category & peak weekday
$topCategory = null;
if (!empty($categories)) {
     $topCatName = array_key_first($categories);
     $topCategory = [
          'name' => $topCatName,
          'total' => $categories[$topCatName]['total'],
          'count' => $categories[$topCatName]['count'],
          'share' => $totalDebit > 0 ? ($categories[$topCatName]['total'] / $totalDebit) * 100 : 0.0,
     ];
}

$peakWeekday = null;
foreach ($weekdayDebit as $wd) {
     if ($wd['total'] > 0 && ($peakWeekday === null || $wd['total'] > $peakWeekday['total'])) {
          $peakWeekday = $wd;
     }
}

// Cumulative running balance points for line graph
$running = 0.0;
$balancePoints = [];
foreach ($daily as $dKey => $dVal) {
     $running += $dVal['net'];
     $balancePoints[] = [
          'date' => date('d M', strtotime($dKey)),
          'full_date' => date('d M Y', strtotime($dKey)),
          'net' => $dVal['net'],
          'credit' => $dVal['credit'],
          'debit' => $dVal['debit'],
          'balance' => $running,
     ];
}
// Limit trend points to last 60 days if huge
if (count($balancePoints) > 60) {
     $balancePoints = array_slice($balancePoints, -60);
}

// Palette for donut / category bars (clean minimal tones)
$catColors = [
     '#111111',
     '#2563eb',
     '#16a34a',
     '#d97706',
     '#dc2626',
     '#7c3aed',
     '#0891b2',
     '#64748b',
];

// Insights (Pure PHP)
$insights = [];
if ($totalCount > 0) {
     if ($savingsRate !== null) {
          if ($savingsRate >= 30) {
               $insights[] = ['icon' => 'bi-graph-up-arrow', 'tone' => 'green', 'text' => 'Strong savings rate of <strong>' . number_format($savingsRate, 1) . '%</strong> in this period.'];
          } elseif ($savingsRate >= 0) {
               $insights[] = ['icon' => 'bi-check2-circle', 'tone' => 'blue', 'text' => 'Positive cashflow with a <strong>' . number_format($savingsRate, 1) . '%</strong> savings rate.'];
          } else {
               $insights[] = ['icon' => 'bi-exclamation-triangle', 'tone' => 'red', 'text' => 'Expenses exceeded income by <strong>₹' . number_format(abs($netBalance)) . '</strong> (' . number_format(abs($savingsRate), 1) . '% deficit).'];
          }
     } elseif ($totalDebit > 0) {
          $insights[] = ['icon' => 'bi-info-circle', 'tone' => 'red', 'text' => 'No income recorded in this period — total spend is <strong>₹' . number_format($totalDebit) . '</strong>.'];
     }

     if ($topCategory !== null) {
          $insights[] = ['icon' => 'bi-pie-chart', 'tone' => 'blue', 'text' => 'Top expense category is <strong>' . e($topCategory['name']) . '</strong> at <strong>₹' . number_format($topCategory['total']) . '</strong> (' . number_format($topCategory['share'], 1) . '% of expenses).'];
     }

     if ($peakWeekday !== null) {
          $insights[] = ['icon' => 'bi-calendar-event', 'tone' => 'neutral', 'text' => 'Highest spending happens on <strong>' . e($peakWeekday['label']) . '</strong> (₹' . number_format($peakWeekday['total']) . ' across ' . $peakWeekday['count'] . ' txn' . ($peakWeekday['count'] === 1 ? '' : 's') . ').'];
     }

     $insights[] = ['icon' => 'bi-clock-history', 'tone' => 'neutral', 'text' => 'Average daily spend is <strong>₹' . number_format($avgDailySpend) . '</strong> over <strong>' . $spanDays . '</strong> day' . ($spanDays === 1 ? '' : 's') . ' (' . $activeDays . ' active).'];
}

$basePath = '../';
$exportParams = array_filter(['from' => $fromDate, 'to' => $toDate], fn($v) => $v !== '');
$analysisExportUrl = 'export.php' . (!empty($exportParams) ? '?' . http_build_query($exportParams) : '');
?>
<!DOCTYPE html>
<html lang="en">

<head>
     <meta charset="UTF-8">
     <meta name="viewport" content="width=device-width, initial-scale=1.0">
     <meta name="description" content="Expense Tracker analytics with charts, category breakdown, and cashflow insights.">
     <title>Analysis - Expense Tracker</title>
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
     <link rel="stylesheet" href="../assets/analysis.css?v=<?php echo filemtime(dirname(__DIR__) . '/assets/analysis.css'); ?>">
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
                    <a href="../index.php" class="nav-chip"><i class="bi bi-arrow-left"></i><span>Tracker</span></a>
                    <span class="date-chip"><i class="bi bi-calendar3"></i><?php echo e($today); ?></span>
                    <button type="button" class="theme-toggle" id="themeToggle" aria-label="Toggle dark mode" title="Toggle dark mode">
                         <i class="bi bi-moon-stars"></i>
                    </button>
               </div>
          </div>
     </nav>

     <!-- ── Analysis Header Bar ── -->
     <section class="balance-bar">
          <div class="balance-inner">
               <div class="bal-main">
                    <div class="bal-label-row">
                         <span class="bal-label">Net Balance</span>
                         <span class="period-tag"><?php echo e($periodLabel); ?></span>
                    </div>
                    <h1 class="bal-amount <?php echo $netBalance < 0 ? 'amt-red' : ''; ?>">
                         <?php echo $netBalance < 0 ? '−' : ''; ?>₹<?php echo number_format(abs($netBalance)); ?>
                    </h1>
               </div>
               <div class="bal-chips">
                    <div class="bal-chip">
                         <span class="dot dot-green"></span>
                         <span class="chip-text">Income</span>
                         <strong>₹<?php echo number_format($totalCredit); ?></strong>
                    </div>
                    <div class="bal-chip">
                         <span class="dot dot-red"></span>
                         <span class="chip-text">Expense</span>
                         <strong>₹<?php echo number_format($totalDebit); ?></strong>
                    </div>
                    <div class="bal-chip">
                         <span class="dot dot-blue"></span>
                         <span class="chip-text">Records</span>
                         <strong><?php echo $totalCount; ?></strong>
                    </div>
               </div>
          </div>
          <?php if (($totalCredit + $totalDebit) > 0):
               $flowTotal = $totalCredit + $totalDebit;
               $inShare = ($totalCredit / $flowTotal) * 100;
               $outShare = ($totalDebit / $flowTotal) * 100;
          ?>
               <div class="ratio-strip">
                    <div class="ratio-labels">
                         <span>Cashflow Split · <strong><?php echo number_format($inShare, 1); ?>%</strong> In</span>
                         <span><strong><?php echo number_format($outShare, 1); ?>%</strong> Out</span>
                    </div>
                    <div class="ratio-track">
                         <?php if ($inShare > 0): ?>
                              <div class="ratio-seg-in" style="width: <?php echo round($inShare, 2); ?>%;"></div>
                         <?php endif; ?>
                         <?php if ($outShare > 0): ?>
                              <div class="ratio-seg-out" style="width: <?php echo round($outShare, 2); ?>%;"></div>
                         <?php endif; ?>
                    </div>
               </div>
          <?php endif; ?>
     </section>

     <!-- ── Main Content ── -->
     <main class="page">

          <!-- Filter Bar -->
          <div class="card filter-card">
               <div class="filter-bar">
                    <div class="filter-pills">
                         <?php
                         $presetLabels = [
                              'all' => 'All',
                              '7d' => '7D',
                              '30d' => '30D',
                              '90d' => '90D',
                              'month' => 'Month',
                              'year' => 'Year',
                         ];
                         foreach ($presetLabels as $key => $label):
                         ?>
                              <a href="analysis.php?range=<?php echo e($key); ?>" class="filter-pill <?php echo $range === $key ? 'is-active' : ''; ?>"><?php echo e($label); ?></a>
                         <?php endforeach; ?>
                    </div>
                    <form method="get" action="analysis.php" class="custom-date-form">
                         <input type="hidden" name="range" value="custom">
                         <div class="date-range-pair">
                              <input type="date" name="from" class="input-date-sm" value="<?php echo e($fromDate); ?>" aria-label="From date">
                              <span class="date-sep">to</span>
                              <input type="date" name="to" class="input-date-sm" value="<?php echo e($toDate); ?>" aria-label="To date">
                         </div>
                         <button type="submit" class="btn-filter-apply"><i class="bi bi-funnel"></i> Apply</button>
                         <a href="<?php echo e($analysisExportUrl); ?>" class="action-btn btn-filter-export" title="Export CSV"><i class="bi bi-download"></i> <span>CSV</span></a>
                         <button type="button" class="action-btn btn-filter-export" onclick="window.print()" title="Print / Save PDF"><i class="bi bi-printer"></i> <span>Print</span></button>
                    </form>
               </div>
          </div>

          <?php if ($totalCount === 0): ?>
               <div class="card">
                    <div class="empty-state analysis-empty">
                         <i class="bi bi-bar-chart-line"></i>
                         <p>No transactions found for <?php echo e($periodLabel); ?></p>
                         <span>Add income or expenses in the tracker to unlock graphs, bar charts, and insights.</span>
                         <a href="../index.php" class="btn-primary btn-inline">Go to Tracker <i class="bi bi-arrow-right"></i></a>
                    </div>
               </div>
          <?php else: ?>

               <!-- Basic Analysis KPI Grid -->
               <section class="kpi-grid">
                    <div class="kpi-card">
                         <div class="kpi-top">
                              <span class="kpi-label">Savings Rate</span>
                              <span class="kpi-icon <?php echo $savingsRate === null ? '' : ($savingsRate >= 0 ? 'green' : 'red'); ?>"><i class="bi bi-piggy-bank"></i></span>
                         </div>
                         <strong class="kpi-value <?php echo $savingsRate === null ? '' : ($savingsRate >= 0 ? 'amt-green' : 'amt-red'); ?>">
                              <?php echo $savingsRate !== null ? number_format($savingsRate, 1) . '%' : 'N/A'; ?>
                         </strong>
                         <span class="kpi-sub">
                              <?php echo $expenseRatio !== null ? number_format($expenseRatio, 1) . '% of income spent' : 'Add income to compute'; ?>
                         </span>
                    </div>

                    <div class="kpi-card">
                         <div class="kpi-top">
                              <span class="kpi-label">Avg Daily Spend</span>
                              <span class="kpi-icon blue"><i class="bi bi-calendar-day"></i></span>
                         </div>
                         <strong class="kpi-value">₹<?php echo number_format($avgDailySpend); ?></strong>
                         <span class="kpi-sub">Over <?php echo $spanDays; ?> day<?php echo $spanDays === 1 ? '' : 's'; ?> (<?php echo $activeDays; ?> active)</span>
                    </div>

                    <div class="kpi-card">
                         <div class="kpi-top">
                              <span class="kpi-label">Avg Transaction</span>
                              <span class="kpi-icon"><i class="bi bi-receipt"></i></span>
                         </div>
                         <strong class="kpi-value">₹<?php echo number_format($avgTxn); ?></strong>
                         <span class="kpi-sub">In ₹<?php echo number_format($avgIncome); ?> · Out ₹<?php echo number_format($avgExpense); ?></span>
                    </div>

                    <div class="kpi-card">
                         <div class="kpi-top">
                              <span class="kpi-label">Largest Income</span>
                              <span class="kpi-icon green"><i class="bi bi-arrow-down-left"></i></span>
                         </div>
                         <strong class="kpi-value amt-green">
                              <?php echo $largestCredit ? '₹' . number_format($largestCredit['amount']) : '—'; ?>
                         </strong>
                         <span class="kpi-sub">
                              <?php echo $largestCredit ? e($largestCredit['date'] . ' · ' . $largestCredit['remark']) : 'No credits'; ?>
                         </span>
                    </div>

                    <div class="kpi-card">
                         <div class="kpi-top">
                              <span class="kpi-label">Largest Expense</span>
                              <span class="kpi-icon red"><i class="bi bi-arrow-up-right"></i></span>
                         </div>
                         <strong class="kpi-value amt-red">
                              <?php echo $largestDebit ? '₹' . number_format($largestDebit['amount']) : '—'; ?>
                         </strong>
                         <span class="kpi-sub">
                              <?php echo $largestDebit ? e($largestDebit['date'] . ' · ' . $largestDebit['remark']) : 'No debits'; ?>
                         </span>
                    </div>

                    <div class="kpi-card">
                         <div class="kpi-top">
                              <span class="kpi-label">Top Category</span>
                              <span class="kpi-icon"><i class="bi bi-tag"></i></span>
                         </div>
                         <strong class="kpi-value">
                              <?php echo $topCategory ? e($topCategory['name']) : '—'; ?>
                         </strong>
                         <span class="kpi-sub">
                              <?php echo $topCategory ? '₹' . number_format($topCategory['total']) . ' (' . number_format($topCategory['share'], 1) . '%)' : 'No expenses'; ?>
                         </span>
                    </div>
               </section>

               <!-- Insights Strip -->
               <?php if (!empty($insights)): ?>
                    <div class="card insights-card">
                         <div class="card-head">
                              <h2 class="card-title"><i class="bi bi-lightbulb"></i> Key Insights</h2>
                              <span class="analysis-badge">Auto Summary</span>
                         </div>
                         <div class="insights-grid">
                              <?php foreach ($insights as $ins): ?>
                                   <div class="insight-item insight-<?php echo e($ins['tone']); ?>">
                                        <span class="insight-ico"><i class="bi <?php echo e($ins['icon']); ?>"></i></span>
                                        <p><?php echo $ins['text']; ?></p>
                                   </div>
                              <?php endforeach; ?>
                         </div>
                    </div>
               <?php endif; ?>

               <!-- Charts Row 1: Monthly Bar Chart + Balance Line Graph -->
               <div class="charts-grid">

                    <!-- Monthly Income vs Expense Grouped Bar Chart (Pure PHP SVG) -->
                    <div class="card chart-card">
                         <div class="card-head">
                              <h2 class="card-title"><i class="bi bi-bar-chart-fill"></i> Monthly Income vs Expense</h2>
                              <div class="chart-legend">
                                   <span><i class="legend-dot dot-green"></i> Income</span>
                                   <span><i class="legend-dot dot-red"></i> Expense</span>
                              </div>
                         </div>
                         <div class="chart-wrap">
                              <?php
                              $svgW = 640;
                              $svgH = 265;
                              $padL = 56;
                              $padR = 16;
                              $padT = 26;
                              $padB = 38;
                              $plotW = $svgW - $padL - $padR;
                              $plotH = $svgH - $padT - $padB;

                              $maxMonthly = 1.0;
                              foreach ($monthlyChart as $m) {
                                   $maxMonthly = max($maxMonthly, $m['credit'], $m['debit']);
                              }
                              $yMax = $maxMonthly * 1.22;
                              $steps = 4;
                              $mCount = max(1, count($monthlyChart));
                              $slotW = $plotW / $mCount;
                              $barW = min(34, max(8, ($slotW * 0.62) / 2));
                              $barGap = min(8, max(3, $barW * 0.24));
                              $showMonthlyLabels = $mCount <= 6;
                              ?>
                              <svg viewBox="0 0 <?php echo $svgW; ?> <?php echo $svgH; ?>" class="chart-svg" role="img" aria-label="Monthly Income vs Expense Bar Chart">
                                   <?php for ($i = 0; $i <= $steps; $i++):
                                        $val = ($yMax / $steps) * $i;
                                        $y = $padT + $plotH - ($val / $yMax) * $plotH;
                                   ?>
                                        <line x1="<?php echo $padL; ?>" y1="<?php echo round($y, 1); ?>" x2="<?php echo $svgW - $padR; ?>" y2="<?php echo round($y, 1); ?>" stroke="<?php echo $i === 0 ? '#e5e5e2' : '#f0f0ed'; ?>" stroke-width="1" <?php echo $i === 0 ? '' : 'stroke-dasharray="3 3"'; ?> />
                                        <text x="<?php echo $padL - 8; ?>" y="<?php echo round($y + 4, 1); ?>" text-anchor="end" fill="#888888" font-size="11"><?php echo e(formatShortINR($val)); ?></text>
                                   <?php endfor; ?>

                                   <?php
                                   $idx = 0;
                                   foreach ($monthlyChart as $mKey => $m):
                                        $centerX = $padL + ($idx + 0.5) * $slotW;
                                        $groupW = ($barW * 2) + $barGap;
                                        $xCredit = $centerX - ($groupW / 2);
                                        $xDebit = $xCredit + $barW + $barGap;

                                        $hCredit = ($m['credit'] / $yMax) * $plotH;
                                        $yCredit = $padT + $plotH - $hCredit;
                                        $hDebit = ($m['debit'] / $yMax) * $plotH;
                                        $yDebit = $padT + $plotH - $hDebit;
                                   ?>
                                        <rect x="<?php echo round($xCredit, 1); ?>" y="<?php echo round($yCredit, 1); ?>" width="<?php echo round($barW, 1); ?>" height="<?php echo max(0, round($hCredit, 1)); ?>" rx="4" fill="#16a34a" class="svg-bar">
                                             <title><?php echo e($m['label'] . ' · Income: ₹' . number_format($m['credit'])); ?></title>
                                        </rect>
                                        <?php if ($showMonthlyLabels && $m['credit'] > 0): ?>
                                             <text x="<?php echo round($xCredit + ($barW / 2), 1); ?>" y="<?php echo round($yCredit - 6, 1); ?>" text-anchor="middle" fill="#166534" font-size="10" font-weight="600"><?php echo e(formatShortINR($m['credit'])); ?></text>
                                        <?php endif; ?>
                                        <rect x="<?php echo round($xDebit, 1); ?>" y="<?php echo round($yDebit, 1); ?>" width="<?php echo round($barW, 1); ?>" height="<?php echo max(0, round($hDebit, 1)); ?>" rx="4" fill="#dc2626" class="svg-bar">
                                             <title><?php echo e($m['label'] . ' · Expense: ₹' . number_format($m['debit'])); ?></title>
                                        </rect>
                                        <?php if ($showMonthlyLabels && $m['debit'] > 0): ?>
                                             <text x="<?php echo round($xDebit + ($barW / 2), 1); ?>" y="<?php echo round($yDebit - 6, 1); ?>" text-anchor="middle" fill="#991b1b" font-size="10" font-weight="600"><?php echo e(formatShortINR($m['debit'])); ?></text>
                                        <?php endif; ?>
                                        <text x="<?php echo round($centerX, 1); ?>" y="<?php echo $svgH - 14; ?>" text-anchor="middle" fill="#555555" font-size="11" font-weight="500"><?php echo e($m['label']); ?></text>
                                   <?php
                                        $idx++;
                                   endforeach;
                                   ?>
                              </svg>
                         </div>
                    </div>

                    <!-- Cumulative Balance Trend Line Graph (Pure PHP SVG) -->
                    <div class="card chart-card">
                         <div class="card-head">
                              <h2 class="card-title"><i class="bi bi-graph-up"></i> Net Balance Trend</h2>
                              <span class="muted analysis-badge"><?php echo count($balancePoints); ?> day<?php echo count($balancePoints) === 1 ? '' : 's'; ?></span>
                         </div>
                         <div class="chart-wrap">
                              <?php
                              $lw = 640;
                              $lh = 265;
                              $lpL = 56;
                              $lpR = 22;
                              $lpT = 26;
                              $lpB = 38;
                              $lPlotW = $lw - $lpL - $lpR;
                              $lPlotH = $lh - $lpT - $lpB;

                              $balValues = array_column($balancePoints, 'balance');
                              $minBal = min(0.0, ...$balValues);
                              $maxBal = max(0.0, ...$balValues);
                              if ($maxBal == $minBal) {
                                   $maxBal = $minBal + 100.0;
                              }
                              $padRange = ($maxBal - $minBal) * 0.14;
                              $yMinL = $minBal < 0 ? $minBal - $padRange : 0.0;
                              $yMaxL = $maxBal + $padRange;
                              $ySpanL = max(1.0, $yMaxL - $yMinL);

                              $pCount = count($balancePoints);
                              $coords = [];
                              foreach ($balancePoints as $i => $pt) {
                                   $x = $pCount > 1 ? $lpL + ($i / ($pCount - 1)) * $lPlotW : $lpL + ($lPlotW / 2);
                                   $y = $lpT + $lPlotH - (($pt['balance'] - $yMinL) / $ySpanL) * $lPlotH;
                                   $coords[] = ['x' => round($x, 1), 'y' => round($y, 1), 'pt' => $pt];
                              }
                              $polyPoints = implode(' ', array_map(fn($c) => $c['x'] . ',' . $c['y'], $coords));
                              $zeroY = $lpT + $lPlotH - ((0 - $yMinL) / $ySpanL) * $lPlotH;
                              $firstX = $coords[0]['x'];
                              $lastX = $coords[count($coords) - 1]['x'];
                              $areaPath = 'M ' . $firstX . ',' . round($zeroY, 1) . ' ' . implode(' ', array_map(fn($c) => 'L ' . $c['x'] . ',' . $c['y'], $coords)) . ' L ' . $lastX . ',' . round($zeroY, 1) . ' Z';
                              $lineColor = $netBalance >= 0 ? '#2563eb' : '#dc2626';
                              $gradId = 'trendGrad';
                              $labelStep = max(1, (int) ceil($pCount / 6));
                              ?>
                              <svg viewBox="0 0 <?php echo $lw; ?> <?php echo $lh; ?>" class="chart-svg" role="img" aria-label="Net Balance Trend Graph">
                                   <defs>
                                        <linearGradient id="<?php echo $gradId; ?>" x1="0" y1="0" x2="0" y2="1">
                                             <stop offset="0%" stop-color="<?php echo $lineColor; ?>" stop-opacity="0.18" />
                                             <stop offset="100%" stop-color="<?php echo $lineColor; ?>" stop-opacity="0.01" />
                                        </linearGradient>
                                   </defs>

                                   <?php for ($i = 0; $i <= 4; $i++):
                                        $val = $yMinL + ($ySpanL / 4) * $i;
                                        $y = $lpT + $lPlotH - (($val - $yMinL) / $ySpanL) * $lPlotH;
                                   ?>
                                        <line x1="<?php echo $lpL; ?>" y1="<?php echo round($y, 1); ?>" x2="<?php echo $lw - $lpR; ?>" y2="<?php echo round($y, 1); ?>" stroke="<?php echo $i === 0 ? '#e5e5e2' : '#f0f0ed'; ?>" stroke-width="1" <?php echo $i === 0 ? '' : 'stroke-dasharray="3 3"'; ?> />
                                        <text x="<?php echo $lpL - 8; ?>" y="<?php echo round($y + 4, 1); ?>" text-anchor="end" fill="#888888" font-size="11"><?php echo e(formatShortINR($val)); ?></text>
                                   <?php endfor; ?>

                                   <?php if ($yMinL < 0 && $yMaxL > 0): ?>
                                        <line x1="<?php echo $lpL; ?>" y1="<?php echo round($zeroY, 1); ?>" x2="<?php echo $lw - $lpR; ?>" y2="<?php echo round($zeroY, 1); ?>" stroke="#bbbbbb" stroke-width="1" stroke-dasharray="4 4" />
                                   <?php endif; ?>

                                   <?php if ($pCount > 1): ?>
                                        <path d="<?php echo $areaPath; ?>" fill="url(#<?php echo $gradId; ?>)" />
                                        <polyline points="<?php echo $polyPoints; ?>" fill="none" stroke="<?php echo $lineColor; ?>" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" />
                                   <?php else: ?>
                                        <line x1="<?php echo $lpL; ?>" y1="<?php echo $coords[0]['y']; ?>" x2="<?php echo $lw - $lpR; ?>" y2="<?php echo $coords[0]['y']; ?>" stroke="<?php echo $lineColor; ?>" stroke-width="1.5" stroke-dasharray="5 5" opacity="0.5" />
                                   <?php endif; ?>

                                   <?php foreach ($coords as $i => $c): ?>
                                        <circle cx="<?php echo $c['x']; ?>" cy="<?php echo $c['y']; ?>" r="4" fill="#ffffff" stroke="<?php echo $lineColor; ?>" stroke-width="2" class="svg-dot">
                                             <title><?php echo e($c['pt']['full_date'] . ' · Balance: ₹' . number_format($c['pt']['balance']) . ' (In ₹' . number_format($c['pt']['credit']) . ', Out ₹' . number_format($c['pt']['debit']) . ')'); ?></title>
                                        </circle>
                                        <?php if ($pCount === 1): ?>
                                             <text x="<?php echo $c['x']; ?>" y="<?php echo round($c['y'] - 10, 1); ?>" text-anchor="middle" fill="<?php echo $lineColor; ?>" font-size="11" font-weight="600"><?php echo e(formatShortINR($c['pt']['balance'])); ?></text>
                                        <?php endif; ?>
                                        <?php
                                        $showTick = ($i === 0) || ($i === $pCount - 1) || ($i % $labelStep === 0 && ($pCount - 1 - $i) >= max(1, (int) floor($labelStep * 0.6)));
                                        if ($showTick):
                                        ?>
                                             <text x="<?php echo $c['x']; ?>" y="<?php echo $lh - 14; ?>" text-anchor="middle" fill="#555555" font-size="10.5" font-weight="500"><?php echo e($c['pt']['date']); ?></text>
                                        <?php endif; ?>
                                   <?php endforeach; ?>
                              </svg>
                         </div>
                    </div>

               </div>

               <!-- Charts Row 2: Category Donut + Weekday Bar Chart -->
               <div class="charts-grid">

                    <!-- Expense Breakdown by Category (Pure PHP SVG Donut + Bars) -->
                    <div class="card chart-card">
                         <div class="card-head">
                              <h2 class="card-title"><i class="bi bi-pie-chart-fill"></i> Expense by Category</h2>
                              <span class="muted analysis-badge"><?php echo count($categories); ?> categor<?php echo count($categories) === 1 ? 'y' : 'ies'; ?></span>
                         </div>
                         <?php if (empty($categories)): ?>
                              <div class="empty-state chart-empty">
                                   <i class="bi bi-pie-chart"></i>
                                   <p>No debit expenses in this period</p>
                              </div>
                         <?php else: ?>
                              <div class="donut-layout">
                                   <?php
                                   $radius = 64;
                                   $circumference = 2 * M_PI * $radius;
                                   $offset = 0.0;
                                   $colorIdx = 0;
                                   $catCount = count($categories);
                                   ?>
                                   <svg viewBox="0 0 180 180" class="donut-svg" role="img" aria-label="Category Expense Donut Chart">
                                        <circle cx="90" cy="90" r="<?php echo $radius; ?>" fill="none" stroke="#f0f0ed" stroke-width="22" />
                                        <?php foreach ($categories as $catName => $catData):
                                             $fraction = $totalDebit > 0 ? ($catData['total'] / $totalDebit) : 0;
                                             $rawDash = $fraction * $circumference;
                                             $gap = $catCount > 1 ? 2.0 : 0.0;
                                             $dash = max(0.0, $rawDash - $gap);
                                             $color = $catColors[$colorIdx % count($catColors)];
                                             $colorIdx++;
                                        ?>
                                             <circle cx="90" cy="90" r="<?php echo $radius; ?>" fill="none" stroke="<?php echo $color; ?>" stroke-width="22" stroke-dasharray="<?php echo round($dash, 2) . ' ' . round($circumference, 2); ?>" stroke-dashoffset="<?php echo round(-$offset, 2); ?>" transform="rotate(-90 90 90)">
                                                  <title><?php echo e($catName . ': ₹' . number_format($catData['total']) . ' (' . number_format($fraction * 100, 1) . '%)'); ?></title>
                                             </circle>
                                        <?php
                                             $offset += $rawDash;
                                        endforeach;
                                        ?>
                                        <text x="90" y="84" text-anchor="middle" fill="#888888" font-size="10.5" font-weight="600" letter-spacing="0.04em">TOTAL OUT</text>
                                        <text x="90" y="106" text-anchor="middle" fill="#111111" font-size="16" font-weight="700"><?php echo e(formatShortINR($totalDebit)); ?></text>
                                   </svg>

                                   <div class="cat-breakdown">
                                        <?php
                                        $colorIdx = 0;
                                        foreach ($categories as $catName => $catData):
                                             $pct = $totalDebit > 0 ? ($catData['total'] / $totalDebit) * 100 : 0;
                                             $color = $catColors[$colorIdx % count($catColors)];
                                             $colorIdx++;
                                        ?>
                                             <div class="cat-bar-row">
                                                  <div class="cat-bar-head">
                                                       <span class="cat-bar-label">
                                                            <i class="legend-dot" style="background: <?php echo $color; ?>;"></i>
                                                            <strong><?php echo e($catName); ?></strong>
                                                            <span class="muted">· <?php echo $catData['count']; ?></span>
                                                       </span>
                                                       <span class="cat-bar-val">₹<?php echo number_format($catData['total']); ?><span class="cat-pct"><?php echo number_format($pct, 1); ?>%</span></span>
                                                  </div>
                                                  <div class="progress-track">
                                                       <div class="progress-fill" style="width: <?php echo round(max(1.5, $pct), 1); ?>%; background: <?php echo $color; ?>;"></div>
                                                  </div>
                                             </div>
                                        <?php endforeach; ?>
                                   </div>
                              </div>
                         <?php endif; ?>
                    </div>

                    <!-- Spending by Day of Week Bar Chart (Pure PHP SVG) -->
                    <div class="card chart-card">
                         <div class="card-head">
                              <h2 class="card-title"><i class="bi bi-calendar-week"></i> Spending by Weekday</h2>
                              <span class="muted analysis-badge">
                                   <?php echo $peakWeekday ? 'Peak: ' . e($peakWeekday['label']) : 'No expenses'; ?>
                              </span>
                         </div>
                         <div class="chart-wrap">
                              <?php
                              $ww = 640;
                              $wh = 250;
                              $wpL = 58;
                              $wpR = 16;
                              $wpT = 24;
                              $wpB = 38;
                              $wPlotW = $ww - $wpL - $wpR;
                              $wPlotH = $wh - $wpT - $wpB;

                              $maxWd = 1.0;
                              foreach ($weekdayDebit as $wd) {
                                   $maxWd = max($maxWd, $wd['total']);
                              }
                              $wYMax = $maxWd * 1.18;
                              $wSlotW = $wPlotW / 7;
                              $wBarW = min(44, $wSlotW * 0.56);
                              ?>
                              <svg viewBox="0 0 <?php echo $ww; ?> <?php echo $wh; ?>" class="chart-svg" role="img" aria-label="Weekday Spending Bar Chart">
                                   <?php for ($i = 0; $i <= 4; $i++):
                                        $val = ($wYMax / 4) * $i;
                                        $y = $wpT + $wPlotH - ($val / $wYMax) * $wPlotH;
                                   ?>
                                        <line x1="<?php echo $wpL; ?>" y1="<?php echo round($y, 1); ?>" x2="<?php echo $ww - $wpR; ?>" y2="<?php echo round($y, 1); ?>" stroke="<?php echo $i === 0 ? '#e5e5e2' : '#f0f0ed'; ?>" stroke-width="1" <?php echo $i === 0 ? '' : 'stroke-dasharray="3 3"'; ?> />
                                        <text x="<?php echo $wpL - 8; ?>" y="<?php echo round($y + 4, 1); ?>" text-anchor="end" fill="#888888" font-size="11"><?php echo e(formatShortINR($val)); ?></text>
                                   <?php endfor; ?>

                                   <?php
                                   $wIdx = 0;
                                   foreach ($weekdayDebit as $wd):
                                        $cx = $wpL + ($wIdx + 0.5) * $wSlotW;
                                        $bx = $cx - ($wBarW / 2);
                                        $bh = ($wd['total'] / $wYMax) * $wPlotH;
                                        $by = $wpT + $wPlotH - $bh;
                                        $isPeak = $peakWeekday !== null && $wd['label'] === $peakWeekday['label'];
                                        $fill = $isPeak ? '#111111' : '#e2e2dd';
                                   ?>
                                        <rect x="<?php echo round($bx, 1); ?>" y="<?php echo round($by, 1); ?>" width="<?php echo round($wBarW, 1); ?>" height="<?php echo max(0, round($bh, 1)); ?>" rx="5" fill="<?php echo $fill; ?>" class="svg-bar">
                                             <title><?php echo e($wd['label'] . ': ₹' . number_format($wd['total']) . ' (' . $wd['count'] . ' txn' . ($wd['count'] === 1 ? '' : 's') . ')'); ?></title>
                                        </rect>
                                        <?php if ($wd['total'] > 0): ?>
                                             <text x="<?php echo round($cx, 1); ?>" y="<?php echo round($by - 6, 1); ?>" text-anchor="middle" fill="<?php echo $isPeak ? '#111111' : '#666666'; ?>" font-size="10.5" font-weight="600"><?php echo e(formatShortINR($wd['total'])); ?></text>
                                        <?php endif; ?>
                                        <text x="<?php echo round($cx, 1); ?>" y="<?php echo $wh - 14; ?>" text-anchor="middle" fill="<?php echo $isPeak ? '#111111' : '#666666'; ?>" font-size="11.5" font-weight="<?php echo $isPeak ? '700' : '500'; ?>"><?php echo e($wd['label']); ?></text>
                                   <?php
                                        $wIdx++;
                                   endforeach;
                                   ?>
                              </svg>
                         </div>
                    </div>

               </div>

               <!-- Detailed Tables Row -->
               <div class="charts-grid">

                    <!-- Category Summary Table -->
                    <div class="card">
                         <div class="card-head">
                              <h2 class="card-title"><i class="bi bi-table"></i> Category Summary</h2>
                              <span class="analysis-badge"><?php echo count($categories); ?></span>
                         </div>
                         <div class="table-wrap">
                              <table class="analysis-table">
                                   <thead>
                                        <tr>
                                             <th>Category</th>
                                             <th class="num">Txns</th>
                                             <th class="num">Total</th>
                                             <th class="num">Avg</th>
                                             <th class="num">Share</th>
                                        </tr>
                                   </thead>
                                   <tbody>
                                        <?php if (empty($categories)): ?>
                                             <tr class="empty-row">
                                                  <td colspan="5">
                                                       <div class="empty-state">
                                                            <i class="bi bi-inbox"></i>
                                                            <p>No expense categories yet</p>
                                                       </div>
                                                  </td>
                                             </tr>
                                        <?php else: ?>
                                             <?php foreach ($categories as $catName => $catData):
                                                  $avgCat = $catData['count'] > 0 ? $catData['total'] / $catData['count'] : 0;
                                                  $share = $totalDebit > 0 ? ($catData['total'] / $totalDebit) * 100 : 0;
                                             ?>
                                                  <tr>
                                                       <td data-label="Category"><span class="cat-tag"><?php echo e($catName); ?></span></td>
                                                       <td data-label="Txns" class="num muted"><?php echo $catData['count']; ?></td>
                                                       <td data-label="Total" class="num"><span class="amt amt-red">₹<?php echo number_format($catData['total']); ?></span></td>
                                                       <td data-label="Avg" class="num muted">₹<?php echo number_format($avgCat); ?></td>
                                                       <td data-label="Share" class="num"><strong><?php echo number_format($share, 1); ?>%</strong></td>
                                                  </tr>
                                             <?php endforeach; ?>
                                        <?php endif; ?>
                                   </tbody>
                              </table>
                         </div>
                    </div>

                    <!-- Top 5 Expenses Table -->
                    <div class="card">
                         <div class="card-head">
                              <h2 class="card-title"><i class="bi bi-trophy"></i> Top 5 Expenses</h2>
                              <span class="analysis-badge"><?php echo count($topExpenses); ?></span>
                         </div>
                         <div class="table-wrap">
                              <table class="analysis-table">
                                   <thead>
                                        <tr>
                                             <th>#</th>
                                             <th>Remark</th>
                                             <th>Category</th>
                                             <th>Date</th>
                                             <th class="num">Amount</th>
                                        </tr>
                                   </thead>
                                   <tbody>
                                        <?php if (empty($topExpenses)): ?>
                                             <tr class="empty-row">
                                                  <td colspan="5">
                                                       <div class="empty-state">
                                                            <i class="bi bi-inbox"></i>
                                                            <p>No expenses recorded</p>
                                                       </div>
                                                  </td>
                                             </tr>
                                        <?php else: ?>
                                             <?php foreach ($topExpenses as $i => $exp): ?>
                                                  <tr>
                                                       <td data-label="#"><span class="rank-pill <?php echo $i === 0 ? 'top' : ''; ?>"><?php echo $i + 1; ?></span></td>
                                                       <td data-label="Remark" class="remark-cell" title="<?php echo e($exp['remark']); ?>"><?php echo e($exp['remark']); ?></td>
                                                       <td data-label="Category"><span class="cat-tag"><?php echo e($exp['category']); ?></span></td>
                                                       <td data-label="Date" class="muted"><?php echo e($exp['date']); ?></td>
                                                       <td data-label="Amount" class="num"><span class="amt amt-red">−₹<?php echo number_format($exp['amount']); ?></span></td>
                                                  </tr>
                                             <?php endforeach; ?>
                                        <?php endif; ?>
                                   </tbody>
                              </table>
                         </div>
                    </div>

               </div>

          <?php endif; ?>
     </main>

     <?php include '../assets/footer.php'; ?>

     <script>
          (function () {
               function syncIcon() {
                    var b = document.getElementById('themeToggle');
                    if (!b) return;
                    var d = document.documentElement.getAttribute('data-theme') === 'dark';
                    b.innerHTML = d ? '<i class="bi bi-sun"></i>' : '<i class="bi bi-moon-stars"></i>';
                    b.title = d ? 'Switch to light mode' : 'Switch to dark mode';
               }
               syncIcon();
               var btn = document.getElementById('themeToggle');
               if (btn) btn.addEventListener('click', function () {
                    var d = document.documentElement.getAttribute('data-theme') === 'dark';
                    if (d) {
                         document.documentElement.removeAttribute('data-theme');
                         try { localStorage.setItem('et-theme', 'light'); } catch (e) {}
                    } else {
                         document.documentElement.setAttribute('data-theme', 'dark');
                         try { localStorage.setItem('et-theme', 'dark'); } catch (e) {}
                    }
                    syncIcon();
               });
          })();
     </script>

</body>

</html>
