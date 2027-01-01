# The Charagh Academy Portal — Complete PHP 8+ Edition

A complete, standalone **PHP 8+ (PDO)** edition of **The Charagh Academy Portal** with full module parity:

- Zero-setup **SQLite** database by default (`data/academy.sqlite`, protected against direct web access)
- Full **MySQL / MariaDB** support (`schema.mysql.sql` + `.env`)
- **All modules & full CRUD:**
  - Dashboard with 6-month Income/Expense bar chart, Enrollment distribution chart, Top Performers, and Action Alerts
  - Admissions / Inquiries CRM with WhatsApp (`WA`) link & 1-click convert-to-student
  - Students Directory with attendance %, add/edit/delete, and portal password reset
  - Daily Attendance Register with live Present/Absent/Late/Leave KPI cards & CSV export
  - Class Timetable with add/edit/delete & room/instructor overlap conflict check
  - Fee Management with collection, WhatsApp reminders, installments, payment method/search filter, and atomic receipt voiding
  - Finances & Ledger with type/search filter & recurring monthly bill templates
  - HR & Payroll with staff add/edit/delete, monthly slip generation, bonus/deduction/absent adjustments, salary payouts, and printable slips
  - Assignments & Study Materials with add/edit/delete and submission grading
  - Assessments with MCQ Bank (add/edit/delete), test publish/hide/delete, oral speech grading, results analytics KPIs, and printable exam papers / honor roll
  - Notice Board with add/edit/delete, pinning, targeting, and printable notices
  - Settings & Administration with Academy Profile, Courses (add/edit/delete), Staff Accounts (activate/disable, password reset, 21-toggle RBAC permissions), and **JSON Backup Export + Transactional Restore/Import**
  - Global **`Ctrl+K` Command Palette** with live AJAX search across students, inquiries, and receipts
  - Student Self-Service Portal with **timed quizzes**, post-quiz **answer review**, attendance history, **leave requests**, upcoming events, **verified certificates**, installments, fee statement, receipts, assignments, ID card & transcript
  - **Certificates & Public Verification Portal (`verify.php`)** with serial-tracked `TCA-CERT-...` registry and revoke/restore controls
  - **Student Photo Uploads** (`uploads/` protected against script execution, MIME-validated, shown in directory, student portal & printable ID cards)
  - **Bulk CSV Student Import** with sample template download & automatic portal logins
  - **Staff Attendance & Payroll Sync** (counts monthly absent days and recalculates net salaries)
  - **Bulk Monthly Installment Generator**, printable **Fee Account Statements** (`print.php?doc=statement`), and **Blank Attendance Sheets** (`print.php?doc=sheet`)
  - **Academic Calendar**, **Dashboard At-Risk Student Alerts**, live **Sidebar Notification Badges**, **Light/Dark Mode toggle**, and **Brute-Force Login Rate Limiting**
  - **Online Admission Form (`apply.php`)** public self-service portal (CSRF + IP rate-limited) feeding straight into Admissions CRM
  - **Student Helpdesk / Support Tickets** with threaded staff/student replies, priority/status tracking & CSV export
  - **Campus Library & Resource Manager** with catalog, shelf tracking, issue/return transactions, overdue detection & auto late-fee ledger posting
  - **Assets & Lab Inventory Manager** tracking equipment tags, locations, conditions, valuations & CSV export
  - **Student 360° Dossier (`student_view`)** with contact/fee/attendance/marks/library/tickets & **Behavior, Warnings & Achievements Log**
  - **Batch Graduation / Promotion Tool**, printable **Profit & Loss Statements** (`print.php?doc=pnl`), **Exam Admit Cards** (`print.php?doc=admit`), **Batch ID Card Sheets** (`print.php?doc=batch_idcards`), and **System Health & Maintenance** pruning
  - **Public Website CMS & Live Academy Website (`website.php`)** shown by default on `/` (`index.php`), with hero/theme controls, custom SEO pages (`website.php?page=slug`), live courses & events, photo gallery (`uploads/gallery/`), testimonials, FAQ accordions, and CSRF + rate-limited contact inbox with 1-click conversion to Admissions inquiries
  - **Separated Login Security:** teal header **CMS Login** button (`index.php?login=cms`) accepts **all non-admin roles** (branch managers, staff, teachers & students), while the subtle **footer lock icon** (`index.php?login=admin`, `noindex, nofollow`) accepts only **super_admin** accounts — both with CSRF and brute-force lockout protection
  - **Campus Kiosk Manager & Display Terminal (`kiosk.php`)** with scheduled TV digital signage slides, scrolling ticker, live timetable panel, dark/light themes, and optional PIN-protected **Student Self Check-In (`kiosk.php?mode=checkin`)** with automatic Late detection
  - **Scholarships & Fee Waiver Manager (`scholarships`)** with percentage/fixed schemes, duplicate-award guard, and atomic discount apply/revoke
  - **Batches & Seat Capacity Manager (`batches`)** with live enrollment utilization bars, shift/room tracking, CSV export, and 1-click next-intake rollover
  - **Fee Defaulters & Reminder Queue (`reminders`)** with overdue severity sorting, editable WhatsApp/SMS template, 1-click WhatsApp links, promise-to-pay tracking, and CSV export
  - **Exam Schedules & Date Sheet (`exams`)** with automatic room & invigilator conflict detection and printable date sheet (`print.php?doc=datesheet`)
  - **Alumni & Placement Tracker (`alumni`)** with 1-click import of completed students, placement rate/package KPIs, printable directory (`print.php?doc=alumni`), and CSV export
  - **Gate Passes & Campus Exit Log (`gate_passes`)** with early-leave/medical/visitor passes, guardian WhatsApp alerts, return tracking, sidebar badge, and printable slip (`print.php?doc=gatepass`)
  - **Transport Routes & Fleet (`transport`)** with vehicle/driver tracking, live seat capacity bars, route allocation checks, CSV export, and printable manifests (`print.php?doc=transport`)
  - **Syllabus & Lesson Plan Tracker (`syllabus`)** with per-course completion progress bars, unit status progression, teaching hours, and CSV export
  - **Campus Store & Stationery (`store`)** with books/uniform/supplies stock, low-stock alerts & sidebar badge, restock controls, atomic sales auto-posted to Finances, and CSV export
  - **Guardian Communication Log (`guardian_log`)** with call/WhatsApp/meeting history, follow-up due tracking, topic filters, and CSV export
  - **Multi-Branch Campus Management System (`branches`)** with safe auto-migration, **Branch Manager Username & Password** creation directly inside Create/Edit Branch, consolidated **All Branches (HQ)** switcher for Head Office, **strict branch data isolation** across every module, search, CSV export, print slip, and mutation (non-`super_admin` roles only see their own branch's students, fees, attendance, staff, payroll, batches, assets, store, transport & gate passes), Head-Office-only **Inter-Branch Student Transfers**, and printable executive reports (`print.php?doc=branches`)
  - **Student Portal Credentials:** When enrolling a student, enter an optional custom username & password. If left blank, **default username** is the student's lowercase first name (auto-suffixed if taken) and **default password** is their lowercase last name (stored hashed with `password_hash`).
  - **Role Management & Checkbox RBAC Matrix (`roles`)** with 7 minimum-privilege default roles (`super_admin`, `branch_manager`, `accountant`, `teacher`, `receptionist`, `librarian`, `student`), custom role creation/cloning, full software module-by-module checkbox grid with **Tick All / Read Only / Clear All / Toggle Group**, live user sync, and strict Admin-Lock vs. CMS login separation
  - Apache `.htaccess` hardening and PWA `manifest.json`

## Quick Run (Local PHP CLI — SQLite)

Requirements: **PHP 8.1+** with `pdo_sqlite` enabled.

```bash
cd php-portal
php -S localhost:8000
```

Open `http://localhost:8000` and complete the first-run administrator setup screen.

## XAMPP / Laragon

1. Copy `php-portal/` into `htdocs/` (XAMPP) or `www/` (Laragon).
2. Start **Apache**.
3. Open `http://localhost/php-portal` and finish the first-run setup.

## cPanel / Hosting with MySQL / MariaDB

1. Upload everything inside `php-portal/` (including `.htaccess`) to your server folder.
2. Create a MySQL database & user and import `schema.mysql.sql`.
3. Copy `.env.example` to `.env` and fill in `DB_DRIVER=mysql`, `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`.
4. Open your site URL and create your administrator account on first run.
