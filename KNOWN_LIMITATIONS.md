# KNOWN LIMITATIONS

Honest documentation of boundaries, trade-offs, and environment-specific behavior.

## 1. GPS spoofing is NOT fully preventable

Browser GPS (Geolocation API) reports whatever the device/OS provides. A technically capable user can:
- Use developer tools to override coordinates,
- Run a mock-location app on Android,
- Use a VPN + manipulated OS location.

The system mitigates this with server-side validation (coordinates must be in range, accuracy within the configured cap, distance computed server-side with Haversine against the configured school point, every attempt logged to `attendance_logs` with IP + user agent) — but it **cannot cryptographically prove** the teacher's physical position. For higher assurance, combine with: school Wi-Fi presence checks, IP/geolocation cross-checks, or supervised kiosk scanning. This limitation is inherent to browser-based geofencing.

## 2. GPS accuracy is weather/device dependent

Indoor fixes can exceed the configured max accuracy (default 100 m). The scanner tells the teacher to move to an open area; administrators can tune `max_gps_accuracy_meters` in Settings → Security Limits or via the geofence page.

## 3. Email delivery requires SMTP configuration

The system now ships with **real SMTP delivery** through the vendored PHPMailer library
(`vendor/phpmailer/phpmailer`, no Composer needed). Configuration is environment-based —
copy `.env.example` to `.env` and set `SMTP_HOST`, `SMTP_PORT`, `SMTP_USERNAME`,
`SMTP_PASSWORD`, `SMTP_ENCRYPTION`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`. Credentials are
never hardcoded or exposed in responses.

When `SMTP_HOST` is empty (default in a fresh XAMPP install), the system falls back to the
local outbox at `storage/outbox/mail.log` (HTTP-blocked via `.htaccess`). In fallback mode
**no email is delivered** — the teacher receives only the generic enumeration-safe message,
and the administrator retrieves the reset link from the outbox. This fallback is for
development only and is documented as such; a `transport=outbox` marker is written to the
audit trail for every fallback send.

Other email notes:
- **Password reset confirmation** emails are sent best-effort after a successful reset.
- **Email change**: marks the address unverified and stores a hashed verification token; no
  verification email is sent (no verification endpoint is exposed — a deliberate scope cut).
- **Account approval notifications**: shown on the teacher's next login attempt, not emailed.

## 4. QR code images are rendered client-side

The server stores only the SHA-256 token hash; the printable QR is generated in the browser with the `qrcode-generator` JS library (XAMPP's PHP build has no `gd`/`imagick`, and Composer is deliberately avoided). Consequence: the raw token must be copied/printed at generation time — it is shown exactly once. Regenerating produces a new token and invalidates the old printed code.

## 5. Excel export format

Exports use SpreadsheetML 2003 XML (`.xls`), which Microsoft Excel and LibreOffice open natively. A ZIP-based `.xlsx` (OOXML) would require PHP's `zip` extension, which this XAMPP build lacks. If you enable `extension=zip` in `php.ini`, the export library could be upgraded later without changing callers.

## 6. PDF export is a compact built-in writer

`includes/lib/export.php` contains a minimal, dependency-free PDF 1.4 writer (Helvetica, tables, pagination). It is suitable for tabular attendance reports but is not a full layout engine (no images, no rich text). It is sufficient for the required daily/monthly/custom/teacher/department reports.

## 7. Automatic processes need a scheduler

Absence marking and automatic time-out run only when `cron/absences.php` and `cron/auto-timeout.php` execute. Without Windows Task Scheduler / cron entries, absences are only marked when an administrator clicks "Run Absence Check" on the dashboard. Teachers keeping browsers open is never required (and never sufficient).

## 8. One scan window per schedule

Attendance is verified against the specific scheduled class (opens N minutes before start, closes N minutes after end — configurable). Teachers without a scheduled class at scan time are rejected with a clear message; administrators can add manual attendance records with a mandatory reason. Legacy pre-upgrade rows are kept as `record_type='scan_log'` and excluded from statistics.

## 9. Development credentials

`config/database.php` currently contains the working local MySQL credentials for this machine. For any deployment, move credentials to `config/config.local.php` (template provided in `config/config.sample.php`), create a dedicated MySQL user with least privileges, and serve over HTTPS (then set `session.cookie_secure`).

## 10. Tested browser matrix is limited

Verified on desktop Chrome (camera + GPS + full admin flows). iOS Safari's camera-in-`<iframe>` quirks and some Android WebView builds may require HTTPS for camera/geolocation — a known browser platform constraint (both APIs require a secure context except on `localhost`).

## 11. Migration is additive only

`database/migrate.php` never drops tables or data. Pre-upgrade attendance rows keep their legacy `status` values (`Outside Geofence`, `Duplicate`, `Failed`) and are preserved as scan logs — they are visible in history but excluded from Present/Late/Absent statistics.
