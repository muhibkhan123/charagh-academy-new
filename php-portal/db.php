<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function ensure_schema(): void
{
    $pdo = db();
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $autoInc = $driver === 'mysql' ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';

    $queries = [
        "CREATE TABLE IF NOT EXISTS settings (
            setting_key VARCHAR(64) PRIMARY KEY,
            setting_value TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS courses (
            id {$autoInc},
            name VARCHAR(150) NOT NULL UNIQUE,
            default_fee DECIMAL(12,2) NOT NULL DEFAULT 15000,
            duration VARCHAR(60) NOT NULL DEFAULT '3 Months',
            schedule VARCHAR(120) NOT NULL DEFAULT 'Mon-Fri · 9:00 AM',
            instructor VARCHAR(120) DEFAULT '',
            description TEXT DEFAULT ''
        )",
        "CREATE TABLE IF NOT EXISTS users (
            id {$autoInc},
            username VARCHAR(80) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            role VARCHAR(20) NOT NULL DEFAULT 'teacher',
            name VARCHAR(120) NOT NULL,
            email VARCHAR(160) DEFAULT '',
            phone VARCHAR(40) DEFAULT '',
            category VARCHAR(150) DEFAULT NULL,
            student_id INT DEFAULT NULL,
            active INT NOT NULL DEFAULT 1,
            permissions_json TEXT DEFAULT NULL
        )",
        "CREATE TABLE IF NOT EXISTS students (
            id {$autoInc},
            name VARCHAR(120) NOT NULL,
            fname VARCHAR(120) NOT NULL DEFAULT 'Guardian',
            phone VARCHAR(40) DEFAULT '',
            guardian_phone VARCHAR(40) DEFAULT '',
            cnic VARCHAR(40) DEFAULT '',
            address TEXT DEFAULT '',
            gender VARCHAR(16) NOT NULL DEFAULT 'Male',
            category VARCHAR(150) NOT NULL,
            duration VARCHAR(60) NOT NULL DEFAULT '3 Months',
            batch VARCHAR(30) NOT NULL DEFAULT 'Morning',
            total_fee DECIMAL(12,2) NOT NULL DEFAULT 0,
            discount DECIMAL(12,2) NOT NULL DEFAULT 0,
            paid DECIMAL(12,2) NOT NULL DEFAULT 0,
            enroll_date VARCHAR(20) NOT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'Active',
            notes TEXT DEFAULT ''
        )",
        "CREATE TABLE IF NOT EXISTS inquiries (
            id {$autoInc},
            name VARCHAR(120) NOT NULL,
            phone VARCHAR(40) NOT NULL,
            email VARCHAR(160) DEFAULT '',
            course VARCHAR(150) NOT NULL,
            source VARCHAR(50) NOT NULL DEFAULT 'Walk-in',
            status VARCHAR(40) NOT NULL DEFAULT 'New',
            follow_up_date VARCHAR(20) NOT NULL,
            created_date VARCHAR(20) NOT NULL,
            notes TEXT DEFAULT '',
            assigned_to VARCHAR(120) DEFAULT '',
            converted_student_id INT DEFAULT NULL
        )",
        "CREATE TABLE IF NOT EXISTS fee_payments (
            id {$autoInc},
            receipt_no VARCHAR(50) NOT NULL,
            student_id INT NOT NULL,
            student_name VARCHAR(120) NOT NULL,
            course VARCHAR(150) NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            method VARCHAR(40) NOT NULL DEFAULT 'Cash',
            pay_date VARCHAR(20) NOT NULL,
            note TEXT DEFAULT '',
            received_by VARCHAR(120) NOT NULL,
            arrears_after DECIMAL(12,2) NOT NULL DEFAULT 0
        )",
        "CREATE TABLE IF NOT EXISTS installments (
            id {$autoInc},
            student_id INT NOT NULL,
            label VARCHAR(120) NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            due_date VARCHAR(20) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'Pending',
            paid_date VARCHAR(20) DEFAULT NULL,
            receipt_no VARCHAR(50) DEFAULT NULL
        )",
        "CREATE TABLE IF NOT EXISTS attendance (
            id VARCHAR(64) PRIMARY KEY,
            att_date VARCHAR(20) NOT NULL,
            student_id INT NOT NULL,
            course VARCHAR(150) NOT NULL,
            status VARCHAR(20) NOT NULL,
            note TEXT DEFAULT '',
            marked_by VARCHAR(120) NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS timetable (
            id {$autoInc},
            course VARCHAR(150) NOT NULL,
            batch VARCHAR(30) NOT NULL DEFAULT 'Morning',
            days_json TEXT NOT NULL,
            start_time VARCHAR(10) NOT NULL,
            end_time VARCHAR(10) NOT NULL,
            room VARCHAR(60) NOT NULL,
            instructor VARCHAR(120) NOT NULL,
            topic VARCHAR(160) DEFAULT ''
        )",
        "CREATE TABLE IF NOT EXISTS assignments (
            id {$autoInc},
            title VARCHAR(200) NOT NULL,
            course VARCHAR(150) NOT NULL,
            due_date VARCHAR(20) NOT NULL,
            max_marks INT NOT NULL DEFAULT 20,
            instructions TEXT NOT NULL,
            created_by VARCHAR(120) NOT NULL,
            created_date VARCHAR(20) NOT NULL,
            attachment_url TEXT DEFAULT ''
        )",
        "CREATE TABLE IF NOT EXISTS submissions (
            id {$autoInc},
            assignment_id INT NOT NULL,
            student_id INT NOT NULL,
            submitted_date VARCHAR(20) NOT NULL,
            content TEXT NOT NULL,
            link_url TEXT DEFAULT '',
            marks INT DEFAULT NULL,
            feedback TEXT DEFAULT '',
            graded_by VARCHAR(120) DEFAULT '',
            status VARCHAR(20) NOT NULL DEFAULT 'Submitted'
        )",
        "CREATE TABLE IF NOT EXISTS study_materials (
            id {$autoInc},
            title VARCHAR(200) NOT NULL,
            course VARCHAR(150) NOT NULL,
            mat_type VARCHAR(30) NOT NULL DEFAULT 'Notes',
            description TEXT DEFAULT '',
            url TEXT DEFAULT '',
            uploaded_by VARCHAR(120) NOT NULL,
            mat_date VARCHAR(20) NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS staff_profiles (
            id {$autoInc},
            name VARCHAR(120) NOT NULL,
            designation VARCHAR(120) NOT NULL,
            department VARCHAR(150) NOT NULL,
            phone VARCHAR(40) NOT NULL,
            cnic VARCHAR(40) DEFAULT '',
            joining_date VARCHAR(20) NOT NULL,
            monthly_salary DECIMAL(12,2) NOT NULL DEFAULT 0,
            bank_details VARCHAR(200) DEFAULT '',
            active INT NOT NULL DEFAULT 1
        )",
        "CREATE TABLE IF NOT EXISTS payroll_records (
            id {$autoInc},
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
            note TEXT DEFAULT ''
        )",
        "CREATE TABLE IF NOT EXISTS recurring_expenses (
            id {$autoInc},
            title VARCHAR(160) NOT NULL,
            category VARCHAR(80) NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            day_of_month INT NOT NULL DEFAULT 1,
            last_posted_month VARCHAR(10) DEFAULT NULL
        )",
        "CREATE TABLE IF NOT EXISTS mcq_bank (
            id {$autoInc},
            subject VARCHAR(150) NOT NULL,
            question TEXT NOT NULL,
            options_json TEXT NOT NULL,
            correct_idx INT NOT NULL DEFAULT 0
        )",
        "CREATE TABLE IF NOT EXISTS tests (
            id {$autoInc},
            title VARCHAR(200) NOT NULL,
            category VARCHAR(150) NOT NULL,
            start_date VARCHAR(20) NOT NULL,
            start_time VARCHAR(10) NOT NULL DEFAULT '09:00',
            end_date VARCHAR(20) NOT NULL,
            end_time VARCHAR(10) NOT NULL DEFAULT '23:59',
            time_per_question INT NOT NULL DEFAULT 60,
            is_published INT NOT NULL DEFAULT 1,
            enforce_window INT NOT NULL DEFAULT 0,
            shuffle_questions INT NOT NULL DEFAULT 1,
            speech_max_marks INT NOT NULL DEFAULT 10,
            questions_json TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS test_results (
            id {$autoInc},
            test_id INT NOT NULL,
            test_title VARCHAR(200) NOT NULL,
            student_id INT NOT NULL,
            score DECIMAL(8,2) NOT NULL DEFAULT 0,
            total DECIMAL(8,2) NOT NULL DEFAULT 0,
            speech_marks DECIMAL(8,2) NOT NULL DEFAULT 0,
            total_speech_max DECIMAL(8,2) NOT NULL DEFAULT 0,
            speech_category VARCHAR(120) DEFAULT '',
            speech_description TEXT DEFAULT '',
            res_date VARCHAR(20) NOT NULL,
            answers_json TEXT DEFAULT NULL
        )",
        "CREATE TABLE IF NOT EXISTS transactions (
            id {$autoInc},
            tx_type VARCHAR(20) NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            category VARCHAR(80) NOT NULL,
            description TEXT NOT NULL,
            tx_date VARCHAR(20) NOT NULL,
            reference_receipt VARCHAR(60) DEFAULT ''
        )",
        "CREATE TABLE IF NOT EXISTS notices (
            id {$autoInc},
            title VARCHAR(200) NOT NULL,
            body TEXT NOT NULL,
            audience VARCHAR(30) NOT NULL DEFAULT 'Everyone',
            target_course VARCHAR(150) DEFAULT '',
            priority VARCHAR(20) NOT NULL DEFAULT 'Normal',
            pinned INT NOT NULL DEFAULT 0,
            notice_date VARCHAR(20) NOT NULL,
            author VARCHAR(120) NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS audit_logs (
            id {$autoInc},
            action TEXT NOT NULL,
            actor VARCHAR(100) NOT NULL,
            log_time VARCHAR(40) NOT NULL,
            log_type VARCHAR(20) NOT NULL DEFAULT 'info'
        )",
        "CREATE TABLE IF NOT EXISTS staff_attendance (
            id VARCHAR(64) PRIMARY KEY,
            att_date VARCHAR(20) NOT NULL,
            staff_id INT NOT NULL,
            status VARCHAR(20) NOT NULL,
            note TEXT DEFAULT '',
            marked_by VARCHAR(120) NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS leave_requests (
            id {$autoInc},
            student_id INT NOT NULL,
            from_date VARCHAR(20) NOT NULL,
            to_date VARCHAR(20) NOT NULL,
            reason TEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'Pending',
            reviewed_by VARCHAR(120) DEFAULT '',
            review_note TEXT DEFAULT '',
            created_date VARCHAR(20) NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS certificate_issues (
            id {$autoInc},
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
        )",
        "CREATE TABLE IF NOT EXISTS calendar_events (
            id {$autoInc},
            event_date VARCHAR(20) NOT NULL,
            title VARCHAR(200) NOT NULL,
            event_type VARCHAR(40) NOT NULL DEFAULT 'Event',
            course VARCHAR(150) DEFAULT '',
            description TEXT DEFAULT '',
            created_by VARCHAR(120) NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS login_attempts (
            id {$autoInc},
            attempt_key VARCHAR(64) NOT NULL,
            attempted_at VARCHAR(30) NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS tickets (
            id {$autoInc},
            ticket_no VARCHAR(40) NOT NULL UNIQUE,
            student_id INT NOT NULL,
            subject VARCHAR(200) NOT NULL,
            category VARCHAR(60) NOT NULL DEFAULT 'General',
            priority VARCHAR(20) NOT NULL DEFAULT 'Normal',
            status VARCHAR(30) NOT NULL DEFAULT 'Open',
            created_date VARCHAR(20) NOT NULL,
            updated_at VARCHAR(30) NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS ticket_messages (
            id {$autoInc},
            ticket_id INT NOT NULL,
            sender_name VARCHAR(120) NOT NULL,
            sender_role VARCHAR(20) NOT NULL,
            message TEXT NOT NULL,
            sent_at VARCHAR(30) NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS library_books (
            id {$autoInc},
            title VARCHAR(200) NOT NULL,
            author VARCHAR(140) DEFAULT '',
            isbn VARCHAR(60) DEFAULT '',
            category VARCHAR(80) NOT NULL DEFAULT 'General',
            shelf VARCHAR(40) DEFAULT '',
            total_copies INT NOT NULL DEFAULT 1,
            available_copies INT NOT NULL DEFAULT 1,
            created_date VARCHAR(20) NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS library_issues (
            id {$autoInc},
            book_id INT NOT NULL,
            student_id INT NOT NULL,
            issue_date VARCHAR(20) NOT NULL,
            due_date VARCHAR(20) NOT NULL,
            return_date VARCHAR(20) DEFAULT NULL,
            late_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'Issued',
            issued_by VARCHAR(120) NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS assets (
            id {$autoInc},
            asset_tag VARCHAR(50) NOT NULL UNIQUE,
            name VARCHAR(160) NOT NULL,
            category VARCHAR(80) NOT NULL DEFAULT 'Electronics',
            location VARCHAR(100) DEFAULT '',
            condition_status VARCHAR(30) NOT NULL DEFAULT 'Good',
            purchase_date VARCHAR(20) DEFAULT '',
            cost DECIMAL(12,2) NOT NULL DEFAULT 0,
            assigned_to VARCHAR(120) DEFAULT '',
            notes TEXT DEFAULT ''
        )",
        "CREATE TABLE IF NOT EXISTS student_remarks (
            id {$autoInc},
            student_id INT NOT NULL,
            remark_type VARCHAR(30) NOT NULL DEFAULT 'Note',
            title VARCHAR(160) NOT NULL,
            details TEXT DEFAULT '',
            remark_date VARCHAR(20) NOT NULL,
            author VARCHAR(120) NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS cms_pages (
            id {$autoInc},
            slug VARCHAR(120) NOT NULL UNIQUE,
            title VARCHAR(180) NOT NULL,
            subtitle VARCHAR(240) DEFAULT '',
            body TEXT NOT NULL,
            cta_label VARCHAR(80) DEFAULT '',
            cta_url VARCHAR(240) DEFAULT '',
            meta_description VARCHAR(260) DEFAULT '',
            published INT NOT NULL DEFAULT 1,
            sort_order INT NOT NULL DEFAULT 0,
            updated_at VARCHAR(30) NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS cms_testimonials (
            id {$autoInc},
            student_name VARCHAR(120) NOT NULL,
            course VARCHAR(120) DEFAULT '',
            rating INT NOT NULL DEFAULT 5,
            quote TEXT NOT NULL,
            approved INT NOT NULL DEFAULT 1,
            sort_order INT NOT NULL DEFAULT 0,
            created_date VARCHAR(20) NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS cms_faqs (
            id {$autoInc},
            question VARCHAR(260) NOT NULL,
            answer TEXT NOT NULL,
            category VARCHAR(80) NOT NULL DEFAULT 'General',
            published INT NOT NULL DEFAULT 1,
            sort_order INT NOT NULL DEFAULT 0
        )",
        "CREATE TABLE IF NOT EXISTS cms_gallery (
            id {$autoInc},
            title VARCHAR(160) NOT NULL,
            caption VARCHAR(260) DEFAULT '',
            image_path VARCHAR(300) NOT NULL,
            category VARCHAR(80) NOT NULL DEFAULT 'Campus',
            published INT NOT NULL DEFAULT 1,
            sort_order INT NOT NULL DEFAULT 0,
            created_date VARCHAR(20) NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS cms_messages (
            id {$autoInc},
            name VARCHAR(120) NOT NULL,
            phone VARCHAR(40) DEFAULT '',
            email VARCHAR(160) DEFAULT '',
            subject VARCHAR(180) DEFAULT '',
            message TEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'New',
            created_at VARCHAR(30) NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS kiosk_slides (
            id {$autoInc},
            title VARCHAR(180) NOT NULL,
            body TEXT NOT NULL,
            slide_type VARCHAR(40) NOT NULL DEFAULT 'Announcement',
            accent_color VARCHAR(20) NOT NULL DEFAULT 'navy',
            duration_sec INT NOT NULL DEFAULT 10,
            active INT NOT NULL DEFAULT 1,
            sort_order INT NOT NULL DEFAULT 0,
            start_date VARCHAR(20) DEFAULT '',
            end_date VARCHAR(20) DEFAULT ''
        )",
        "CREATE TABLE IF NOT EXISTS scholarships (
            id {$autoInc},
            name VARCHAR(150) NOT NULL,
            scheme_type VARCHAR(20) NOT NULL DEFAULT 'percent',
            scheme_value DECIMAL(12,2) NOT NULL DEFAULT 10,
            course VARCHAR(150) DEFAULT '',
            criteria TEXT DEFAULT '',
            active INT NOT NULL DEFAULT 1,
            created_date VARCHAR(20) NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS scholarship_awards (
            id {$autoInc},
            student_id INT NOT NULL,
            scholarship_id INT NOT NULL,
            discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            awarded_date VARCHAR(20) NOT NULL,
            awarded_by VARCHAR(120) NOT NULL,
            note TEXT DEFAULT ''
        )",
        "CREATE TABLE IF NOT EXISTS batches (
            id {$autoInc},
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
            notes TEXT DEFAULT ''
        )",
        "CREATE TABLE IF NOT EXISTS fee_reminders (
            id {$autoInc},
            student_id INT NOT NULL,
            channel VARCHAR(30) NOT NULL DEFAULT 'WhatsApp',
            template_name VARCHAR(80) DEFAULT 'Standard',
            message TEXT NOT NULL,
            amount_due DECIMAL(12,2) NOT NULL DEFAULT 0,
            status VARCHAR(25) NOT NULL DEFAULT 'Logged',
            promised_date VARCHAR(20) DEFAULT '',
            sent_by VARCHAR(120) NOT NULL,
            sent_at VARCHAR(30) NOT NULL,
            note TEXT DEFAULT ''
        )",
        "CREATE TABLE IF NOT EXISTS alumni (
            id {$autoInc},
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
            notes TEXT DEFAULT ''
        )",
        "CREATE TABLE IF NOT EXISTS exam_schedules (
            id {$autoInc},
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
            instructions TEXT DEFAULT ''
        )",
        "CREATE TABLE IF NOT EXISTS gate_passes (
            id {$autoInc},
            pass_no VARCHAR(40) NOT NULL UNIQUE,
            student_id INT NOT NULL,
            pass_type VARCHAR(30) NOT NULL DEFAULT 'Early Leave',
            issued_date VARCHAR(20) NOT NULL,
            out_time VARCHAR(10) DEFAULT '',
            expected_return VARCHAR(10) DEFAULT '',
            actual_return VARCHAR(10) DEFAULT '',
            reason TEXT DEFAULT '',
            approved_by VARCHAR(120) NOT NULL,
            guardian_notified INT NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'Open'
        )",
        "CREATE TABLE IF NOT EXISTS transport_routes (
            id {$autoInc},
            route_name VARCHAR(140) NOT NULL,
            vehicle_no VARCHAR(40) DEFAULT '',
            driver_name VARCHAR(120) DEFAULT '',
            driver_phone VARCHAR(40) DEFAULT '',
            departure_time VARCHAR(10) DEFAULT '08:00',
            monthly_fee DECIMAL(12,2) NOT NULL DEFAULT 0,
            capacity INT NOT NULL DEFAULT 18,
            stops TEXT DEFAULT '',
            active INT NOT NULL DEFAULT 1
        )",
        "CREATE TABLE IF NOT EXISTS transport_allocations (
            id {$autoInc},
            route_id INT NOT NULL,
            student_id INT NOT NULL,
            stop_name VARCHAR(120) DEFAULT '',
            monthly_fee DECIMAL(12,2) NOT NULL DEFAULT 0,
            start_date VARCHAR(20) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'Active',
            note TEXT DEFAULT ''
        )",
        "CREATE TABLE IF NOT EXISTS syllabus_units (
            id {$autoInc},
            course VARCHAR(150) NOT NULL,
            unit_no INT NOT NULL DEFAULT 1,
            title VARCHAR(180) NOT NULL,
            topics TEXT DEFAULT '',
            planned_hours DECIMAL(6,1) NOT NULL DEFAULT 4.0,
            instructor VARCHAR(120) DEFAULT '',
            target_date VARCHAR(20) DEFAULT '',
            status VARCHAR(25) NOT NULL DEFAULT 'Pending',
            completed_date VARCHAR(20) DEFAULT '',
            resources_url VARCHAR(300) DEFAULT ''
        )",
        "CREATE TABLE IF NOT EXISTS store_items (
            id {$autoInc},
            sku VARCHAR(50) NOT NULL UNIQUE,
            name VARCHAR(160) NOT NULL,
            category VARCHAR(60) NOT NULL DEFAULT 'Books',
            unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
            stock_qty INT NOT NULL DEFAULT 0,
            reorder_level INT NOT NULL DEFAULT 5,
            supplier VARCHAR(140) DEFAULT '',
            updated_at VARCHAR(30) NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS store_sales (
            id {$autoInc},
            receipt_no VARCHAR(50) NOT NULL,
            item_id INT NOT NULL,
            student_id INT DEFAULT NULL,
            qty INT NOT NULL DEFAULT 1,
            unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
            total_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            sale_type VARCHAR(20) NOT NULL DEFAULT 'Sale',
            sale_date VARCHAR(20) NOT NULL,
            sold_by VARCHAR(120) NOT NULL,
            note TEXT DEFAULT ''
        )",
        "CREATE TABLE IF NOT EXISTS guardian_logs (
            id {$autoInc},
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
        )",
        "CREATE TABLE IF NOT EXISTS branches (
            id {$autoInc},
            branch_code VARCHAR(30) NOT NULL UNIQUE,
            name VARCHAR(150) NOT NULL,
            city VARCHAR(80) DEFAULT '',
            address VARCHAR(255) DEFAULT '',
            phone VARCHAR(40) DEFAULT '',
            email VARCHAR(140) DEFAULT '',
            manager_name VARCHAR(120) DEFAULT '',
            opening_hours VARCHAR(120) DEFAULT 'Mon–Sat · 8:00 AM – 6:00 PM',
            status VARCHAR(20) NOT NULL DEFAULT 'Active',
            is_head_office INT NOT NULL DEFAULT 0,
            monthly_target_revenue DECIMAL(12,2) NOT NULL DEFAULT 0,
            notes TEXT DEFAULT '',
            created_at VARCHAR(30) NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS branch_transfers (
            id {$autoInc},
            transfer_no VARCHAR(40) NOT NULL UNIQUE,
            student_id INT NOT NULL,
            from_branch_id INT NOT NULL,
            to_branch_id INT NOT NULL,
            transfer_date VARCHAR(20) NOT NULL,
            reason TEXT DEFAULT '',
            transferred_by VARCHAR(120) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'Completed',
            note TEXT DEFAULT ''
        )",
        "CREATE TABLE IF NOT EXISTS roles (
            id {$autoInc},
            slug VARCHAR(40) NOT NULL UNIQUE,
            name VARCHAR(80) NOT NULL,
            description VARCHAR(255) DEFAULT '',
            login_channel VARCHAR(16) NOT NULL DEFAULT 'cms',
            is_system INT NOT NULL DEFAULT 0,
            permissions_json TEXT DEFAULT NULL,
            created_at VARCHAR(30) NOT NULL,
            updated_at VARCHAR(30) NOT NULL
        )",
    ];

    foreach ($queries as $sql) {
        $pdo->exec($sql);
    }

    // Safe migration for students.photo on pre-existing databases
    try {
        if ($driver === 'mysql') {
            $colChk = $pdo->query("SHOW COLUMNS FROM students LIKE 'photo'")->fetch();
            if (!$colChk) {
                $pdo->exec("ALTER TABLE students ADD COLUMN photo VARCHAR(255) DEFAULT ''");
            }
        } else {
            $cols = $pdo->query('PRAGMA table_info(students)')->fetchAll();
            $hasPhoto = false;
            foreach ($cols as $c) {
                if (($c['name'] ?? '') === 'photo') {
                    $hasPhoto = true;
                    break;
                }
            }
            if (!$hasPhoto) {
                $pdo->exec("ALTER TABLE students ADD COLUMN photo VARCHAR(255) DEFAULT ''");
            }
        }
    } catch (Throwable) {
        // Ignore if already exists
    }

    // Safe runtime migration: add branch_id INT NOT NULL DEFAULT 1 to branch-scoped tables
    $branchTables = [
        'users', 'students', 'inquiries', 'fee_payments', 'transactions',
        'batches', 'staff_profiles', 'assets', 'store_items',
        'transport_routes', 'gate_passes', 'exam_schedules',
    ];
    foreach ($branchTables as $btbl) {
        try {
            $hasBranchCol = false;
            if ($driver === 'mysql') {
                $colChk = $pdo->query("SHOW COLUMNS FROM `{$btbl}` LIKE 'branch_id'")->fetch();
                $hasBranchCol = (bool) $colChk;
            } else {
                $cols = $pdo->query("PRAGMA table_info({$btbl})")->fetchAll();
                foreach ($cols as $c) {
                    if (($c['name'] ?? '') === 'branch_id') {
                        $hasBranchCol = true;
                        break;
                    }
                }
            }
            if (!$hasBranchCol) {
                $pdo->exec("ALTER TABLE {$btbl} ADD COLUMN branch_id INT NOT NULL DEFAULT 1");
            }
        } catch (Throwable) {
            // Ignore if table missing or column already present
        }
    }

    // Ensure baseline settings exist
    $countSettings = (int) $pdo->query('SELECT COUNT(*) FROM settings')->fetchColumn();
    if ($countSettings === 0) {
        $ins = $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)');
        $ins->execute(['name', 'The Charagh Academy']);
        $ins->execute(['tagline', 'English Language & Computer Academy']);
        $ins->execute(['address', 'Main Campus, Bannu']);
        $ins->execute(['email', 'info@charaghacademy.edu.pk']);
        $ins->execute(['mobile', '0300-0000000']);
        $ins->execute(['logo', 'assets/logo.png']);
    }

    // Ensure at least one Head Office branch exists for backward compatibility
    try {
        if ((int) $pdo->query('SELECT COUNT(*) FROM branches')->fetchColumn() === 0) {
            $sRows = $pdo->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
            $sMap = [];
            foreach ($sRows as $sr) {
                $sMap[$sr['setting_key']] = $sr['setting_value'];
            }
            $pdo->prepare('INSERT INTO branches (branch_code, name, city, address, phone, email, manager_name, opening_hours, status, is_head_office, monthly_target_revenue, notes, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([
                    'HQ-01',
                    'Main Campus (HQ)',
                    'Bannu',
                    (string) ($sMap['address'] ?? 'Main Campus, Bannu'),
                    (string) ($sMap['mobile'] ?? '0300-0000000'),
                    (string) ($sMap['email'] ?? 'info@charaghacademy.edu.pk'),
                    'Principal / Admin',
                    'Mon–Sat · 8:00 AM – 6:00 PM',
                    'Active',
                    1,
                    250000,
                    'Primary head office campus (auto-initialized).',
                    date('Y-m-d H:i:s'),
                ]);
        }
    } catch (Throwable) {
        // Ignore if not yet ready
    }

    // Ensure minimum-privilege default RBAC roles exist (never overwrites customized roles)
    try {
        if (function_exists('default_role_definitions')) {
            $now = date('Y-m-d H:i:s');
            $sqlRole = $driver === 'mysql'
                ? 'INSERT IGNORE INTO roles (slug, name, description, login_channel, is_system, permissions_json, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?)'
                : 'INSERT OR IGNORE INTO roles (slug, name, description, login_channel, is_system, permissions_json, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?)';
            $rStmt = $pdo->prepare($sqlRole);
            foreach (default_role_definitions() as $def) {
                $rStmt->execute([
                    $def['slug'],
                    $def['name'],
                    $def['description'],
                    $def['login_channel'],
                    $def['is_system'],
                    json_encode($def['permissions']),
                    $now,
                    $now,
                ]);
            }
        }
    } catch (Throwable) {
        // Ignore if roles table not ready
    }
}

function has_admin_account(): bool
{
    return (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'super_admin'")->fetchColumn() > 0;
}

function seed_sample_data(): void
{
    $pdo = db();
    $today = today_iso();

    if ((int) $pdo->query('SELECT COUNT(*) FROM courses')->fetchColumn() === 0) {
        $stmt = $pdo->prepare('INSERT INTO courses (name, default_fee, duration, schedule, instructor, description) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute(['Computer Science', 18000, '3 Months', 'Mon–Fri · 9:00 AM', 'Sir Kamran', 'Office automation, web basics, and IT fundamentals.']);
        $stmt->execute(['English Language', 12000, '3 Months', 'Mon–Fri · 11:00 AM', 'Ms. Sana', 'Spoken fluency, grammar, and presentation skills.']);
        $stmt->execute(['Graphic Design', 22000, '4 Months', 'Mon–Thu · 2:00 PM', 'Sir Bilal', 'Photoshop, Illustrator, and brand identity design.']);
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM students')->fetchColumn() === 0) {
        $sStmt = $pdo->prepare('INSERT INTO students (name, fname, phone, gender, category, duration, batch, total_fee, discount, paid, enroll_date, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $sStmt->execute(['Ali Raza', 'Muhammad Raza', '0301-1122334', 'Male', 'Computer Science', '3 Months', 'Morning', 18000, 2000, 10000, $today, 'Active']);
        $id1 = (int) $pdo->lastInsertId();
        $sStmt->execute(['Ayesha Khan', 'Tariq Khan', '0302-4455667', 'Female', 'English Language', '3 Months', 'Morning', 12000, 0, 12000, $today, 'Active']);
        $id2 = (int) $pdo->lastInsertId();
        $sStmt->execute(['Hamza Malik', 'Farooq Malik', '0303-7788990', 'Male', 'Graphic Design', '4 Months', 'Afternoon', 22000, 1000, 9000, $today, 'Active']);
        $id3 = (int) $pdo->lastInsertId();

        // Fee receipts & income
        $fp = $pdo->prepare('INSERT INTO fee_payments (receipt_no, student_id, student_name, course, amount, method, pay_date, note, received_by, arrears_after) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $fp->execute(['REC-10001', $id1, 'Ali Raza', 'Computer Science', 10000, 'Cash', $today, 'Admission deposit', 'Administrator', 6000]);
        $fp->execute(['REC-10002', $id2, 'Ayesha Khan', 'English Language', 12000, 'Bank Transfer', $today, 'Full course fee', 'Administrator', 0]);
        $fp->execute(['REC-10003', $id3, 'Hamza Malik', 'Graphic Design', 9000, 'JazzCash', $today, 'First installment', 'Administrator', 12000]);

        $tx = $pdo->prepare('INSERT INTO transactions (tx_type, amount, category, description, tx_date, reference_receipt) VALUES (?, ?, ?, ?, ?, ?)');
        $tx->execute(['income', 10000, 'Student Fees', "Fee payment from Ali Raza (Reg #{$id1})", $today, 'REC-10001']);
        $tx->execute(['income', 12000, 'Student Fees', "Fee payment from Ayesha Khan (Reg #{$id2})", $today, 'REC-10002']);
        $tx->execute(['income', 9000, 'Student Fees', "Fee payment from Hamza Malik (Reg #{$id3})", $today, 'REC-10003']);
        $tx->execute(['expense', 15000, 'Building Rent', 'Campus monthly rent', $today, '']);

        // Installments
        $inst = $pdo->prepare('INSERT INTO installments (student_id, label, amount, due_date, status) VALUES (?, ?, ?, ?, ?)');
        $inst->execute([$id1, 'Second Installment', 6000, date('Y-m-d', strtotime('+15 days')), 'Pending']);
        $inst->execute([$id3, 'Second Installment', 6000, date('Y-m-d', strtotime('-3 days')), 'Pending']);
        $inst->execute([$id3, 'Final Installment', 6000, date('Y-m-d', strtotime('+30 days')), 'Pending']);

        // Sample student portal login account created with a random temporary password if none
        $uStmt = $pdo->prepare('INSERT OR IGNORE INTO users (username, password_hash, role, name, phone, student_id, active) VALUES (?, ?, ?, ?, ?, ?, 1)');
        if (db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $uStmt = $pdo->prepare('INSERT IGNORE INTO users (username, password_hash, role, name, phone, student_id, active) VALUES (?, ?, ?, ?, ?, ?, 1)');
        }
        $tempPass = bin2hex(random_bytes(8));
        $uStmt->execute(["std_{$id1}", password_hash($tempPass, PASSWORD_DEFAULT), 'student', 'Ali Raza', '0301-1122334', $id1]);
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM inquiries')->fetchColumn() === 0) {
        $inq = $pdo->prepare('INSERT INTO inquiries (name, phone, email, course, source, status, follow_up_date, created_date, notes, assigned_to) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $inq->execute(['Zainab Noor', '0311-2233445', 'zainab@example.com', 'English Language', 'WhatsApp', 'Follow-up', $today, $today, 'Asked about morning spoken batch.', 'Front Desk']);
        $inq->execute(['Usman Tariq', '0312-9988776', '', 'Computer Science', 'Walk-in', 'Trial Class', date('Y-m-d', strtotime('+2 days')), $today, 'Scheduled free demo class.', 'Front Desk']);
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM timetable')->fetchColumn() === 0) {
        $tt = $pdo->prepare('INSERT INTO timetable (course, batch, days_json, start_time, end_time, room, instructor, topic) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $tt->execute(['Computer Science', 'Morning', json_encode(['Mon', 'Wed', 'Fri']), '09:00', '10:30', 'Lab 1', 'Sir Kamran', 'Office & Web Basics']);
        $tt->execute(['English Language', 'Morning', json_encode(['Tue', 'Thu', 'Sat']), '11:00', '12:30', 'Room A', 'Ms. Sana', 'Spoken English Practice']);
        $tt->execute(['Graphic Design', 'Afternoon', json_encode(['Mon', 'Tue', 'Thu']), '14:00', '15:30', 'Design Studio', 'Sir Bilal', 'Photoshop & Branding']);
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM staff_profiles')->fetchColumn() === 0) {
        $st = $pdo->prepare('INSERT INTO staff_profiles (name, designation, department, phone, joining_date, monthly_salary, active) VALUES (?, ?, ?, ?, ?, ?, 1)');
        $st->execute(['Sir Kamran', 'Senior Instructor', 'Computer Science', '0300-5551111', $today, 45000]);
        $st->execute(['Ms. Sana', 'English Faculty', 'English Language', '0300-5552222', $today, 38000]);
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM recurring_expenses')->fetchColumn() === 0) {
        $rec = $pdo->prepare('INSERT INTO recurring_expenses (title, category, amount, day_of_month) VALUES (?, ?, ?, ?)');
        $rec->execute(['Campus Building Rent', 'Building Rent', 25000, 1]);
        $rec->execute(['Fiber Internet Bill', 'Internet Bill', 4500, 5]);
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM notices')->fetchColumn() === 0) {
        $nt = $pdo->prepare('INSERT INTO notices (title, body, audience, priority, pinned, notice_date, author) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $nt->execute(['Welcome to the New Term', 'Classes run Monday through Saturday. Please arrive 10 minutes early and carry your student ID card.', 'Everyone', 'Important', 1, $today, 'Administration']);
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM assignments')->fetchColumn() === 0) {
        $as = $pdo->prepare('INSERT INTO assignments (title, course, due_date, max_marks, instructions, created_by, created_date) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $as->execute(['Week 1 Lab: Resume Formatting', 'Computer Science', date('Y-m-d', strtotime('+7 days')), 20, 'Design a clean one-page resume using consistent typography and margins.', 'Sir Kamran', $today]);
        $sm = $pdo->prepare('INSERT INTO study_materials (title, course, mat_type, description, url, uploaded_by, mat_date) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $sm->execute(['Tenses Quick Reference Sheet', 'English Language', 'Notes', 'Summary of all 12 English tenses with daily speaking examples.', '', 'Ms. Sana', $today]);
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM mcq_bank')->fetchColumn() === 0) {
        $mq = $pdo->prepare('INSERT INTO mcq_bank (subject, question, options_json, correct_idx) VALUES (?, ?, ?, ?)');
        $mq->execute(['Computer Science', 'Which shortcut copies selected text on Windows?', json_encode(['Ctrl + X', 'Ctrl + C', 'Ctrl + V', 'Ctrl + Z']), 1]);
        $mq->execute(['Computer Science', 'What does CPU stand for?', json_encode(['Central Process Unit', 'Central Processing Unit', 'Computer Personal Unit', 'Control Program Utility']), 1]);
        $mq->execute(['English Language', 'Choose the correct past tense of "go".', json_encode(['goed', 'gone', 'went', 'going']), 2]);
        $tQs = [
            ['q' => 'Which shortcut copies selected text on Windows?', 'options' => ['Ctrl + X', 'Ctrl + C', 'Ctrl + V', 'Ctrl + Z'], 'correct' => 1, 'marks' => 5],
            ['q' => 'What does CPU stand for?', 'options' => ['Central Process Unit', 'Central Processing Unit', 'Computer Personal Unit', 'Control Program Utility'], 'correct' => 1, 'marks' => 5],
        ];
        $ts = $pdo->prepare('INSERT INTO tests (title, category, start_date, end_date, time_per_question, is_published, enforce_window, shuffle_questions, speech_max_marks, questions_json) VALUES (?, ?, ?, ?, 60, 1, 0, 1, 10, ?)');
        $ts->execute(['Computer Fundamentals Quiz 1', 'Computer Science', $today, date('Y-m-d', strtotime('+30 days')), json_encode($tQs)]);
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM library_books')->fetchColumn() === 0) {
        $lb = $pdo->prepare('INSERT INTO library_books (title, author, isbn, category, shelf, total_copies, available_copies, created_date) VALUES (?,?,?,?,?,?,?,?)');
        $lb->execute(['English Grammar in Use', 'Raymond Murphy', '978-1108457651', 'English Language', 'A-1', 5, 5, $today]);
        $lb->execute(['HTML, CSS & JS Complete Guide', 'Jon Duckett', '978-1118907443', 'Computer Science', 'B-2', 3, 3, $today]);
        $lb->execute(['The Non-Designer Design Book', 'Robin Williams', '978-0133966152', 'Graphic Design', 'C-1', 2, 2, $today]);
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM assets')->fetchColumn() === 0) {
        $as = $pdo->prepare('INSERT INTO assets (asset_tag, name, category, location, condition_status, purchase_date, cost, assigned_to, notes) VALUES (?,?,?,?,?,?,?,?,?)');
        $as->execute(['TCA-PC-001', 'Desktop Workstation Core i5', 'Electronics', 'Lab 1', 'Good', $today, 65000, 'Sir Kamran', '16GB RAM, 512GB SSD']);
        $as->execute(['TCA-PRJ-001', 'HD Multimedia Projector', 'Electronics', 'Room A', 'Good', $today, 48000, 'Ms. Sana', 'Ceiling mounted']);
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM cms_pages')->fetchColumn() === 0) {
        $pg = $pdo->prepare('INSERT INTO cms_pages (slug, title, subtitle, body, cta_label, cta_url, meta_description, published, sort_order, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)');
        $pg->execute([
            'about',
            'About Our Academy',
            'Empowering learners with practical English fluency & modern computing skills',
            "The Charagh Academy delivers hands-on career training led by experienced instructors.\n\nOur small batch sizes, modern computer labs, weekly spoken-English sessions, and verified digital certificates ensure every graduate leaves confident and job-ready.",
            'Apply for Admission',
            'apply.php',
            'Learn about The Charagh Academy courses, mission, and faculty.',
            1, 1, date('Y-m-d H:i:s'),
        ]);
        $pg->execute([
            'scholarships',
            'Scholarships & Discounts',
            'Merit and sibling fee assistance programs',
            "We offer merit-based fee concessions for top-performing applicants as well as sibling discounts for enrolled families.\n\nContact our admissions office during campus hours for eligibility details and application deadlines.",
            'Contact Admissions',
            'website.php#contact',
            'Scholarship and tuition assistance information.',
            1, 2, date('Y-m-d H:i:s'),
        ]);
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM cms_testimonials')->fetchColumn() === 0) {
        $tm = $pdo->prepare('INSERT INTO cms_testimonials (student_name, course, rating, quote, approved, sort_order, created_date) VALUES (?,?,?,?,?,?,?)');
        $tm->execute(['Hassan Ali', 'English Language', 5, 'Within 3 months my confidence in speaking and interviews improved dramatically.', 1, 1, $today]);
        $tm->execute(['Fatima Zahra', 'Computer Science', 5, 'The practical lab classes and helpful faculty made learning web basics effortless.', 1, 2, $today]);
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM cms_faqs')->fetchColumn() === 0) {
        $fq = $pdo->prepare('INSERT INTO cms_faqs (question, answer, category, published, sort_order) VALUES (?,?,?,?,?)');
        $fq->execute(['How do I apply for admission?', 'Click Apply Online, fill in your preferred course and batch, and our admissions team will contact you to complete enrollment.', 'Admissions', 1, 1]);
        $fq->execute(['Are certificates verifiable online?', 'Yes! Every graduate receives a serial-tracked certificate verifiable 24/7 on our public Verification Portal.', 'Certificates', 1, 2]);
        $fq->execute(['Do you offer flexible batch timings?', 'Yes, we offer Morning, Afternoon, Evening, and Weekend batches for most language and IT courses.', 'Schedules', 1, 3]);
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM kiosk_slides')->fetchColumn() === 0) {
        $ks = $pdo->prepare('INSERT INTO kiosk_slides (title, body, slide_type, accent_color, duration_sec, active, sort_order, start_date, end_date) VALUES (?,?,?,?,?,?,?,?,?)');
        $ks->execute(['Admissions Open — New Term', 'Morning, Afternoon & Evening batches available for English Language, Computer Science & Graphic Design.', 'Announcement', 'gold', 10, 1, 1, '', '']);
        $ks->execute(['Verify Your Certificate Online', 'Visit our public Verification Portal anytime using your official TCA-CERT serial number.', 'Highlight', 'navy', 8, 1, 2, '', '']);
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM scholarships')->fetchColumn() === 0) {
        $sc = $pdo->prepare('INSERT INTO scholarships (name, scheme_type, scheme_value, course, criteria, active, created_date) VALUES (?,?,?,?,?,?,?)');
        $sc->execute(['Merit Topper Grant', 'percent', 25, '', '90%+ marks in previous board or admission assessment.', 1, $today]);
        $sc->execute(['Sibling Discount', 'percent', 15, '', 'Enrolled brother or sister studying in the same term.', 1, $today]);
        $sc->execute(['Need-Based Relief', 'fixed', 3000, '', 'Approved by Principal after family fee review.', 1, $today]);
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM batches')->fetchColumn() === 0) {
        $bt = $pdo->prepare('INSERT INTO batches (name, course, shift, instructor, room, start_date, end_date, capacity, fee_override, status, notes) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
        $bt->execute(['CS Morning Batch A', 'Computer Science', 'Morning', 'Sir Kamran', 'Lab 1', $today, date('Y-m-d', strtotime('+90 days')), 25, 0, 'Active', 'Primary morning lab cohort.']);
        $bt->execute(['English Spoken Morning', 'English Language', 'Morning', 'Ms. Sana', 'Room A', $today, date('Y-m-d', strtotime('+90 days')), 20, 0, 'Active', 'Interactive speaking cohort.']);
        $bt->execute(['Graphic Design Afternoon', 'Graphic Design', 'Afternoon', 'Sir Bilal', 'Design Studio', $today, date('Y-m-d', strtotime('+120 days')), 18, 0, 'Active', 'Studio practical cohort.']);
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM exam_schedules')->fetchColumn() === 0) {
        $ex = $pdo->prepare('INSERT INTO exam_schedules (title, course, batch, exam_date, start_time, end_time, room, invigilator, total_marks, pass_marks, status, instructions) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
        $ex->execute(['Mid-Term Practical Exam', 'Computer Science', 'Morning', date('Y-m-d', strtotime('+14 days')), '09:00', '11:00', 'Lab 1', 'Sir Kamran', 100, 50, 'Scheduled', 'Bring student ID & admit card 15 minutes early.']);
        $ex->execute(['Spoken Fluency Assessment', 'English Language', 'Morning', date('Y-m-d', strtotime('+18 days')), '11:00', '12:30', 'Room A', 'Ms. Sana', 50, 25, 'Scheduled', '5-minute individual presentation followed by Q&A.']);
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM alumni')->fetchColumn() === 0) {
        $al = $pdo->prepare('INSERT INTO alumni (student_id, name, course, graduation_year, employer, role_title, employment_status, package_monthly, city, phone, email, placed_date, notes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $al->execute([null, 'Hassan Ali', 'English Language', date('Y', strtotime('-1 year')), 'Apex Call Solutions', 'Team Lead', 'Employed', 65000, 'Islamabad', '0310-1234567', '', $today, 'Completed spoken fluency & interview prep.']);
        $al->execute([null, 'Fatima Zahra', 'Graphic Design', date('Y', strtotime('-1 year')), 'Freelance Studio', 'Brand Designer', 'Self-Employed', 80000, 'Bannu', '0315-7654321', '', $today, 'Top-rated freelance identity designer.']);
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM transport_routes')->fetchColumn() === 0) {
        $tr = $pdo->prepare('INSERT INTO transport_routes (route_name, vehicle_no, driver_name, driver_phone, departure_time, monthly_fee, capacity, stops, active) VALUES (?,?,?,?,?,?,?,?,?)');
        $tr->execute(['Route A — City Center Loop', 'BNA-402', 'Imran Khan', '0304-5559901', '07:45', 2500, 18, 'Town Hall, Main Chowk, Railway Road, Campus', 1]);
        $tr->execute(['Route B — Cantt Express', 'BNA-718', 'Nadeem Shah', '0305-5559902', '08:00', 3000, 16, 'Cantt Gate, Stadium Road, College Stop, Campus', 1]);
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM syllabus_units')->fetchColumn() === 0) {
        $sy = $pdo->prepare('INSERT INTO syllabus_units (course, unit_no, title, topics, planned_hours, instructor, target_date, status, completed_date, resources_url) VALUES (?,?,?,?,?,?,?,?,?,?)');
        $sy->execute(['Computer Science', 1, 'Computer Fundamentals & OS', 'Hardware, Windows shortcuts, file management, safety.', 6, 'Sir Kamran', $today, 'Completed', $today, '']);
        $sy->execute(['Computer Science', 2, 'MS Office Automation', 'Word formatting, Excel formulas, PowerPoint decks.', 12, 'Sir Kamran', date('Y-m-d', strtotime('+14 days')), 'In Progress', '', '']);
        $sy->execute(['Computer Science', 3, 'Web Basics (HTML & CSS)', 'Semantic pages, layouts, responsive styling.', 16, 'Sir Kamran', date('Y-m-d', strtotime('+45 days')), 'Pending', '', '']);
        $sy->execute(['English Language', 1, 'Core Grammar & Tenses', 'Sentence patterns, 12 tenses, common corrections.', 10, 'Ms. Sana', $today, 'Completed', $today, '']);
        $sy->execute(['English Language', 2, 'Spoken Fluency & Roleplay', 'Daily dialogues, presentations, interview prep.', 14, 'Ms. Sana', date('Y-m-d', strtotime('+21 days')), 'In Progress', '', '']);
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM store_items')->fetchColumn() === 0) {
        $si = $pdo->prepare('INSERT INTO store_items (sku, name, category, unit_price, stock_qty, reorder_level, supplier, updated_at) VALUES (?,?,?,?,?,?,?,?)');
        $now = date('Y-m-d H:i:s');
        $si->execute(['TCA-BK-01', 'English Fluency Workbook', 'Books', 450, 28, 8, 'Academy Press', $now]);
        $si->execute(['TCA-BK-02', 'IT Fundamentals Lab Manual', 'Books', 600, 18, 6, 'TechPrint', $now]);
        $si->execute(['TCA-ST-01', 'Official Academy Notebook', 'Stationery', 180, 4, 10, 'City Stationers', $now]);
        $si->execute(['TCA-CR-01', 'ID Card Lanyard & Holder', 'Uniform', 150, 35, 10, 'Campus Store', $now]);
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM branches')->fetchColumn() <= 1) {
        $brChk = $pdo->prepare('SELECT COUNT(*) FROM branches WHERE branch_code = ?');
        $brChk->execute(['BR-02']);
        if ((int) $brChk->fetchColumn() === 0) {
            $pdo->prepare('INSERT INTO branches (branch_code, name, city, address, phone, email, manager_name, opening_hours, status, is_head_office, monthly_target_revenue, notes, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([
                    'BR-02',
                    'City Campus',
                    'Bannu',
                    'University Road, Near City Plaza',
                    '0300-1122002',
                    'city@charaghacademy.edu.pk',
                    'Sir Bilal',
                    'Mon–Sat · 9:00 AM – 7:00 PM',
                    'Active',
                    0,
                    150000,
                    'Satellite branch for Evening IT & Spoken English cohorts.',
                    date('Y-m-d H:i:s'),
                ]);
        }
    }
}
