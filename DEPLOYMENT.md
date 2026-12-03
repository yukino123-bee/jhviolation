# JHCSC Violation Alert System — Production Deployment Guide

## 1. Server Requirements
- PHP 8.2+ with `pdo_mysql`, `openssl`, `mbstring`, `fileinfo` enabled (`display_errors = Off`, `expose_php = Off`).
- MySQL 8.0+ or MariaDB 10.6+ bound to `127.0.0.1` / private network (never expose port `3306` publicly).
- Apache or Nginx with valid HTTPS/TLS certificate (e.g., Let's Encrypt or institutional CA).

## 2. Database Setup (Least Privilege)
1. Import schema and reference categories:
   ```bash
   mysql -u root < database/schema.sql
   mysql -u root < database/sample_data.sql
   ```
2. Create a least-privilege application user (`SELECT, INSERT, UPDATE, DELETE` only — no `DROP`/`ALTER`/`SUPER`):
   ```sql
   CREATE USER 'jhcsc_app'@'127.0.0.1' IDENTIFIED BY '<strong-random-password>';
   GRANT SELECT, INSERT, UPDATE, DELETE ON jhcsc_violation_alert.* TO 'jhcsc_app'@'127.0.0.1';
   FLUSH PRIVILEGES;
   ```
3. Generate the initial DSA / System Administrator account with a strong password (do NOT run `database/seed.php` in production).

## 3. Environment Configuration (`.env`)
1. Copy `.env.example` to `.env` (chmod `600`, owned by web server user).
2. Set `APP_ENV=production` and `APP_URL=https://your-domain`.
3. Generate a fresh 32-byte encryption key:
   ```bash
   php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
   ```
   Store a separate offline copy of `APP_ENCRYPTION_KEY` in a secure institutional vault.

## 4. Network & Web Server Hardening
- Uncomment the HTTP-to-HTTPS redirect and HSTS header in `.htaccess`.
- Confirm direct requests to `/.env`, `/config/database.php`, `/storage/backups/`, `/storage/uploads/`, and `/auth/register.php` all return **HTTP 403**.
- Restrict server firewall to ports `80` (redirect) and `443` (HTTPS) only.

## 5. Backups & Monitoring
- Schedule daily automated backups via DSA Admin (`admin/backups.php`) or `mysqldump` with SHA-256 verification and off-site encrypted storage.
- Test database restoration into a staging database monthly.
- Monitor `storage/logs/php_errors.log` and `System & Security Audit Logs` regularly.
