<?php
/**
 * QR Attendance Scanner — camera scanning + GPS/geofence verification.
 *
 * Full workflow:
 *  1. Camera scan (html5-qrcode) reads the school's QR token.
 *  2. Browser Geolocation API provides latitude/longitude/accuracy.
 *  3. attendance-scan.php validates everything server-side (QR hash,
 *     status, expiry, GPS accuracy, Haversine distance, schedule) and
 *     records time-in or time-out.
 *  4. UI displays verification states: Location Verified, Inside/Outside
 *     Boundary, GPS Accuracy, Distance, Attendance Result.
 */
require_once __DIR__ . '/_shell.php';

$TEACHER_ID = require_teacher_page();
teacher_shell_start('QR Attendance Scanner', 'fa-camera', 'scan');
?>
<p class="page-sub">Scan the school's attendance QR code while physically inside the campus geofence. Every validation happens on the server.</p>

<div class="grid-2">
    <div class="card" style="margin-bottom:0;">
        <h2><i class="fas fa-video" style="color:var(--accent)"></i> Camera</h2>
        <div id="cameraViewport" style="position:relative;background:#000;border-radius:10px;overflow:hidden;aspect-ratio:4/3;width:100%;display:flex;align-items:center;justify-content:center;color:#94a3b8;">
            <div id="reader"></div>
            <div id="cameraEmpty" style="text-align:center;">
                <i class="fas fa-video-slash fa-2x" style="display:block;margin-bottom:.5rem;"></i> Camera not active
            </div>
        </div>
        <div class="btn-group" style="margin-top:.9rem;justify-content:center;">
            <button class="btn" id="startCameraBtn"><i class="fas fa-camera"></i> Start Camera</button>
            <button class="btn secondary" id="stopCameraBtn" style="display:none;"><i class="fas fa-stop"></i> Stop</button>
            <button class="btn secondary" id="refreshGpsBtn"><i class="fas fa-location-arrow"></i> Refresh GPS</button>
            <button class="btn ghost" id="manualBtn"><i class="fas fa-keyboard"></i> Enter QR Token</button>
        </div>

        <div id="manualSection" style="display:none;margin-top:1rem;">
            <label>QR Token (from the printed code, if camera is unavailable)</label>
            <div style="display:flex;gap:.5rem;">
                <input class="form" id="manualToken" placeholder="64-character token">
                <button class="btn navy" id="manualSubmit"><i class="fas fa-qrcode"></i> Submit</button>
            </div>
        </div>

        <div class="notice" style="margin-top:1rem;">
            <i class="fas fa-circle-info"></i> Point your camera at the designated attendance QR code.
            Your GPS location is verified against the campus boundary before attendance is recorded.
        </div>

        <!-- Result panel -->
        <div id="resultPanel" style="display:none;margin-top:1.2rem;text-align:center;padding:1.2rem;border-radius:12px;">
            <div id="resultIcon" style="font-size:2.4rem;margin-bottom:.4rem;"></div>
            <div id="resultTitle" style="font-weight:800;font-size:1.05rem;"></div>
            <div id="resultMessage" class="small" style="margin:.4rem 0 .8rem;line-height:1.5;"></div>
            <div id="resultBadge" class="badge"></div>
        </div>
    </div>

    <div class="card" style="margin-bottom:0;">
        <h2><i class="fas fa-shield-halved" style="color:var(--royal)"></i> Verification Status</h2>
        <div class="grid-stats" style="grid-template-columns:1fr 1fr;">
            <div class="stat-card waiting" id="cardQr"><div class="ic"><i class="fas fa-qrcode"></i></div><div><div class="v" id="qrValue" style="font-size:1rem;">Not scanned</div><div class="l">QR Code</div></div></div>
            <div class="stat-card waiting" id="cardGps"><div class="ic"><i class="fas fa-location-arrow"></i></div><div><div class="v" id="gpsValue" style="font-size:1rem;">Inactive</div><div class="l">GPS Location</div></div></div>
            <div class="stat-card waiting" id="cardBoundary"><div class="ic"><i class="fas fa-location-crosshairs"></i></div><div><div class="v" id="boundaryValue" style="font-size:1rem;">Unknown</div><div class="l">Geofence</div></div></div>
            <div class="stat-card waiting" id="cardAttendance"><div class="ic"><i class="fas fa-circle-check"></i></div><div><div class="v" id="attendanceValue" style="font-size:1rem;">Pending</div><div class="l">Attendance</div></div></div>
        </div>

        <hr class="divider">
        <h2 style="font-size:.9rem;"><i class="fas fa-satellite" style="color:var(--accent)"></i> Location Data</h2>
        <div class="kv">
            <div class="k">Latitude</div><div id="locLat">—</div>
            <div class="k">Longitude</div><div id="locLng">—</div>
            <div class="k">GPS Accuracy</div><div id="locAcc">—</div>
            <div class="k">Distance from School</div><div id="locDistance">—</div>
            <div class="k">Boundary</div><div id="locBoundary">—</div>
            <div class="k">Geofence</div><div id="locGeofence">Loading…</div>
        </div>

        <hr class="divider">
        <h2 style="font-size:.9rem;"><i class="fas fa-calendar-day" style="color:var(--accent)"></i> Today's Schedule</h2>
        <div id="todaySchedule" class="small muted">Loading…</div>
    </div>
</div>

<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script>
let scanner = null;
let gpsFix = null;        // {lat, lng, accuracy, timestamp}
let geofence = null;      // active geofence config from server
let lastToken = null;
let submitting = false;

function setCard(id, valueElId, text, state) {
    const card = document.getElementById(id);
    const value = document.getElementById(valueElId);
    value.textContent = text;
    card.classList.remove('green', 'amber', 'red', 'waiting');
    card.classList.add(state === 'ok' ? 'green' : state === 'warn' ? 'amber' : state === 'error' ? 'red' : 'waiting');
}

function haversine(lat1, lng1, lat2, lng2) {
    const R = 6371000, rad = Math.PI / 180;
    const a = Math.sin((lat2 - lat1) * rad / 2) ** 2 +
              Math.cos(lat1 * rad) * Math.cos(lat2 * rad) * Math.sin((lng2 - lng1) * rad / 2) ** 2;
    return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}

function showResult(ok, title, message, badgeText) {
    const panel = document.getElementById('resultPanel');
    panel.style.display = 'block';
    panel.style.background = ok ? '#f0fdf4' : '#fef2f2';
    panel.style.border = '1px solid ' + (ok ? '#86efac' : '#fecaca');
    document.getElementById('resultIcon').innerHTML = ok ? '<i class="fas fa-circle-check" style="color:#16a34a;"></i>' : '<i class="fas fa-circle-xmark" style="color:#dc2626;"></i>';
    document.getElementById('resultTitle').textContent = title;
    document.getElementById('resultTitle').style.color = ok ? '#166534' : '#991b1b';
    document.getElementById('resultMessage').textContent = message;
    const badge = document.getElementById('resultBadge');
    badge.textContent = badgeText;
    badge.className = 'badge ' + (ok ? 'success' : 'danger');
}

async function loadGeofence() {
    try {
        const gf = await teacherApi('get-geofence.php');
        if (gf.success && gf.data && gf.data.latitude !== undefined) {
            geofence = gf.data;
            document.getElementById('locGeofence').textContent = (gf.data.name || 'Campus') + ' — radius ' + gf.data.radius_meters + 'm';
        } else {
            document.getElementById('locGeofence').textContent = 'Not configured';
        }
    } catch (e) {
        document.getElementById('locGeofence').textContent = 'Failed to load';
    }
}

function requestGps() {
    return new Promise((resolve) => {
        if (!navigator.geolocation) {
            setCard('cardGps', 'gpsValue', 'Not supported', 'error');
            document.getElementById('locAcc').textContent = 'Geolocation unavailable';
            return resolve(null);
        }
        setCard('cardGps', 'gpsValue', 'Requesting…', 'warn');
        navigator.geolocation.getCurrentPosition((pos) => {
            gpsFix = {
                lat: pos.coords.latitude,
                lng: pos.coords.longitude,
                accuracy: pos.coords.accuracy,
                timestamp: pos.timestamp,
            };
            document.getElementById('locLat').textContent = gpsFix.lat.toFixed(6);
            document.getElementById('locLng').textContent = gpsFix.lng.toFixed(6);
            document.getElementById('locAcc').textContent = '± ' + gpsFix.accuracy.toFixed(0) + ' m';
            setCard('cardGps', 'gpsValue', 'Verified (' + gpsFix.accuracy.toFixed(0) + 'm)', gpsFix.accuracy <= 50 ? 'ok' : 'warn');

            // Client-side preview of geofence state (server re-validates)
            if (geofence) {
                const dist = haversine(gpsFix.lat, gpsFix.lng, parseFloat(geofence.latitude), parseFloat(geofence.longitude));
                const inside = dist <= geofence.radius_meters;
                document.getElementById('locDistance').textContent = dist.toFixed(1) + ' m';
                document.getElementById('locBoundary').textContent = inside ? 'Inside School Boundary' : 'Outside School Boundary';
                setCard('cardBoundary', 'boundaryValue', inside ? 'Inside Boundary' : 'Outside Boundary', inside ? 'ok' : 'error');
            }
            resolve(gpsFix);
        }, (err) => {
            gpsFix = null;
            const messages = {
                1: 'Permission denied — allow location access in your browser settings.',
                2: 'Location unavailable — try moving near a window or outdoors.',
                3: 'Location request timed out — tap Refresh GPS.',
            };
            setCard('cardGps', 'gpsValue', 'Failed', 'error');
            document.getElementById('locAcc').textContent = messages[err.code] || err.message;
            resolve(null);
        }, { enableHighAccuracy: true, timeout: 20000, maximumAge: 15000 });
    });
}

async function loadTodaySchedule() {
    try {
        const data = (await teacherApi('teacher-data.php')).data;
        const wrap = document.getElementById('todaySchedule');
        if (!data.today_schedule.length) {
            wrap.innerHTML = 'No scheduled classes today.';
            return;
        }
        wrap.innerHTML = data.today_schedule.map(s => {
            const att = s.attendance;
            const statusHtml = att ? statusBadge(att.classification) : '<span class="badge secondary">Not scanned</span>';
            return '<div style="display:flex;justify-content:space-between;gap:.6rem;padding:.4rem 0;border-bottom:1px solid var(--gray-100);">' +
                '<div><strong>' + escapeHtml(s.subject_name || 'Class') + '</strong><br><span class="muted">' + escapeHtml(s.section_name || '') + (s.room_name ? ' • ' + escapeHtml(s.room_name) : '') + '</span></div>' +
                '<div style="text-align:right;">' + fmtTime(s.start_time) + '–' + fmtTime(s.end_time) + (s.is_substitute == 1 ? '<br><span class="badge primary">Substitute</span>' : '') + '<br>' + statusHtml + '</div></div>';
        }).join('');
    } catch (e) {
        document.getElementById('todaySchedule').textContent = 'Failed to load schedule.';
    }
}

function onScanSuccess(decodedText) {
    if (submitting) return;
    submitToken(decodedText.trim());
}

async function submitToken(token) {
    if (submitting) return;
    if (!token) { toast('Empty QR data.', 'error'); return; }

    submitting = true;
    lastToken = token;
    setCard('cardQr', 'qrValue', 'Read OK', 'ok');
    setCard('cardAttendance', 'attendanceValue', 'Verifying…', 'warn');

    // Ensure a fresh GPS fix right before submitting
    if (!gpsFix || Date.now() - (gpsFix.timestamp || 0) > 60000) {
        await requestGps();
    }
    if (!gpsFix) {
        setCard('cardAttendance', 'attendanceValue', 'GPS required', 'error');
        showResult(false, 'Attendance Rejected', 'GPS location is required for geofence verification. Enable location services and try again.', 'GPS Unavailable');
        submitting = false;
        return;
    }

    try {
        const res = await teacherApi('attendance-scan.php', {
            method: 'POST',
            body: {
                qr_token: token,
                latitude: gpsFix.lat,
                longitude: gpsFix.lng,
                accuracy: gpsFix.accuracy,
            },
        });

        const d = res.data || {};
        if (d.distance_meters !== undefined) document.getElementById('locDistance').textContent = d.distance_meters + ' m';
        document.getElementById('locBoundary').textContent = 'Inside School Boundary';
        setCard('cardBoundary', 'boundaryValue', 'Inside Boundary', 'ok');
        setCard('cardAttendance', 'attendanceValue', res.action === 'time_out' ? 'Time-out recorded' : 'Recorded', 'ok');
        showResult(true, res.action === 'time_out' ? 'Time-Out Recorded' : 'Attendance Recorded', res.message, (d.status || 'Present').toUpperCase());
        toast(res.message, 'success', 5000);
        loadTodaySchedule();
    } catch (err) {
        setCard('cardAttendance', 'attendanceValue', 'Rejected', 'error');
        showResult(false, 'Attendance Rejected', err.message, 'Rejected');
        toast(err.message, 'error', 6000);
    }
    submitting = false;
}

async function startCamera() {
    setCard('cardQr', 'qrValue', 'Starting…', 'warn');
    try {
        document.getElementById('cameraEmpty').style.display = 'none';
        scanner = new Html5Qrcode('reader');
        await scanner.start({ facingMode: 'environment' }, { fps: 10, qrbox: { width: 240, height: 240 } }, (text) => {
            onScanSuccess(text);
        }, () => { /* per-frame decode misses are normal */ });
        setCard('cardQr', 'qrValue', 'Camera active', 'ok');
        document.getElementById('startCameraBtn').style.display = 'none';
        document.getElementById('stopCameraBtn').style.display = 'inline-flex';
    } catch (err) {
        setCard('cardQr', 'qrValue', 'Camera failed', 'error');
        document.getElementById('cameraEmpty').style.display = 'block';
        const msg = String(err && err.message || err);
        if (msg.includes('NotAllowed') || msg.includes('Permission')) {
            toast('Camera permission was denied. Allow camera access in the browser, or use manual token entry.', 'error', 6000);
        } else if (msg.includes('NotFound') || msg.includes('no camera')) {
            toast('No camera found on this device. Use manual token entry below.', 'error', 6000);
        } else {
            toast('Camera could not start: ' + msg, 'error', 6000);
        }
        scanner = null;
    }
}

async function stopCamera() {
    if (scanner) {
        try { await scanner.stop(); scanner.clear(); } catch (e) { /* already stopped */ }
        scanner = null;
    }
    document.getElementById('cameraEmpty').style.display = 'block';
    setCard('cardQr', 'qrValue', lastToken ? 'Token entered' : 'Not scanned', lastToken ? 'ok' : 'waiting');
    document.getElementById('startCameraBtn').style.display = 'inline-flex';
    document.getElementById('stopCameraBtn').style.display = 'none';
}

document.getElementById('startCameraBtn').onclick = startCamera;
document.getElementById('stopCameraBtn').onclick = stopCamera;
document.getElementById('refreshGpsBtn').onclick = () => requestGps();
document.getElementById('manualBtn').onclick = () => {
    const s = document.getElementById('manualSection');
    s.style.display = s.style.display === 'none' ? 'block' : 'none';
    document.getElementById('manualToken').focus();
};
document.getElementById('manualSubmit').onclick = () => submitToken(document.getElementById('manualToken').value.trim());
document.getElementById('manualToken').addEventListener('keydown', (e) => { if (e.key === 'Enter') submitToken(e.target.value.trim()); });

window.addEventListener('beforeunload', () => { if (scanner) { try { scanner.stop(); } catch (e) {} } });

loadGeofence().then(() => requestGps()).then(() => loadTodaySchedule());
</script>
<?php teacher_shell_end(); ?>
