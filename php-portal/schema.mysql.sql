-- The Charagh Academy Portal — MySQL / MariaDB Schema
-- Import this file via phpMyAdmin (XAMPP / Laragon / cPanel)
-- Then set DB_DRIVER=mysql and your credentials inside .env

CREATE DATABASE IF NOT EXISTS charagh_academy CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE charagh_academy;

CREATE TABLE IF NOT EXISTS settings (
  setting_key VARCHAR(64) PRIMARY KEY,
  setting_value TEXT NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS courses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL UNIQUE,
  default_fee DECIMAL(12,2) NOT NULL DEFAULT 15000,
  duration VARCHAR(60) NOT NULL DEFAULT '3 Months',
  schedule VARCHAR(120) NOT NULL DEFAULT 'Mon-Fri · 9:00 AM',
  instructor VARCHAR(120) DEFAULT '',
  description TEXT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(80) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role VARCHAR(20) NOT NULL DEFAULT 'teacher',
  name VARCHAR(120) NOT NULL,
  email VARCHAR(160) DEFAULT '',
  phone VARCHAR(40) DEFAULT '',
  category VARCHAR(150) DEFAULT NULL,
  student_id INT DEFAULT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  permissions_json TEXT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS students (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  fname VARCHAR(120) NOT NULL DEFAULT 'Guardian',
  phone VARCHAR(40) DEFAULT '',
  guardian_phone VARCHAR(40) DEFAULT '',
  cnic VARCHAR(40) DEFAULT '',
  address TEXT,
  gender VARCHAR(16) NOT NULL DEFAULT 'Male',
  category VARCHAR(150) NOT NULL,
  duration VARCHAR(60) NOT NULL DEFAULT '3 Months',
  batch VARCHAR(30) NOT NULL DEFAULT 'Morning',
  total_fee DECIMAL(12,2) NOT NULL DEFAULT 0,
  discount DECIMAL(12,2) NOT NULL DEFAULT 0,
  paid DECIMAL(12,2) NOT NULL DEFAULT 0,
  enroll_date VARCHAR(20) NOT NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'Active',
  notes TEXT,
  photo VARCHAR(255) DEFAULT ''
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS inquiries (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  phone VARCHAR(40) NOT NULL,
  email VARCHAR(160) DEFAULT '',
  course VARCHAR(150) NOT NULL,
  source VARCHAR(50) NOT NULL DEFAULT 'Walk-in',
  status VARCHAR(40) NOT NULL DEFAULT 'New',
  follow_up_date VARCHAR(20) NOT NULL,
  created_date VARCHAR(20) NOT NULL,
  notes TEXT,
  assigned_to VARCHAR(120) DEFAULT '',
  converted_student_id INT DEFAULT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS fee_payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  receipt_no VARCHAR(50) NOT NULL,
  student_id INT NOT NULL,
  student_name VARCHAR(120) NOT NULL,
  course VARCHAR(150) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  method VARCHAR(40) NOT NULL DEFAULT 'Cash',
  pay_date VARCHAR(20) NOT NULL,
  note TEXT,
  received_by VARCHAR(120) NOT NULL,
  arrears_after DECIMAL(12,2) NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS installments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  label VARCHAR(120) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  due_date VARCHAR(20) NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'Pending',
  paid_date VARCHAR(20) DEFAULT NULL,
  receipt_no VARCHAR(50) DEFAULT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS attendance (
  id VARCHAR(64) PRIMARY KEY,
  att_date VARCHAR(20) NOT NULL,
  student_id INT NOT NULL,
  course VARCHAR(150) NOT NULL,
  status VARCHAR(20) NOT NULL,
  note TEXT,
  marked_by VARCHAR(120) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS timetable (
  id INT AUTO_INCREMENT PRIMARY KEY,
  course VARCHAR(150) NOT NULL,
  batch VARCHAR(30) NOT NULL DEFAULT 'Morning',
  days_json TEXT NOT NULL,
  start_time VARCHAR(10) NOT NULL,
  end_time VARCHAR(10) NOT NULL,
  room VARCHAR(60) NOT NULL,
  instructor VARCHAR(120) NOT NULL,
  topic VARCHAR(160) DEFAULT ''
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS assignments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  course VARCHAR(150) NOT NULL,
  due_date VARCHAR(20) NOT NULL,
  max_marks INT NOT NULL DEFAULT 20,
  instructions TEXT NOT NULL,
  created_by VARCHAR(120) NOT NULL,
  created_date VARCHAR(20) NOT NULL,
  attachment_url TEXT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS submissions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  assignment_id INT NOT NULL,
  student_id INT NOT NULL,
  submitted_date VARCHAR(20) NOT NULL,
  content TEXT NOT NULL,
  link_url TEXT,
  marks INT DEFAULT NULL,
  feedback TEXT,
  graded_by VARCHAR(120) DEFAULT '',
  status VARCHAR(20) NOT NULL DEFAULT 'Submitted'
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS study_materials (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  course VARCHAR(150) NOT NULL,
  mat_type VARCHAR(30) NOT NULL DEFAULT 'Notes',
  description TEXT,
  url TEXT,
  uploaded_by VARCHAR(120) NOT NULL,
  mat_date VARCHAR(20) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS staff_profiles (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  designation VARCHAR(120) NOT NULL,
  department VARCHAR(150) NOT NULL,
  phone VARCHAR(40) NOT NULL,
  cnic VARCHAR(40) DEFAULT '',
  joining_date VARCHAR(20) NOT NULL,
  monthly_salary DECIMAL(12,2) NOT NULL DEFAULT 0,
  bank_details VARCHAR(200) DEFAULT '',
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payroll_records (
  id INT AUTO_INCREMENT PRIMARY KEY,
  slip_no VARCHAR(50) NOT NULL,
  staff_id INT NOT NULL,
  staff_name VARCHAR(120) NOT NULL,
  designation VARCHAR(120) NOT NULL,
  pay_month VARCHAR(10) NOT NULL,
  base_salary DECIMAL(12,2) NOT NULL,
  bonus DECIMAL(12,2) NOT NULL DEFAULT 0,
  deductions DECIMAL(12,2) NOT NULL DEFAULT 0,
  absent_days INT NOT NULL DEFAULT 0,
  net_salary DECIMAL(12,2) NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'Pending',
  paid_date VARCHAR(20) DEFAULT NULL,
  method VARCHAR(40) DEFAULT NULL,
  note TEXT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS recurring_expenses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(160) NOT NULL,
  category VARCHAR(80) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  day_of_month INT NOT NULL DEFAULT 1,
  last_posted_month VARCHAR(10) DEFAULT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS mcq_bank (
  id INT AUTO_INCREMENT PRIMARY KEY,
  subject VARCHAR(150) NOT NULL,
  question TEXT NOT NULL,
  options_json TEXT NOT NULL,
  correct_idx INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  category VARCHAR(150) NOT NULL,
  start_date VARCHAR(20) NOT NULL,
  start_time VARCHAR(10) NOT NULL DEFAULT '09:00',
  end_date VARCHAR(20) NOT NULL,
  end_time VARCHAR(10) NOT NULL DEFAULT '23:59',
  time_per_question INT NOT NULL DEFAULT 60,
  is_published TINYINT(1) NOT NULL DEFAULT 1,
  enforce_window TINYINT(1) NOT NULL DEFAULT 0,
  shuffle_questions TINYINT(1) NOT NULL DEFAULT 1,
  speech_max_marks INT NOT NULL DEFAULT 10,
  questions_json TEXT NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS test_results (
  id INT AUTO_INCREMENT PRIMARY KEY,
  test_id INT NOT NULL,
  test_title VARCHAR(200) NOT NULL,
  student_id INT NOT NULL,
  score DECIMAL(8,2) NOT NULL DEFAULT 0,
  total DECIMAL(8,2) NOT NULL DEFAULT 0,
  speech_marks DECIMAL(8,2) NOT NULL DEFAULT 0,
  total_speech_max DECIMAL(8,2) NOT NULL DEFAULT 0,
  speech_category VARCHAR(120) DEFAULT '',
  speech_description TEXT,
  res_date VARCHAR(20) NOT NULL,
  answers_json TEXT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS transactions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tx_type VARCHAR(20) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  category VARCHAR(80) NOT NULL,
  description TEXT NOT NULL,
  tx_date VARCHAR(20) NOT NULL,
  reference_receipt VARCHAR(60) DEFAULT ''
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notices (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  body TEXT NOT NULL,
  audience VARCHAR(30) NOT NULL DEFAULT 'Everyone',
  target_course VARCHAR(150) DEFAULT '',
  priority VARCHAR(20) NOT NULL DEFAULT 'Normal',
  pinned TINYINT(1) NOT NULL DEFAULT 0,
  notice_date VARCHAR(20) NOT NULL,
  author VARCHAR(120) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  action TEXT NOT NULL,
  actor VARCHAR(100) NOT NULL,
  log_time VARCHAR(40) NOT NULL,
  log_type VARCHAR(20) NOT NULL DEFAULT 'info'
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS staff_attendance (
  id VARCHAR(64) PRIMARY KEY,
  att_date VARCHAR(20) NOT NULL,
  staff_id INT NOT NULL,
  status VARCHAR(20) NOT NULL,
  note TEXT,
  marked_by VARCHAR(120) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS leave_requests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  from_date VARCHAR(20) NOT NULL,
  to_date VARCHAR(20) NOT NULL,
  reason TEXT NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'Pending',
  reviewed_by VARCHAR(120) DEFAULT '',
  review_note TEXT,
  created_date VARCHAR(20) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS certificate_issues (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cert_no VARCHAR(64) NOT NULL UNIQUE,
  student_id INT NOT NULL,
  student_name VARCHAR(120) NOT NULL,
  fname VARCHAR(120) DEFAULT '',
  course VARCHAR(150) NOT NULL,
  duration VARCHAR(60) DEFAULT '',
  grade VARCHAR(10) DEFAULT 'Pass',
  percentage DECIMAL(6,2) DEFAULT 0,
  issue_date VARCHAR(20) NOT NULL,
  issued_by VARCHAR(120) NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'Active'
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS calendar_events (
  id INT AUTO_INCREMENT PRIMARY KEY,
  event_date VARCHAR(20) NOT NULL,
  title VARCHAR(200) NOT NULL,
  event_type VARCHAR(40) NOT NULL DEFAULT 'Event',
  course VARCHAR(150) DEFAULT '',
  description TEXT,
  created_by VARCHAR(120) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  attempt_key VARCHAR(64) NOT NULL,
  attempted_at VARCHAR(30) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tickets (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ticket_no VARCHAR(40) NOT NULL UNIQUE,
  student_id INT NOT NULL,
  subject VARCHAR(200) NOT NULL,
  category VARCHAR(60) NOT NULL DEFAULT 'General',
  priority VARCHAR(20) NOT NULL DEFAULT 'Normal',
  status VARCHAR(30) NOT NULL DEFAULT 'Open',
  created_date VARCHAR(20) NOT NULL,
  updated_at VARCHAR(30) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ticket_messages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT NOT NULL,
  sender_name VARCHAR(120) NOT NULL,
  sender_role VARCHAR(20) NOT NULL,
  message TEXT NOT NULL,
  sent_at VARCHAR(30) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS library_books (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  author VARCHAR(140) DEFAULT '',
  isbn VARCHAR(60) DEFAULT '',
  category VARCHAR(80) NOT NULL DEFAULT 'General',
  shelf VARCHAR(40) DEFAULT '',
  total_copies INT NOT NULL DEFAULT 1,
  available_copies INT NOT NULL DEFAULT 1,
  created_date VARCHAR(20) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS library_issues (
  id INT AUTO_INCREMENT PRIMARY KEY,
  book_id INT NOT NULL,
  student_id INT NOT NULL,
  issue_date VARCHAR(20) NOT NULL,
  due_date VARCHAR(20) NOT NULL,
  return_date VARCHAR(20) DEFAULT NULL,
  late_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'Issued',
  issued_by VARCHAR(120) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS assets (
  id INT AUTO_INCREMENT PRIMARY KEY,
  asset_tag VARCHAR(50) NOT NULL UNIQUE,
  name VARCHAR(160) NOT NULL,
  category VARCHAR(80) NOT NULL DEFAULT 'Electronics',
  location VARCHAR(100) DEFAULT '',
  condition_status VARCHAR(30) NOT NULL DEFAULT 'Good',
  purchase_date VARCHAR(20) DEFAULT '',
  cost DECIMAL(12,2) NOT NULL DEFAULT 0,
  assigned_to VARCHAR(120) DEFAULT '',
  notes TEXT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS student_remarks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  remark_type VARCHAR(30) NOT NULL DEFAULT 'Note',
  title VARCHAR(160) NOT NULL,
  details TEXT,
  remark_date VARCHAR(20) NOT NULL,
  author VARCHAR(120) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS cms_pages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(120) NOT NULL UNIQUE,
  title VARCHAR(180) NOT NULL,
  subtitle VARCHAR(240) DEFAULT '',
  body TEXT NOT NULL,
  cta_label VARCHAR(80) DEFAULT '',
  cta_url VARCHAR(240) DEFAULT '',
  meta_description VARCHAR(260) DEFAULT '',
  published TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  updated_at VARCHAR(30) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS cms_testimonials (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_name VARCHAR(120) NOT NULL,
  course VARCHAR(120) DEFAULT '',
  rating INT NOT NULL DEFAULT 5,
  quote TEXT NOT NULL,
  approved TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_date VARCHAR(20) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS cms_faqs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  question VARCHAR(260) NOT NULL,
  answer TEXT NOT NULL,
  category VARCHAR(80) NOT NULL DEFAULT 'General',
  published TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS cms_gallery (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(160) NOT NULL,
  caption VARCHAR(260) DEFAULT '',
  image_path VARCHAR(300) NOT NULL,
  category VARCHAR(80) NOT NULL DEFAULT 'Campus',
  published TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_date VARCHAR(20) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS cms_messages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  phone VARCHAR(40) DEFAULT '',
  email VARCHAR(160) DEFAULT '',
  subject VARCHAR(180) DEFAULT '',
  message TEXT NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'New',
  created_at VARCHAR(30) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS kiosk_slides (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(180) NOT NULL,
  body TEXT NOT NULL,
  slide_type VARCHAR(40) NOT NULL DEFAULT 'Announcement',
  accent_color VARCHAR(20) NOT NULL DEFAULT 'navy',
  duration_sec INT NOT NULL DEFAULT 10,
  active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  start_date VARCHAR(20) DEFAULT '',
  end_date VARCHAR(20) DEFAULT ''
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS scholarships (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  scheme_type VARCHAR(20) NOT NULL DEFAULT 'percent',
  scheme_value DECIMAL(12,2) NOT NULL DEFAULT 10,
  course VARCHAR(150) DEFAULT '',
  criteria TEXT,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_date VARCHAR(20) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS scholarship_awards (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  scholarship_id INT NOT NULL,
  discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  awarded_date VARCHAR(20) NOT NULL,
  awarded_by VARCHAR(120) NOT NULL,
  note TEXT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS batches (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(140) NOT NULL,
  course VARCHAR(150) NOT NULL,
  shift VARCHAR(30) NOT NULL DEFAULT 'Morning',
  instructor VARCHAR(120) DEFAULT '',
  room VARCHAR(60) DEFAULT '',
  start_date VARCHAR(20) DEFAULT '',
  end_date VARCHAR(20) DEFAULT '',
  capacity INT NOT NULL DEFAULT 25,
  fee_override DECIMAL(12,2) NOT NULL DEFAULT 0,
  status VARCHAR(25) NOT NULL DEFAULT 'Active',
  notes TEXT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS fee_reminders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  channel VARCHAR(30) NOT NULL DEFAULT 'WhatsApp',
  template_name VARCHAR(80) DEFAULT 'Standard',
  message TEXT NOT NULL,
  amount_due DECIMAL(12,2) NOT NULL DEFAULT 0,
  status VARCHAR(25) NOT NULL DEFAULT 'Logged',
  promised_date VARCHAR(20) DEFAULT '',
  sent_by VARCHAR(120) NOT NULL,
  sent_at VARCHAR(30) NOT NULL,
  note TEXT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS alumni (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT DEFAULT NULL,
  name VARCHAR(120) NOT NULL,
  course VARCHAR(150) NOT NULL,
  graduation_year VARCHAR(10) NOT NULL,
  employer VARCHAR(160) DEFAULT '',
  role_title VARCHAR(140) DEFAULT '',
  employment_status VARCHAR(30) NOT NULL DEFAULT 'Employed',
  package_monthly DECIMAL(12,2) NOT NULL DEFAULT 0,
  city VARCHAR(80) DEFAULT '',
  phone VARCHAR(40) DEFAULT '',
  email VARCHAR(160) DEFAULT '',
  placed_date VARCHAR(20) DEFAULT '',
  notes TEXT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS exam_schedules (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(180) NOT NULL,
  course VARCHAR(150) NOT NULL,
  batch VARCHAR(40) NOT NULL DEFAULT 'All',
  exam_date VARCHAR(20) NOT NULL,
  start_time VARCHAR(10) NOT NULL DEFAULT '09:00',
  end_time VARCHAR(10) NOT NULL DEFAULT '11:00',
  room VARCHAR(60) NOT NULL DEFAULT 'Hall A',
  invigilator VARCHAR(120) DEFAULT '',
  total_marks INT NOT NULL DEFAULT 100,
  pass_marks INT NOT NULL DEFAULT 50,
  status VARCHAR(25) NOT NULL DEFAULT 'Scheduled',
  instructions TEXT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS gate_passes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  pass_no VARCHAR(40) NOT NULL UNIQUE,
  student_id INT NOT NULL,
  pass_type VARCHAR(30) NOT NULL DEFAULT 'Early Leave',
  issued_date VARCHAR(20) NOT NULL,
  out_time VARCHAR(10) DEFAULT '',
  expected_return VARCHAR(10) DEFAULT '',
  actual_return VARCHAR(10) DEFAULT '',
  reason TEXT,
  approved_by VARCHAR(120) NOT NULL,
  guardian_notified TINYINT(1) NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'Open'
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS transport_routes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  route_name VARCHAR(140) NOT NULL,
  vehicle_no VARCHAR(40) DEFAULT '',
  driver_name VARCHAR(120) DEFAULT '',
  driver_phone VARCHAR(40) DEFAULT '',
  departure_time VARCHAR(10) DEFAULT '08:00',
  monthly_fee DECIMAL(12,2) NOT NULL DEFAULT 0,
  capacity INT NOT NULL DEFAULT 18,
  stops TEXT,
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS transport_allocations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  route_id INT NOT NULL,
  student_id INT NOT NULL,
  stop_name VARCHAR(120) DEFAULT '',
  monthly_fee DECIMAL(12,2) NOT NULL DEFAULT 0,
  start_date VARCHAR(20) NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'Active',
  note TEXT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS syllabus_units (
  id INT AUTO_INCREMENT PRIMARY KEY,
  course VARCHAR(150) NOT NULL,
  unit_no INT NOT NULL DEFAULT 1,
  title VARCHAR(180) NOT NULL,
  topics TEXT,
  planned_hours DECIMAL(6,1) NOT NULL DEFAULT 4.0,
  instructor VARCHAR(120) DEFAULT '',
  target_date VARCHAR(20) DEFAULT '',
  status VARCHAR(25) NOT NULL DEFAULT 'Pending',
  completed_date VARCHAR(20) DEFAULT '',
  resources_url VARCHAR(300) DEFAULT ''
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS store_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  sku VARCHAR(50) NOT NULL UNIQUE,
  name VARCHAR(160) NOT NULL,
  category VARCHAR(60) NOT NULL DEFAULT 'Books',
  unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
  stock_qty INT NOT NULL DEFAULT 0,
  reorder_level INT NOT NULL DEFAULT 5,
  supplier VARCHAR(140) DEFAULT '',
  updated_at VARCHAR(30) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS store_sales (
  id INT AUTO_INCREMENT PRIMARY KEY,
  receipt_no VARCHAR(50) NOT NULL,
  item_id INT NOT NULL,
  student_id INT DEFAULT NULL,
  qty INT NOT NULL DEFAULT 1,
  unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
  total_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  sale_type VARCHAR(20) NOT NULL DEFAULT 'Sale',
  sale_date VARCHAR(20) NOT NULL,
  sold_by VARCHAR(120) NOT NULL,
  note TEXT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS guardian_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  contact_person VARCHAR(120) NOT NULL,
  phone VARCHAR(40) DEFAULT '',
  channel VARCHAR(30) NOT NULL DEFAULT 'Call',
  topic VARCHAR(40) NOT NULL DEFAULT 'General',
  summary TEXT NOT NULL,
  follow_up_date VARCHAR(20) DEFAULT '',
  status VARCHAR(25) NOT NULL DEFAULT 'Open',
  logged_by VARCHAR(120) NOT NULL,
  log_date VARCHAR(20) NOT NULL
) ENGINE=InnoDB;

-- Multi-Branch System (note: db.php also auto-adds branch_id INT NOT NULL DEFAULT 1
-- to users, students, inquiries, fee_payments, transactions, batches, staff_profiles,
-- assets, store_items, transport_routes, gate_passes, and exam_schedules on first run).
CREATE TABLE IF NOT EXISTS branches (
  id INT AUTO_INCREMENT PRIMARY KEY,
  branch_code VARCHAR(30) NOT NULL UNIQUE,
  name VARCHAR(150) NOT NULL,
  city VARCHAR(80) DEFAULT '',
  address VARCHAR(255) DEFAULT '',
  phone VARCHAR(40) DEFAULT '',
  email VARCHAR(140) DEFAULT '',
  manager_name VARCHAR(120) DEFAULT '',
  opening_hours VARCHAR(120) DEFAULT 'Mon–Sat · 8:00 AM – 6:00 PM',
  status VARCHAR(20) NOT NULL DEFAULT 'Active',
  is_head_office TINYINT(1) NOT NULL DEFAULT 0,
  monthly_target_revenue DECIMAL(12,2) NOT NULL DEFAULT 0,
  notes TEXT,
  created_at VARCHAR(30) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS branch_transfers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  transfer_no VARCHAR(40) NOT NULL UNIQUE,
  student_id INT NOT NULL,
  from_branch_id INT NOT NULL,
  to_branch_id INT NOT NULL,
  transfer_date VARCHAR(20) NOT NULL,
  reason TEXT,
  transferred_by VARCHAR(120) NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'Completed',
  note TEXT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS roles (
  id INT AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(40) NOT NULL UNIQUE,
  name VARCHAR(80) NOT NULL,
  description VARCHAR(255) DEFAULT '',
  login_channel VARCHAR(16) NOT NULL DEFAULT 'cms',
  is_system TINYINT(1) NOT NULL DEFAULT 0,
  permissions_json TEXT,
  created_at VARCHAR(30) NOT NULL,
  updated_at VARCHAR(30) NOT NULL
) ENGINE=InnoDB;

