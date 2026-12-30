<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../Includes/database.php';

$userId = (int) current_user_id();
$msg = '';

function sendResponse(string $response, int $status = 200): void
{
    global $pdo, $userId, $msg;

    if ($status === 200 && $userId > 0 && $msg !== '') {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO chat_history (user_id, message, response)
                 VALUES (?, ?, ?)'
            );
            $stmt->execute([$userId, $msg, $response]);
        } catch (Throwable $e) {
            error_log('ECHO chat history save failed: ' . $e->getMessage());
        }
    }

    http_response_code($status);
    echo json_encode(
        ['response' => $response],
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

function sendHistory(): void
{
    global $pdo, $userId;

    try {
        $stmt = $pdo->prepare(
            'SELECT message, response, created_at
             FROM chat_history
             WHERE user_id = ?
             ORDER BY id DESC
             LIMIT 50'
        );
        $stmt->execute([$userId]);

        echo json_encode(
            ['history' => array_reverse($stmt->fetchAll(PDO::FETCH_ASSOC))],
            JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );
    } catch (Throwable $e) {
        error_log('ECHO history load failed: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['history' => [], 'error' => 'History could not be loaded.'],
            JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if ($userId <= 0) {
    http_response_code(401);
    echo json_encode(
        ['response' => 'Please log in to use your personal documents.'],
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

if (($_POST['action'] ?? '') === 'history') {
    sendHistory();
}

$msg = trim((string)($_POST['message'] ?? ''));

if ($msg === '') {
    sendResponse('Please type a message so I can help you.');
}

/*
 * Normalize punctuation and spacing.
 * Example: "E-Form 6.pdf" -> "e form 6 pdf"
 */
$normalize = function (string $value): string {
    $value = mb_strtolower($value, 'UTF-8');
    $value = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value) ?? $value;
    return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
};

$normalizedMsg = $normalize($msg);

$has = function (array $phrases) use ($normalize, $normalizedMsg): bool {
    foreach ($phrases as $phrase) {
        $needle = $normalize($phrase);
        if ($needle !== '' &&
            preg_match('/(^| )' . preg_quote($needle, '/') . '( |$)/u',
                $normalizedMsg)) {
            return true;
        }
    }
    return false;
};

$fetchDocuments = function () use ($pdo, $userId): array {
    $stmt = $pdo->prepare(
        'SELECT id, file_name, extracted_text, summary, uploaded_at
         FROM documents
         WHERE user_id = ?
         ORDER BY uploaded_at DESC
         LIMIT 100'
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
};

$makePreview = function (string $text, int $limit = 2500): string {
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    if ($text === '') {
        return '';
    }

    if (mb_strlen($text, 'UTF-8') > $limit) {
        return mb_substr($text, 0, $limit, 'UTF-8') . '...';
    }
    return $text;
};

/*
 * Match filenames despite punctuation, spaces and file extensions.
 */
$matchDocument = function (array $documents) use (
    $normalizedMsg, $normalize
): ?array {
    $best = null;
    $bestScore = 0;

    foreach ($documents as $doc) {
        $name = trim((string)($doc['file_name'] ?? ''));
        if ($name === '') {
            continue;
        }

        $full = $normalize($name);
        $base = $normalize(pathinfo($name, PATHINFO_FILENAME));

        if ($full === '' && $base === '') {
            continue;
        }

        // Prefer an exact normalized filename match.
        if ($full !== '' && preg_match(
            '/(^| )' . preg_quote($full, '/') . '( |$)/u',
            $normalizedMsg
        )) {
            return $doc;
        }

        // Base filename is useful when the user omits ".pdf".
        if (mb_strlen($base, 'UTF-8') >= 3 && preg_match(
            '/(^| )' . preg_quote($base, '/') . '( |$)/u',
            $normalizedMsg
        )) {
            $score = 100 + mb_strlen($base, 'UTF-8');
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $doc;
            }
            continue;
        }

        // Handle filenames entered with slightly different spacing.
        $tokens = preg_split('/\s+/u', $base, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $tokens = array_values(array_filter($tokens, function ($token) {
            return mb_strlen($token, 'UTF-8') >= 2;
        }));

        if (!$tokens) {
            continue;
        }

        $matched = 0;
        foreach ($tokens as $token) {
            if (preg_match(
                '/(^| )' . preg_quote($token, '/') . '( |$)/u',
                $normalizedMsg
            )) {
                $matched++;
            }
        }

        $score = count($tokens) > 0
            ? (int) round(80 * $matched / count($tokens))
            : 0;

        // Avoid weak partial matches such as a common word in a filename.
        if ($matched > 0 && $score >= 60 && $score > $bestScore) {
            $bestScore = $score;
            $best = $doc;
        }
    }

    return $best;
};

$documents = null;

/*
 * Intent groups: related wording maps to the same intent.
 * Document-list and action intents are checked before generic questions.
 */
$isListIntent = $has([
    'my documents', 'my document', 'my files', 'list documents',
    'list document', 'show documents', 'show my documents',
    'show my files', 'uploaded documents', 'uploaded files',
    'file list', 'all my files', 'which files have i uploaded'
]);

if ($isListIntent) {
    $documents = $fetchDocuments();

    if (!$documents) {
        sendResponse("You haven't uploaded any documents yet.");
    }

    $reply = "Here are your latest documents:\n";
    foreach (array_slice($documents, 0, 10) as $doc) {
        $reply .= "\n\n- " . (string)$doc['file_name'];
        if (!empty($doc['uploaded_at'])) {
            $reply .= "\n  Uploaded: " . $doc['uploaded_at'];
        }

        $summary = trim((string)($doc['summary'] ?? ''));
        $reply .= $summary !== ''
            ? "\n  Summary: " . $makePreview($summary, 180)
            : "\n  Summary: Not generated yet";
    }

    sendResponse($reply);
}

if ($has(['hello', 'hi', 'hey', 'hii', 'good morning',
          'good afternoon', 'good evening'])) {
    sendResponse(
        "Hello! I'm ECHO, your academic memory assistant. " .
        "Ask me about your documents, saved summaries, or uploaded files."
    );
}

if ($has(['who are you', 'your name', 'what are you'])) {
    sendResponse(
        "I'm ECHO, your academic memory assistant. " .
        "I help you find your documents and view their saved summaries."
    );
}

if ($has(['what can you do', 'features', 'commands', 'help'])) {
    sendResponse(
        "I can help you:\n" .
        "1. List your uploaded documents\n" .
        "2. Explain a named document using its saved summary\n" .
        "3. Show a document summary\n" .
        "4. Find instructions for uploading, searching, or deleting files\n" .
        "Include a filename when asking about a specific document."
    );
}

if ($has(['upload', 'uploading', 'add file', 'add document'])) {
    sendResponse(
        "Open the Upload Document section, select your file, " .
        "and follow the instructions shown on the page."
    );
}

if ($has(['download', 'export', 'word file', 'download file',
          'download document', 'save this file'])) {
    sendResponse(
        "Open the relevant document and check which download options are available."
    );
}

if ($has(['delete', 'remove', 'erase'])) {
    sendResponse(
        "Open the relevant document and check its delete option. " .
        "Confirm the correct file before deleting it."
    );
}

if ($has(['thank', 'thanks', 'thank you'])) {
    sendResponse("You're welcome! I'm here to help you use ECHO.");
}

if ($has(['bye', 'goodbye', 'see you'])) {
    sendResponse("Goodbye! Your ECHO workspace will be here when you need it.");
}

if ($has(['how are you'])) {
    sendResponse("I'm ready to help you use ECHO!");
}

/*
 * Document-related question vocabulary.
 */
$isSummaryIntent = $has([
    'summary', 'summaries', 'summarize', 'summarise',
    'give me a summary', 'make a summary', 'brief summary',
    'short summary', 'detailed summary', 'summarization'
]);

$isAboutIntent = $has([
    'what is', 'what does', 'what information',
    'tell me about', 'explain', 'describe', 'overview',
    'main idea', 'main topic', 'key points', 'main points',
    'important points', 'contents of', 'content of',
    'what is inside', 'what does it contain',
    'what is it about', 'what this file contains',
    'give me details', 'details about', 'purpose of',
    'meaning of', 'please explain', 'can you explain',
    'tell me what', 'information about'
]);

$isDocumentQuestion = $isSummaryIntent || $isAboutIntent;

/*
 * Search for a named document before using the latest document.
 */
if ($isDocumentQuestion) {
    $documents = $fetchDocuments();
    $doc = $matchDocument($documents);

    if ($doc !== null) {
        $fileName = (string)$doc['file_name'];
        $summary = trim((string)($doc['summary'] ?? ''));
        $text = trim((string)($doc['extracted_text'] ?? ''));

        if ($summary !== '') {
            $limit = $isSummaryIntent ? 3500 : 3000;
            $label = $isSummaryIntent ? 'Saved summary of' : 'About';
            sendResponse(
                "{$label} {$fileName}:\n\n" .
                $makePreview($summary, $limit)
            );
        }

        if ($text !== '') {
            sendResponse(
                "I found {$fileName}, but it has no saved summary yet. " .
                "Here is an excerpt from its extracted text:\n\n" .
                $makePreview($text, 1800)
            );
        }

        sendResponse(
            "I found {$fileName}, but no readable text or saved summary is available."
        );
    }

    /*
     * If the user did not name a file, use the latest document.
     */
    $latest = $documents[0] ?? null;

    if ($latest !== null) {
        $name = (string)$latest['file_name'];
        $summary = trim((string)($latest['summary'] ?? ''));
        $text = trim((string)($latest['extracted_text'] ?? ''));

        if ($summary !== '') {
            sendResponse(
                "About your latest document, {$name}:\n\n" .
                $makePreview($summary, $isSummaryIntent ? 3500 : 2500)
            );
        }

        if ($text !== '') {
            sendResponse(
                "Your latest document is {$name}, but no saved summary exists yet. " .
                "Here is an excerpt from its extracted text:\n\n" .
                $makePreview($text, 1800)
            );
        }

        sendResponse(
            "Your latest document is {$name}, but it has no saved summary or readable text."
        );
    }

    sendResponse("You haven't uploaded any documents yet.");
}

if ($has(['search', 'find', 'locate', 'looking for'])) {
    sendResponse(
        "Open Smart Search and enter a keyword related to your document."
    );
}

sendResponse(
    "I couldn't identify that request. Try one of these examples:\n\n" .
    "- What is E-Form 6.pdf about?\n" .
    "- Tell me about E-Form 6\n" .
    "- Explain E-Form 6.pdf\n" .
    "- Give me a summary of E-Form 6.pdf\n" .
    "- Show my documents\n\n" .
    "For a specific document, include its filename."
);