# CampusVote – Project Setup Guide

Complete installation and startup instructions for running **CampusVote** on Windows using **XAMPP**.

---

## 1. Requirements
- **XAMPP** with **PHP 8+** and **MySQL / MariaDB** (Apache HTTP Server).
- Modern web browser (Chrome, Edge, Firefox).

## 2. Project Folder Placement
1. Copy or place the `CampusVote` folder into your XAMPP web root:
   - `C:\xampp\htdocs\CampusVote`
   *(If developing in `D:\Campus vote\CampusVote`, sync updated files to `C:\xampp\htdocs\CampusVote` before testing in Apache, or configure an Apache `Alias`/VirtualHost.)*

## 3. Start Apache & MySQL
1. Open **XAMPP Control Panel**.
2. Click **Start** next to **Apache** and **MySQL**.

## 4. Database Creation & SQL Migration Import Order
Import the SQL files in this exact order via **phpMyAdmin** (`http://localhost/phpmyadmin`) or **XAMPP Shell**:

1. `database/campusvote.sql` — Creates the `campusvote` database and core tables (`departments`, `users`, `elections`, `candidates`, `voter_eligibility`, `votes`).
2. `database/migrations/001_add_login_attempts.sql` — Adds `login_attempts` for brute-force rate limiting.
3. `database/migrations/002_add_audit_logs.sql` — Adds `audit_logs` for immutable admin audit logging.

**XAMPP Shell example:**
```bat
cd C:\xampp\htdocs\CampusVote
mysql -u root < database\campusvote.sql
mysql -u root campusvote < database\migrations\001_add_login_attempts.sql
mysql -u root campusvote < database\migrations\002_add_audit_logs.sql
```

## 5. Seed Initial Departments
Run in phpMyAdmin SQL tab (required before students can register):
```sql
USE campusvote;
INSERT INTO departments (department_name, department_code) VALUES
('Computer Science & Engineering', 'CSE'),
('Electronics & Communication', 'ECE'),
('Mechanical Engineering', 'ME');
```

## 6. Database Configuration
Default XAMPP credentials are centralized in `config/database.php`:
- `DB_HOST`: `localhost`
- `DB_NAME`: `campusvote`
- `DB_USER`: `root`
- `DB_PASS`: `""` (empty)

Update `config/database.php` only if your local MySQL uses custom credentials.

## 7. Create the First Administrator (CLI Only)
Open **XAMPP Shell** and run:
```bat
cd C:\xampp\htdocs\CampusVote
C:\xampp\php\php.exe scripts\create_admin.php
```
Enter Full Name, Email, and Password when prompted.
*(To reset an admin password later, run `C:\xampp\php\php.exe scripts\reset_admin_password.php`.)*

## 8. Launch URLs
- **Landing Page:** `http://localhost/CampusVote/`
- **Student Registration:** `http://localhost/CampusVote/register.php`
- **Student Login:** `http://localhost/CampusVote/login.php`
- **Admin Login:** `http://localhost/CampusVote/admin/login.php`

## 9. Common Troubleshooting
- **"Unable to connect to the CampusVote database":** Verify MySQL is running in XAMPP Control Panel and `campusvote` was imported.
- **No departments in `register.php`:** Insert rows into `departments` (Step 5).
- **Rate-limit / Audit log warnings in `error_log`:** Ensure `001_add_login_attempts.sql` and `002_add_audit_logs.sql` were both imported.
- **Candidate photo upload fails:** Ensure `uploads/candidates/` is writable and the file is a valid JPG, PNG, or WEBP under 2 MB.
