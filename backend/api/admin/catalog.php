<?php
/**
 * Admin Catalog API — departments, subjects, sections, rooms.
 *
 * GET  ?resource=departments|subjects|sections|rooms [&include_inactive=1]
 * POST {resource, action: create|update|toggle, ...}
 */

require_once __DIR__ . '/_bootstrap.php';
$adminId = admin_guard();
require_role('admin');
$pdo = getDbConnection();

$in = get_input();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$resource = $method === 'GET' ? ($_GET['resource'] ?? '') : ($in['resource'] ?? '');
$action = $method === 'GET' ? 'list' : ($in['action'] ?? '');

$tables = [
    'departments' => ['name' => 'name', 'code' => 'code'],
    'subjects' => ['name' => 'name', 'code' => 'code'],
    'sections' => ['name' => 'name', 'grade_level' => 'grade_level'],
    'rooms' => ['name' => 'name', 'building' => 'building'],
];

if (!isset($tables[$resource])) {
    json_response(['success' => false, 'message' => 'Unknown resource.'], 400);
}
$table = $resource;

try {
    /* ------------------------------------------------------------- list (GET) */
    if ($method === 'GET') {
        $includeInactive = !empty($_GET['include_inactive']);
        $where = $includeInactive ? '1=1' : "$table.is_active = 1";

        if ($table === 'subjects') {
            $sql = "SELECT s.*, d.name AS department_name
                    FROM subjects s LEFT JOIN departments d ON d.id = s.department_id
                    WHERE " . ($includeInactive ? '1=1' : 's.is_active = 1') . " ORDER BY s.name";
        } elseif ($table === 'departments') {
            $sql = "SELECT d.*, (SELECT COUNT(*) FROM teachers t WHERE t.department_id = d.id AND t.status = 'active') AS active_teachers
                    FROM departments d WHERE $where ORDER BY d.name";
        } elseif ($table === 'rooms') {
            $sql = "SELECT $table.* FROM $table WHERE $where ORDER BY COALESCE(building, ''), name";
        } else {
            $sql = "SELECT $table.* FROM $table WHERE $where ORDER BY name";
        }

        json_response(['success' => true, 'data' => ['items' => $pdo->query($sql)->fetchAll()]]);
    }

    /* ------------------------------------------------------------- create */
    if ($action === 'create') {
        $name = trim((string) ($in['name'] ?? ''));
        if ($name === '') {
            json_response(['success' => false, 'message' => 'Name is required.'], 400);
        }

        $cols = ['name' => $name];
        $params = [$name];

        switch ($table) {
            case 'departments':
                $cols['code'] = strtoupper(trim((string) ($in['code'] ?? '')));
                $params[] = $cols['code'];
                break;
            case 'subjects':
                $cols['code'] = strtoupper(trim((string) ($in['code'] ?? '')));
                $cols['units'] = isset($in['units']) && $in['units'] !== null && $in['units'] !== '' ? (int) $in['units'] : null;
                $cols['department_id'] = isset($in['department_id']) && $in['department_id'] !== null && $in['department_id'] !== '' ? (int) $in['department_id'] : null;
                $params = [$name, $cols['code'], $cols['units'], $cols['department_id']];
                break;
            case 'sections':
                $cols['grade_level'] = trim((string) ($in['grade_level'] ?? '')) ?: null;
                $params = [$name, $cols['grade_level']];
                break;
            case 'rooms':
                $cols['building'] = trim((string) ($in['building'] ?? '')) ?: null;
                $cols['capacity'] = isset($in['capacity']) && $in['capacity'] !== null && $in['capacity'] !== '' ? (int) $in['capacity'] : null;
                $params = [$name, $cols['building'], $cols['capacity']];
                break;
        }

        // duplicate name check
        $stmt = $pdo->prepare("SELECT id FROM $table WHERE name = ?");
        $stmt->execute([$name]);
        if ($stmt->fetch()) {
            json_response(['success' => false, 'message' => 'An entry with this name already exists.'], 409);
        }

        switch ($table) {
            case 'departments':
                $stmt = $pdo->prepare("INSERT INTO departments (name, code) VALUES (?, ?)");
                $stmt->execute([$cols['name'], $cols['code']]);
                break;
            case 'subjects':
                $stmt = $pdo->prepare("INSERT INTO subjects (name, code, units, department_id) VALUES (?, ?, ?, ?)");
                $stmt->execute([$cols['name'], $cols['code'], $cols['units'], $cols['department_id']]);
                break;
            case 'sections':
                $stmt = $pdo->prepare("INSERT INTO sections (name, grade_level) VALUES (?, ?)");
                $stmt->execute([$cols['name'], $cols['grade_level']]);
                break;
            case 'rooms':
                $stmt = $pdo->prepare("INSERT INTO rooms (name, building, capacity) VALUES (?, ?, ?)");
                $stmt->execute([$cols['name'], $cols['building'], $cols['capacity']]);
                break;
        }
        $id = (int) $pdo->lastInsertId();

        audit_log($pdo, 'admin', $adminId, "$table.create", $table, $id, "Created $table: {$name}");

        json_response(['success' => true, 'message' => ucfirst($table) . ' created.', 'data' => ['id' => $id]], 201);
    }

    /* ------------------------------------------------------------- update */
    if ($action === 'update') {
        $id = (int) ($in['id'] ?? 0);
        $name = trim((string) ($in['name'] ?? ''));
        if ($name === '') {
            json_response(['success' => false, 'message' => 'Name is required.'], 400);
        }

        $stmt = $pdo->prepare("SELECT id FROM $table WHERE name = ? AND id <> ?");
        $stmt->execute([$name, $id]);
        if ($stmt->fetch()) {
            json_response(['success' => false, 'message' => 'Another entry already uses this name.'], 409);
        }

        switch ($table) {
            case 'departments':
                $stmt = $pdo->prepare("UPDATE departments SET name = ?, code = ? WHERE id = ?");
                $stmt->execute([$name, strtoupper(trim((string) ($in['code'] ?? ''))), $id]);
                break;
            case 'subjects':
                $stmt = $pdo->prepare("UPDATE subjects SET name = ?, code = ?, units = ?, department_id = ? WHERE id = ?");
                $stmt->execute([
                    $name,
                    strtoupper(trim((string) ($in['code'] ?? ''))),
                    isset($in['units']) && $in['units'] !== null && $in['units'] !== '' ? (int) $in['units'] : null,
                    isset($in['department_id']) && $in['department_id'] !== null && $in['department_id'] !== '' ? (int) $in['department_id'] : null,
                    $id,
                ]);
                break;
            case 'sections':
                $stmt = $pdo->prepare("UPDATE sections SET name = ?, grade_level = ? WHERE id = ?");
                $stmt->execute([$name, trim((string) ($in['grade_level'] ?? '')) ?: null, $id]);
                break;
            case 'rooms':
                $stmt = $pdo->prepare("UPDATE rooms SET name = ?, building = ?, capacity = ? WHERE id = ?");
                $stmt->execute([
                    $name,
                    trim((string) ($in['building'] ?? '')) ?: null,
                    isset($in['capacity']) && $in['capacity'] !== null && $in['capacity'] !== '' ? (int) $in['capacity'] : null,
                    $id,
                ]);
                break;
        }

        audit_log($pdo, 'admin', $adminId, "$table.update", $table, $id, "Updated $table: $name");

        json_response(['success' => true, 'message' => ucfirst($table) . ' updated.']);
    }

    /* ------------------------------------------------------------- toggle active */
    if ($action === 'toggle') {
        $id = (int) ($in['id'] ?? 0);
        $stmt = $pdo->prepare("UPDATE $table SET is_active = 1 - is_active WHERE id = ?");
        $stmt->execute([$id]);

        audit_log($pdo, 'admin', $adminId, "$table.toggle", $table, $id, "Toggled active state");

        json_response(['success' => true, 'message' => 'Status updated.']);
    }

    json_response(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (PDOException $e) {
    error_log("admin catalog[$resource] error: " . $e->getMessage());
    $msg = str_contains($e->getMessage(), '1062') || str_contains($e->getMessage(), 'Duplicate entry')
        ? 'A duplicate code/name already exists.'
        : 'A database error occurred.';
    json_response(['success' => false, 'message' => $msg], 500);
}
