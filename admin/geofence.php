<?php
/**
 * Geofence Configuration
 */
require_once __DIR__ . '/_guard.php';
admin_page_require_role('admin');
admin_layout_start('Geofence Configuration', 'fa-location-crosshairs', 'geofence');
?>
<p class="page-sub">The school's authorized boundary. Teacher GPS positions are validated server-side with the Haversine formula against these values.</p>

<div class="grid-2-even">
    <div class="card" style="margin-bottom:0;">
        <h2><i class="fas fa-sliders" style="color:var(--accent)"></i> School Boundary</h2>
        <form id="gfForm">
            <div class="mb-1"><label>School Name</label><input class="form" name="school_name" id="schoolName"></div>
            <div class="mb-1"><label>School Address</label><input class="form" name="school_address" id="schoolAddress"></div>
            <div class="form-row">
                <div><label>School Latitude *</label><input class="form" name="latitude" id="lat" type="number" step="0.000001" min="-90" max="90" required></div>
                <div><label>School Longitude *</label><input class="form" name="longitude" id="lng" type="number" step="0.000001" min="-180" max="180" required></div>
            </div>
            <div class="form-row">
                <div><label>Geofence Radius (meters) *</label><input class="form" name="radius_meters" id="radius" type="number" min="20" max="10000" required></div>
                <div><label>Max Accepted GPS Accuracy (meters) *</label><input class="form" name="max_accuracy_meters" id="maxAcc" type="number" min="5" max="1000" required></div>
            </div>
            <div class="btn-group">
                <button type="submit" class="btn green" id="saveBtn"><i class="fas fa-floppy-disk"></i> Save Configuration</button>
                <button type="button" class="btn secondary" id="useMyLocation"><i class="fas fa-location-dot"></i> Use My Current Location</button>
            </div>
            <p class="small muted" style="margin-bottom:0;">Tip: open this page on the device at the desired center point and click "Use My Current Location", or enter coordinates manually.</p>
        </form>
    </div>

    <div class="card" style="margin-bottom:0;">
        <h2><i class="fas fa-map-location-dot" style="color:var(--royal)"></i> Boundary Preview</h2>
        <div id="mapPreview" style="height:300px;border-radius:10px;overflow:hidden;background:var(--gray-100);display:flex;align-items:center;justify-content:center;color:var(--gray-500);">
            <div style="text-align:center;"><i class="fas fa-map fa-2x" style="margin-bottom:.5rem;display:block;"></i>Circle preview appears after saving.</div>
        </div>
        <p class="small muted" style="margin:.8rem 0 0;">The preview uses OpenStreetMap tiles. Attendance validation itself never depends on the map — only on the stored coordinates and radius.</p>
    </div>
</div>

<script>
let current = null;

async function load() {
    const data = (await adminApi('geofence.php')).data;
    const active = data.locations.find(l => l.is_active == 1) || data.locations[0];
    current = active;
    if (active) {
        document.getElementById('schoolName').value = data.settings.school_name || '';
        document.getElementById('schoolAddress').value = data.settings.school_address || '';
        document.getElementById('lat').value = active.latitude;
        document.getElementById('lng').value = active.longitude;
        document.getElementById('radius').value = active.radius_meters;
        document.getElementById('maxAcc').value = active.max_accuracy_meters ?? data.settings.max_gps_accuracy_meters ?? 100;
        showPreview(active.latitude, active.longitude, active.radius_meters);
    } else {
        document.getElementById('schoolName').value = data.settings.school_name || '';
        document.getElementById('schoolAddress').value = data.settings.school_address || '';
        document.getElementById('maxAcc').value = data.settings.max_gps_accuracy_meters || 100;
    }
}

function showPreview(lat, lng, radius) {
    const d = Math.max(150, Math.min(1000, radius * 6));
    const bbox = [lng - d / 111320 * 1.2, lat - d / 110574 * 1.2, lng + d / 111320 * 1.2, lat + d / 110574 * 1.2];
    const box = bbox.map(v => v.toFixed(6)).join(',');
    const marker = 'marker=' + lat + ',' + lng;
    const circle = '&circle=' + lat + ',' + lng + ',' + radius;
    const url = 'https://www.openstreetmap.org/export/embed.html?bbox=' + box + '&layer=mapnik&' + marker + circle;
    document.getElementById('mapPreview').innerHTML = '<iframe style="border:0;width:100%;height:100%;" src="' + url + '" loading="lazy"></iframe>';
}

document.getElementById('useMyLocation').onclick = () => {
    if (!navigator.geolocation) { toast('Geolocation is not supported by this browser.', 'error'); return; }
    toast('Requesting your location...', 'info');
    navigator.geolocation.getCurrentPosition((pos) => {
        document.getElementById('lat').value = pos.coords.latitude.toFixed(6);
        document.getElementById('lng').value = pos.coords.longitude.toFixed(6);
        toast('Coordinates captured (accuracy ' + Math.round(pos.coords.accuracy) + 'm).', 'success');
        showPreview(pos.coords.latitude, pos.coords.longitude, parseInt(document.getElementById('radius').value || '150', 10));
    }, (err) => toast('Location failed: ' + err.message, 'error'), { enableHighAccuracy: true, timeout: 15000 });
};

document.getElementById('gfForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const payload = formValues(e.target);
    payload.is_active = 1;
    busyButton(document.getElementById('saveBtn'), true);
    try {
        const r = await adminApi('geofence.php', { method: 'POST', body: payload });
        toast(r.message, 'success');
        showPreview(parseFloat(payload.latitude), parseFloat(payload.longitude), parseInt(payload.radius_meters, 10));
    } catch (err) { toast(err.message, 'error'); }
    busyButton(document.getElementById('saveBtn'), false);
});

load().catch((err) => toast(err.message, 'error'));
</script>
<?php admin_layout_end(); ?>
