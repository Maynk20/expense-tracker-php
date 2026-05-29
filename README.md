<h1 align="center">💰 Expense Tracker</h1>

<p align="center">
  <strong>A modern, session-based financial tracking web application with built-in analytics — no sign-up required.</strong>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.2-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.2" />
  <img src="https://img.shields.io/badge/MariaDB-10.4-003545?style=for-the-badge&logo=mariadb&logoColor=white" alt="MariaDB" />
  <img src="https://img.shields.io/badge/JavaScript-ES6+-F7DF1E?style=for-the-badge&logo=javascript&logoColor=black" alt="JavaScript" />
  <img src="https://img.shields.io/badge/CSS3-Custom_Design-1572B6?style=for-the-badge&logo=css3&logoColor=white" alt="CSS3" />
  <img src="https://img.shields.io/badge/Bootstrap_Icons-1.13-7952B3?style=for-the-badge&logo=bootstrap&logoColor=white" alt="Bootstrap Icons" />
</p>

<p align="center">
  <img src="https://img.shields.io/badge/license-MIT-green?style=flat-square" alt="License" />
  <img src="https://img.shields.io/badge/status-active-brightgreen?style=flat-square" alt="Status" />
  <img src="https://img.shields.io/badge/currency-₹_INR-blue?style=flat-square" alt="Currency" />
  <img src="https://img.shields.io/badge/contributions-welcome-orange?style=flat-square" alt="Contributions" />
</p>

---

## 📖 Overview

**Expense Tracker** is a lightweight, privacy-first financial management app built with PHP and vanilla JavaScript. Users can start tracking income and expenses instantly — no registration needed. Each browser session gets its own isolated data space via unique session IDs, keeping transactions private without the overhead of traditional authentication.



---

## ✨ Features

### 💳 Transaction Management
- Log **income (credit)** and **expense (debit)** transactions
- Categorize with **6 preset tags**: Grocery, Shopping, Food, Travel, Bills, Other
- **Inline editing** via modal dialog (loaded dynamically with AJAX)
- **Delete with confirmation** — safe deletion prompts before removing entries
- **Clear all records** — bulk truncate your transaction history
- **Export to Excel** — download your data as a `.xls` spreadsheet

### 📊 Real-Time Dashboard
- **Live balance** display (Income − Expenses) in ₹ INR
- **Income total** — sum of all credit transactions
- **Expense total** — sum of all debit transactions
- **Record count** — total number of entries
- All values formatted with `number_format()` and **₹** symbol

### 🔐 Session-Based Privacy
- **Zero-friction onboarding** — no login, no registration, just open and use
- Browser sessions identified via `bin2hex(random_bytes(16))`
- Complete **data isolation** — users can only see their own transactions
- First-time visitors see a privacy notice referencing India's IT Act 2000, Section 43A

### ⚡ SPA-Like Experience
- All CRUD operations powered by **Fetch API** — zero page reloads
- DOM updates via `DOMParser` — swaps HTML fragments for stats, table, and balance
- Edit modal loads dynamically via AJAX
- Feels like a single-page app without any frontend framework

### 📱 Responsive Design
- **3 breakpoints**: Desktop (960px+), Tablet (640–960px), Mobile (<640px)
- **Card layout** on mobile — table rows transform into stacked cards
- **Bottom sheet modal** on small screens — modal slides up from the bottom
- Sticky navbar with current date display
- Custom CSS design system with CSS variables (`:root` theming)
- **Google Fonts**: Inter (400, 500, 600, 700)

### 🔍 Built-In Activity Tracking
- Automatically logs every page view and user action in `db.php`
- Tracked events: `page_view`, `add_transaction`, `update_transaction`, `delete_transaction`, `truncate_transactions`, `form_submit`
- Captures: session ID, IP address, user-agent, page URL, action type
- `unique_sessions` table with `ON DUPLICATE KEY UPDATE` for visitor counting

---

## 🛠️ Tech Stack

| Layer | Technology | Details |
|:------|:-----------|:--------|
| **Backend** | PHP 8.2 | Procedural + MySQLi with prepared statements |
| **Database** | MariaDB 10.4 | 4 tables, self-healing schema |
| **Frontend** | Vanilla JavaScript (ES6+) | Fetch API, DOMParser, no frameworks |
| **Styling** | Custom CSS3 | CSS Grid, CSS Variables, responsive breakpoints |
| **Typography** | Google Fonts — Inter | Weights: 400, 500, 600, 700 |
| **Icons** | Bootstrap Icons 1.13.1 | CDN — icon library only |
| **Server** | Apache (XAMPP) | localhost development environment |

> **Note**: This project uses **no CSS or JS frameworks** — it's built entirely with custom CSS and vanilla JavaScript for maximum performance and zero dependencies.

---

## 📁 Project Structure

```
expense-tracker/
│
├── 📄 index.php                # Main application (UI + AJAX backend)
├── 📄 db.php                   # Database connection, auto-migration & activity tracking
├── 📄 sql.sql                  # Database schema (import this first)
├── 📄 sqlExpense.htm           # phpMyAdmin schema export (reference only)
├── 📄 README.md                # You are here
│
├── 📂 assets/
│   ├── 📄 footer.php           # Reusable footer component
│   ├── 📄 styles.css           # Unified application stylesheet (incl. Coming Soon page)
│   └── 📂 uploads/             # User-uploaded files (if applicable)
│
├── 📂 others/
│   ├── 📄 analysis.php         # Pure PHP analytics dashboard (charts & insights)
│   ├── 📄 coming-soon.php      # Future features roadmap page
│   ├── 📄 export.php           # Export transactions as .xls
│   ├── 📄 functions.php        # Shared PHP utility functions
│   └── 📄 truncate.php         # Clear all user transactions
│
└── 📂 danger/
    └── 📄 delete.php           # Single transaction deletion endpoint
```

---

## 🗄️ Database Schema

Database: **`expense_tracker`** — 4 tables with auto-migration support

### `tracker` — Core Transactions
| Column | Type | Description |
|:-------|:-----|:------------|
| `id` | INT(11) PK AI | Transaction ID |
| `amt` | BIGINT(100) | Transaction amount |
| `credit` | VARCHAR(50) | Credit amount (0 if debit) |
| `debit` | VARCHAR(50) | Debit amount (0 if credit) |
| `date` | DATE | Transaction date |
| `remark` | VARCHAR(200) | User-entered remark |
| `proof` | VARCHAR(255) | Category tag (Grocery, Shopping, etc.) |
| `session_id` | VARCHAR(100) | Browser session identifier |

### `browser_tracking` — Activity Audit Log
| Column | Type | Description |
|:-------|:-----|:------------|
| `id` | INT(11) PK AI | Log entry ID |
| `session_id` | VARCHAR(255) | Browser session ID |
| `ip_address` | VARCHAR(45) | IPv4/IPv6 address |
| `user_agent` | TEXT | Full browser user-agent string |
| `device_type` | VARCHAR(50) | Mobile / Tablet / Desktop |
| `os_name` | VARCHAR(50) | Operating system |
| `browser_name` | VARCHAR(50) | Browser name |
| `page_visited` | VARCHAR(255) | URL/page visited |
| `action_type` | VARCHAR(100) | Event type |
| `action_details` | TEXT | Optional JSON payload |
| `timestamp` | TIMESTAMP | Event timestamp |

### `unique_sessions` — Visitor Tracking
| Column | Type | Description |
|:-------|:-----|:------------|
| `id` | INT(11) PK AI | Session record ID |
| `session_id` | VARCHAR(255) UNIQUE | Unique session identifier |
| `first_seen_at` | TIMESTAMP | First visit time |
| `last_active_at` | TIMESTAMP | Last activity (auto-updated) |
| `ip_address` | VARCHAR(45) | IP address |
| `total_actions` | INT(11) | Cumulative action count |

### `users` — Session Mapping
| Column | Type | Description |
|:-------|:-----|:------------|
| `id` | INT(11) PK AI | Internal user ID |
| `session_id` | VARCHAR(225) | Session identifier |

> 💡 **Self-healing schema**: `db.php` automatically creates missing tables and columns on every page load — no manual migration needed.

---

## 🔌 API Endpoints

| Endpoint | Method | Description |
|:---------|:-------|:------------|
| `index.php` | `GET` | Main application page |
| `index.php` | `POST` (`add_transaction`) | Add a new transaction |
| `index.php` | `POST` (`update_transaction`) | Update an existing transaction |
| `index.php?id={id}` | `GET` | Load edit modal for a transaction |
| `danger/delete.php?id={id}` | `GET` | Delete a single transaction |
| `others/truncate.php` | `GET` | Clear all of the user's transactions |
| `others/export.php` | `GET` | Export transactions as `.xls` |
| `others/coming-soon.php` | `GET` | Future features roadmap |

---

## 🚀 Setup Instructions

### Prerequisites

- **PHP 8.0+** and **MySQL 5.7+ / MariaDB 10.4+**
- A local server environment: [XAMPP](https://www.apachefriends.org/) (recommended), [WAMP](https://www.wampserver.com/), or [LAMP](https://bitnami.com/stack/lamp)

### Installation

1. **Clone the repository**
   ```bash
   git clone https://github.com/mayanktthakkar/expense-tracker.git
   ```

2. **Place in your web server directory**
   ```
   # For XAMPP — move/copy the project folder to:
   xampp/htdocs/expense-tracker/
   ```

3. **Create the database**
   - Open **phpMyAdmin** (or your preferred database client)
   - Create a new database named **`expense_tracker`**
   - Import **`sql.sql`** into the newly created database

4. **Configure database credentials**
   - Open **`db.php`** and update the connection parameters if needed:
     ```php
     $host = "localhost";
     $user = "root";
     $pass = "";               // Update if your MySQL has a password
     $db   = "expense_tracker";
     ```

5. **Launch the application**
   ```
   http://localhost/expense-tracker/
   ```


---

## 🔮 Roadmap

Planned features (visible at `/others/coming-soon.php`):

| Feature | Description |
|:--------|:------------|
| 🎨 **Gen-Z Minimalist Redesign** | Complete visual overhaul with modern aesthetics |
| 📱 **Hands-Free SMS Fetch** | Auto-capture transactions from SMS inbox |
| 📈 **Portfolio Analysis** | Deep spending analytics and insights |
| 🔑 **Google Authentication** | Cross-device sync with Google login |
| 💾 **Multiple Backup Options** | Data backup and restore capabilities |

---

## 🤝 Contributing

Contributions, issues, and feature requests are welcome!

1. **Fork** the repository
2. **Create** your feature branch
   ```bash
   git checkout -b feature/amazing-feature
   ```
3. **Commit** your changes
   ```bash
   git commit -m "Add amazing feature"
   ```
4. **Push** to the branch
   ```bash
   git push origin feature/amazing-feature
   ```
5. **Open** a Pull Request

---

## 👨‍💻 Developer Information

<table>
  <tr>
    <td align="center">
      <a href="https://github.com/Maynk20">
        <img src="https://github.com/mayanktthakkar.png" width="120px;" alt="Mayank Thakkar" style="border-radius: 50%;" />
        <br />
        <sub><b>Mayank Thakkar</b></sub>
      </a>
    </td>
  </tr>
</table>

| | |
|:---|:---|
| **Name** | Mayank Thakkar |
| **Role** | Full Stack Developer |
| **GitHub** | [Maynk20](https://github.com/Maynk20) |

---

## 📜 License

This project is open source and available under the [MIT License](LICENSE).

---

<p align="center">
  Made with ❤️ by <a href="https://github.com/Maynk20">Mayank Thakkar</a>
</p>
