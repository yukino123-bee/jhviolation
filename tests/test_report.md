# JHCSC Violation Alert System — Executed Test Report

Executed At: 2026-12-02 17:13:45 PST

| ID | Category | Test Case | Expected | Actual | Result |
|---|---|---|---|---|---|
| SEC-01 | Security | Block direct access to .env, config, storage | HTTP 403 for all 3 | Codes: 403, 403, 403 | **PASS** |
| SEC-02 | Security | Unauthenticated access to DSA dashboard blocked | HTTP 302 to login | Code: 302, Location: /auth/login.php | **PASS** |
| SEC-03 | Security | CSRF token enforced on login POST | HTTP 403 without token | HTTP 403 | **PASS** |
| SEC-04 | Security | SQL injection login attempt rejected | HTTP 200 with error (no redirect) | Code: 200, Error shown: yes | **PASS** |
| FUNC-01 | Functional | Faculty login & dashboard load | 302 to faculty dashboard, then 200 | Login 302 -> /faculty/dashboard.php, Dash 200 | **PASS** |
| SEC-05 | Security | RBAC blocks Faculty from DSA & Verification pages | HTTP 403 on both | DSA: 403, Verif: 403 | **PASS** |
| FUNC-02 | Functional | Violation report submission saved as pending | 302 to view page with Pending Verification | Report ID: 17, View: 200 | **PASS** |
| SEC-06 | Security | XSS payload escaped in rendered report view | Escaped HTML entities, no raw script tag | Properly escaped | **PASS** |
| FUNC-03 | Functional | DSA verification updates status & notifies SCS Dean | status=verified, unread Dean notification >= 1 | status=verified, notifications=1 | **PASS** |
| FUNC-04 | Functional | Dean receives verified SCS violation notification | 200 OK with notification listed | Code: 200 | **PASS** |
| SEC-07 | Security | RBAC blocks Dean from Admin user management | HTTP 403 | HTTP 403 | **PASS** |
| SEC-08 | Security | Student views own portal only; blocked from others | Dashboard 200, Students list 403 | Dash: 200, Students list: 403 | **PASS** |
| SEC-09 | Security | Logout invalidates session immediately | 302 redirect to login after logout | Code: 302, Location: /auth/login.php | **PASS** |
| SEC-10 | Security | Database trigger blocks deletion of audit logs | SQLSTATE 45000 immutable error | Deletion blocked by DB trigger | **PASS** |
| SEC-11 | Security | Student contact info encrypted at rest (AES-256-GCM) | Stored starts with enc:v1: and decrypts | Prefix OK: yes, Decrypted: 0900-000-0001 | **PASS** |
| REC-01 | Recovery | Database backup, SHA-256 verification, and restore test | Checksum valid and restored into temp DB | File: backup_jhcsc_20261202_171343.sql, SHA256 match: yes, Restored users: 8 | **PASS** |

**Summary:** 16 / 16 tests passed.
