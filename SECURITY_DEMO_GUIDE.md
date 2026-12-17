# CampusVote – Faculty Demonstration Guide

This guide provides step-by-step instructions for demonstrating **CampusVote** and its security controls to faculty evaluators.

---

## Pre-Demo Checklist
1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Ensure `database/campusvote.sql`, `database/migrations/001_add_login_attempts.sql`, and `database/migrations/002_add_audit_logs.sql` are imported.
3. Have at least:
   - 1 administrator account (created via `php scripts/create_admin.php`).
   - 2 student accounts (e.g., **Student A** = eligible, **Student B** = not eligible).
   - 1 `active` election with 2+ candidates and **Student A** assigned eligibility.

---

## Demo 1: Unauthorized Admin Access Rejection
- **URL:** `http://localhost/CampusVote/login.php`
- **Steps:**
  1. Sign in as **Student A**.
  2. Manually change the browser address bar to `http://localhost/CampusVote/admin/dashboard.php` and `http://localhost/CampusVote/admin/audit_logs.php`.
- **Expected Behavior:** The server rejects student access via `requireRole('admin', ...)` and immediately redirects back to `student/dashboard.php`.
- **Faculty Talking Point:** Authorization is enforced server-side on every admin page, not merely by hiding links in the UI.

---

## Demo 2: Eligible Voting & Duplicate-Vote Rejection
- **URL:** `http://localhost/CampusVote/student/dashboard.php`
- **Steps:**
  1. As **Student A**, verify the active election shows **Eligible** and a **Vote Now** button.
  2. Click **Vote Now** (`student/vote.php?election_id=<id>`), select a candidate, and confirm submission.
  3. Observe the **Vote Recorded** confirmation and **Already Voted** state.
  4. Refresh or revisit `student/vote.php?election_id=<id>`.
  5. Sign in as **Student B** (not assigned eligibility) and visit `student/dashboard.php` and `student/vote.php?election_id=<id>`.
- **Expected Behavior:**
  - Student A can vote **once**; revisiting shows **Already Voted** without revealing which candidate was selected.
  - Student B sees **Not Eligible** and is blocked from `student/vote.php`.
- **Faculty Talking Point:** Voting uses a MySQL InnoDB transaction with `SELECT ... FOR UPDATE` on `voter_eligibility` to prevent concurrent double voting, while `votes` stores no `user_id`.

---

## Demo 3: CSRF Protection
- **URL:** `http://localhost/CampusVote/student/vote.php?election_id=<id>` (or `admin/elections/create.php`)
- **Steps:**
  1. Open Browser DevTools (`F12` → Elements).
  2. Locate `<input type="hidden" name="csrf_token" value="...">` inside the form and alter one character of `value`.
  3. Submit the form.
- **Expected Behavior:** The server rejects the request with `"Invalid security token. Please refresh the page and try again."` and makes no database changes.
- **Faculty Talking Point:** Every state-changing POST endpoint validates a per-session 256-bit CSRF token using constant-time `hash_equals()`.

---

## Demo 4: Live Admin Analytics vs. Student Published Results
- **URLs:**
  - Admin: `http://localhost/CampusVote/admin/results/index.php`
  - Student: `http://localhost/CampusVote/student/results.php`
- **Steps:**
  1. While the election is **Active**, open `admin/results/view.php?id=<id>` as Admin → show live aggregate turnout, candidate counts, and Chart.js graphs.
  2. In another browser/incognito window, sign in as a Student and open `student/results.php?election_id=<id>` → show `"Results have not yet been published."` (even if inspecting Page Source, no vote counts exist in HTML/JS).
  3. As Admin, verify an **Active** election cannot be published; then transition the election to **Completed** (with `end_datetime` in the past) and click **Publish Official Results**.
  4. Refresh `student/results.php?election_id=<id>` as Student → official tallies and Chart.js chart now appear.
- **Faculty Talking Point:** Students can only view results when `status = 'published'` AND `NOW() > end_datetime`. Publication is logged in `admin/audit_logs.php`.

---

## Demo 5: Explaining Ballot Anonymity Honestly
- **How to Explain to Faculty:**
  - Show `database/campusvote.sql` (or phpMyAdmin Structure): `votes` has `(id, election_id, candidate_id, anonymous_ballot_reference, created_at)` and **no `user_id`**. `voter_eligibility` has `(id, election_id, user_id, has_voted, voted_at)` and **no `candidate_id`**.
  - **Honest Limitation:** Because both `voted_at` and `votes.created_at` record `NOW()` during the same transaction, CampusVote provides **application-level ballot separation**, not cryptographic/mathematical anonymity against a DBA comparing timestamps in low-traffic elections.
