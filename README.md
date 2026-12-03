# JHCSC Violation Alert System

Web-based student violation recording, DSA verification, Dean notification, and analytics system for **Josefina H. Cerilles State College (JHCSC)** (pre-configured for **SCS — School of Computing Studies**).

## Tech Stack
- Backend: PHP 8+ with PDO prepared statements
- Database: MySQL / MariaDB (`utf8mb4`)
- Local Server: PHP Built-in Web Server (`php -S`) + MySQL CLI
- Frontend: HTML5, CSS3, JavaScript, Bootstrap 5, Bootstrap Icons, Chart.js

## Quick Start (PHP CLI + MySQL CLI)

1. Load the schema and reference data (already done on this machine):
   ```powershell
   Get-Content database/schema.sql -Raw | mysql -u root
   Get-Content database/sample_data.sql -Raw | mysql -u root
   php database/seed.php
   ```
2. Start the local server from the project folder:
   ```powershell
   cd C:\Users\cagat\Desktop\Project\jhcsc-violation-alert
   php -S 127.0.0.1:8080 router.php
   ```
3. Open `http://127.0.0.1:8080` in your browser.

## Synthetic Demo Accounts (Local Testing Only)
> Remove or rotate these accounts before production deployment. No real student data is included.

| Role | Username | Password | Scope |
|---|---|---|---|
| Administrator / DSA | `dsa.admin` | `DsaAdmin#2026!` | Full system administration, verification, audit logs, backups |
| Faculty / Staff / Security | `faculty.scs` | `Faculty#2026!` | Submit violation reports and view own submissions |
| Dean (SCS) | `dean.scs` | `ScsDean#2026!` | Receive verified SCS alerts, view verified SCS records & analytics |
| Student (Restricted) | `student.demo1` | `Student#2026!` | Own profile and institution-approved verified status only |

## Security Controls Implemented
- **Authentication & Sessions:** `password_hash()` (`PASSWORD_DEFAULT`), `password_verify()`, transparent rehashing, 10+ char strong password policy, login attempt throttling/lockout, session ID regeneration, inactivity timeout, HttpOnly/SameSite/Secure cookies, POST+CSRF logout.
- **RBAC:** Server-side role verification (`includes/permissions.php`) on every page and action, including report/student/evidence ownership checks.
- **SQLi / XSS / CSRF:** PDO prepared statements (`ATTR_EMULATE_PREPARES => false`), allowlisted sorting, `htmlspecialchars()` escaping, per-session CSRF tokens on all state-changing forms, CSV formula-injection neutralization.
- **File & Secret Protection:** `.env` (git-ignored) with least-privilege DB user `jhcsc_app` (`SELECT, INSERT, UPDATE, DELETE` only), `router.php` + `.htaccess` blocking direct web access to `config/`, `includes/`, `database/`, `storage/`, and `.env`, MIME-validated evidence uploads stored outside public execution paths.
- **Encryption at Rest:** AES-256-GCM encryption for stored student contact details using `APP_ENCRYPTION_KEY`.
- **Immutable Audit Logs:** Every login, failed login, account change, student update, report submission, DSA verification/rejection, notification event, archival, and backup is recorded in `audit_logs`, protected by MariaDB `BEFORE UPDATE` and `BEFORE DELETE` triggers.
- **Backup & Recovery:** One-click SQL backup with SHA-256 integrity verification under `admin/backups.php` (`storage/backups/`).

## Backup & Recovery Procedure
1. Create a backup from **Backup & Recovery** (`admin/backups.php`) or via CLI:
   ```powershell
   mysqldump -u root jhcsc_violation_alert > storage/backups/manual_backup.sql
   ```
2. Verify integrity via the `.sha256` checksum before storing an off-site encrypted copy.
3. Test restore on a staging database before restoring production:
   ```powershell
   mysql -u root -e "CREATE DATABASE IF NOT EXISTS jhcsc_restore_test;"
   Get-Content storage/backups/<backup_file>.sql -Raw | mysql -u root jhcsc_restore_test
   ```

## Automated Tests
Run the full functional, security, and backup/restore test suite anytime:
```powershell
php tests/run_all_tests.php
```
Recorded results are saved to `tests/test_report.md`.

## Production Deployment Checklist
- Configure HTTPS/TLS with a valid certificate and force HTTP-to-HTTPS redirection.
- Set `APP_ENV=production` and `APP_URL=https://...` in `.env`.
- Rotate `DB_PASS`, `APP_ENCRYPTION_KEY`, and remove synthetic demo accounts/records.
- Restrict MySQL/MariaDB to `127.0.0.1` / private network behind a firewall.
- Schedule regular off-site encrypted database backups and test restoration periodically.
- Monitor `storage/logs/php_errors.log` and `audit_logs` for anomalies or outages.
