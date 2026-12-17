# CampusVote – Security Architecture

This document describes the security controls implemented in **CampusVote** (PHP 8+, MySQL/MariaDB, PDO).

> **Scope Note:** CampusVote implements defense-in-depth controls appropriate for a college mini-project. It does **not** claim mathematical/cryptographic anonymity (such as homomorphic tallying or mix-nets) or absolute immunity against host/DBA compromise.

---

## 1. Authentication & Password Hashing
- **Password Storage:** Passwords are never stored in plain text. Registration (`register.php`), CLI admin creation (`scripts/create_admin.php`), and CLI password reset (`scripts/reset_admin_password.php`) hash passwords using `password_hash($password, PASSWORD_DEFAULT)` (bcrypt/Argon2 depending on PHP build).
- **Verification & Rehashing:** `login.php` and `admin/login.php` verify credentials with `password_verify()` and transparently upgrade outdated hashes using `password_needs_rehash()`.
- **Account Status:** Logins check `users.is_active = 1` before establishing a session.
- **Uniform Errors:** Login endpoints return generic error messages (`Invalid login credentials.` / `Invalid administrator credentials.`) without disclosing whether an email, USN, or password was wrong.

## 2. Session Management (`includes/auth.php`)
- **Cookie Flags:** `startSecureSession()` configures `session.use_strict_mode = 1`, `session.use_only_cookies = 1`, `HttpOnly = true`, `SameSite = Lax`, and `Secure = true` when served over HTTPS.
- **Session Fixation Protection:** `loginUserSession()` calls `session_regenerate_id(true)` and rotates the CSRF token immediately after authentication.
- **Idle Timeout:** Authenticated sessions expire after **30 minutes** (`SESSION_IDLE_TIMEOUT = 1800`) of inactivity.
- **Live Revalidation:** `requireAuth()` calls `revalidateAuthenticatedUser()`, querying `users.role` and `users.is_active` from MySQL on every protected request and terminating the session if the account was deactivated or its role changed.
- **Logout:** `logout.php` requires `POST` + a valid CSRF token, clears `$_SESSION`, expires the session cookie, and calls `session_destroy()`.

## 3. Login Rate Limiting (`login_attempts`)
- Implemented in `includes/auth.php` (`checkLoginRateLimit()`, `recordFailedLoginAttempt()`, `clearLoginAttempts()`) using the `login_attempts` table (`database/migrations/001_add_login_attempts.sql`).
- Tracks SHA-256 hashes of normalized identifiers (`identifier_hash`) paired with client IP (`ip_address`)—never storing plaintext passwords.
- Locks out repeated failures after **5 failed attempts within 15 minutes**, plus a secondary IP-wide threshold (`15` failures in 15 minutes).
- Clears `(identifier_hash, ip_address)` records upon successful login.

## 4. Role-Based Authorization
- Every protected endpoint calls `requireRole('student', ...)` or `requireRole('admin', ...)` before any database query or HTML output.
- Students attempting to access `admin/*` routes are redirected to `student/dashboard.php`; admins attempting to access `student/*` routes are redirected to `admin/dashboard.php`.
- One-time admin CLI scripts (`scripts/create_admin.php`, `scripts/reset_admin_password.php`) enforce `PHP_SAPI === 'cli'` and return `403 Forbidden` over HTTP.

## 5. CSRF Protection
- `generateCsrfToken()` creates a 256-bit token (`bin2hex(random_bytes(32))`) stored in `$_SESSION['csrf_token']`.
- All state-changing `POST` forms include `csrfField()` and validate submissions via `verifyCsrfToken()` using `hash_equals()`.

## 6. SQL Injection & XSS Prevention
- **PDO Prepared Statements:** `config/database.php` configures `PDO::ATTR_EMULATE_PREPARES => false` and `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`. All dynamic queries use bound parameters.
- **Output Escaping:** Dynamic values rendered into HTML are escaped using `e()` (`htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`). Chart.js data uses `json_encode(..., JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)`.
- **Error Suppression:** `display_errors` and `display_startup_errors` are disabled in `config/database.php` and `includes/auth.php`; exceptions are logged server-side via `error_log()`.

## 7. Voting Transaction & Row Locking (`includes/voting_helpers.php`, `student/vote.php`)
- `castAnonymousBallot()` executes inside a PDO transaction:
  1. Locks the student's `voter_eligibility` row with `SELECT id, has_voted FROM voter_eligibility WHERE election_id = :election_id AND user_id = :user_id LIMIT 1 FOR UPDATE`.
  2. Verifies eligibility and `has_voted = 0`.
  3. Rechecks `elections.status === 'active'` and `NOW()` between `start_datetime` and `end_datetime`.
  4. Verifies `candidates.election_id` matches the target election.
  5. Inserts an anonymous ballot into `votes` with `anonymous_ballot_reference = bin2hex(random_bytes(32))` and **no `user_id`**.
  6. Marks `voter_eligibility.has_voted = 1` and `voted_at = NOW()` (`WHERE id = :id AND has_voted = 0`).
  7. Commits atomically or rolls back on any failure.
- `student/vote.php` also emits `Cache-Control: no-store`, `X-Frame-Options: DENY`, and `X-Content-Type-Options: nosniff`.

## 8. Anonymous Ballot Design & Limitations
- **Separation of Identity and Choice:** `votes` contains no `user_id` column, and `voter_eligibility` contains no `candidate_id` or `anonymous_ballot_reference`. Application logs never record candidate selections or ballot references.
- **Known Limitation (Timing Correlation):** Both `voter_eligibility.voted_at` and `votes.created_at` are recorded at `NOW()` within the same transaction. In low-traffic elections, a database administrator with direct SQL access could correlate timestamps. This is a documented limitation rather than cryptographic anonymity.

## 9. Candidate Photo Upload Validation (`includes/admin_helpers.php`)
- `validateCandidateImageFile()` ignores client filenames/extensions and checks:
  - Actual `filesize()` <= 2 MB (`2 * 1024 * 1024` bytes).
  - `finfo_file(FILEINFO_MIME_TYPE)` restricted to `image/jpeg`, `image/png`, `image/webp`.
  - `getimagesize()` dimension bounds (`1..4096` px) and `IMAGETYPE_*` match (rejecting `.php`, `.svg`, `.html`, and corrupt binaries).
- Generates unpredictable server-side filenames (`bin2hex(random_bytes(16)) . '.' . $ext`) and re-encodes via PHP GD (`reencodeCandidateImage()`) when the `gd` extension is loaded.
- `uploads/candidates/.htaccess` disables PHP/CGI execution and denies `.php`, `.svg`, `.html`, and script extensions.
- `deleteCandidatePhotoFile()` enforces strict `uploads/candidates/<32-hex>.<ext>` matching and canonical `realpath()` containment to prevent path traversal.

## 10. Admin Audit Logging (`includes/audit_helpers.php`, `admin/audit_logs.php`)
- `recordAdminAuditLog()` writes immutable records to `audit_logs` (`database/migrations/002_add_audit_logs.sql`) for admin logins (success/failure), election CRUD/status changes, candidate CRUD, eligibility changes, and results publication.
- Failures in audit logging are caught and logged server-side without repeating or rolling back completed operations.
- `admin/audit_logs.php` is read-only and restricted to `role = 'admin'`.

## 11. Results Publication Access Control (`includes/results_helpers.php`)
- Administrators can view aggregate-only counts and Chart.js analytics (`admin/results/view.php`) for any election, including `active` elections.
- Publishing requires `POST` + CSRF + admin role (`admin/results/publish.php`), `status === 'completed'`, and `NOW() > end_datetime`.
- `student/results.php` enforces `canStudentViewPublishedResults()` (`status === 'published'` and `NOW() > end_datetime`) before querying `votes` or `candidates` tallies, preventing unpublished numbers from appearing in HTML or JavaScript.
