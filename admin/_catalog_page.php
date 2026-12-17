<?php
/**
 * Shared Catalog Page Renderer — departments / subjects / sections / rooms.
 *
 * Expects $CATALOG = [
 *   'active'  => sidebar key,
 *   'title'   => page title,
 *   'icon'    => icon class,
 *   'resource'=> API resource name,
 *   'columns' => [label => field_or_render_js],
 *   'fields'  => form field definitions [name, label, type, required?, options?]
 * ];
 */

require_once __DIR__ . '/_guard.php';
admin_page_require_role('admin');
admin_layout_start($CATALOG['title'], $CATALOG['icon'], $CATALOG['active']);
?>
<p class="page-sub"><?= htmlspecialchars($CATALOG['subtitle'] ?? 'Manage catalog entries used for teacher assignments.') ?></p>

<div class="card">
    <h2><i class="fas <?= htmlspecialchars($CATALOG['icon']) ?>" style="color:var(--accent)"></i>
        <?= htmlspecialchars($CATALOG['title']) ?>
        <span class="spacer"><button class="btn green" id="btnAdd"><i class="fas fa-plus"></i> Add New</button></span></h2>
    <div id="catalogTable"></div>
</div>

<script>
const RESOURCE = <?= json_encode($CATALOG['resource']) ?>;
const FIELDS = <?= json_encode($CATALOG['fields']) ?>;
let departments = [];

async function loadDepartments() {
    if (!FIELDS.some(f => f.name === 'department_id')) return;
    departments = (await adminApi('catalog.php?resource=departments')).data.items;
}

function fieldHtml(f, value) {
    const v = value ?? '';
    if (f.type === 'hidden') return '<input type="hidden" name="' + f.name + '" value="' + escapeHtml(v) + '">';
    if (f.type === 'select') {
        return '<div><label>' + escapeHtml(f.label) + '</label><select class="form" name="' + f.name + '">' +
            '<option value="">— None —</option>' +
            f.options.map(o => '<option value="' + o.id + '" ' + (v == o.id ? 'selected' : '') + '>' + escapeHtml(o.name) + '</option>').join('') +
            '</select></div>';
    }
    return '<div><label>' + escapeHtml(f.label) + '</label><input class="form" name="' + f.name + '" type="' + (f.type || 'text') + '" value="' + escapeHtml(v) + '"' + (f.required ? ' required' : '') + '></div>';
}

async function loadItems() {
    const items = (await adminApi('catalog.php?resource=' + RESOURCE + '&include_inactive=1')).data.items;
    renderTable(document.getElementById('catalogTable'), [
        { label: 'Name', key: 'name' },
        ...<?= json_encode($CATALOG['columns']) ?>,
        { label: 'Status', render: r => r.is_active == 1 ? '<span class="badge success">Active</span>' : '<span class="badge secondary">Inactive</span>' },
        { label: 'Actions', render: r =>
            '<div class="btn-group">' +
            '<button class="btn sm secondary" onclick="editItem(' + r.id + ')"><i class="fas fa-pen"></i> Edit</button>' +
            '<button class="btn sm ' + (r.is_active == 1 ? 'amber' : 'green') + '" onclick="toggleItem(' + r.id + ')">' + (r.is_active == 1 ? '<i class="fas fa-toggle-off"></i> Disable' : '<i class="fas fa-toggle-on"></i> Enable') + '</button>' +
            '</div>' },
    ], items, 'No entries yet — add the first one.');
}

function openForm(item = null) {
    const cols = FIELDS.length > 2 ? 'form-row' : 'form-row';
    openModal(
        '<form id="itemForm">' +
        FIELDS.map((f, i) => (i % 2 === 0 ? '<div class="' + cols + '">' : '') + fieldHtml(f, item ? item[f.name] : '') + (i % 2 === 1 || i === FIELDS.length - 1 ? '</div>' : '')).join('') +
        '</form>'
    );
    setModalTitle((item ? 'Edit ' : 'Add ') + <?= json_encode($CATALOG['singular']) ?>);
    setModalFoot('<button class="btn secondary" onclick="closeModal()">Cancel</button><button class="btn green" id="saveBtn"><i class="fas fa-floppy-disk"></i> Save</button>');
    document.getElementById('saveBtn').onclick = async (e) => {
        busyButton(e.currentTarget, true);
        try {
            const payload = formValues(document.getElementById('itemForm'));
            payload.resource = RESOURCE;
            payload.action = item ? 'update' : 'create';
            if (item) payload.id = item.id;
            await adminApi('catalog.php', { method: 'POST', body: payload });
            toast('Saved.', 'success');
            closeModal();
            loadItems();
        } catch (err) { toast(err.message, 'error'); busyButton(e.currentTarget, false); }
    };
}

async function editItem(id) {
    const items = (await adminApi('catalog.php?resource=' + RESOURCE + '&include_inactive=1')).data.items;
    openForm(items.find(x => x.id == id));
}

async function toggleItem(id) {
    if (!(await confirmDialog('Toggle the active state of this entry? Disabled entries stay in historical records but disappear from new assignments.', 'Confirm'))) return;
    try {
        await adminApi('catalog.php', { method: 'POST', body: { resource: RESOURCE, action: 'toggle', id } });
        toast('Status updated.', 'success');
        loadItems();
    } catch (err) { toast(err.message, 'error'); }
}

document.getElementById('btnAdd').onclick = () => openForm();
loadDepartments().then(loadItems).catch((err) => toast(err.message, 'error'));
</script>
<?php admin_layout_end(); ?>
