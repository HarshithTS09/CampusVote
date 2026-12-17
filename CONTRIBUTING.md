# Contributing to CampusVote

Thank you for your interest in contributing to **CampusVote**!

## How to Contribute

1. **Fork the Repository**
   Click **Fork** on [HarshithTS09/CampusVote](https://github.com/HarshithTS09/CampusVote) to create your own copy.

2. **Create a Feature Branch**
   ```bash
   git checkout -b feature/your-feature-name
   ```

3. **Make Your Changes**
   - Follow strict PHP 8+ typing (`declare(strict_types=1);`).
   - Use PDO prepared statements for all database queries.
   - Escape all dynamic HTML output with `e()` (`htmlspecialchars`).
   - Include CSRF tokens (`csrfField()` / `verifyCsrfToken()`) on all state-changing `POST` forms.
   - Never commit credentials, `.env` files, or private student data.

4. **Test Your Changes**
   Run PHP syntax checks and the automated CLI test suites against a local MySQL/MariaDB instance:
   ```bash
   php -l index.php
   php tests/phase3_security_test.php
   php tests/phase4_audit_test.php
   php tests/phase5_results_test.php
   ```

5. **Submit a Pull Request**
   Push your branch to your fork and open a Pull Request against `main` with a clear description of your changes and test results.
