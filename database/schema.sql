-- Industrial Attachment Management System: 14 tables. Needs MySQL 8.0.16+ or MariaDB 10.4+.
-- Loaded by bin/install.php, which also creates the database.

CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('coordinator', 'student', 'industrial_supervisor', 'university_supervisor') NOT NULL,
    full_name VARCHAR(120) NOT NULL,
    status ENUM('pending', 'active', 'locked') NOT NULL DEFAULT 'pending',
    session_version INT UNSIGNED NOT NULL DEFAULT 1,
    reset_token_hash CHAR(64) NULL UNIQUE,
    reset_expires_at DATETIME NULL,
    link_sent_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_users_role (role, status)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE login_attempts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(150) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_attempts_email (email, attempted_at),
    KEY idx_attempts_ip (ip_address, attempted_at)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE students (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL UNIQUE,
    student_number VARCHAR(20) NOT NULL UNIQUE,
    programme VARCHAR(100) NOT NULL,
    year_of_study TINYINT UNSIGNED NOT NULL,
    phone VARCHAR(20) NOT NULL,
    preferred_location VARCHAR(80) NOT NULL,
    preferred_field VARCHAR(80) NOT NULL,
    skills VARCHAR(500) NOT NULL DEFAULT '',
    CONSTRAINT fk_students_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT chk_students_year CHECK (year_of_study BETWEEN 1 AND 6)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE organizations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    registration_number VARCHAR(50) NOT NULL UNIQUE,
    industry VARCHAR(80) NOT NULL,
    location VARCHAR(80) NOT NULL,
    contact_email VARCHAR(150) NOT NULL,
    contact_phone VARCHAR(20) NOT NULL,
    required_skills VARCHAR(500) NOT NULL,
    description VARCHAR(1000) NOT NULL DEFAULT '',
    capacity SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    status ENUM('pending', 'approved', 'suspended') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_organizations_status (status, name),
    CONSTRAINT chk_organizations_capacity CHECK (capacity BETWEEN 0 AND 200)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE industrial_supervisors (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL UNIQUE,
    organization_id INT UNSIGNED NOT NULL,
    position VARCHAR(100) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    CONSTRAINT fk_isup_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_isup_org FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE university_supervisors (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL UNIQUE,
    employee_number VARCHAR(30) NOT NULL UNIQUE,
    department VARCHAR(100) NOT NULL,
    CONSTRAINT fk_usup_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- One placement per student. 'pending' rows are proposals that nobody has been told about yet.
CREATE TABLE allocations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL UNIQUE,
    organization_id INT UNSIGNED NOT NULL,
    university_supervisor_id INT UNSIGNED NULL,
    status ENUM('pending', 'confirmed', 'completed') NOT NULL DEFAULT 'pending',
    match_score TINYINT UNSIGNED NULL,
    start_date DATE NOT NULL,
    weeks TINYINT UNSIGNED NOT NULL,
    allocated_by INT UNSIGNED NULL,
    allocated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_allocations_org (organization_id, status),
    CONSTRAINT fk_alloc_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE,
    CONSTRAINT fk_alloc_org FOREIGN KEY (organization_id) REFERENCES organizations (id),
    CONSTRAINT fk_alloc_usup FOREIGN KEY (university_supervisor_id) REFERENCES university_supervisors (id) ON DELETE SET NULL,
    CONSTRAINT fk_alloc_by FOREIGN KEY (allocated_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT chk_alloc_weeks CHECK (weeks BETWEEN 1 AND 52)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE logbooks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    week_number TINYINT UNSIGNED NOT NULL,
    activities TEXT NOT NULL,
    challenges TEXT NOT NULL,
    plans TEXT NOT NULL,
    status ENUM('draft', 'submitted', 'returned', 'reviewed') NOT NULL DEFAULT 'draft',
    submitted_at DATETIME NULL,
    supervisor_comment VARCHAR(2000) NULL,
    reviewed_by INT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    UNIQUE KEY uq_logbook_week (student_id, week_number),
    CONSTRAINT fk_logbook_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE,
    CONSTRAINT fk_logbook_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT chk_logbook_week CHECK (week_number BETWEEN 1 AND 52)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE final_reports (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL UNIQUE,
    stored_name VARCHAR(80) NOT NULL,
    original_name VARCHAR(200) NOT NULL,
    status ENUM('submitted', 'returned', 'reviewed') NOT NULL DEFAULT 'submitted',
    feedback VARCHAR(2000) NULL,
    submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_final_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE industrial_reports (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL UNIQUE,
    supervisor_id INT UNSIGNED NOT NULL,
    attendance TINYINT UNSIGNED NOT NULL,
    technical TINYINT UNSIGNED NOT NULL,
    communication TINYINT UNSIGNED NOT NULL,
    teamwork TINYINT UNSIGNED NOT NULL,
    total TINYINT UNSIGNED GENERATED ALWAYS AS (attendance + technical + communication + teamwork) STORED,
    strengths VARCHAR(2000) NOT NULL,
    improvements VARCHAR(2000) NOT NULL,
    submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ireport_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE,
    CONSTRAINT fk_ireport_sup FOREIGN KEY (supervisor_id) REFERENCES industrial_supervisors (id) ON DELETE CASCADE,
    CONSTRAINT chk_ireport CHECK (attendance BETWEEN 1 AND 10 AND technical BETWEEN 1 AND 10 AND communication BETWEEN 1 AND 10 AND teamwork BETWEEN 1 AND 10)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE university_assessments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    supervisor_id INT UNSIGNED NOT NULL,
    visit_number TINYINT UNSIGNED NOT NULL,
    visit_date DATE NOT NULL,
    presentation TINYINT UNSIGNED NOT NULL,
    project_knowledge TINYINT UNSIGNED NOT NULL,
    attitude TINYINT UNSIGNED NOT NULL,
    total TINYINT UNSIGNED GENERATED ALWAYS AS (presentation + project_knowledge + attitude) STORED,
    comments VARCHAR(2000) NOT NULL,
    submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_visit (student_id, visit_number),
    CONSTRAINT fk_visit_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE,
    CONSTRAINT fk_visit_sup FOREIGN KEY (supervisor_id) REFERENCES university_supervisors (id) ON DELETE CASCADE,
    CONSTRAINT chk_visit CHECK (visit_number IN (1, 2) AND presentation <= 20 AND project_knowledge <= 20 AND attitude <= 10)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE student_company_ratings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    organization_id INT UNSIGNED NOT NULL,
    mentorship TINYINT UNSIGNED NOT NULL,
    environment TINYINT UNSIGNED NOT NULL,
    learning TINYINT UNSIGNED NOT NULL,
    support TINYINT UNSIGNED NOT NULL,
    would_recommend TINYINT(1) NOT NULL,
    comments VARCHAR(2000) NOT NULL DEFAULT '',
    submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_rating (student_id, organization_id),
    CONSTRAINT fk_rating_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE,
    CONSTRAINT fk_rating_org FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE,
    CONSTRAINT chk_rating CHECK (mentorship BETWEEN 1 AND 10 AND environment BETWEEN 1 AND 10 AND learning BETWEEN 1 AND 10 AND support BETWEEN 1 AND 10)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE notifications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    message VARCHAR(1000) NOT NULL,
    link VARCHAR(150) NULL,
    due_date DATE NULL,
    read_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_notifications_user (user_id, read_at, created_at),
    CONSTRAINT fk_notification_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE activity_log (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    action VARCHAR(60) NOT NULL,
    details VARCHAR(500) NOT NULL DEFAULT '',
    ip_address VARCHAR(45) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_activity_time (created_at),
    CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
