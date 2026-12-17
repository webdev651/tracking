<?php
/**
 * Admin QR Code Management API
 *
 * QR tokens are generated cryptographically (random_bytes). The database
 * stores ONLY the SHA-256 hash of the token; the raw token is shown once
 * after generation and is embedded in the printable QR image (client-side).
 *
 * GET  ?action=list                    -> all QR codes with metadata
 * GET  ?action=activities              -> recent scan activity (attendance_logs)
 * POST action=generate  {name?, expires_at?|expires_days?, max_uses?}
 *         -> returns the raw token exactly once
 * POST action=activate  {id}
 * POST action=deactivate {id}
 * POST action=revoke    {id}
 * POST action=regenerate {id}  -> new token for the same row, resets counters
 * POST action=delete    {id}
 */

require_once __DIR__ . '/_bootstrap.php';
$adminId = admin_guard();
require_role('admin');
$pdo = getDbConnection();

$in = get_input();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $method === 'GET' ? ($_GET['action'] ?? 'list') : ($in['action'] ?? '');

try {
    /* ------------------------------------------------------------- list (GET) */
    if ($action === 'list') {
        // auto-expire rows whose expiry passed
        $pdo->exec("UPDATE qr_codes SET status = 'expired' WHERE status = 'active' AND expires_at IS NOT NULL AND expires_at < NOW()");

        $stmt = $pdo->query(
            "SELECT q.*, a.username AS created_by_name
             FROM qr_codes q LEFT JOIN admins a ON a.id = q.created_by
             ORDER BY q.created_at DESC"
        );
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            unset($r['token_hash']); // never expose the hash
        }
        unset($r);

        json_response(['success' => true, 'data' => ['qr_codes' => $rows]]);
    }

    /* ------------------------------------------------------------- scan activity */
    if ($action === 'activities') {
        $stmt = $pdo->query(
            "SELECT al.*, CONCAT(COALESCE(t.first_name,''),' ',COALESCE(t.last_name,'')) AS teacher_name, t.employee_id
             FROM attendance_logs al
             JOIN teachers t ON t.id = al.teacher_id
             ORDER BY al.scan_timestamp DESC LIMIT 100"
        );
        json_response(['success' => true, 'data' => ['activities' => $stmt->fetchAll()]]);
    }

    /* ------------------------------------------------------------- generate */
    if ($action === 'generate') {
        $token = bin2hex(random_bytes(32)); // 64 hex chars, CSPRNG
        $tokenHash = hash('sha256', $token);

        $name = trim((string) ($in['name'] ?? '')) ?: 'Campus Attendance QR';
        $maxUses = !empty($in['max_uses']) ? (int) $in['max_uses'] : null;

        $expiresAt = null;
        if (!empty($in['expires_at']) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', (string) $in['expires_at'])) {
            $expiresAt = strlen($in['expires_at']) === 16 ? $in['expires_at'] . ':00' : $in['expires_at'];
        } elseif (!empty($in['expires_days'])) {
            $expiresAt = date('Y-m-d H:i:s', time() + ((int) $in['expires_days'] * 86400));
        } else {
            $defaultDays = (int) get_setting($pdo, 'qr_default_expiry_days', '30');
            $expiresAt = $defaultDays > 0 ? date('Y-m-d H:i:s', time() + ($defaultDays * 86400)) : null;
        }

        // deactivate previously active QR codes? No: multiple QR codes may coexist (e.g., per building).
        $stmt = $pdo->prepare(
            "INSERT INTO qr_codes (token_hash, name, status, expires_at, max_uses, created_by) VALUES (?, ?, 'active', ?, ?, ?)"
        );
        $stmt->execute([$tokenHash, $name, $expiresAt, $maxUses, $adminId]);
        $id = (int) $pdo->lastInsertId();

        audit_log($pdo, 'admin', $adminId, 'qr.generate', 'qr_code', $id, "Generated QR code '$name' (expires " . ($expiresAt ?? 'never') . ')');

        json_response([
            'success' => true,
            'message' => 'QR code generated. The token is shown once — copy it now.',
            'data' => [
                'id' => $id,
                'token' => $token, // raw token: only time it is ever returned
                'name' => $name,
                'expires_at' => $expiresAt,
            ],
        ], 201);
    }

    /* ------------------------------------------------------------- status changes */
    if (in_array($action, ['activate', 'deactivate', 'revoke'], true)) {
        $id = (int) ($in['id'] ?? 0);
        $status = $action === 'activate' ? 'active' : ($action === 'deactivate' ? 'inactive' : 'revoked');

        $stmt = $pdo->prepare("UPDATE qr_codes SET status = ? WHERE id = ?");
        $stmt->execute([$status, $id]);

        audit_log($pdo, 'admin', $adminId, "qr.$action", 'qr_code', $id, "QR code set to $status");

        json_response(['success' => true, 'message' => "QR code $status."]);
    }

    /* ------------------------------------------------------------- regenerate */
    if ($action === 'regenerate') {
        $id = (int) ($in['id'] ?? 0);
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);

        $stmt = $pdo->prepare("UPDATE qr_codes SET token_hash = ?, status = 'active', use_count = 0, last_used_at = NULL WHERE id = ?");
        $stmt->execute([$tokenHash, $id]);

        audit_log($pdo, 'admin', $adminId, 'qr.regenerate', 'qr_code', $id, 'QR token regenerated (old token invalidated)');

        json_response([
            'success' => true,
            'message' => 'QR token regenerated. The old token no longer works. Token shown once.',
            'data' => ['id' => $id, 'token' => $token],
        ]);
    }

    /* ------------------------------------------------------------- delete */
    if ($action === 'delete') {
        $id = (int) ($in['id'] ?? 0);
        $stmt = $pdo->prepare("DELETE FROM qr_codes WHERE id = ?");
        $stmt->execute([$id]);
        audit_log($pdo, 'admin', $adminId, 'qr.delete', 'qr_code', $id, 'Deleted QR code');
        json_response(['success' => true, 'message' => 'QR code deleted.']);
    }

    json_response(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (PDOException $e) {
    error_log('admin qr-codes error: ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'A database error occurred.'], 500);
}
