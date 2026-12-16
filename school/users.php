<?php
require __DIR__ . '/lib.php'; require_login(true);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  if (($_POST['action'] ?? '') === 'delete') {
    $id = (int)$_POST['id'];
    if ($id === user()['id']) flash('You cannot delete your own account.');
    else { db()->prepare('DELETE FROM users WHERE id=?')->execute([$id]); flash('User deleted.'); }
  } else {
    $name = trim($_POST['username'] ?? ''); $pw = $_POST['password'] ?? ''; $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'staff';
    if (!preg_match('/^[A-Za-z0-9_.-]{3,40}$/', $name)) flash('Username: 3 to 40 letters, numbers, dots, dashes or underscores.');
    elseif (strlen($pw) < 8) flash('Password must be at least 8 characters.');
    else {
      try { db()->prepare('INSERT INTO users(username,password_hash,role) VALUES(?,?,?)')->execute([$name, password_hash($pw, PASSWORD_DEFAULT), $role]); flash('User added.'); }
      catch (PDOException $ex) { flash('That username already exists.'); }
    }
  }
  redirect('users.php');
}
$users = db()->query('SELECT id,username,role,created_at FROM users ORDER BY username')->fetchAll();
page_header('Users', 'users.php'); ?>
<form method="post" class="card row"><?= csrf_field() ?>
<label>Username<input name="username" required></label><label>Password (8+ characters)<input type="password" name="password" required></label>
<label>Role<select name="role"><option value="staff">Staff (gate and students)</option><option value="admin">Admin (also manages users)</option></select></label><button>Add user</button></form>
<div class="card"><table><thead><tr><th>Username</th><th>Role</th><th>Created</th><th></th></tr></thead><tbody>
<?php foreach ($users as $u): ?><tr><td><?= e($u['username']) ?></td><td><?= e($u['role']) ?></td><td><?= e($u['created_at']) ?></td>
<td><?php if ((int)$u['id'] !== user()['id']): ?><form method="post" class="inline" onsubmit="return confirm('Delete this user?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="danger">Delete</button></form><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<?php page_footer();
