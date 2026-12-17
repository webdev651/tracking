<?php
/**
 * Audit Logs viewer
 */
require_once __DIR__ . '/_guard.php';
admin_page_require_role('admin');
admin_layout_start('Audit Logs', 'fa-clipboard-list', 'audit');
?>
<p class="page-sub">Complete trail of administrative and system actions. Entries are append-only.</p>

<div class="card">
    <div class="inline-filters">
        <div style="max-width:240px;"><label>Search</label><input class="form" id="aQ" placeholder="Action, details, actor"></div>
        <div style="max-width:150px;"><label>Actor Type</label>
            <select class="form" id="aActor"><option value="">All</option>
                <option value="admin">Admin</option><option value="teacher">Teacher</option><option value="system">System</option>
            </select></div>
        <div style="max-width:200px;"><label>Module</label>
            <select class="form" id="aModule"><option value="">All modules</option>
                <option value="teacher">teacher.*</option><option value="admin">admin.*</option>
                <option value="attendance">attendance.*</option><option value="qr">qr.*</option>
                <option value="assignment">assignment.*</option><option value="schedule">schedule.*</option>
                <option value="substitute">substitute.*</option><option value="geofence">geofence.*</option>
                <option value="settings">settings.*</option><option value="departments">departments.*</option>
                <option value="subjects">subjects.*</option><option value="sections">sections.*</option><option value="rooms">rooms.*</option>
            </select></div>
        <div><label>&nbsp;</label><button class="btn" id="btnApply"><i class="fas fa-filter"></i> Apply</button></div>
    </div>
    <div id="auditTable"></div>
    <div class="table-footer" id="pager"></div>
</div>

<script>
let page = 1;

async function loadLogs() {
    const p = new URLSearchParams({ page, per_page: 50 });
    if (document.getElementById('aQ').value) p.set('q', document.getElementById('aQ').value);
    if (document.getElementById('aActor').value) p.set('actor_type', document.getElementById('aActor').value);
    if (document.getElementById('aModule').value) p.set('module', document.getElementById('aModule').value);

    const data = (await adminApi('audit-logs.php?' + p)).data;
    renderTable(document.getElementById('auditTable'), [
        { label: 'Time', render: r => fmtDateTime(r.created_at) },
        { label: 'Actor', render: r => '<span class="badge ' + (r.actor_type === 'admin' ? 'primary' : r.actor_type === 'teacher' ? 'info' : 'secondary') + '">' + escapeHtml(r.actor_type) + '</span> #' + (r.actor_id ?? '—') },
        { label: 'Action', render: r => '<span class="mono small">' + escapeHtml(r.action) + '</span>' },
        { label: 'Target', render: r => r.target_type ? escapeHtml(r.target_type + ' #' + r.target_id) : '—' },
        { label: 'Details', render: r => '<span class="small">' + escapeHtml((r.details || '').substring(0, 160)) + '</span>' },
        { label: 'IP', render: r => '<span class="mono small">' + escapeHtml(r.ip_address || '') + '</span>' },
    ], data.logs, 'No audit entries match the filters.');
    renderPager(document.getElementById('pager'), data.page, data.total_pages, data.total, data.per_page, (n) => { page = n; loadLogs(); });
}

document.getElementById('btnApply').onclick = () => { page = 1; loadLogs(); };
loadLogs().catch((err) => toast(err.message, 'error'));
</script>
<?php admin_layout_end(); ?>
