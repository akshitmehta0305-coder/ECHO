<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../Includes/database.php';

$userId = current_user_id();
if ($userId <= 0) {
    http_response_code(401);
    echo json_encode([
        'response' => 'Please log in to use your personal documents.'
    ]);
    exit;
}

$msg = trim($_POST['message'] ?? '');

if ($msg === '') {
    echo json_encode([
        'response' => 'Please type a message so I can help you.'
    ]);
    exit;
}

$low = strtolower($msg);

// Match whole words, not accidental parts of other words.
$has = function (array $words) use ($low): bool {
    foreach ($words as $word) {
        $pattern = '/\b' . preg_quote($word, '/') . '\b/i';

        if (preg_match($pattern, $low)) {
            return true;
        }
    }

    return false;
};
// Show the saved summary when the user names a document.
// Answer questions about the latest uploaded document.
if ($has([
    'what is this document about',
    'what does this document contain',
    'explain this document',
    'tell me about this document'
])) {
    $stmt = $pdo->prepare(
        'SELECT file_name, summary
         FROM documents
         WHERE user_id = ?
         ORDER BY uploaded_at DESC
         LIMIT 1'
    );

    $stmt->execute([$userId]);
    $doc = $stmt->fetch();

    if (!$doc) {
        $response = "You haven't uploaded any documents yet.";
    } elseif (trim((string)($doc['summary'] ?? '')) === '') {
        $response = "I found your latest document, but it has no saved summary yet.";
    } else {
        $response = "About your latest document: "
                  . $doc['file_name'] . "\n\n"
                  . trim($doc['summary']);
    }

    echo json_encode(
        ['response' => $response],
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}
if ($has(['summary', 'summarize', 'summarise',
          'summarization', 'summarisation'])) {

    $stmt = $pdo->prepare(
        'SELECT file_name, summary
         FROM documents
         WHERE user_id = ?
         ORDER BY uploaded_at DESC'
    );

    $stmt->execute([$userId]);
    $documents = $stmt->fetchAll();

    foreach ($documents as $doc) {
        $fileName = (string) $doc['file_name'];
        $baseName = pathinfo($fileName, PATHINFO_FILENAME);

        $fullNameFound = $fileName !== ''
            && stripos($msg, $fileName) !== false;

        $baseNameFound = strlen($baseName) >= 4
            && stripos($msg, $baseName) !== false;

        if ($fullNameFound || $baseNameFound) {
            $savedSummary = trim((string) ($doc['summary'] ?? ''));

            if ($savedSummary === '') {
                $response = "I found {$fileName}, but it has no saved summary yet.";
            } else {
                $response = "Saved summary of {$fileName}:\n\n"
                          . mb_substr($savedSummary, 0, 3500);

                if (mb_strlen($savedSummary) > 3500) {
                    $response .= "\n\nSummary shortened for this chat response.";
                }
            }

            echo json_encode(
                ['response' => $response],
                JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
            );
            exit;
        }
    }
}

if ($has(['hello', 'hi', 'hey', 'hii', 'good morning',
          'good afternoon', 'good evening'])) {

    $response = "Hello! I'm ECHO, your academic memory assistant. "
              . "I can help you navigate uploads, documents, search, "
              . "and summaries. What would you like to do?";

} elseif ($has(['who are you', 'your name', 'what are you'])) {

    $response = "I'm ECHO, your academic memory assistant. "
              . "I help you work with your academic documents "
              . "and find the right tools in your dashboard.";

} elseif ($has(['help', 'what can you do', 'features', 'commands'])) {

    $response = "Here's how I can help:\n"
              . "1. Upload: open the Upload Document section.\n"
              . "2. Find files: use Smart Search.\n"
              . "3. View files: open the Documents section.\n"
              . "4. Summaries: open a document and use its summary feature.\n"
              . "Ask me about any of these features.";

} elseif ($has(['upload', 'uploading', 'add file', 'add document'])) {

    $response = "To upload a document, open the Upload Document section, "
              . "select your file, and follow the instructions on the page. "
              . "If the upload fails, check the file type and size.";

} elseif ($has(['search', 'find', 'locate', 'looking for'])) {

    $response = "Open Smart Search and enter a keyword related to your "
              . "document. Try a document title or a distinctive word "
              . "from its content. I cannot search your database directly "
              . "through this basic chatbot yet.";

} elseif ($has(['summary', 'summarize', 'summarise',
                'summarization', 'summarisation'])) {

    $response = "To create a summary, open the relevant document and "
              . "use the available summary option. Check the result "
              . "against the original document because important details "
              . "may be missed. I cannot read document contents directly "
              . "from this chatbot yet.";
} elseif ($has(['my documents', 'my document',
                'my files', 'list documents', 'list document',
                'show documents', 'show document',
                'show my files', 'file list', 'documents'])) {

    $stmt = $pdo->prepare(
        'SELECT file_name, summary, uploaded_at
         FROM documents
         WHERE user_id = ?
         ORDER BY uploaded_at DESC
         LIMIT 10'
    );

    $stmt->execute([$userId]);
    $documents = $stmt->fetchAll();

    if (!$documents) {
        $response = "You haven't uploaded any documents yet.";
    } else {
        $response = "Here are your latest documents:\n";

        foreach ($documents as $doc) {
            $response .= "\n- " . $doc['file_name'];

            if (!empty($doc['uploaded_at'])) {
                $response .= " (uploaded: " . $doc['uploaded_at'] . ")";
            }

            if (!empty($doc['summary'])) {
                $summaryPreview = trim($doc['summary']);
                $summaryPreview = mb_substr($summaryPreview, 0, 180);

                $response .= "\n  Summary: " . $summaryPreview;
            }
        }
    }

} elseif ($has(['download', 'export', 'word file', 'docx', 'pdf'])) {

    $response = "Open the relevant document and check which download "
              . "options are available. A summary export is available "
              . "only if that feature has been implemented and is working.";

} elseif ($has(['delete', 'remove', 'erase'])) {

    $response = "Open the relevant document and look for its delete "
              . "option, if available. Before deleting, confirm that you "
              . "selected the correct file. Deletion may be permanent.";

} elseif ($has(['thank', 'thanks', 'thank you'])) {

    $response = "You're welcome! I'm here to help you use ECHO. "
              . "Ask me about uploads, documents, search, or summaries.";

} elseif ($has(['bye', 'goodbye', 'see you'])) {

    $response = "Goodbye! Your ECHO academic workspace will be here "
              . "when you need it.";

} elseif ($has(['how are you'])) {

    $response = "I'm ready to help you use ECHO! What would you like "
              . "to do with your academic documents?";

} else {

    $response = "I couldn't identify your request yet. You can ask me "
              . "how to upload a document, find files, view documents, "
              . "or create a summary. I don't yet answer questions by "
              . "reading your document contents directly.";

}

echo json_encode(
    ['response' => $response],
    JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
);