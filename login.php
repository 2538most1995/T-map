<?php
declare(strict_types=1);

require __DIR__ . '/api/auth.php';
require __DIR__ . '/api/db.php';

if (adminLoggedIn()) {
    header('Location: admin.php');
    exit;
}

$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'กรุณากรอกชื่อผู้ใช้และรหัสผ่าน';
    } else {
        try {
            $stmt = db()->prepare('SELECT id, username, password_hash FROM admin_users WHERE username = ? LIMIT 1');
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['admin_user_id'] = (int) $user['id'];
                $_SESSION['admin_username'] = $user['username'];
                header('Location: admin.php');
                exit;
            }

            $error = 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง';
        } catch (Throwable) {
            $error = 'เชื่อมต่อฐานข้อมูลไม่ได้ กรุณานำเข้า database.sql และตรวจ config/database.php';
        }
    }
}
?>
<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>T-Map Admin — เข้าสู่ระบบ</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Thai:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="assets/admin.css" />
</head>
<body class="login-page">
  <main class="login-shell">
    <form class="login-card" method="post">
      <a class="admin-brand login-brand" href="index.php">
        <svg viewBox="0 0 64 64" width="28" height="36"><path d="M31.5 3 38 20h-5l9 17h-6l12 23H16l12-23h-6l9-17h-5L31.5 3Z" fill="#d7a328" stroke="#d7a328" stroke-width="2"/><path d="M11 60h42M24 60V43h15v17" fill="none" stroke="#d7a328" stroke-width="2"/></svg>
        <span><strong>T-Map</strong><small>Admin Login</small></span>
      </a>
      <h1>เข้าสู่ระบบจัดการข้อมูล</h1>
      <?php if ($error !== ''): ?>
        <div class="login-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>
      <label class="form-field">
        <span>ชื่อผู้ใช้</span>
        <input name="username" type="text" autocomplete="username" required autofocus />
      </label>
      <label class="form-field">
        <span>รหัสผ่าน</span>
        <input name="password" type="password" autocomplete="current-password" required />
      </label>
      <button class="btn btn-primary login-submit" type="submit">เข้าสู่ระบบ</button>
    </form>
  </main>
</body>
</html>
