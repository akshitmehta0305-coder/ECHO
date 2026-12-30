<?php
require_once __DIR__ . '/../includes/summarization.php';

if (echo_summary_make_summary(' ') !== 'No meaningful text was available for summarization.') {
    fwrite(STDERR, "Empty summary behavior failed.\n");
    exit(1);
}

$short = "The policy sets the annual review date for the department.\nThe review records its results in a signed report.";
if (echo_summary_make_summary($short) !== "The policy sets the annual review date for the department.\n\nThe review records its results in a signed report.") {
    fwrite(STDERR, "Short text should preserve its source sentences.\n");
    exit(1);
}

$sentences = [];
for ($i = 1; $i <= 12; $i++) {
    $topic = $i % 2 === 0 ? 'important research result' : 'general office procedure';
    $sentences[] = "The {$topic} section number {$i} explains a specific process for reliable document handling.";
}
$summary = echo_summary_make_summary(implode(' ', $sentences));
$selected = preg_split('/\n\n/u', $summary) ?: [];
if (count($selected) !== 8 || strlen($summary) >= strlen(implode(' ', $sentences))) {
    fwrite(STDERR, "Long document summary selection failed.\n");
    exit(1);
}
$lastPosition = -1;
foreach ($selected as $sentence) {
    $position = array_search($sentence, $sentences, true);
    if ($position === false || $position <= $lastPosition) {
        fwrite(STDERR, "Summary sentences were invented or reordered.\n");
        exit(1);
    }
    $lastPosition = $position;
}

echo "3 local summary behavior checks passed.\n";
