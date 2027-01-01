# The Charagh Academy Portal — PHP 8+ Edition

A complete, standalone **PHP 8+ (PDO)** version of The Charagh Academy Portal featuring:

- Zero-setup **SQLite** database by default (stored in `data/academy.sqlite`, protected against direct web access).
- Full **MySQL / MariaDB** support (`schema.mysql.sql` + `.env` configuration).
- Complete modules: Dashboard, Admissions CRM, Students Directory, Daily Attendance, Class Timetable (with room/instructor conflict detection), Fee Management & Installments, Finances & Recurring Bills, HR & Payroll, Assignments & Study Materials, Assessments / MCQ Bank / Speech Grading / Honor Roll, Notice Board, Reports & CSV Exports, Activity Logs, Student Self-Service Portal, and printable documents (`print.php`).
- Security built in: first-run administrator setup (no hardcoded admin passwords), `password_hash()`/`password_verify()`, prepared PDO statements, CSRF tokens, HTML escaping, role-based access control, secure session cookies, and CSV formula protection.

---

## Option 1: Quick Run (Local PHP CLI — SQLite, Zero Setup)

Requirements: **PHP 8.1+** with `pdo_sqlite` enabled.

```bash
cd php-portal
php -S localhost:8000
```

Open `http://localhost:8000` in your browser. On first visit, you will be asked to create your administrator account and optionally load sample data.

---

## Option 2: XAMPP / Laragon (Windows / macOS)

1. Copy the `php-portal` folder into `htdocs/` (XAMPP) or `www/` (Laragon), e.g. `htdocs/charagh-academy`.
2. Start **Apache**.
3. Open `http://localhost/charagh-academy` and complete the first-run admin setup screen.

---

## Option 3: cPanel / Hosting with MySQL / MariaDB

1. Upload all files inside `php-portal/` to your hosting folder (e.g. `public_html/portal`).
2. Create a MySQL database and user in cPanel / phpMyAdmin.
3. Import `schema.mysql.sql` into the database.
4. Copy `.env.example` to `.env` and fill in your credentials:

```env
DB_DRIVER=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=your_database_name
DB_USER=your_db_user
DB_PASS=your_db_password
```

5. Open your domain in the browser and complete the first-run administrator setup.

---

## Files Included

| File | Purpose |
| --- | --- |
| `index.php` | Front controller, setup/login screens, responsive layout, embedded CSS |
| `config.php` | `.env` loader, secure sessions, PDO connection, CSRF, RBAC, helpers |
| `db.php` | Auto schema creation (SQLite/MySQL) and optional sample data seeding |
| `actions.php` | POST action handlers and JSON/CSV export endpoints |
| `views_main.php` | Dashboard, Inquiries, Students, Attendance, Timetable, Notice Board |
| `views_ops.php` | Fees, Finances, HR/Payroll, Assignments, Assessments, Reports, Settings, Logs, Profile, Student Portal |
| `print.php` | Printable receipts, demand slips, ID cards, transcripts, certificates, exam papers, salary slips, honor roll, notices |
| `schema.mysql.sql` | InnoDB `utf8mb4` schema for MySQL / MariaDB |
| `data/.htaccess` | Blocks direct HTTP access to SQLite files on Apache |
| `assets/logo.png` | Academy logo |
