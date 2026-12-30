<?php
require_once __DIR__ . '/../includes/media.php';

$cases = [
    [null, 10, ['start' => 0, 'end' => 9]],
    [null, 0, ['start' => 0, 'end' => -1]],
    ['bytes=2-5', 10, ['start' => 2, 'end' => 5]],
    ['bytes=7-', 10, ['start' => 7, 'end' => 9]],
    ['bytes=-3', 10, ['start' => 7, 'end' => 9]],
    ['bytes=0-100', 10, ['start' => 0, 'end' => 9]],
    ['bytes=10-', 10, false],
    ['bytes=5-2', 10, false],
    ['bytes=0-1,4-5', 10, false],
    ['bytes=-0', 10, false],
    ['bytes=0-', 0, false]
];

foreach ($cases as [$header, $size, $expected]) {
    $actual = echo_parse_byte_range($header, $size);
    if ($actual !== $expected) {
        fwrite(STDERR, 'Range case failed: ' . var_export($header, true) . PHP_EOL);
        exit(1);
    }
}

echo count($cases) . " media byte-range checks passed.\n";
