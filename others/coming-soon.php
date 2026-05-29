<?php //require 'db.php'; ?>
<!DOCTYPE html>
<html lang="en">

<head>
     <meta charset="UTF-8">
     <meta name="viewport" content="width=device-width, initial-scale=1.0">
     <title>What's Next - Expense Tracker</title>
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
     <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='10' fill='%231a1b1d'/><text x='50%25' y='56%25' font-size='18' text-anchor='middle' dominant-baseline='middle' fill='white'>₹</text></svg>">
     <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
     <link rel="stylesheet" href="../assets/styles.css?v=<?php echo filemtime(dirname(__DIR__) . '/assets/styles.css'); ?>">
</head>

<body>

     <nav class="navbar">
          <div class="nav-inner">
               <div class="nav-brand">
                    <span class="brand-icon">₹</span>
                    <span class="brand-name">Expense Tracker</span>
               </div>
               <div class="nav-right">
                    <a href="../index.php" class="nav-chip"><i class="bi bi-arrow-left"></i><span>Tracker</span></a>
                    <button type="button" class="theme-toggle" id="themeToggle" aria-label="Toggle dark mode" title="Toggle dark mode">
                         <i class="bi bi-moon-stars"></i>
                    </button>
               </div>
          </div>
     </nav>

     <main class="page">
          <div class="panel" style="max-width: 800px; margin: 32px auto;">
               <div class="panel-head">
                    <div class="panel-head-left">
                         <span class="panel-icon alt"><i class="bi bi-stars"></i></span>
                         <div>
                              <h2 class="panel-title">The Future is Bright!</h2>
                              <p class="panel-sub">A sneak peek of what's coming next to your favorite tracker.</p>
                         </div>
                    </div>
               </div>
               <div class="panel-body">
                    <ul class="feature-list">
                         <li>
                              <div class="feature-icon"><i class="bi bi-palette2"></i></div>
                              <div class="feature-text">
                                   <h3>Gen-Z Minimalist Redesign</h3>
                                   <p>A complete visual overhaul with a fresh, clean, and intuitive "Gen-Z" interface designed for the modern user.</p>
                              </div>
                         </li>
                         <li>
                              <div class="feature-icon"><i class="bi bi-robot"></i></div>
                              <div class="feature-text">
                                   <h3>Hands-Free SMS Fetch</h3>
                                   <p>Automatically capture transaction details directly from your SMS inbox, making expense tracking effortless and tension-free.</p>
                              </div>
                         </li>
                         <li>
                              <div class="feature-icon"><i class="bi bi-pie-chart-fill"></i></div>
                              <div class="feature-text">
                                   <h3>Portfolio Analysis</h3>
                                   <p>Go beyond simple tracking. Get deep insights into your spending habits with powerful analytics that play a vital role in financial planning.</p>
                              </div>
                         </li>
                         <li>
                              <div class="feature-icon"><i class="bi bi-google"></i></div>
                              <div class="feature-text">
                                   <h3>Google Authentication</h3>
                                   <p>Securely log in and sync your data across devices with a single click using your Google account.</p>
                              </div>
                         </li>
                         <li>
                              <div class="feature-icon"><i class="bi bi-cloud-arrow-up-fill"></i></div>
                              <div class="feature-text">
                                   <h3>Multiple Backup Options</h3>
                                   <p>Never lose your data. Enjoy peace of mind with multiple options to back up and restore your financial records.</p>
                              </div>
                         </li>
                    </ul>
               </div>
          </div>
     </main>

     <?php $basePath = '../'; include '../assets/footer.php'; ?>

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