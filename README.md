<p align="center">
  <img src="presentation_assets/diagrams/campusvote-banner.svg" alt="CampusVote Banner" width="100%" />
</p>

<h1 align="center">CampusVote – Student Voting, Administration &amp; Results Management System</h1>

<p align="center">
  A centralized, role-based web application for transparent digital student elections, built with <strong>Core PHP 8+</strong>, <strong>MySQL/MariaDB (PDO)</strong>, <strong>HTML5/CSS3/JavaScript</strong>, and <strong>Chart.js</strong> on <strong>XAMPP (Apache)</strong>.
</p>

<p align="center">
  <a href="https://github.com/HarshithTS09/CampusVote/actions/workflows/php-checks.yml"><img src="https://github.com/HarshithTS09/CampusVote/actions/workflows/php-checks.yml/badge.svg" alt="PHP Checks" /></a>
  <img src="https://img.shields.io/badge/PHP-8%2B-777BB4?logo=php&logoColor=white" alt="PHP 8+" />
  <img src="https://img.shields.io/badge/Database-MySQL%20%2F%20MariaDB-4479A1?logo=mysql&logoColor=white" alt="MySQL / MariaDB" />
  <img src="https://img.shields.io/badge/Charts-Chart.js%204-FF6384?logo=chartdotjs&logoColor=white" alt="Chart.js 4" />
  <img src="https://img.shields.io/badge/Server-XAMPP%20(Apache)-FB7A24?logo=apache&logoColor=white" alt="Apache XAMPP" />
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-MIT-10B981" alt="MIT License" /></a>
</p>

---

## Overview

**CampusVote** digitizes college student council and departmental elections from voter registration and eligibility verification to ballot casting and official result publication. It replaces manual paper ballots and spreadsheet tallies with a structured, auditable web workflow featuring separate **Student** and **Administrator** portals.

Developed as a **VI Semester B.E. Computer Science and Engineering Mini-Project (2026–2027)** at **Channabasaveshwara Institute of Technology, Gubbi, Karnataka**.

---

## Application Preview

| Landing Page | Administrator Dashboard |
| :---: | :---: |
| ![CampusVote Landing Page](presentation_assets/screenshots/home.png) | ![Administrator Dashboard](presentation_assets/screenshots/admin-dashboard.png) |

| Student Dashboard | Ballot Selection Interface |
| :---: | :---: |
| ![Student Dashboard](presentation_assets/screenshots/student-dashboard.png) | ![Voting Page](presentation_assets/screenshots/voting-page.png) |

| Vote Confirmation | Chart.js Analytics |
| :---: | :---: |
| ![Vote Confirmation](presentation_assets/screenshots/vote-confirmation.png) | ![Analytics Charts](presentation_assets/screenshots/analytics.png) |

---

## Implemented Features

- **Student Registration & Authentication (`register.php`, `login.php`):**
  - Server-side validation with unique **USN** and **Email** checks and department selection.
  - Passwords hashed using `password_hash(..., PASSWORD_DEFAULT)` and verified with `password_verify()` + `password_needs_rehash()`.
  - Login rate limiting (`login_attempts`: locks after 5 failed attempts in 15 minutes).
- **Administrator Authentication (`admin/login.php`):**
  - Dedicated role-protected sign-in endpoint with audit logging for both successful and failed attempts.
- **Election Lifecycle Management (`admin/elections/`):**
  - Full lifecycle support: `draft` → `scheduled` → `active` → `completed` → `published`, with database `CHECK (end_datetime > start_datetime)` constraints.
- **Candidate Management (`admin/candidates/`):**
  - Create, edit, and delete candidates with manifestos and validated photo uploads (`<= 2 MB`, `finfo` MIME check, `getimagesize()`, GD re-encoding, and `.htaccess` script execution blocking).
- **Voter Eligibility Management (`admin/eligibility/`):**
  - Explicitly assign eligible students per election (with department filtering) and monitor participation (`has_voted`, `voted_at`).
- **Transactional Voting (`student/vote.php`, `includes/voting_helpers.php`):**
  - Eligible students cast a single vote inside a PDO transaction using `SELECT ... FOR UPDATE` row-level locking to prevent concurrent or duplicate submissions.
- **Publication-Gated Results & Analytics (`admin/results/`, `student/results.php`):**
  - Administrators can monitor live aggregate turnout and Chart.js bar/doughnut graphs.
  - Students can view results **only** after the election reaches `published` status and `NOW() > end_datetime`.
- **Immutable Admin Audit Logging (`admin/audit_logs.php`, `includes/audit_helpers.php`):**
  - Read-only audit trail recording admin logins, election/candidate/eligibility changes, and result publications with IP address and timestamp.

---

## Technology Stack

| Layer | Technology |
| :--- | :--- |
| **Frontend** | HTML5, CSS3 (`assets/css/style.css`), Vanilla JavaScript (`assets/js/app.js`) |
| **Data Visualization** | Chart.js 4 (Bar & Doughnut charts) |
| **Backend** | Core PHP 8+ (`declare(strict_types=1);`, no external framework) |
| **Database** | MySQL / MariaDB (`InnoDB`, `utf8mb4_unicode_ci`) |
| **Database Connectivity** | PHP PDO (`ATTR_EMULATE_PREPARES => false`, `ERRMODE_EXCEPTION`) |
| **Web Server & Local Stack** | Apache HTTP Server via XAMPP |

---

## System Architecture

![System Architecture](presentation_assets/diagrams/system-architecture.svg)

1. **Users & Browser:** Students and Administrators interact over HTTP/HTTPS; the browser holds an `HttpOnly`, `SameSite=Lax` session cookie and renders Chart.js canvases.
2. **HTML5, CSS3 & JS Interface:** Responsive UI forms with hidden CSRF tokens and client-side UX enhancements.
3. **Apache Web Server (XAMPP):** Routes PHP requests and enforces `uploads/candidates/.htaccess` rules.
4. **Core PHP 8+ Application:** Enforces role-based authorization (`requireRole()`), CSRF validation, rate limiting, transactional voting, and audit logging.
5. **PDO Connectivity & MySQL/MariaDB:** Executes prepared statements with bound parameters against the 8-table `campusvote` InnoDB schema.

---

## Database Design

![Database ER Diagram](presentation_assets/diagrams/database-er-diagram.svg)

The schema (`database/campusvote.sql` + `database/migrations/`) consists of **8 InnoDB tables**:

| Table | Purpose |
| :--- | :--- |
| `departments` | Academic departments (`department_name`, `department_code`) used to organize students. |
| `users` | Registered students (`usn`, `department_id`) and administrators (`role`, `password_hash`, `is_active`). |
| `elections` | Election definitions, voting windows (`start_datetime`, `end_datetime`), and lifecycle `status`. |
| `candidates` | Nominees contesting an election (`candidate_name`, `manifesto`, validated `photo` path). |
| `voter_eligibility` | Tracks per-election student eligibility, `has_voted` flag, and `voted_at` timestamp. |
| `votes` | Stores ballot selections (`election_id`, `candidate_id`, `anonymous_ballot_reference`) with **no `user_id` column**. |
| `login_attempts` | Tracks SHA-256 `identifier_hash` + `ip_address` failures for brute-force rate limiting. |
| `audit_logs` | Immutable administrative action log (`admin_user_id`, `action`, `entity_type`, `entity_id`, `details`, `ip_address`). |

<details>
<summary>View phpMyAdmin Database &amp; Votes Table Structure Screenshots</summary>

| phpMyAdmin Database (`campusvote`) | `votes` Table Structure |
| :---: | :---: |
| ![phpMyAdmin Database](presentation_assets/screenshots/phpmyadmin-database.png) | ![Votes Table Structure](presentation_assets/screenshots/database-structure.png) |

</details>

---

## Application Modules & Workflows

| Student Voting Workflow | Administrator Workflow | Authentication Workflow |
| :---: | :---: | :---: |
| ![Student Voting Workflow](presentation_assets/diagrams/student-voting-workflow.svg) | ![Admin Workflow](presentation_assets/diagrams/admin-workflow.svg) | ![Authentication Workflow](presentation_assets/diagrams/authentication-workflow.svg) |

<details>
<summary>View Additional Module Screenshots (Registration, Login, Admin Management &amp; Audit Logs)</summary>

| Student Registration | Student Login | Admin Login |
| :---: | :---: | :---: |
| ![Student Registration](presentation_assets/screenshots/student-registration.png) | ![Student Login](presentation_assets/screenshots/student-login.png) | ![Admin Login](presentation_assets/screenshots/admin-login.png) |

| Election Management | Candidate Management | Voter Eligibility |
| :---: | :---: | :---: |
| ![Election Management](presentation_assets/screenshots/election-management.png) | ![Candidate Management](presentation_assets/screenshots/candidate-management.png) | ![Voter Eligibility](presentation_assets/screenshots/voter-eligibility.png) |

| Admin Results List | Published Student Results | Admin Audit Logs |
| :---: | :---: | :---: |
| ![Admin Results](presentation_assets/screenshots/admin-results.png) | ![Published Results](presentation_assets/screenshots/results-page.png) | ![Audit Logs](presentation_assets/screenshots/audit-logs.png) |

</details>

---

## Security Implementation

CampusVote implements defense-in-depth controls documented in [SECURITY_ARCHITECTURE.md](SECURITY_ARCHITECTURE.md):

- **Password Hashing:** `password_hash($password, PASSWORD_DEFAULT)` and `password_verify()` with `password_needs_rehash()`.
- **Session Hardening:** `session.use_strict_mode = 1`, `HttpOnly`, `SameSite=Lax`, `session_regenerate_id(true)`, **30-minute idle timeout**, and per-request DB `is_active`/`role` revalidation.
- **Brute-Force Rate Limiting:** Locks out repeated failures after **5 failed attempts in 15 minutes** (plus IP-wide threshold) via `login_attempts`.
- **CSRF Validation:** 256-bit per-session tokens verified with `hash_equals()` on all state-changing `POST` forms (including `logout.php`).
- **SQL Injection & XSS Protection:** PDO prepared statements (`ATTR_EMULATE_PREPARES => false`) and `htmlspecialchars()` escaping via `e()`.
- **Candidate Image Upload Validation:** Enforces `<= 2 MB`, `finfo` MIME allowlist (`image/jpeg`, `image/png`, `image/webp`), `getimagesize()`, GD re-encoding, `realpath()` traversal checks, and `uploads/candidates/.htaccess` script execution blocking.
- **Transactional Voting (`SELECT ... FOR UPDATE`):** Atomically verifies eligibility, locks the `voter_eligibility` row, inserts into `votes`, and sets `has_voted = 1`.
- **Application-Level Ballot Separation:** `votes` contains no `user_id` column, and `voter_eligibility` contains no `candidate_id` or `anonymous_ballot_reference`. *(Scope note: CampusVote provides application-level separation rather than cryptographic anonymity such as homomorphic tallying or mix-nets; `voted_at` and `votes.created_at` share transaction-time precision, which is a documented limitation in low-traffic elections.)*

---

## Requirements

- **XAMPP** (Windows) with **Apache HTTP Server** and **PHP 8+** (`pdo_mysql`, `gd`, `fileinfo`, `mbstring` extensions)
- **MySQL / MariaDB** (InnoDB support)
- Modern web browser (Chrome, Edge, or Firefox)
- Internet access for Chart.js 4 CDN canvas rendering *(numeric tables and progress bars work offline)*

---

## Installation Guide

1. **Install XAMPP** and place this repository inside `C:\xampp\htdocs\CampusVote` (or configure an Apache `Alias`).
2. **Start Apache and MySQL** from the XAMPP Control Panel.
   <details>
   <summary>XAMPP Control Panel Screenshot</summary>
   <img src="presentation_assets/screenshots/xampp-control-panel.png" alt="XAMPP Control Panel" width="520" />
   </details>
3. **Create & Import the Database** via phpMyAdmin (`http://localhost/phpmyadmin`) or MySQL CLI in this exact order:
   ```bash
   mysql -u root < database/campusvote.sql
   mysql -u root campusvote < database/migrations/001_add_login_attempts.sql
   mysql -u root campusvote < database/migrations/002_add_audit_logs.sql
   ```
4. **Seed Academic Departments** (required before student registration):
   ```sql
   USE campusvote;
   INSERT INTO departments (department_name, department_code) VALUES
   ('Computer Science and Engineering', 'CSE'),
   ('Electronics and Communication Engineering', 'ECE'),
   ('Mechanical Engineering', 'ME');
   ```
5. **Configure Database Connection:** Default XAMPP settings (`localhost`, `campusvote`, `root`, empty password) are defined in `config/database.php` (see `.env.example` for reference).
6. **Create the Initial Administrator (CLI Only):**
   ```bat
   cd C:\xampp\htdocs\CampusVote
   C:\xampp\php\php.exe scripts\create_admin.php
   ```
   *(Never hardcode admin credentials; `scripts/create_admin.php` and `scripts/reset_admin_password.php` enforce `PHP_SAPI === 'cli'`.)*
7. **Open CampusVote:**
   - Landing Page: `http://localhost/CampusVote/`
   - Student Login: `http://localhost/CampusVote/login.php`
   - Admin Login: `http://localhost/CampusVote/admin/login.php`

---

## Project Folder Structure

```text
CampusVote/
├── .github/workflows/php-checks.yml   # GitHub Actions PHP lint & CLI tests
├── admin/                             # Role-protected Admin Portal
│   ├── candidates/                    # Candidate CRUD & photo upload handling
│   ├── elections/                     # Election lifecycle CRUD & status transitions
│   ├── eligibility/                   # Per-election voter eligibility assignment
│   ├── results/                       # Live analytics & official publication
│   ├── audit_logs.php                 # Read-only immutable admin audit trail
│   ├── dashboard.php                  # Admin overview KPIs & quick actions
│   └── login.php                      # Dedicated administrator login
├── assets/                            # CSS, JS, and vector logo mark
├── config/database.php                # Centralized PDO database connection
├── database/
│   ├── campusvote.sql                 # Core 6-table InnoDB schema
│   └── migrations/                    # 001_login_attempts & 002_audit_logs
├── includes/                          # Auth, CSRF, rate-limit, voting, audit & results helpers
├── presentation_assets/
│   ├── diagrams/                      # SVG technical diagrams & Mermaid (.mmd) sources
│   └── screenshots/                   # Genuine application & infrastructure screenshots
├── scripts/                           # CLI-only admin creation & password reset scripts
├── student/                           # Role-protected Student Portal (dashboard, vote, results)
├── tests/                             # Isolated CLI security, audit, and results test suites
├── uploads/candidates/.htaccess       # Blocks script execution in upload directory
├── index.php / login.php / register.php / logout.php
├── LICENSE / CONTRIBUTING.md / SECURITY.md / CODE_OF_CONDUCT.md
└── README.md
```

---

## Testing

CampusVote includes automated CLI test suites that spin up isolated temporary MySQL databases (`campusvote_test_*`) and drop them in `finally` without touching the real `campusvote` database:

| Check / Test Suite | Command | Observed Result |
| :--- | :--- | :--- |
| **PHP Syntax Validation** | `php -l` across all 36 PHP files | **36 / 36 passed** (0 syntax errors) |
| **Phase 3: Voting & Upload Security** | `php tests/phase3_security_test.php` | **21 / 21 passed** (0 failed, 0 skipped) |
| **Phase 4: Admin Audit Logging** | `php tests/phase4_audit_test.php` | **8 / 8 passed** (0 failed) |
| **Phase 5: Results & Publication** | `php tests/phase5_results_test.php` | **12 / 12 passed** (0 failed) |

> **Testing Scope Note:** The results above reflect automated PHP CLI module tests and syntax checks. Complete manual browser testing across all edge cases, production load testing, and independent third-party security certification have not been performed. See [SECURITY_TESTING.md](SECURITY_TESTING.md) for manual verification steps.

---

## Future Enhancements

*Proposed improvements beyond the current VI Semester implementation:*

- Institutional email / OTP verification during student registration.
- Automated email or SMS notifications for election opening and result publication.
- Stronger privacy-preserving voting techniques (e.g., timestamp decoupling / cryptographic tallying).
- Hardened HTTPS production deployment with TLS and `HSTS`.
- Locally bundled Chart.js assets for 100% offline campus networks.
- Additional WCAG accessibility and keyboard-navigation enhancements.

---

## Team

| Name | USN |
| :--- | :--- |
| **Harshith T S** | `1CG24CS055` |
| **G N Bharath** | `1CG24CS041` |
| **Karthik Chinnu R T** | `1CG24CS067` |

---

## Academic Context

- **Institution:** Channabasaveshwara Institute of Technology, Gubbi, Karnataka
- **Department:** Computer Science and Engineering
- **Course:** VI Semester B.E. Mini-Project
- **Academic Year:** 2026–2027
- **Project Guide:** Mrs. Shobha Agasibagil, M.Tech., Assistant Professor, Department of CSE

---

## License

This project is licensed under the **MIT License** — see the [LICENSE](LICENSE) file for details.

---

## Acknowledgements

We sincerely thank our project guide **Mrs. Shobha Agasibagil**, M.Tech., Assistant Professor, and the **Department of Computer Science and Engineering**, Channabasaveshwara Institute of Technology, Gubbi, for their guidance and support throughout this mini-project.

---

## Disclaimer

CampusVote is an **academic mini-project** developed for educational demonstration in a local XAMPP environment. Before being used for official institutional or production elections, it should undergo further manual testing, independent security review, HTTPS deployment, and server/database hardening.
