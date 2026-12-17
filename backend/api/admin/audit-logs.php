<?php
/**
 * Admin Audit Logs API
 *
 * GET -> audit trail with filters (module, actor, search, page)
 */

require_once __DIR__ . '/_bootstrap.php';
admin_guard();
require_role('admin'); // full audit trail is administrator-level
$pdo = getDbConnection();

try {
    $conditions = ['1=1'];
    $params = [];

    if (!empty($_GET['actor_type']) && in_array($_GET['actor_type'], ['admin', 'teacher', 'system'], true)) {
        $conditions[] = 'actor_type = ?';
        $params[] = $_GET['actor_type'];
    }
    if (!empty($_GET['module'])) {
        $conditions[] = 'action LIKE ?';
        $params[] = explode('.', (string) $_GET['module'])[0] . '.%';
    }
    if (!empty($_GET['q'])) {
        $like = '%' . $_GET['q'] . '%';
        $conditions[] = "(action LIKE ? OR details LIKE ? OR CONCAT(COALESCE(actor_type,''),' #', COALESCE(actor_id,'')) LIKE ?)";
        array_push($params, $like, $like, $like);
    }

    $where = implode(' AND ', $conditions);

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM audit_logs WHERE $where");
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();

    $page = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = min(200, max(10, (int) ($_GET['per_page'] ?? 50)));
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare("SELECT * FROM audit_logs WHERE $where ORDER BY created_at DESC LIMIT $perPage OFFSET $offset");
    $stmt->execute($params);

    json_response([
        'success' => true,
        'data' => [
            'logs' => $stmt->fetchAll(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => (int) ceil($total / $perPage),
        ],
    ]);
} catch (PDOException $e) {
    error_log('admin audit-logs error: ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Failed to load audit logs.'], 500);
}
