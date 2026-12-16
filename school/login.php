<?php
require __DIR__ . '/lib.php';
if (user()) redirect('index.php');
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $st = db()->prepare('SELECT * FROM users WHERE username=?'); $st->execute([trim($_POST['username'] ?? '')]); $u = $st->fetch();
  if ($u && password_verify($_POST['password'] ?? '', $u['password_hash'])) {
    session_regenerate_id(true);
    $_SESSION['user'] = ['id'=>(int)$u['id'],'username'=>$u['username'],'role'=>$u['role']];
    redirect('index.php');
  }
  sleep(1); $err = 'Wrong username or password.';
}
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sign in</title><link rel="stylesheet" href="assets/style.css"><link rel="manifest" href="manifest.webmanifest"><meta name="theme-color" content="#14213d"></head>
<body class="login"><form method="post" class="card narrow">
<h1><?= e(cfg('school_name')) ?></h1><p class="muted">Sign in to manage the school gate.</p>
<?php if ($err): ?><p class="flash err"><?= e($err) ?></p><?php endif; ?>
<?= csrf_field() ?>
<label>Username<input name="username" required autofocus></label>
<label>Password<input name="password" type="password" required></label>
<button>Sign in</button></form></body></html>
