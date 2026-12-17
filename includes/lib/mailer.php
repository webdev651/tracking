<?php
/**
 * Mail Service — SMTP delivery via vendored PHPMailer with a safe fallback.
 *
 * Configuration (environment or .env — never hardcoded):
 *   SMTP_HOST, SMTP_PORT, SMTP_USERNAME, SMTP_PASSWORD,
 *   SMTP_ENCRYPTION (tls|ssl|none), MAIL_FROM_ADDRESS, MAIL_FROM_NAME
 *
 * Behavior:
 *   - SMTP_HOST set  → real delivery through PHPMailer (SMTP / SMTPS / STARTTLS).
 *   - SMTP_HOST empty → "outbox" transport: the message is written to
 *     storage/outbox/ (HTTP-blocked) and NO email is delivered. Callers must
 *     treat this as fallback only and document it to users.
 *
 * The service never returns or logs passwords or tokens beyond what the
 * caller explicitly places in the message body.
 */

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../env.php';

class MailService
{
    private array $config;

    public function __construct(?array $config = null) {
        $this->config = $config ?? [
            'host'       => (string) (env('SMTP_HOST', '') ?? ''),
            'port'       => (int) (env('SMTP_PORT', '587') ?? 587),
            'username'   => (string) (env('SMTP_USERNAME', '') ?? ''),
            'password'   => (string) (env('SMTP_PASSWORD', '') ?? ''),
            'encryption' => strtolower((string) (env('SMTP_ENCRYPTION', 'tls') ?? 'tls')),
            'from'       => (string) (env('MAIL_FROM_ADDRESS', 'no-reply@localhost') ?? ''),
            'from_name'  => (string) (env('MAIL_FROM_NAME', 'Attendance System') ?? ''),
        ];
    }

    /** True when real SMTP delivery is configured. */
    public function isSmtpConfigured(): bool {
        return $this->config['host'] !== '';
    }

    /**
     * Send an email.
     *
     * @param string $to Recipient address.
     * @param string $subject Subject line.
     * @param string $htmlBody HTML body.
     * @param string|null $textBody Optional plain-text alternative.
     * @return array{sent: bool, transport: string, error: ?string}
     */
    public function send(string $to, string $subject, string $htmlBody, ?string $textBody = null): array {
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['sent' => false, 'transport' => 'none', 'error' => 'Invalid recipient address.'];
        }

        $textBody = $textBody ?? strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $htmlBody));

        if (!$this->isSmtpConfigured()) {
            return $this->outbox($to, $subject, $htmlBody, $textBody, 'SMTP is not configured (.env SMTP_HOST empty)');
        }

        try {
            $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mailer->isSMTP();
            $mailer->Host = $this->config['host'];
            $mailer->Port = $this->config['port'];
            $mailer->CharSet = 'UTF-8';
            $mailer->SMTPAuth = $this->config['username'] !== '';
            if ($mailer->SMTPAuth) {
                $mailer->Username = $this->config['username'];
                $mailer->Password = $this->config['password'];
            }
            $mailer->SMTPSecure = match ($this->config['encryption']) {
                'ssl' => \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS,
                'none' => '',
                default => \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS,
            };
            if ($this->config['encryption'] === 'none') {
                $mailer->SMTPAutoTLS = false;
            }

            $mailer->setFrom($this->config['from'], $this->config['from_name']);
            $mailer->addAddress($to);
            $mailer->Subject = $subject;
            $mailer->isHTML(true);
            $mailer->Body = $htmlBody;
            $mailer->AltBody = $textBody;

            $mailer->send();
            return ['sent' => true, 'transport' => 'smtp', 'error' => null];
        } catch (\Throwable $e) {
            $error = 'SMTP delivery failed: ' . $e->getMessage();
            error_log('MailService SMTP error: ' . $error);
            // Fall back to the outbox so the link is never lost in dev setups.
            return $this->outbox($to, $subject, $htmlBody, $textBody, $error);
        }
    }

    /** Write the message to the HTTP-blocked local outbox. */
    private function outbox(string $to, string $subject, string $htmlBody, string $textBody, string $reason): array {
        $dir = dirname(__DIR__, 2) . '/storage/outbox';
        if (!is_dir($dir)) {
            @mkdir($dir, 0770, true);
        }
        $ht = $dir . '/.htaccess';
        if (!file_exists($ht)) {
            @file_put_contents($ht, "Require all denied\nDeny from all\n");
        }
        $entry = sprintf(
            "[%s] To: %s\nSubject: %s\nNote: %s\n%s\n\n",
            date('Y-m-d H:i:s'),
            $to,
            $subject,
            $reason,
            $textBody
        );
        @file_put_contents($dir . '/mail.log', $entry, FILE_APPEND);
        return ['sent' => false, 'transport' => 'outbox', 'error' => $reason];
    }

    /* -------------------------------------------------- email templates */

    /** Password reset email template. */
    public static function passwordResetTemplate(string $displayName, string $resetLink, int $minutesValid): array {
        $name = htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8');
        $link = htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8');
        $html = <<<HTML
<!DOCTYPE html>
<html><body style="font-family:Segoe UI,Arial,sans-serif;background:#f4f7fb;margin:0;padding:24px;">
 <div style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 2px 10px rgba(11,25,44,.08);">
  <div style="background:#0b192c;color:#ffffff;padding:20px 24px;">
   <h2 style="margin:0;font-size:18px;">QR Attendance System — Password Reset</h2>
  </div>
  <div style="padding:24px;color:#334155;font-size:14px;line-height:1.6;">
   <p>Hi {$name},</p>
   <p>We received a request to reset your teacher account password. Click the button below to choose a new one. The link is valid for <strong>{$minutesValid} minutes</strong> and can be used only once.</p>
   <p style="text-align:center;margin:24px 0;">
    <a href="{$link}" style="background:#008DDA;color:#ffffff;text-decoration:none;padding:12px 24px;border-radius:8px;font-weight:700;display:inline-block;">Reset My Password</a>
   </p>
   <p style="font-size:12px;color:#64748b;word-break:break-all;">If the button does not work, copy this link into your browser:<br>{$link}</p>
   <p style="font-size:12px;color:#64748b;">If you did not request this reset, you can safely ignore this email — your current password remains active.</p>
  </div>
  <div style="background:#f1f5f9;color:#94a3b8;font-size:11px;padding:14px 24px;">
   Talisay City College — QR Code-Based Teacher Attendance Monitoring System with Geofencing
  </div>
 </div>
</body></html>
HTML;
        $text = "Hi {$displayName},\n\nA password reset was requested for your teacher account.\n"
              . "Reset link (valid {$minutesValid} minutes, single use):\n{$resetLink}\n\n"
              . "If you did not request this, ignore this email — your password stays active.\n";
        return ['html' => $html, 'text' => $text];
    }

    /** Password successfully changed notification. */
    public static function passwordChangedTemplate(string $displayName, string $when): array {
        $name = htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8');
        $html = <<<HTML
<!DOCTYPE html>
<html><body style="font-family:Segoe UI,Arial,sans-serif;background:#f4f7fb;margin:0;padding:24px;">
 <div style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 2px 10px rgba(11,25,44,.08);">
  <div style="background:#0b192c;color:#ffffff;padding:20px 24px;"><h2 style="margin:0;font-size:18px;">Your password was changed</h2></div>
  <div style="padding:24px;color:#334155;font-size:14px;line-height:1.6;">
   <p>Hi {$name},</p>
   <p>Your teacher account password was successfully changed on {$when}. If this was not you, contact the administration office immediately.</p>
  </div>
 </div>
</body></html>
HTML;
        $text = "Hi {$displayName},\n\nYour password was changed on {$when}. If this was not you, contact the administration office immediately.\n";
        return ['html' => $html, 'text' => $text];
    }

    /** Administrator password reset by a super admin. */
    public static function adminPasswordResetTemplate(string $displayName, string $tempPassword, string $loginUrl): array {
        $name = htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8');
        $pw = htmlspecialchars($tempPassword, ENT_QUOTES, 'UTF-8');
        $url = htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8');
        $html = <<<HTML
<!DOCTYPE html>
<html><body style="font-family:Segoe UI,Arial,sans-serif;background:#f4f7fb;margin:0;padding:24px;">
 <div style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 2px 10px rgba(11,25,44,.08);">
  <div style="background:#0b192c;color:#ffffff;padding:20px 24px;"><h2 style="margin:0;font-size:18px;">Administrator password reset</h2></div>
  <div style="padding:24px;color:#334155;font-size:14px;line-height:1.6;">
   <p>Hi {$name},</p>
   <p>A super administrator reset your administrator account password. Sign in with the temporary password below and change it right away.</p>
   <p style="text-align:center;margin:20px 0;"><span style="font-family:Consolas,monospace;background:#f1f5f9;border:1px dashed #94a3b8;border-radius:8px;padding:10px 16px;display:inline-block;">{$pw}</span></p>
   <p><a href="{$url}" style="color:#008DDA;font-weight:600;">Open the administrator portal</a></p>
  </div>
 </div>
</body></html>
HTML;
        $text = "Hi {$displayName},\n\nA super administrator reset your administrator password.\nTemporary password: {$tempPassword}\nLogin: {$url}\nChange it immediately after signing in.\n";
        return ['html' => $html, 'text' => $text];
    }
}
