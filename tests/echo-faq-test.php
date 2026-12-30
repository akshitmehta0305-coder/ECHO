<?php
require_once __DIR__ . '/../chatbot/echo-faq.php';

$cases = [
    ['What is ECHO?', 'personal document workspace'],
    ['ECHO kya hai?', 'personal document workspace'],
    ['What does ECHO stand for?', 'does not define a longer expansion'],
    ['What can ECHO do for me?', 'documents'],
    ['How do I upload a file?', 'Upload Document'],
    ['My upload failed, what should I check?', 'uploads folder is writable'],
    ['File kaise upload karu?', 'Upload Document'],
    ['What file formats can I upload?', 'PDF, DOC, DOCX'],
    ['Can I play audio and video in ECHO?', 'Media Player in the sidebar'],
    ['Where is the media player?', 'Media Player in the sidebar'],
    ['What is the maximum file size?', '10 MB'],
    ['How many files can I upload per hour?', '30 per hour'],
    ['How do I organize documents into categories?', 'category'],
    ['How do I import a document from a URL?', 'direct HTTP or HTTPS link'],
    ['How do I generate a summary?', 'Generate Summary'],
    ['Summary kaise banau?', 'Generate Summary'],
    ['What does Generate Summary do?', 'extractive summary'],
    ['Summary is stuck processing, what now?', 'Tesseract'],
    ['Does Ollama make my summaries?', 'do not use Ollama'],
    ['How do scanned PDFs get text?', 'Tesseract'],
    ['How do I search my files?', 'Smart Search'],
    ['Smart Search gives no results', 'Scanned files'],
    ['Where do I download a document?', 'Download'],
    ['How do I delete a document?', 'Trash'],
    ['How can I restore a deleted file?', '30 days'],
    ['What happens to files in Trash?', '30 days'],
    ['How can I resize an image?', 'Image Resizer'],
    ['Can ECHO turn images into a PDF?', 'PDF Converter'],
    ['How can I convert an Office file?', 'LibreOffice'],
    ['How do I compress a PDF?', 'Ghostscript'],
    ['How do I turn on dark mode?', 'theme control'],
    ['How do I change my password?', 'at least 8 characters'],
    ['How do I reset a forgotten password?', 'Forgot Password'],
    ['How can I update my profile?', 'Profile'],
    ['Where are notification settings?', 'Settings'],
    ['How do I delete my account?', 'Delete Account'],
    ['Does ECHO save chatbot history?', 'chat history'],
    ['What is the chatbot request limit?', '30 requests per minute'],
    ['Does ECHO send my files to the cloud?', 'configured uploads folder'],
    ['Which AI model does ECHO use?', 'llama3.2:1b'],
    ['Ollama is unavailable, what should I do?', '127.0.0.1:11434'],
    ['Is my ECHO data private?', 'configured uploads folder'],
    ['Does ECHO need an internet connection?', 'Google Search'],
    ['How much does ECHO cost?', 'does not show pricing'],
    ['Why is the chatbot slow and using CPU?', 'one CPU thread'],
    ['How do I sign out?', 'Logout'],
    ['Where can I find ECHO tools?', 'sidebar'],
    ['What can this app help me with?', 'documents'],
    ['Summarize my latest document', null],
    ['Show the summary of my transcript.pdf', null],
    ['What is photosynthesis?', null],
];

$failures = [];
foreach ($cases as [$question, $expected]) {
    $answer = echo_faq_answer($question);
    $passed = $expected === null
        ? $answer === null
        : is_string($answer) && stripos($answer, $expected) !== false;
    if (!$passed) {
        $failures[] = $question . ' => ' . ($answer ?? '[dynamic route expected]');
    }
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo count($cases) . " ECHO FAQ routing checks passed." . PHP_EOL;
