<?php session_start(); ?>
<!DOCTYPE html><html><body style="font-family:monospace;padding:20px;">
<h3>track.php tester</h3>
<p>Logged in as user: <?= htmlspecialchars($_SESSION['user_id'] ?? 'NONE') ?></p>

<form id="f">
  <label>device_id (DB numeric PK): <input name="device_id" value="1"></label><br>
  <label>fuel_percentage: <input name="fuel_percentage" value="100"></label><br>
  <label>gps_lat: <input name="gps_lat" value="14.5995"></label><br>
  <label>gps_lng: <input name="gps_lng" value="120.9842"></label><br>
  <button type="submit">POST to track.php</button>
</form>
<pre id="out"></pre>
<script>
document.getElementById('f').addEventListener('submit', async (e) => {
  e.preventDefault();
  const fd = new FormData(e.target);
  const res = await fetch('track.php', { method: 'POST', body: fd });
  const txt = await res.text();
  document.getElementById('out').textContent = res.status + '\n' + txt;
});
</script>
</body></html>