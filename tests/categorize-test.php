<?php
require_once __DIR__ . '/../includes/categorize.php';

$cases = [
    ['Degree Certificate 2024.pdf', '', 'Certificates'],
    ['scan.pdf', 'This is a passport issued for identification.', 'Identity Documents'],
    ['notes.txt', 'The university transcript shows semester marks.', 'Education'],
    ['report.pdf', 'The doctor prescribed medicine after the hospital diagnosis.', 'Medical Reports'],
    ['invoice.pdf', 'Please pay this bank invoice before the due date.', 'Financial'],
    ['misc.txt', 'A short note about an unrelated topic.', 'Other']
];

foreach ($cases as [$name, $text, $expected]) {
    $actual = echo_document_category_name($text, $name);
    if ($actual !== $expected) {
        fwrite(STDERR, "Category prediction failed for {$name}: {$actual}\n");
        exit(1);
    }
}

echo count($cases) . " category prediction checks passed.\n";
