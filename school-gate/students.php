<?php
require __DIR__ . '/lib.php'; require_login();
$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $act = $_POST['action'] ?? ''; $back = 'students.php' . (!empty($_POST['id']) ? '?id=' . (int)$_POST['id'] : '');
  try {
    if ($act === 'toggle') { $pdo->prepare('UPDATE students SET active=1-active WHERE id=?')->execute([(int)$_POST['id']]); flash('Student updated.'); redirect('students.php'); }
    if ($act === 'save') {
      $id = (int)($_POST['id'] ?? 0);
      $name = trim($_POST['full_name'] ?? ''); $grade = trim($_POST['grade'] ?? ''); $code = strtoupper(trim($_POST['code'] ?? ''));
      if ($name === '') throw new RuntimeException('Enter the student’s name.');
      if ($code === '') $code = 'STU-' . random_int(100000, 999999);
      if (!preg_match('/^[A-Z0-9-]{3,30}$/', $code)) throw new RuntimeException('The ID may use letters, numbers and dashes only (3 to 30 characters).');
      $photo = save_photo($_FILES['photo'] ?? null);
      $pdo->beginTransaction();
      if ($id) {
        $pdo->prepare('UPDATE students SET code=?,full_name=?,grade=? WHERE id=?')->execute([$code, $name, $grade, $id]);
        if ($photo) $pdo->prepare('UPDATE students SET photo=? WHERE id=?')->execute([$photo, $id]);
      } else {
        $pdo->prepare('INSERT INTO students(code,full_name,grade,photo) VALUES(?,?,?,?)')->execute([$code, $name, $grade, $photo]);
        $id = (int)$pdo->lastInsertId();
      }
      $pdo->prepare('DELETE FROM guardians WHERE student_id=?')->execute([$id]);
      $gi = $pdo->prepare('INSERT INTO guardians(student_id,name,phone,email,channel) VALUES(?,?,?,?,?)');
      foreach ([1, 2] as $n) {
        $gn = trim($_POST["g{$n}_name"] ?? ''); $gp = normalize_phone($_POST["g{$n}_phone"] ?? ''); $ge = trim($_POST["g{$n}_email"] ?? ''); $gc = $_POST["g{$n}_channel"] ?? 'sms';
        if ($gn === '' && $gp === '' && $ge === '') continue;
        if ($ge !== '' && !filter_var($ge, FILTER_VALIDATE_EMAIL)) throw new RuntimeException("Guardian $n email is not valid.");
        if (!in_array($gc, ['sms','email','both'], true)) $gc = 'sms';
        $gi->execute([$id, $gn, $gp, $ge, $gc]);
      }
      $pdo->commit(); flash('Student saved.'); redirect('students.php');
    }
  } catch (PDOException $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    flash($ex->getCode() === '23000' ? 'That student ID is already used.' : 'Database error. Nothing was saved.'); redirect($back);
  } catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    flash($ex->getMessage()); redirect($back);
  }
}
$edit = null; $gs = [];
if (!empty($_GET['id'])) {
  $st = $pdo->prepare('SELECT * FROM students WHERE id=?'); $st->execute([(int)$_GET['id']]); $edit = $st->fetch() ?: null;
  if ($edit) { $g = $pdo->prepare('SELECT * FROM guardians WHERE student_id=? ORDER BY id LIMIT 2'); $g->execute([$edit['id']]); $gs = $g->fetchAll(); }
}
$q = trim($_GET['q'] ?? '');
$st = $pdo->prepare('SELECT s.*,(SELECT COUNT(*) FROM guardians g WHERE g.student_id=s.id) AS gc FROM students s WHERE s.full_name LIKE ? OR s.code LIKE ? ORDER BY s.full_name LIMIT 500');
$st->execute(["%$q%", "%$q%"]); $list = $st->fetchAll();
$v = fn($k, $d = '') => e($edit[$k] ?? $d);
$gv = fn($i, $k, $d = '') => e($gs[$i][$k] ?? $d);
page_header('Students', 'students.php'); ?>
<form method="post" enctype="multipart/form-data" class="card">
  <h2><?= $edit ? 'Edit student' : 'Add student' ?></h2>
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
  <div class="grid">
    <label>Full name<input name="full_name" required value="<?= $v('full_name') ?>"></label>
    <label>Grade or class<input name="grade" value="<?= $v('grade') ?>"></label>
    <label>Student ID (printed as QR; leave empty to create one)<input id="codeField" name="code" value="<?= $v('code') ?>"><button type="button" id="nfcFill" class="ghost" hidden style="margin-top:6px">Tap NFC card to fill ID</button></label>
    <label>Photo (JPG, PNG or WebP, up to 2 MB)<input type="file" name="photo" accept="image/*"></label>
  </div>
  <?php foreach ([1, 2] as $n): $i = $n - 1; ?>
  <fieldset><legend>Family contact <?= $n ?><?= $n === 2 ? ' (optional)' : '' ?></legend><div class="grid">
    <label>Name<input name="g<?= $n ?>_name" value="<?= $gv($i, 'name') ?>"></label>
    <label>Phone (for SMS)<input name="g<?= $n ?>_phone" value="<?= $gv($i, 'phone') ?>" placeholder="0911 000 000"></label>
    <label>Email<input type="email" name="g<?= $n ?>_email" value="<?= $gv($i, 'email') ?>"></label>
    <label>Send alerts by<select name="g<?= $n ?>_channel"><?php foreach (['sms'=>'SMS','email'=>'Email','both'=>'SMS and email'] as $k => $l): ?>
      <option value="<?= $k ?>"<?= ($gs[$i]['channel'] ?? 'sms') === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
  </div></fieldset>
  <?php endforeach; ?>
  <p><button>Save student</button> <?php if ($edit): ?><a class="btn ghost" href="students.php">Cancel</a><?php endif; ?></p>
</form>
<div class="card wide"><form method="get" class="row"><input name="q" value="<?= e($q) ?>" placeholder="Search name or ID"><button>Search</button></form>
<table><thead><tr><th>Student</th><th>Grade</th><th>Contacts</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($list as $s): ?>
<tr><td><?php if ($s['photo']): ?><img class="av" src="uploads/<?= e($s['photo']) ?>" alt=""><?php else: ?><span class="av"><?= e(mb_substr($s['full_name'], 0, 1)) ?></span><?php endif; ?>
  <?= e($s['full_name']) ?> <code><?= e($s['code']) ?></code></td>
<td><?= e($s['grade']) ?></td><td><?= (int)$s['gc'] ?></td>
<td><?= !$s['active'] ? '<span class="pill out">Inactive</span>' : ($s['is_inside'] ? '<span class="pill in">Inside</span>' : '<span class="pill">Outside</span>') ?></td>
<td><a class="btn ghost" href="students.php?id=<?= (int)$s['id'] ?>">Edit</a>
<form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="ghost"><?= $s['active'] ? 'Deactivate' : 'Reactivate' ?></button></form></td></tr>
<?php endforeach; if (!$list): ?><tr><td colspan="5" class="muted">No students found.</td></tr><?php endif; ?>
</tbody></table></div>
<script>
(function(){
  var f=document.getElementById('codeField'), b=document.getElementById('nfcFill'); if(!f||!b) return;
  var nat=!!(window.AndroidNfc&&AndroidNfc.available());
  if(!nat&&!('NDEFReader' in window)) return;
  b.hidden=false;
  b.onclick=async function(){
    if(nat){
      if(!AndroidNfc.enabled()){alert('Turn on NFC in Android settings.');return;}
      window.onNativeNfc=function(c){f.value=String(c).toUpperCase();AndroidNfc.stop();b.textContent='Tap NFC card to fill ID';};
      AndroidNfc.start(); b.textContent='Waiting for a card...'; return;
    }
    try{
      var r=new NDEFReader(); await r.scan(); b.textContent='Waiting for a card...';
      r.onreading=function(e){
        var c='';
        for(var i=0;i<e.message.records.length;i++){var x=e.message.records[i];if(x.recordType==='text'){c=new TextDecoder(x.encoding||'utf-8').decode(x.data).trim();break;}}
        if(!c)c=e.serialNumber.replace(/:/g,'');
        f.value=c.toUpperCase(); b.textContent='Tap NFC card to fill ID';
      };
    }catch(err){alert('NFC is off or blocked.');}
  };
})();
</script>
<?php page_footer();
