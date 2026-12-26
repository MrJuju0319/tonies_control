<?php
if (PHP_SAPI !== 'cli' || $argc !== 1 || !function_exists('posix_geteuid')
    || posix_geteuid() !== (posix_getpwnam('www-data')['uid'] ?? -1)) exit(3);
ini_set('display_errors', '0');
try {
    $line = fgets(STDIN, 66);
    $body = stream_get_contents(STDIN, 8193);
    if (!is_string($line) || !preg_match('/^[a-f0-9]{64}\n$/D', $line) ||
        !$body || strlen($body)>8192) exit(1);
    require_once __DIR__.'/../class/tonies_control.class.php';
    exit(tonies_control::receiveDaemon(trim($line), $body));
} catch (Throwable $e) {
    exit(1);
}
