<?php
require __DIR__ . '/lib.php'; require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  db()->exec("UPDATE notifications SET status='pending',attempts=0 WHERE status='failed'");
  $n = send_pending(null, 100); flash("Retried failed messages. $n sent."); redirect('notifications.php');
}
$status = $_GET['status'] ?? '';
$where = in_array($status, ['pending','sent','failed'], true) ? 'WHERE n.status=' . db()->quote($status) : '';
$rows = db()->query("SELECT n.*,s.full_name FROM notifications n JOIN attendance a ON a.id=n.attendance_id JOIN students s ON s.id=a.student_id $where ORDER BY n.id DESC LIMIT 200")->fetchAll();
page_header('Messages to families', 'notifications.php'); ?>
<form method="get" class="row"><select name="status"><option value="">All</option>
<?php foreach (['pending','sent','failed'] as $s): ?><option<?= $s === $status ? ' selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select><button>Filter</button></form>
<form method="post" class="row"><?= csrf_field() ?><button>Retry failed messages</button></form>
<div class="card wide"><table><thead><tr><th>Time</th><th>Student</th><th>Channel</th><th>To</th><th>Message</th><th>Status</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr><td><?= e(date('d M, h:i A', strtotime($r['created_at']))) ?></td><td><?= e($r['full_name']) ?></td><td><?= e($r['channel']) ?></td><td><?= e($r['destination']) ?></td><td><?= e($r['message']) ?></td>
<td><span class="pill <?= $r['status'] === 'sent' ? 'in' : ($r['status'] === 'failed' ? 'out' : '') ?>"><?= e($r['status']) ?></span><?php if ($r['error']): ?><br><small class="muted"><?= e($r['error']) ?></small><?php endif; ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="6" class="muted">No messages yet.</td></tr><?php endif; ?>
</tbody></table></div>
<?php page_footer();
