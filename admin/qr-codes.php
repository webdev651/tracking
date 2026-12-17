<?php
/**
 * QR Code Management — generate, activate/deactivate, regenerate, print.
 */
require_once __DIR__ . '/_guard.php';
admin_page_require_role('admin');
admin_layout_start('QR Code Management', 'fa-qrcode', 'qr');
?>
<p class="page-sub">Attendance QR codes use cryptographically secure random tokens. The database stores only a SHA-256 hash — the printable QR below embeds the token itself.</p>

<div class="card">
    <h2><i class="fas fa-wand-magic-sparkles" style="color:var(--accent)"></i> Generate New QR Code</h2>
    <form id="genForm">
        <div class="form-row-3">
            <div><label>Name / Label</label><input class="form" name="name" placeholder="e.g. Main Gate Attendance QR" value="Campus Attendance QR"></div>
            <div><label>Expires In (days)</label><input class="form" type="number" name="expires_days" min="1" max="365" placeholder="Default from settings"></div>
            <div><label>Max Total Uses (optional)</label><input class="form" type="number" name="max_uses" min="1" placeholder="Unlimited"></div>
        </div>
        <button type="button" class="btn green" id="btnGen"><i class="fas fa-qrcode"></i> Generate QR Code</button>
    </form>
    <div id="genResult" style="display:none;margin-top:1.2rem;">
        <div class="qr-display">
            <div class="qr-box" id="qrCanvasBox"></div>
            <div style="flex:1;min-width:260px;">
                <div class="notice warn"><i class="fas fa-triangle-exclamation"></i> <strong>Copy or print now.</strong> For security the token is shown only once; only its hash is stored.</div>
                <div class="kv" style="margin-bottom:.6rem;">
                    <div class="k">QR ID</div><div id="genId" class="mono"></div>
                    <div class="k">Label</div><div id="genName"></div>
                    <div class="k">Expires</div><div id="genExpires"></div>
                </div>
                <label>QR Token (64 hex characters)</label>
                <div class="token-code" id="genToken"></div>
                <div class="btn-group" style="margin-top:.8rem;">
                    <button class="btn" onclick="window.print()"><i class="fas fa-print"></i> Print QR</button>
                    <button class="btn secondary" id="btnCopyToken"><i class="fas fa-copy"></i> Copy Token</button>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <h2><i class="fas fa-table-list" style="color:var(--royal)"></i> QR Codes</h2>
    <div id="qrTable"></div>
</div>

<div class="card">
    <h2><i class="fas fa-satellite-dish" style="color:var(--royal)"></i> QR Scanning Activity (last 100 attempts)</h2>
    <div id="activityTable"></div>
</div>

<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script>
<script>
function qrToImage(token, sizePx) {
    const qr = qrcode(0, 'M');
    qr.addData('TCC-ATTENDANCE:' + token);
    qr.make();
    const cell = Math.max(2, Math.floor(sizePx / qr.getModuleCount()));
    return qr.createImgTag(cell, 4);
}

async function loadQr() {
    const codes = (await adminApi('qr-codes.php?action=list')).data.qr_codes;
    renderTable(document.getElementById('qrTable'), [
        { label: 'ID', key: 'id' },
        { label: 'Label', key: 'name' },
        { label: 'Status', render: r => statusBadge(r.status) },
        { label: 'Expires', render: r => r.expires_at ? fmtDateTime(r.expires_at) : 'Never' },
        { label: 'Uses', render: r => (r.use_count ?? 0) + (r.max_uses ? ' / ' + r.max_uses : '') },
        { label: 'Last Used', render: r => r.last_used_at ? fmtDateTime(r.last_used_at) : 'Never' },
        { label: 'Created', render: r => fmtDateTime(r.created_at) + (r.created_by_name ? ' by ' + escapeHtml(r.created_by_name) : '') },
        { label: 'Actions', render: r => {
            const btns = [];
            if (r.status !== 'active') btns.push('<button class="btn sm green" onclick="qrStatus(' + r.id + ',\'activate\')"><i class="fas fa-toggle-on"></i> Activate</button>');
            if (r.status === 'active') btns.push('<button class="btn sm amber" onclick="qrStatus(' + r.id + ',\'deactivate\')"><i class="fas fa-toggle-off"></i> Deactivate</button>');
            if (r.status !== 'revoked') btns.push('<button class="btn sm secondary" onclick="qrStatus(' + r.id + ',\'revoke\')"><i class="fas fa-ban"></i> Revoke</button>');
            btns.push('<button class="btn sm navy" onclick="qrRegen(' + r.id + ')"><i class="fas fa-rotate"></i> Regenerate</button>');
            btns.push('<button class="btn sm red" onclick="qrDelete(' + r.id + ')"><i class="fas fa-trash"></i></button>');
            return '<div class="btn-group">' + btns.join('') + '</div>';
        } },
    ], codes, 'No QR codes yet. Generate the first one above.');
}

async function loadActivity() {
    const logs = (await adminApi('qr-codes.php?action=activities')).data.activities;
    renderTable(document.getElementById('activityTable'), [
        { label: 'Time', render: r => fmtDateTime(r.scan_timestamp) },
        { label: 'Teacher', render: r => escapeHtml(r.teacher_name || '—') + ' <span class="small muted mono">' + escapeHtml(r.employee_id || '') + '</span>' },
        { label: 'Result', render: r => statusBadge(r.validation_result) },
        { label: 'Distance', render: r => r.distance_meters != null ? Number(r.distance_meters).toFixed(1) + ' m' : '—' },
        { label: 'GPS Accuracy', render: r => r.gps_accuracy != null ? Number(r.gps_accuracy).toFixed(1) + ' m' : '—' },
        { label: 'Detail', render: r => '<span class="small">' + escapeHtml(r.error_message || '') + '</span>' },
    ], logs, 'No scan activity recorded yet.');
}

document.getElementById('btnGen').onclick = async (e) => {
    busyButton(e.currentTarget, true, 'Generating...');
    try {
        const payload = formValues(document.getElementById('genForm'));
        payload.action = 'generate';
        const r = (await adminApi('qr-codes.php', { method: 'POST', body: payload })).data;
        document.getElementById('genResult').style.display = 'block';
        document.getElementById('genId').textContent = r.id;
        document.getElementById('genName').textContent = r.name;
        document.getElementById('genExpires').textContent = r.expires_at ? fmtDateTime(r.expires_at) : 'Never';
        document.getElementById('genToken').textContent = r.token;
        document.getElementById('qrCanvasBox').innerHTML = qrToImage(r.token, 180);
        window.__lastToken = r.token;
        toast('QR code generated.', 'success');
        loadQr();
    } catch (err) { toast(err.message, 'error'); }
    busyButton(e.currentTarget, false);
};

document.getElementById('btnCopyToken').onclick = async () => {
    try {
        await navigator.clipboard.writeText(window.__lastToken || '');
        toast('Token copied to clipboard.', 'success');
    } catch (err) {
        toast('Clipboard blocked — select the token text and copy manually.', 'info');
    }
};

async function qrStatus(id, action) {
    if (action === 'revoke' && !(await confirmDialog('Revoke this QR code? It will permanently stop working.', 'Confirm'))) return;
    try {
        const r = await adminApi('qr-codes.php', { method: 'POST', body: { action, id } });
        toast(r.message, 'success');
        loadQr();
    } catch (err) { toast(err.message, 'error'); }
}

async function qrRegen(id) {
    if (!(await confirmDialog('Regenerate the token for this QR code? The old printed code will immediately stop working.', 'Regenerate token'))) return;
    try {
        const r = (await adminApi('qr-codes.php', { method: 'POST', body: { action: 'regenerate', id } })).data;
        document.getElementById('genResult').style.display = 'block';
        document.getElementById('genId').textContent = r.id;
        document.getElementById('genName').textContent = '(regenerated)';
        document.getElementById('genExpires').textContent = 'see table';
        document.getElementById('genToken').textContent = r.token;
        document.getElementById('qrCanvasBox').innerHTML = qrToImage(r.token, 180);
        window.__lastToken = r.token;
        toast('Token regenerated — print the new QR.', 'success');
        loadQr();
    } catch (err) { toast(err.message, 'error'); }
}

async function qrDelete(id) {
    if (!(await confirmDialog('Delete this QR code permanently?', 'Confirm'))) return;
    try {
        await adminApi('qr-codes.php', { method: 'POST', body: { action: 'delete', id } });
        toast('QR code deleted.', 'success');
        loadQr();
    } catch (err) { toast(err.message, 'error'); }
}

loadQr().then(loadActivity).catch((err) => toast(err.message, 'error'));
</script>
<?php admin_layout_end(); ?>
