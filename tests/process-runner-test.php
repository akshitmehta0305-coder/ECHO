<?php
require_once __DIR__ . '/../includes/process.php';

$outputCode = 'fwrite(STDOUT, str_repeat("o", 200000)); fwrite(STDERR, str_repeat("e", 200000));';
$result = echo_run_process([PHP_BINARY, '-r', $outputCode], __DIR__, 10, 300000);
if ($result['code'] !== 0 || strlen($result['stdout']) !== 200000 || strlen($result['stderr']) !== 200000) {
    fwrite(STDERR, "Process output handling failed.\n");
    exit(1);
}

$timedOut = false;
try {
    echo_run_process([PHP_BINARY, '-r', 'usleep(2500000);'], __DIR__, 1, 1024);
} catch (RuntimeException $e) {
    $timedOut = str_contains($e->getMessage(), 'timed out');
}
if (!$timedOut) {
    fwrite(STDERR, "Process timeout handling failed.\n");
    exit(1);
}

echo "Process runner output and timeout checks passed.\n";
