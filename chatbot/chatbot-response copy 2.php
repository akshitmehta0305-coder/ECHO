<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../Includes/database.php';

$userId = current_user_id();

function sendResponse(string $response, int $status = 200): void
{
    http_response_code($status);
    echo json_encode(
        ['response' => $response],
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

if ($userId <= 0) {
    sendResponse('Please log in to use your personal documents.', 401);
}

$msg = trim((string)($_POST['message'] ?? ''));

if ($msg === '') {
    sendResponse('Please type a message so I can help you.');
}

$low = mb_strtolower($msg, 'UTF-8');

$has = function (array $phrases) use ($low): bool {
    foreach ($phrases as $phrase) {
        if (str_contains($low, mb_strtolower($phrase, 'UTF-8'))) {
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
    return $stmt->fetchAll();
};

$makePreview = function (string $text, int $limit = 700): string {
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    if ($text === '') {
        return '';
    }

    if (mb_strlen($text, 'UTF-8') > $limit) {
        return mb_substr($text, 0, $limit, 'UTF-8') . '...';
    }

    return $text;
};

$documents = null;

// First, try to identify a specific document named in the message.
if (
    $has([
        'summary', 'summarize', 'summarise',
        'what is', 'what does', 'explain',
        'tell me about', 'about this', 'contents of',
        'key points', 'main points', 'describe'
    ])
) {
    $documents = $fetchDocuments();

    foreach ($documents as $doc) {
        $fileName = (string)$doc['file_name'];
        $baseName = pathinfo($fileName, PATHINFO_FILENAME);

        $fullNameFound = $fileName !== ''
            && stripos($msg, $fileName) !== false;

        $baseNameFound = mb_strlen($baseName, 'UTF-8') >= 4
            && stripos($msg, $baseName) !== false;

        if ($fullNameFound || $baseNameFound) {
            $summary = trim((string)($doc['summary'] ?? ''));
            $text = trim((string)($doc['extracted_text'] ?? ''));

            if ($has(['summary', 'summarize', 'summarise'])) {
                if ($summary !== '') {
                    sendResponse(
                        "Saved summary of {$fileName}:\n\n" .
                        $makePreview($summary, 3500)
                    );
                }

                if ($text !== '') {
                    sendResponse(
                        "No saved summary exists for {$fileName} yet. " .
                        "Here is an excerpt from its extracted text:\n\n" .
                        $makePreview($text, 1800)
                    );
                }

                sendResponse(
                    "I found {$fileName}, but it has no saved summary or readable text."
                );
            }

            if ($summary !== '') {
                sendResponse(
                    "About {$fileName}:\n\n" .
                    $makePreview($summary, 2500) .
                    "\n\nThis answer uses the saved summary."
                );
            }

            if ($text !== '') {
                sendResponse(
                    "I found {$fileName}. No saved summary is available, " .
                    "so here is an excerpt from its extracted text:\n\n" .
                    $makePreview($text, 1800)
                );
            }

            sendResponse(
                "I found {$fileName}, but no readable text or saved summary is available."
            );
        }
    }
}

// General requests about the latest document.
if ($has([
    'what is this document about',
    'what does this document contain',
    'explain this document',
    'tell me about this document',
    'what is this about'
])) {
    $documents = $documents ?? $fetchDocuments();
    $doc = $documents[0] ?? null;

    if (!$doc) {
        sendResponse("You haven't uploaded any documents yet.");
    }

    $name = (string)$doc['file_name'];
    $summary = trim((string)($doc['summary'] ?? ''));
    $text = trim((string)($doc['extracted_text'] ?? ''));

    if ($summary !== '') {
        sendResponse(
            "About your latest document, {$name}:\n\n" .
            $makePreview($summary, 2500)
        );
    }

    if ($text !== '') {
        sendResponse(
            "Your latest document is {$name}. It has no saved summary yet. " .
            "Here is an excerpt from its extracted text:\n\n" .
            $makePreview($text, 1800)
        );
    }

    sendResponse(
        "Your latest document is {$name}, but it has no saved summary or readable text."
    );
}

// Document list.
if ($has([
    'my documents', 'my document', 'my files',
    'list documents', 'list document',
    'show documents', 'show document',
    'show my files', 'file list', 'uploaded documents'
])) {
    $documents = $documents ?? $fetchDocuments();

    if (!$documents) {
        sendResponse("You haven't uploaded any documents yet.");
    }

    $reply = "Here are your latest documents:\n";

    foreach (array_slice($documents, 0, 10) as $doc) {
        $reply .= "\n\n- " . $doc['file_name'];

        if (!empty($doc['uploaded_at'])) {
            $reply .= "\n  Uploaded: " . $doc['uploaded_at'];
        }

        $summary = trim((string)($doc['summary'] ?? ''));

        if ($summary !== '') {
            $reply .= "\n  Summary: " . $makePreview($summary, 180);
        } else {
            $reply .= "\n  Summary: Not generated yet";
        }
    }

    sendResponse($reply);
}

// General summary request without a named file.
if ($has(['summary', 'summarize', 'summarise', 'summarization'])) {
    $documents = $documents ?? $fetchDocuments();

    if (!$documents) {
        sendResponse("You haven't uploaded any documents yet.");
    }

    $doc = $documents[0];
    $summary = trim((string)($doc['summary'] ?? ''));

    if ($summary !== '') {
        sendResponse(
            "Saved summary of your latest document, {$doc['file_name']}:\n\n" .
            $makePreview($summary, 3500)
        );
    }

    sendResponse(
        "Your latest document is {$doc['file_name']}, but it has no saved summary yet. " .
        "Open that document and use ECHO's summary feature first."
    );
}

if ($has(['hello', 'hi', 'hey', 'hii', 'good morning',
          'good afternoon', 'good evening'])) {
    sendResponse(
        "Hello! I'm ECHO, your academic memory assistant. " .
        "I can help you find documents and view saved summaries."
    );
}

if ($has(['who are you', 'your name', 'what are you'])) {
    sendResponse(
        "I'm ECHO, your academic memory assistant. " .
        "I help you navigate your academic documents."
    );
}

if ($has(['help', 'what can you do', 'features', 'commands'])) {
    sendResponse(
        "You can ask me to:\n" .
        "1. Show my documents\n" .
        "2. Show the summary of a named file\n" .
        "3. Explain a named document using its saved summary\n" .
        "4. Find upload and dashboard instructions"
    );
}

if ($has(['upload', 'uploading', 'add file', 'add document'])) {
    sendResponse(
        "Open the Upload Document section, select your file, " .
        "and follow the instructions on the page."
    );
}

if ($has(['search', 'find', 'locate', 'looking for'])) {
    sendResponse(
        "Open Smart Search and enter a keyword related to your document."
    );
}

if ($has(['download', 'export', 'word file', 'docx', 'pdf'])) {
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

sendResponse(
    "I couldn't identify that request. Try 'Show my documents' or " .
    "'Show summary of your-file.pdf'. For document questions, include " .
    "the exact file name so I can find its saved summary."
);