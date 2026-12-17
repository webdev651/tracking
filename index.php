<?php
/** Landing page - QR Code-Based Teacher Attendance Monitoring System with Geofencing */
require_once __DIR__ . '/includes/session.php';
start_session();
$isLoggedIn = is_authenticated();
$account = $isLoggedIn ? ['frontend/dashboard.php', 'Dashboard'] : ['frontend/login.php', 'Login'];

// Add announcements here: ['date' => '2026-12-08', 'title' => '...', 'body' => '...'],
$announcements = [];

$nav = ['home'=>'Home','about'=>'About','features'=>'Features','how'=>'How It Works','announcements'=>'Announcements','contact'=>'Contact'];
$features = [
  ['qrcode','QR Code Attendance','Fast, contactless check-in by scanning a QR code.'],
  ['location-dot','Geofencing Technology','Checks that you are inside the campus area.'],
  ['chart-column','Real-Time Monitoring','View attendance records and recent activity.'],
  ['shield-halved','Secure and Reliable','Attendance is tied to your own account.'],
  ['bell','Instant Notifications','See attendance messages and announcements.'],
];
$steps = [
  ['right-to-bracket','Access the system','Log in with your registered teacher account.'],
  ['qrcode','Scan the QR code','Scan the designated QR code to record attendance.'],
  ['map-location-dot','Location verification','Geofencing checks your location before attendance is processed.'],
];
$benefits = ['Automated Attendance Tracking','Location-Based Validation','Real-Time Attendance Monitoring','Accurate Attendance Records','Improved Administrative Efficiency','Centralized Attendance Management'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>QR Code-Based Teacher Attendance Monitoring System with Geofencing</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;800&display=swap">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="assets/css/home.css">
</head>
<body>
<nav class="nav">
  <a class="brand" href="#home"><img src="assets/images/tcc-logo.png" alt=""><span>TALISAY CITY COLLEGE<small>Quality Education. Brighter Future.</small></span></a>
  <button class="menu" aria-label="Menu" aria-expanded="false"><i class="fas fa-bars"></i></button>
  <div class="links">
    <?php foreach ($nav as $id => $label): ?><a href="#<?= $id ?>"><?= $label ?></a><?php endforeach; ?>
    <?php if ($isLoggedIn): ?>
    <a class="login" href="frontend/dashboard.php"><i class="fas fa-user"></i> Dashboard</a>
    <?php else: ?>
    <a class="login" href="frontend/login.php"><i class="fas fa-chalkboard-user"></i> Teacher Login</a>
    <a class="login admin-login" href="admin/login.php"><i class="fas fa-user-shield"></i> Admin Login</a>
    <?php endif; ?>
  </div>
</nav>

<header class="hero" id="home">
  <div class="copy">
    <span class="pill">TCC Attendance System</span>
    <h1>QR Code-Based Teacher Attendance Monitoring System <em>with Geofencing</em></h1>
    <p>A smart, secure, and efficient way to monitor teacher attendance using QR code technology and location-based geofencing at Talisay City College.</p>
    <a class="btn" href="frontend/scan.php"><i class="fas fa-expand"></i> Scan QR Code</a>
    <a class="btn ghost" href="#about"><i class="fas fa-book-open"></i> Learn More</a>
  </div>
  <img class="art" src="assets/images/home-hero.jpg" alt="Phone scanning an attendance QR code inside the campus geofence">
</header>

<section class="features" id="features">
  <?php foreach ($features as $f): ?>
  <article class="card reveal"><i class="fas fa-<?= $f[0] ?>"></i><div><h3><?= $f[1] ?></h3><p><?= $f[2] ?></p></div></article>
  <?php endforeach; ?>
</section>

<section class="about reveal" id="about">
  <img src="assets/images/home-campus.jpg" alt="Talisay City College campus">
  <div>
    <h2>About the Attendance Monitoring System</h2>
    <p>The QR Code-Based Teacher Attendance Monitoring System with Geofencing is designed to improve the attendance monitoring process at Talisay City College. By integrating QR code scanning and location-based validation, the system provides a more efficient and reliable way of recording and monitoring teacher attendance.</p>
    <a class="btn" href="#how">Learn More</a>
  </div>
  <aside>
    <h2>Key Benefits</h2>
    <ul><?php foreach ($benefits as $b): ?><li><i class="fas fa-circle-check"></i> <?= $b ?></li><?php endforeach; ?></ul>
  </aside>
</section>

<section class="block reveal" id="how">
  <h2>How It Works</h2>
  <ol class="steps">
    <?php foreach ($steps as $s): ?><li><i class="fas fa-<?= $s[0] ?>"></i><h3><?= $s[1] ?></h3><p><?= $s[2] ?></p></li><?php endforeach; ?>
  </ol>
</section>

<section class="block soft reveal" id="announcements">
  <h2>Announcements</h2>
  <?php if (!$announcements): ?><p>There are no announcements yet. Please check back later.</p><?php endif; ?>
  <div class="news">
    <?php foreach ($announcements as $a): ?>
    <article class="card"><div>
      <time><?= date('F j, Y', strtotime($a['date'])) ?></time>
      <h3><?= htmlspecialchars($a['title']) ?></h3>
      <details><summary>Read More</summary><p><?= htmlspecialchars($a['body']) ?></p></details>
    </div></article>
    <?php endforeach; ?>
  </div>
</section>

<footer id="contact">
  <a class="brand" href="#home"><img src="assets/images/tcc-logo.png" alt=""><span>TALISAY CITY COLLEGE<small>QR Code-Based Teacher Attendance Monitoring System with Geofencing</small></span></a>
  <p>“Building a Smarter and More Efficient Campus”<br>For account concerns, please contact the college administration.</p>
  <div><?php foreach ($nav as $id => $label): ?><a href="#<?= $id ?>"><?= $label ?></a><?php endforeach; ?><a href="frontend/login.php">Teacher Login</a><a href="admin/login.php">Admin Login</a><a href="frontend/register.html">Register</a></div>
  <small>© 2026 Talisay City College. All Rights Reserved.</small>
</footer>
<script src="assets/js/home.js"></script>
</body>
</html>
