# CampusVote – Security Testing Report

This document summarizes the automated tests, PHP syntax checks, static checks, and remaining manual browser tests for **CampusVote**.

---

## 1. Automated Test Suites (CLI, Isolated Test Databases)

All automated tests run via XAMPP PHP CLI against temporary MySQL databases (`campusvote_test_*`, `campusvote_audit_test_*`, `campusvote_results_test_*`) that are created from `database/campusvote.sql` + migrations and dropped in `finally`. The real `campusvote` database is never modified or truncated.

### Phase 3: Voting Integrity & Upload Security
- **File:** `tests/phase3_security_test.php`
- **Command:** `C:\xampp\php\php.exe tests\phase3_security_test.php`
- **Last Observed Result:** **21 passed, 0 failed, 0 skipped**
  - CSRF: valid token accepted; invalid, null, and empty tokens rejected (4/4).
  - Upload & Path Traversal: > 2 MB file, `.php` disguised as `.jpg`, `.svg` XSS payload, and corrupt binary rejected; valid 1×1 PNG accepted; `../` path traversal blocked in `deleteCandidatePhotoFile()` (6/6).
  - Voting Integrity: ineligible student, `draft`/`scheduled`/`completed` elections, expired time window, invalid candidate ID, cross-election candidate ID, duplicate vote, and concurrent `SELECT ... FOR UPDATE` locked transaction all rejected; eligible student vote recorded; `votes` verified to have no `user_id` column (11/11).

### Phase 4: Admin Audit Logging
- **File:** `tests/phase4_audit_test.php`
- **Command:** `C:\xampp\php\php.exe tests\phase4_audit_test.php`
- **Last Observed Result:** **8 passed, 0 failed**
  - Valid audit entry records accurate `admin_user_id`, `action`, `entity_type`, `entity_id`, and `ip_address`.
  - Empty `action` or `entity_type` rejected safely (`false`); invalid IP sanitized to `NULL`.
  - `audit_logs` schema verified to contain no password, token, ballot reference, or candidate choice columns.
  - Static verification that `admin/audit_logs.php` enforces `requireRole('admin', '..')` and contains no `UPDATE`/`DELETE` on `audit_logs`.

### Phase 5: Results & Publication Security
- **File:** `tests/phase5_results_test.php`
- **Command:** `C:\xampp\php\php.exe tests\phase5_results_test.php`
- **Last Observed Result:** **12 passed, 0 failed**
  - Admin aggregate results: accurate candidate counts, percentages, turnout (75.0%), and pending voters (1).
  - Cross-election vote isolation and zero-vote / zero-eligible division-by-zero safety.
  - Student access blocked for `active` and unpublished `completed` elections; allowed when `published` and past `end_datetime`.
  - Publication guards reject `active`, not-yet-ended `completed`, and duplicate publication; `results_published` audit entry verified.
  - Static verification of `requireRole` and `verifyCsrfToken` on results and publication endpoints.

---

## 2. Static & PHP Syntax Verification

- **PHP Syntax (`php -l`):** Verified across all project PHP files using `C:\xampp\php\php.exe -l`.
- **Auth Guard Audit:** Verified every `admin/*` and `student/*` page enforces `requireRole()`, auth pages enforce `redirectIfAuthenticated()`, and CLI scripts enforce `PHP_SAPI === 'cli'`.

---

## 3. Manual Browser Tests Still Required

Automated CLI tests do not exercise Apache HTTP request handling, browser cookies, or Chart.js rendering. Verify the following in a browser with Apache & MySQL running:

1. **Login Rate Limiting:** Submit 5 wrong passwords on `login.php` and `admin/login.php` and verify the 6th attempt is locked for 15 minutes.
2. **Session Idle Timeout & Live Revocation:**
   - Leave an authenticated session idle for > 30 minutes and verify redirect to `login.php?timeout=1`.
   - Set `users.is_active = 0` in MySQL for a logged-in user and refresh `student/dashboard.php`; verify immediate logout (`login.php?inactive=1`).
3. **Browser CSRF Rejection:** Submit a modified `csrf_token` via browser DevTools on `student/vote.php` and `admin/results/publish.php` and confirm rejection.
4. **Candidate Image Upload in Apache:** Upload a `.jpg`/`.png` and attempt uploading a `.php` or `.svg` file via `admin/candidates/create.php`; verify `.htaccess` blocks direct script execution in `uploads/candidates/`.
5. **Chart.js Rendering:** Inspect `admin/results/view.php` and `student/results.php` (for a published election) in browser DevTools to confirm zero console errors and proper chart rendering.

---

## 4. Limitations & Unverified Controls
- **Apache `httpd.conf` / `php.ini`:** `AllowOverride` for `uploads/candidates/.htaccess` and Apache `gd` extension status depend on your local XAMPP configuration.
- **Offline Charts:** Chart.js is loaded from jsDelivr CDN; numeric tables and progress bars work offline, while canvas charts require internet access.
- **Timestamp Correlation:** `voted_at` and `votes.created_at` share transaction-time precision (`NOW()`), which is a known limitation in low-volume elections.
