/* ============================================================
   Admin Common JS — API client with CSRF, toasts, modals, tables
   ============================================================ */

const ADMIN_API = '../backend/api/admin/';

/** Shared CSRF token (set from embedded JS var or session check). */
let CSRF_TOKEN = window.CSRF_TOKEN || '';

/**
 * Call an admin API endpoint. Sends the CSRF header on writes.
 * Throws Error(message) on failure (response.message is used when present).
 */
async function adminApi(endpoint, options = {}) {
    const opts = {
        method: options.method || 'GET',
        headers: { 'X-CSRF-Token': CSRF_TOKEN },
        credentials: 'include',
    };
    if (options.body !== undefined) {
        opts.headers['Content-Type'] = 'application/json';
        opts.body = JSON.stringify(options.body);
    }
    const res = await fetch(ADMIN_API + endpoint, opts);
    let data;
    try {
        data = await res.json();
    } catch (e) {
        throw new Error('Server returned an invalid response (' + res.status + ').');
    }
    if (!res.ok || data.success === false) {
        if (res.status === 401) {
            toast('Session expired. Redirecting to login...', 'error');
            setTimeout(() => window.location.href = 'login.php', 1200);
        }
        throw new Error(data.message || 'Request failed (' + res.status + ').');
    }
    if (data.data && data.data.csrf_token) CSRF_TOKEN = data.data.csrf_token;
    return data;
}

/* ---------------- Toasts ---------------- */
function toast(message, type = 'info', duration = 3800) {
    let wrap = document.getElementById('toastWrap');
    if (!wrap) {
        wrap = document.createElement('div');
        wrap.id = 'toastWrap';
        document.body.appendChild(wrap);
    }
    const el = document.createElement('div');
    el.className = 'toast-msg ' + type;
    const icon = type === 'success' ? 'fa-circle-check' : type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-info';
    el.innerHTML = '<i class="fas ' + icon + '"></i><span></span>';
    el.querySelector('span').textContent = message;
    wrap.appendChild(el);
    setTimeout(() => el.remove(), duration);
}

/* ---------------- Modal helpers ---------------- */
function openModal(html, maxWidth) {
    let overlay = document.getElementById('modalOverlay');
    if (!overlay) {
        overlay = document.createElement('div');
        overlay.id = 'modalOverlay';
        overlay.className = 'modal-overlay';
        overlay.innerHTML = '<div class="modal" role="dialog"><div class="modal-head"><h3 id="modalTitle"></h3><button class="x" type="button" aria-label="Close">&times;</button></div><div class="modal-body" id="modalBody"></div><div class="modal-foot" id="modalFoot"></div></div>';
        document.body.appendChild(overlay);
        overlay.addEventListener('mousedown', (e) => { if (e.target === overlay) closeModal(); });
        overlay.querySelector('.x').addEventListener('click', closeModal);
    }
    const modal = overlay.querySelector('.modal');
    if (maxWidth) modal.style.maxWidth = maxWidth + 'px';
    document.getElementById('modalBody').innerHTML = html;
    document.getElementById('modalFoot').innerHTML = '';
    overlay.classList.add('open');
    return overlay;
}

function closeModal() {
    const overlay = document.getElementById('modalOverlay');
    if (overlay) overlay.classList.remove('open');
}

function setModalTitle(t) { const el = document.getElementById('modalTitle'); if (el) el.textContent = t; }
function setModalFoot(html) { const el = document.getElementById('modalFoot'); if (el) el.innerHTML = html; }

/** Confirmation dialog returning a Promise<boolean>. */
function confirmDialog(message, title = 'Please confirm') {
    return new Promise((resolve) => {
        openModal('<p style="margin:0;font-size:.9rem;line-height:1.5">' + escapeHtml(message) + '</p>');
        setModalTitle(title);
        setModalFoot(
            '<button class="btn secondary" id="cfNo">Cancel</button>' +
            '<button class="btn red" id="cfYes">Confirm</button>'
        );
        document.getElementById('cfNo').onclick = () => { closeModal(); resolve(false); };
        document.getElementById('cfYes').onclick = () => { closeModal(); resolve(true); };
    });
}

/* ---------------- Formatting helpers ---------------- */
function escapeHtml(s) {
    return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function fmtDateTime(value) {
    if (!value) return '—';
    const d = new Date(String(value).replace(' ', 'T'));
    if (isNaN(d)) return escapeHtml(value);
    return d.toLocaleString(undefined, { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' });
}

function fmtTime(value) {
    if (!value) return '—';
    const d = new Date('2000-01-01T' + String(value));
    if (isNaN(d)) return escapeHtml(value);
    return d.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
}

function statusBadge(status) {
    const map = {
        'Present': 'success', 'Substitute Present': 'primary',
        'Late': 'warning', 'Substitute Late': 'warning',
        'Absent': 'danger',
        'active': 'success', 'pending': 'warning', 'inactive': 'secondary', 'suspended': 'danger',
        'success': 'success', 'invalid_qr': 'danger', 'expired_qr': 'danger', 'inactive_qr': 'danger',
        'outside_geofence': 'danger', 'duplicate': 'warning', 'schedule_mismatch': 'warning', 'error': 'danger',
    };
    return '<span class="badge ' + (map[status] || 'secondary') + '">' + escapeHtml(status || '—') + '</span>';
}

/* ---------------- Table builder ---------------- */
/**
 * Render rows into a table. columns: [{label, render(row)|key, sortable?}]
 */
function renderTable(container, columns, rows, emptyText) {
    const thead = columns.map((c) => '<th>' + escapeHtml(c.label) + '</th>').join('');
    let tbody;
    if (!rows || rows.length === 0) {
        tbody = '<tr class="empty-row"><td colspan="' + columns.length + '">' + escapeHtml(emptyText || 'No records found.') + '</td></tr>';
    } else {
        tbody = rows.map((row) => '<tr>' + columns.map((c) => {
            const v = typeof c.render === 'function' ? c.render(row) : row[c.key];
            return '<td>' + (v ?? '') + '</td>';
        }).join('') + '</tr>').join('');
    }
    container.innerHTML = '<div class="table-wrap"><table class="tbl"><thead><tr>' + thead + '</tr></thead><tbody>' + tbody + '</tbody></table></div>';
}

/** Build a pager inside `container` and call onPage(n). */
function renderPager(container, page, totalPages, total, perPage, onPage) {
    if (totalPages <= 1) {
        container.innerHTML = '<span>' + total + ' record' + (total === 1 ? '' : 's') + '</span>';
        return;
    }
    let html = '<span>' + total + ' records — page ' + page + ' of ' + totalPages + '</span><div class="pager">';
    html += '<button data-p="' + (page - 1) + '" ' + (page <= 1 ? 'disabled' : '') + '>&laquo;</button>';
    for (let p = Math.max(1, page - 2); p <= Math.min(totalPages, page + 2); p++) {
        html += '<button data-p="' + p + '" class="' + (p === page ? 'cur' : '') + '">' + p + '</button>';
    }
    html += '<button data-p="' + (page + 1) + '" ' + (page >= totalPages ? 'disabled' : '') + '>&raquo;</button></div>';
    container.innerHTML = html;
    container.querySelectorAll('.pager button').forEach((b) => {
        b.onclick = () => onPage(parseInt(b.dataset.p, 10));
    });
}

/* ---------------- Form helpers ---------------- */
function formValues(form) {
    const out = {};
    new FormData(form).forEach((v, k) => { out[k] = v; });
    return out;
}

function busyButton(btn, busy, text) {
    if (busy) {
        btn.dataset.orig = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spin"><i class="fas fa-circle-notch"></i></span> ' + (text || 'Working...');
    } else {
        btn.disabled = false;
        if (btn.dataset.orig) btn.innerHTML = btn.dataset.orig;
    }
}

/* ---------------- Sidebar / session bootstrap ---------------- */
document.addEventListener('DOMContentLoaded', async () => {
    const hamburger = document.getElementById('hamburger');
    if (hamburger) {
        hamburger.onclick = () => document.getElementById('sidebar')?.classList.toggle('open');
    }
    // refresh CSRF token quietly on admin pages
    try {
        const res = await fetch(ADMIN_API + 'session.php?action=check', { credentials: 'include' });
        const data = await res.json();
        if (data.success && data.data && data.data.csrf_token) CSRF_TOKEN = data.data.csrf_token;
        if (data.success && data.data && data.data.authenticated === false && window.ENFORCE_ADMIN_SESSION) {
            window.location.href = 'login.php';
        }
    } catch (e) { /* offline; page-level guards handle it */ }
});

/* ============================================================
   Real-Time Auto-Refresh (Feature #20)
   AJAX polling with: no overlapping requests, pause when the tab
   is hidden, resume on return, last-updated clock, error state with
   automatic recovery, and a manual refresh hook.
   ============================================================ */

/**
 * Start polling a refresh callback.
 * @param {Function} refreshFn Async function performing one data refresh.
 * @param {number} intervalMs Polling interval (default 12000 ms).
 * @param {object} [ui] Optional UI hooks: { statusEl, errorEl }
 * @returns {{stop:Function, refreshNow:Function, isPaused:Function}}
 */
function startAutoRefresh(refreshFn, intervalMs = 12000, ui = {}) {
    let inFlight = false;
    let paused = document.hidden;
    let timer = null;
    let consecutiveErrors = 0;

    const setStatus = (html) => {
        if (ui.statusEl) ui.statusEl.innerHTML = html;
    };
    const setError = (msg) => {
        if (!ui.errorEl) return;
        if (msg) {
            ui.errorEl.style.display = 'block';
            ui.errorEl.innerHTML = '<i class="fas fa-triangle-exclamation"></i> ' + escapeHtml(msg) +
                ' — retrying automatically…';
        } else {
            ui.errorEl.style.display = 'none';
        }
    };
    const stamp = (err) => {
        const t = new Date().toLocaleTimeString();
        if (!err) {
            setStatus('<i class="fas fa-circle-check" style="color:var(--green)"></i> Live — updated ' + t);
        }
    };

    async function tick() {
        if (inFlight || paused) return;
        inFlight = true;
        setStatus('<span class="spin"><i class="fas fa-circle-notch"></i></span> Updating…');
        try {
            await refreshFn();
            consecutiveErrors = 0;
            setError(null);
            stamp(false);
        } catch (err) {
            consecutiveErrors++;
            setError('Live update failed' + (err && err.message ? ': ' + err.message : ''));
            stamp(true);
        } finally {
            inFlight = false;
        }
    }

    function schedule() {
        if (timer) clearTimeout(timer);
        // back off when errors pile up (max 3x interval)
        const factor = Math.min(3, 1 + consecutiveErrors);
        timer = setTimeout(async () => {
            await tick();
            schedule();
        }, intervalMs * factor);
    }

    function onVisibility() {
        if (document.hidden) {
            paused = true; // stop polling in hidden tabs
        } else {
            paused = false;
            tick(); // immediate refresh on return
            schedule();
        }
    }
    document.addEventListener('visibilitychange', onVisibility);

    schedule();
    tick();

    return {
        stop() {
            paused = true;
            if (timer) clearTimeout(timer);
            document.removeEventListener('visibilitychange', onVisibility);
        },
        refreshNow: tick,
        isPaused: () => paused,
    };
}
