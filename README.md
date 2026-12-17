# QR Code-Based Teacher Attendance Monitoring System with Geofencing

A secure, PHP + MySQL web application for Talisay City College that records teacher
attendance through **camera QR-code scanning**, verifies the teacher's **GPS position
against a configurable school geofence**, validates the scan against the teacher's
**official teaching schedule**, and classifies attendance as **Present / Late / Absent /
Substitute Present / Substitute Late** — with a full administrator portal, corrections
and approvals, audit trails, and Excel/PDF reports.

**New in this version:**
- **Real-time dashboard polling** (Feature #20): attendance tables and counters update automatically every ~12 s without manual refresh.
- **System User Management** (Feature #56): super-admin-only page (`admin/users.php`) for creating/managing administrators with roles (Super Admin / Admin / Attendance Operator), self-guard, last-active-super protection, temp password reset, and activity logs.
- **Complete Password Recovery** (Feature #6): secure single-use SHA-256 tokens, SMTP email delivery via vendored PHPMailer (configure via `.env`), local outbox fallback, confirmation email, full audit trail.

**Stack:** PHP 8.2+ · MySQL 8 · PDO · PHP sessions · HTML5 · CSS3 · Vanilla JS ·
Bootstrap-free custom design system · Chart.js · html5-qrcode · Browser Geolocation API.
No Node.js, no npm, no frontend build step. Works on XAMPP / Laragon.

---

## 1. Installation (XAMPP)

1. Copy this folder to `C:\xampp\htdocs\tracking`.
2. Start **Apache** and **MySQL** from the XAMPP Control Panel.
3. Edit `config/database.php` if your MySQL credentials differ:

   ```php
   $dbHost = '127.0.0.1'; $dbName = 'teacher_attendance'; $dbUser = 'root'; $dbPass = 'your-password';
   ```

   A template is provided at `config/config.sample.php` for production deployments.
4. Run the idempotent migration (creates all tables/columns, seeds catalogs and settings,
   **never drops existing data**):

   ```
   C:\xampp\php\php.exe database\migrate.php --create-admin
   ```

   It prints a **one-time random administrator password**. Note it down and change it
   after first login (Admin → System Settings → My Administrator Account).

   *Alternative for a brand-new database:* import `database\tracking_full.sql` via
   phpMyAdmin, then run the same `--create-admin` command.
5. Open **http://localhost/tracking/** — the college landing page.
   - Teacher portal: `frontend/login.php` (register via `frontend/register.html`)
   - Admin portal: **http://localhost/tracking/admin/** (login with the generated credentials)

## 2. Administrator setup checklist

| Step | Page | What to do |
|---|---|---|
| 1 | System Settings → My Administrator Account | Change the generated password |
| 2 | Geofence Configuration | Set school name, coordinates (or "Use My Current Location" on site), radius, max GPS accuracy |
| 3 | Departments / Subjects / Sections / Rooms | Review the seeded catalogs; add your own |
| 4 | Teacher Management / Registration Approvals | Approve pending registrations (assign name + employee ID), or add teachers directly |
| 5 | Assignments & Schedules | Assign teacher → subject + section + room, then add weekly schedules (attendance scans verify against these) |
| 6 | QR Code Management | Generate the campus attendance QR (token shown once — print it) |
| 7 | **System Users** (super admin only) | Create admin/operator accounts; assign roles; reset passwords; view activity |
| 8 | Reports | Daily / weekly / monthly / custom / teacher / department reports with Excel + PDF export |

### Teacher registration → first attendance flow

1. Teacher opens `frontend/register.html` → account is created **pending**.
2. Administrator approves it in **Registration Approvals** (optionally completing the profile).
3. Administrator assigns classes + schedules in **Assignments & Schedules**.
4. Teacher logs in → **Scan QR Attendance** → camera reads the school QR →
   GPS + geofence + schedule verified server-side → time-in recorded (Present/Late).
5. Teacher scans again after class → time-out recorded.
6. Missed classes are marked **Absent** by the scheduled task (below) once the cutoff passes.

## 3. Scheduled tasks (required for Absent + auto Time-out)

### Windows Task Scheduler

Create two basic tasks (Actions → Create Basic Task) that run daily:

| Task | Program/script | Arguments | Trigger |
|---|---|---|---|
| Absence processing | `C:\xampp\php\php.exe` | `C:\xampp\htdocs\tracking\cron\absences.php` | Every 30–60 min (e.g. 06:00–22:00) |
| Automatic time-out | `C:\xampp\php\php.exe` | `C:\xampp\htdocs\tracking\cron\auto-timeout.php` | Every 15–30 min (e.g. 07:00–23:00) |

### Linux cron

```cron
*/30 6-22 * * * /usr/bin/php /var/www/tracking/cron/absences.php
*/20 7-23 * * * /usr/bin/php /var/www/tracking/cron/auto-timeout.php
```

Both scripts are also reachable over HTTP with a token (`cron/absences.php?token=…`,
define `CRON_TOKEN` in the file or the environment) — useful for external uptime
schedulers. The admin dashboard's **Run Absence Check / Run Auto Time-out** buttons call
the same functions on demand.

### What the tasks do

- **absences.php** — for every active assignment's schedule today, past the configurable
  absence cutoff, without a valid attendance record, not cancelled, and not reassigned to a
  substitute → inserts a single `Absent` record (unique key prevents duplicates).
- **auto-timeout.php** — closes attendance records that have a time-in but no time-out once
  the scheduled class end (+ buffer) has passed; records the scheduled end time with
  `time_out_source='auto'`.

## 4. Attendance classification rules (configurable in System Settings)

| Setting | Default | Meaning |
|---|---|---|
| `attendance_grace_period_minutes` | 15 | After schedule start + grace → **Late** |
| `attendance_scan_early_minutes` | 30 | Scanning opens N minutes before class start |
| `attendance_scan_until_minutes` | 30 | Scanning closes N minutes after class end |
| `absence_cutoff_minutes` | 30 | After start + N with no record → **Absent** (cron) |
| `auto_timeout_after_minutes` | 0 | Auto time-out N minutes after class end |
| `max_gps_accuracy_meters` | 100 | Scans with worse accuracy are rejected |
| `qr_default_expiry_days` | 30 | Default QR validity |

Teachers with **no scheduled class** at scan time are rejected with an explanatory message
(attendance is always schedule-verified). Administrators can add manual attendance records
(Corrections & Approvals / Attendance Monitoring) with a mandatory reason.

## 5. Security model

- PDO **prepared statements** everywhere; no string-built SQL from user input.
- `password_hash()` / `password_verify()` (bcrypt/argon2 by PHP default).
- **CSRF tokens** required on every state-changing API call (`X-CSRF-Token` header).
- **Role-based access**: `/admin/*` requires an admin session; teacher APIs reject admins;
  teacher data APIs are scoped to the session owner (foreign IDs → 404).
- **QR tokens**: 256-bit CSPRNG, stored as SHA-256 hashes, status + expiry + max-uses
  checks; the raw token is shown once and embedded in the printed QR.
- **Login rate limiting**: 5 failed attempts / 15 min lockout per email + IP.
- **Audit logging**: admin actions, teacher logins, corrections, QR events — append-only.
- Sessions: HttpOnly + SameSite=Lax cookies, ID regeneration on login, logout destruction.
- Legacy endpoint `backend/api/record-attendance.php` now returns **410 Gone** — attendance
  is only accepted through the fully-validated `attendance-scan.php`.

See `KNOWN_LIMITATIONS.md` for the honest boundary list (GPS spoofing, etc.)
and `TESTING.md` for the 50-scenario test matrix (CLI suite 34/34, HTTP suite 61/61).

## 6. Email configuration (Password Recovery)

The password recovery flow now supports **real SMTP delivery** through the vendored
PHPMailer library (`vendor/phpmailer/phpmailer` — no Composer required). Configure in
`.env` (copy `.env.example`):

```
SMTP_HOST=smtp.example.com
SMTP_PORT=587
SMTP_USERNAME=your-user
SMTP_PASSWORD=your-password
SMTP_ENCRYPTION=tls
MAIL_FROM_ADDRESS=no-reply@tcc.edu
MAIL_FROM_NAME="TCC Attendance System"
```

When `SMTP_HOST` is empty, the system falls back to the local outbox
(`storage/outbox/mail.log`, HTTP-blocked). This fallback is for development only.

## 6. Project map

```
index.php                 College landing page
admin/                    Administrator portal (17 pages, shared layout + guard)
frontend/                 Teacher portal (dashboard, scanner, schedule, history, account)
backend/api/              Teacher + auth JSON endpoints
backend/api/admin/        Admin JSON endpoints (RBAC + CSRF guarded)
cron/                     absences.php + auto-timeout.php (CLI or token-protected HTTP)
database/                 migrate.php (idempotent), tracking_full.sql (fresh install),
                          create-admin via migrate.php, generate_full_sql.php
includes/                 session, functions (Haversine/settings/audit), auth guards,
                          lib/export.php (Excel + PDF writers)
assets/                   CSS design system, admin-common.js, page scripts, images
tests/                    run_api_tests.php (DB-level), run_http_tests.php (end-to-end)
storage/outbox/           Local password-reset links (SMTP not configured) — HTTP-blocked
DEVELOPMENT_PROGRESS.md   Implementation checklist
TESTING.md                Test matrix + results
KNOWN_LIMITATIONS.md      Documented limitations
```

## 7. Re-running tests

```
C:\xampp\php\php.exe tests\run_api_tests.php     # DB-level suite (34 checks)
C:\xampp\php\php.exe tests\run_http_tests.php    # end-to-end suite (61 checks, needs Apache)
```

Both create isolated `httptest_*` / `dbg*` data and clean up after themselves.

## 8. Credits

Design and implementation for Talisay City College — "Building a Smarter and More
Efficient Campus". © 2026.
