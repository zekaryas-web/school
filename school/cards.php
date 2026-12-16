<?php
require __DIR__ . '/lib.php'; require_login();
$grade = trim($_GET['grade'] ?? '');
$st = db()->prepare("SELECT code,full_name,grade,photo FROM students WHERE active=1 AND (?='' OR grade=?) ORDER BY grade,full_name");
$st->execute([$grade, $grade]); $list = $st->fetchAll();
$grades = db()->query("SELECT DISTINCT grade FROM students WHERE active=1 AND grade<>'' ORDER BY grade")->fetchAll(PDO::FETCH_COLUMN);
page_header('ID cards', 'cards.php'); ?>
<form method="get" class="row noprint"><select name="grade"><option value="">All grades</option>
<?php foreach ($grades as $g): ?><option<?= $g === $grade ? ' selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?></select>
<button>Filter</button><button type="button" onclick="window.print()">Print cards</button></form>
<div class="cards">
<?php foreach ($list as $s): ?>
<div class="idcard"><div class="ch"><?= e(cfg('school_name')) ?></div>
<div class="cb"><?php if ($s['photo']): ?><img src="uploads/<?= e($s['photo']) ?>" alt=""><?php else: ?><span class="av big"><?= e(mb_substr($s['full_name'], 0, 1)) ?></span><?php endif; ?>
<div class="qr" data-code="<?= e($s['code']) ?>"></div></div>
<strong><?= e($s['full_name']) ?></strong><span><?= e($s['grade']) ?> · <?= e($s['code']) ?></span></div>
<?php endforeach; if (!$list): ?><p class="muted">No students yet.</p><?php endif; ?>
</div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>document.querySelectorAll('.qr').forEach(function(el){ new QRCode(el, {text: el.dataset.code, width: 96, height: 96}); });</script>
<?php page_footer();
