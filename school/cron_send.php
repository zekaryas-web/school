<?php
// Retry waiting messages. Add to cron:  * * * * * php /path/to/school-gate/cron_send.php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__ . '/lib.php';
echo send_pending(null, 200) . " message(s) sent.\n";
