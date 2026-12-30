<?php

/** Lightweight, local category prediction from a filename and extracted text. */
function echo_document_category_name(string $text, string $fileName = ''): string
{
    $rules = [
        'Certificates' => ['certificate', 'certification', 'diploma', 'degree', 'training'],
        'Identity Documents' => ['passport', 'identity', 'identification', 'aadhaar', 'aadhar', 'license', 'licence'],
        'Education' => ['school', 'college', 'university', 'semester', 'marksheet', 'transcript', 'course'],
        'Medical Reports' => ['medical', 'hospital', 'doctor', 'prescription', 'diagnosis', 'patient', 'clinic', 'health'],
        'Financial' => ['bank', 'invoice', 'salary', 'account', 'transaction', 'tax', 'financial'],
        'Personal' => ['personal', 'resume', 'cv', 'letter', 'photograph'],
    ];
    $source = mb_strtolower($fileName . "\n" . $text, 'UTF-8');
    $bestName = 'Other';
    $bestScore = 0;
    foreach ($rules as $category => $keywords) {
        $score = 0;
        foreach ($keywords as $keyword) {
            $count = preg_match_all('/\b' . preg_quote($keyword, '/') . '\b/u', $source);
            $score += $count === false ? 0 : $count;
        }
        if ($score > $bestScore) {
            $bestName = $category;
            $bestScore = $score;
        }
    }
    return $bestName;
}

function echo_document_category_id(PDO $pdo, string $text, string $fileName = ''): ?int
{
    $stmt = $pdo->prepare('SELECT id FROM categories WHERE name = ? LIMIT 1');
    $stmt->execute([echo_document_category_name($text, $fileName)]);
    $id = $stmt->fetchColumn();
    return $id === false ? null : (int)$id;
}
