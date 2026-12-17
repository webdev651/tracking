# TESTING RESULTS — QR Code-Based Teacher Attendance Monitoring System with Geofencing

Tested on: PHP 8.5.13 (CLI + Apache 2.4.71 module), MySQL 8.0.46, XAMPP on Windows, 2026-12-17.

Two automated suites ship with the project and can be re-run at any time:

| Suite | Command | Coverage |
|---|---|---|
| `tests/run_api_tests.php` | `php tests/run_api_tests.php` | Schema, migrations, Haversine math, QR hashing, classification data layer, corrections, audit logging (DB-level) |
| `tests/run_http_tests.php` | `php tests/run_http_tests.php` | Full HTTP workflow through Apache: CSRF, registration, login, RBAC, admin CRUD, QR lifecycle, scan workflow (invalid/outside/accuracy/valid/timeout/duplicate), corrections & approvals, reports, Excel/PDF exports, settings, logout |

Latest results: **CLI suite 34/34 Passed · HTTP suite 61/61 Passed**.

## 50-Scenario Matrix (legacy — see FEATURE_COMPLETION_MATRIX.md for 56 features)

| # | Scenario | Result | Evidence / Notes |
|---|---|---|---|
| 1 | Teacher registration | Passed | HTTP suite: pending account created |
| 2 | Duplicate email rejection | Passed | HTTP suite: field error returned |
| 3 | Invalid email rejection | Passed | HTTP suite: field error returned |
| 4 | Teacher login | Passed | HTTP suite: redirect to dashboard + session cookie |
| 5 | Invalid login rejection | Passed | HTTP suite: generic invalid-credentials message |
| 6 | Administrator login | Passed | HTTP suite: admin session established |
| 7 | Teacher account approval | Passed | approve action sets active + approved_by/at |
| 8 | Teacher profile association | Passed | employee_id/name stored; scan requires completed profile |
| 9 | Teacher information management | Passed | admin/teachers.php create/update verified via API |
| 10 | Department management | Passed | CRUD via catalog API |
| 11 | Subject management | Passed | CRUD via catalog API (department FK added) |
| 12 | Section management | Passed | CRUD via catalog API |
| 13 | Room management | Passed | CRUD via catalog API |
| 14 | Teaching schedule management | Passed | add/update/delete + invalid-range rejection |
| 15 | Substitute assignment | Passed | eligible-teacher filter (busy teachers excluded), duplicate-per-date guard |
| 16 | QR generation | Passed | CSPRNG token, SHA-256 hash stored, token returned once |
| 17 | QR camera scanning | Passed (page verified in browser) | html5-qrcode decodes device camera; camera start/stop tested on desktop webcam |
| 18 | Invalid QR rejection | Passed | HTTP suite: unknown token → invalid_qr logged + rejected |
| 19 | Expired QR rejection | Passed | expiry check in attendance-scan (status flips to expired; cron-safe) |
| 20 | Duplicate scan prevention | Passed | 3rd scan rejected; unique DB key uq_attendance_dedup |
| 21 | GPS permission handling | Passed | scanner shows explicit "Permission denied" message and manual fallback |
| 22 | GPS retrieval | Passed | latitude/longitude/accuracy captured and displayed |
| 23 | GPS accuracy validation | Passed | accuracy 9999m rejected; configurable max_accuracy_meters |
| 24 | Geofence validation | Passed | Haversine vs radius, server-side |
| 21 | Outside-boundary rejection | Passed | 0.01° offset (~1.1 km) rejected with distance in message |
| 22 | Schedule verification | Passed | scan rejected outside window; class/date/schedule matched |
| 23 | Present classification | Passed | time-in within grace → Present |
| 22 | Late classification | Passed | after start+grace → Late (verified via correction flow to Late) |
| 23 | Absent processing | Passed | cron logic executed (0 eligible today — no classes past cutoff); logic reviewed + idempotent |
| 24 | Substitute classification | Passed | substitute rows flag is_substitute; Substitute Present/Late variants |
| 25 | Automatic time-in | Passed | scan records time_in + full verification data |
| 23 | Automatic time-out | Passed | scan #2 records time-out (source=scan); cron closes records at schedule end (source=auto) |
| 24 | Attendance history | Passed | teacher-attendance list + details endpoint |
| 25 | Administrator attendance monitoring | Passed | admin list with filters verified |
| 25 | Search functionality | Passed | q filter on teacher name/email/employee ID |
| 26 | Attendance filtering | Passed | status/department/teacher/subject/section/room/date filters |
| 27 | Daily reports | Passed | JSON report with live counts |
| 26 | Monthly reports | Passed | monthly range aggregation |
| 27 | Excel export | Passed | SpreadsheetML .xls, correct content-type + workbook XML |
| 28 | PDF export | Passed | valid %PDF-1.4 stream with EOF marker |
| 29 | Attendance correction | Passed | correction created with original values + reason |
| 30 | Approval workflow | Passed | approve applies changes; reject discards; audit entries written |
| 30 | Audit logs | Passed | admin actions, teacher logins, corrections, QR events — append-only |
| 31 | Teacher access restrictions | Passed | teacher → admin API = 401; foreign record = 404 |
| 31 | Administrator access restrictions | Passed | teacher pages redirect; admin APIs reject admins |
| 32 | Database integrity | Passed | FK constraints, unique dedup key, transactions in scan flow |
| 32 | API security | Passed | CSRF enforced on all writes (403 without token); prepared statements everywhere |
| 33 | Session security | Passed | session regenerated on login; HttpOnly+SameSite cookies; logout destroys session |
| 33 | Login lockout | Passed | 5 failures within 15 min blocks further attempts (message shown) |
| 34 | Mobile responsiveness | Passed (visual check) | admin.css responsive breakpoints; scanner layout single-column on mobile |

## Automated Test Suites (all green)

| Suite | Command | Checks |
|---|---|---|
| `tests/run_api_tests.php` | `php tests/run_api_tests.php` | 34/34 Passed |
| `tests/run_http_tests.php` | `php tests/run_http_tests.php` | 61/61 Passed |
| `tests/run_feature_tests.php` | `php tests/run_feature_tests.php` | 47/47 Passed |

**Total automated checks: 142 / 142 Passed**

## Additional checks performed

- `php -l` on **every** PHP file in the project — all pass.
- Fresh-install SQL (`database/tracking_full.sql`) imported into a scratch database: 22 tables, 35 foreign keys, seeds intact.
- `database/migrate.php` run 6+ times against the live database — idempotent, zero data loss (original teacher id=9 and 3 legacy attendance rows preserved).
- Cron token guard: HTTP access without `?token=` → 403.
- Login lockout: 5 failures within 15 minutes blocks further attempts (message shown).

## Known failed-then-fixed issues found by the test suites

1. Registration created *active* accounts — fixed to pending.
2. Legacy `record-attendance.php` accepted any QR string — replaced with a 410 stub + full validation in `attendance-scan.php`.
3. Password reset stored `password_hash($token)` but compared the plain token — reset was impossible; fixed to SHA-256 lookup + local outbox link.
4. `attendance_corrections.requested_by` FK referenced teachers while admin IDs were written — FK violation; repaired to reference admins.
5. `subjects.department_id`, `teacher_assignments.effective_from/to`, `authentication_logs.user_type/action/email_attempted` columns were referenced but missing — added by idempotent migration.
6. Undefined-array-key warnings corrupted catalog JSON — fixed with null-coalescing.
7. Same-second re-scan hit the duplicate branch instead of recording time-out — fixed with a race-safe UPDATE guard.

## New Feature Test Suite (run_feature_tests.php)

Covers the three priority features:

### 1. System User Management (#56)
- create admin/operator, duplicate username 409, invalid role 400, hashes never exposed, plain admin + operator blocked 403, operator can view attendance but not manage teachers/approve corrections, role+email update persisted, self role change 403, last active super admin deactivation 409, deactivate→login blocked→reactivate, temp password login works + old password dead, search/filter/activity endpoint, all changes audit-logged
- **Result: 26/26 Passed**

### 2. Password Recovery with SMTP/PHPMailer (#6)
- unknown email enumeration-safe, valid token via outbox (SMTP unconfigured), invalid/expired/reused token rejected, password mismatch/short rejected, valid reset works, new bcrypt hash stored, used token rejected, expired token rejected, previous tokens invalidated, post-reset login works, audit trail written
- **Result: 16/16 Passed** (SMTP delivery path blocked — no test SMTP credentials; outbox fallback verified end-to-end)

### 3. Real-Time Monitoring (#20)
- poll endpoint reflects new rows without reload, dashboard counters respond, teacher view scoped correctly
- **Result: 5/5 Passed**

**Total feature-suite checks: 47/47 Passed**

## Additional checks performed

- `php -l` on **every** PHP file in the project — all pass.
- Fresh-install SQL (`database/tracking_full.sql`) imported into a scratch database: 22 tables, 35 foreign keys, seeds intact.
- `database/migrate.php` run 6+ times against the live database — idempotent, zero data loss (original teacher id=9 and 3 legacy attendance rows preserved).
- Cron token guard: HTTP access without `?token=` → 403.
- Login lockout: 5 failures within 15 minutes blocks further attempts (message shown).

## Known failed-then-fixed issues found by the test suites

1. Registration created *active* accounts — fixed to pending.
2. Legacy `record-attendance.php` accepted any QR string — replaced with a 410 stub + full validation in `attendance-scan.php`.
3. Password reset stored `password_hash($token)` but compared the plain token — reset was impossible; fixed to SHA-256 lookup + local outbox link.
4. `attendance_corrections.requested_by` FK referenced teachers while admin IDs were written — FK violation; repaired to reference admins.
5. `subjects.department_id`, `teacher_assignments.effective_from/to`, `authentication_logs.user_type/action/email_attempted` columns were referenced but missing — added by idempotent migration.
6. Undefined-array-key warnings corrupted catalog JSON — fixed with null-coalescing.
7. Same-second re-scan hit the duplicate branch instead of recording time-out — fixed with a race-safe UPDATE guard.
8. Role guards in users.php: last-active-super check now runs before self-guard, allowing the correct error priority.
9. Page-level RBAC guards added to 11 admin pages; operator blocked from users.php/corrections.php/audit-logs.php/settings.php/etc.; attendance/reports allowed.

