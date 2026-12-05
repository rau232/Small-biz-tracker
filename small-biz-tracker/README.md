# Small Biz Tracker

Web-based inventory and small-business management system for **sari-sari stores** (Technology for Social Good prototype).
Built with PHP (native, mysqli), MySQL, Bootstrap 5, Bootstrap Icons and Chart.js. All libraries are bundled in `assets/vendor/`, so it runs **fully offline** on XAMPP.

> All store names, products, staff names, transactions and figures in the database are **SAMPLE DATA** (labelled "sample"). No real personal information is used.

## The community problem it addresses
Small sari-sari stores often rely on notebooks and memory. Owners cannot easily tell which products are running low, what sells best, how much they earned or spent today/this month, or whether stock records are accurate. Small Biz Tracker gives the owner one place to see stock, sales, expenses and profit, while staff record sales quickly at the counter and inventory updates itself.

## Installation (XAMPP)
1. Install XAMPP and start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Copy the `small-biz-tracker` folder into `C:\xampp\htdocs\` (macOS/Linux: `/opt/lampp/htdocs/`).
3. Create a database, then select it in phpMyAdmin. Open **Import**, choose `database/small_biz_tracker.sql`, and click **Go**. The file creates all tables and sample data in the selected database.
   For an existing database you need to keep, import `database/upgrade_utang_activity.sql` and `database/upgrade_staff_permissions.sql`; they add the debt and staff-access tables without resetting store data.
4. Open **http://localhost/small-biz-tracker/**
5. If your MySQL has a root password or different settings, edit `config/config.php` (`DB_USER`, `DB_PASS`, ...).

No internet connection is needed after step 1.

## Sample accounts
| Role | Username | Password |
|------|----------|----------|
| Admin / Owner | `admin` | `Admin@123` |
| Staff | `staff1` | `Staff@123` |
| Staff | `staff2` | `Staff@123` |

Sample sales are dated relative to the day you import the SQL (last 30 days). There are intentionally **no sales for "today"**, so the demo below visibly changes today's figures. Re-import the SQL to reset the demo.

## Demonstration workflow (main task, start to finish)
1. Log in as **staff1** -> Staff Dashboard shows low-stock alerts.
2. Open **Point of Sale**. Search for "noodles", tap **Instant Noodles Cup** twice and **Sardines** once (note their remaining stock).
3. The cart shows subtotals and the total. Enter the payment (or tap a quick-cash button). The **change** is computed instantly.
4. Click **Confirm sale** -> a printable **receipt** appears.
5. Open **Products & Stock** as staff: quantities already went down.
6. Log out, log in as **admin**. The **Dashboard** now shows today's sales, updated inventory value, and the bell icon / low-stock panel shows a notification if a product reached its minimum level (Instant Noodles Cup is close to its minimum, so it triggers).
7. Open **Sales & Transactions** (new receipt is listed), **Inventory -> Movement history** (the "Sale" entries), then **Reports & Analytics** (daily/weekly/monthly, best-sellers, slow-movers, CSV export, print).
8. Optional: **Inventory -> Restock** the low item and watch the alert clear; **Expenses -> Add expense** and see the profit estimate change; **User Management -> Add staff**, then deactivate the account and show that the user is logged out.
9. Role security demo: while logged in as staff, type `http://localhost/small-biz-tracker/admin/dashboard.php` in the address bar -> **403 Access denied**.

## Modules and features
| Module | Admin | Staff |
|--------|:-----:|:-----:|
| Dashboard (stats, charts, low stock, recent sales) | full | simplified |
| Point of Sale + receipt (cash or customer credit / utang) | yes | yes |
| Customer debts (balances, partial payments, payment history) | all | own records |
| Product management (add/edit/archive/restore, categories, cost, price, min stock, details) | yes | view only (no cost prices) |
| Inventory (stock levels, restock, deductions, low/out-of-stock, movement history) | yes | view stock |
| Sales & transactions (filters by date/staff/product, details) | all sales | own sales only |
| Expenses (add/edit/delete, categories, daily/monthly, activity attribution) | yes | no |
| Reports (daily/weekly/monthly, revenue, COGS, gross & net profit, best/slow sellers, inventory report, CSV, print) | yes | no |
| User management (create staff, edit, activate/deactivate, reset password, admin/staff activity log) | yes | no |
| Settings (store info, receipt footer, default minimum stock, own account, change password) | yes | own account |

## How the modules are connected
Completing a sale (`api/checkout.php`) runs in **one database transaction**: it locks the product rows, checks stock, saves the sale and sale items, deducts stock, writes `inventory_movements`, then commits. After the commit it checks minimum stock and creates/updates the owner's notification. If any step fails, **nothing** is saved. Stock can never go negative (server check + `CHECK (quantity >= 0)` in MySQL).

## Security notes
- Passwords: `password_hash()` / `password_verify()`.
- All queries use **prepared statements**.
- **Role-based access control is server-side**: every page calls `require_login('admin')` or `require_login('staff')`, which re-reads the account from the database on every request (a deactivated account is logged out immediately). Staff opening admin URLs get 403.
- Staff can only open their own receipts (checked on the server).
- CSRF tokens on all forms and on the checkout API; output is HTML-escaped.

## Project structure
```
small-biz-tracker/
|-- index.php, login.php, logout.php
|-- config/config.php           database settings, currency, timezone
|-- includes/                   db.php, auth.php, functions.php, header.php, footer.php,
|                               sale_detail.php (receipt), account_form.php
|-- admin/                      dashboard, products, inventory, sales, sale_view, expenses,
|                               reports, users, settings, notifications
|-- staff/                      dashboard, pos, products, transactions, receipt, account
|-- api/checkout.php            transactional sale processing (JSON)
|-- assets/css, assets/js/pos.js, assets/vendor/ (Bootstrap, Bootstrap Icons, Chart.js - offline)
|-- database/small_biz_tracker.sql
```
Database tables: `users, staff_permissions, categories, products, sales, sale_items, inventory_movements, expense_categories, expenses, customer_debts, debt_payments, activity_logs, notifications, store_settings`.

Admins can open **User Management -> Feature access** on a staff account to control POS, products, restocking, transactions, debts, expenses, and reports individually. Staff expense access is limited to their own records; staff reports show store-wide figures only when explicitly enabled. User management and store settings stay admin-only.

## Testing checklist
- Login: wrong password rejected; deactivated account cannot log in.
- Access control: staff -> any `/admin/*` URL = 403; not logged in = redirect to login.
- POS: totals/change correct; overselling, payment below total, empty cart and invalid quantities are rejected; a failed sale leaves stock unchanged.
- After a sale: stock reduced, movement logged, sale appears in history, dashboard totals updated, low-stock notification created at/below minimum.
- Inventory: restock adds stock, deduction cannot exceed stock; archived products disappear from the POS.
- Expenses/Reports: figures match records; CSV export downloads.

## Known limitations (prototype)
- Single store, barcode scanning and multiple units/prices are not included.
- Completed sales cannot be edited or voided (by design; staff may not modify them). A void/return feature is not included.
- "Export" is CSV plus browser print (Save as PDF); no native PDF generator.
