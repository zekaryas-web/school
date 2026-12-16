<?php
// Run once from the command line:  php create_admin.php admin "YourStrongPassword"
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__ . '/lib.php';
[$self, $name, $pw] = $argv + [null, null, null];
if (!$name || !$pw || strlen($pw) < 8) exit("Usage: php create_admin.php USERNAME PASSWORD (8+ characters)\n");
db()->prepare("INSERT INTO users(username,password_hash,role) VALUES(?,?, 'admin')")->execute([$name, password_hash($pw, PASSWORD_DEFAULT)]);
echo "Admin '$name' created.\n";
