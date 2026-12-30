<?php

/**
 * Fast, local answers to common ECHO product questions.
 * Returns null when a question needs the user's document data or general AI.
 */
function echo_faq_normalize(string $text): string
{
    $text = mb_strtolower($text, 'UTF-8');
    $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? $text;
    return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
}

function echo_faq_has(string $message, array $phrases): bool
{
    foreach ($phrases as $phrase) {
        $needle = echo_faq_normalize($phrase);
        if ($needle !== '' && preg_match('/(^| )' . preg_quote($needle, '/') . '( |$)/u', $message)) {
            return true;
        }
    }
    return false;
}

function echo_faq_answer(string $question): ?string
{
    $message = echo_faq_normalize($question);
    if ($message === '') {
        return null;
    }

    $has = static fn(array $phrases): bool => echo_faq_has($message, $phrases);
    $howTo = $has(['how', 'how do i', 'how can i', 'where do i', 'where can i', 'steps', 'instruction', 'instructions', 'help me']);

    // Preserve document-specific summary requests for the existing document lookup.
    if ($has(['my latest document', 'my latest file', 'summary of my', 'summary of the', 'show summary', 'read summary', 'my document summary'])) {
        return null;
    }

    if ($has(['what is echo', 'echo kya hai', 'what does echo do', 'echo kya karta hai', 'what is this app', 'what is this website', 'what is this site', 'about echo', 'tell me about echo', 'echo app'])) {
        return 'ECHO is a personal document workspace. You can upload and organize files, search their names and extracted text, generate lightweight local summaries, and use tools to resize, convert, or compress supported files.';
    }
    if ($has(['what does echo stand for', 'what is echo short for', 'what is the full form of echo'])) {
        return 'ECHO is the name of this document workspace. The application does not define a longer expansion for the name.';
    }

    if ($has(['what can you do', 'what can echo do', 'echo kaise use kare', 'features', 'feature list', 'all features', 'help', 'commands', 'what do you help with'])) {
        return 'ECHO can store and organize your documents, search document names and extracted text, show saved summaries, import supported files from a URL, and provide image resizing, image-to-PDF conversion, Office conversion, compression, and ZIP tools. Open the Dashboard or sidebar to reach each page.';
    }

    if ($has(['upload']) && $has(['failed', 'failure', 'error', 'not working', 'stuck'])) {
        return 'Check that the file is PDF, DOC, DOCX, TXT, JPG, JPEG, PNG, MP3, WAV, OGG, M4A, MP4, or WebM and within the upload limit. Also check PHP/Apache upload limits, confirm MySQL and Apache are running, and make sure ECHO’s uploads folder is writable.';
    }

    if ($has(['media player', 'audio player', 'video player', 'play audio', 'play video', 'play music', 'watch video', 'audio file', 'video file'])) {
        return 'Open Media Player in the sidebar to see and play uploaded media. Upload an MP3, WAV, OGG, or M4A file for audio playback, or an MP4 or WebM file for video playback. You can also play a file from its document page. Playback and seeking depend on the browser supporting the file codec.';
    }

    if ($has(['upload limit', 'upload per hour', 'uploads per hour', 'how many files can i upload', 'file size limit', 'maximum file size', 'max file size'])) {
        return 'The Upload Document page lists a 10 MB per-file limit. The server currently allows up to 50 MB, but PHP or Apache limits may be lower. Device uploads are limited to 30 per hour; web imports are limited to 10 per hour.';
    }

    if ($has(['upload', 'uploading', 'add a file', 'add document', 'supported file', 'file type', 'file format'])) {
        if ($has(['how', 'where', 'steps', 'instruction', 'upload', 'add', 'kaise'])) {
            return 'Open Upload Document in the sidebar, choose a file, optionally choose a category, then select Upload Document. If you leave the category blank, ECHO suggests one from the filename and any text already available. The page supports PDF, DOC, DOCX, TXT, JPG, PNG, MP3, WAV, OGG, M4A, MP4, and WebM.';
        }
        return 'The Upload Document page supports PDF, DOC, DOCX, TXT, JPG, PNG, MP3, WAV, OGG, M4A, MP4, and WebM. Audio and video files can be played on their document page when the browser supports their codec. Device uploads allow up to 50 MB subject to PHP and Apache limits; web imports allow up to 10 MB.';
    }

    if ($has(['organize documents', 'organise documents', 'categories', 'document category', 'sort my files', 'filter documents'])) {
        return 'Choose a category while uploading, or leave it blank for ECHO to suggest one from the filename and any extracted text. On Documents, use the filters to narrow your list by category, file type, or date.';
    }

    if ($has(['import from web', 'web import', 'import a url', 'import url', 'import from a url', 'import a document from a url', 'website url', 'direct url', 'google search', 'search google'])) {
        return 'To import a public document, open Upload Document, use the Import from Web section, and paste a direct HTTP or HTTPS link to a supported PDF, DOC, DOCX, TXT, JPG, JPEG, or PNG file. You can also use Google Search to find a document, then copy its direct file URL. Web imports are limited to 10 per hour.';
    }

    if ($has(['generate summary', 'generate a summary', 'make a summary', 'create a summary', 'summary feature', 'summarization', 'summarise', 'summarize', 'summary kaise banau', 'summary kaise banaye'])) {
        if ($howTo || $has(['summary feature', 'generate summary', 'generate a summary', 'make a summary', 'create a summary', 'summarization', 'summary kaise banau', 'summary kaise banaye'])) {
            return 'Open a document and click Generate Summary. ECHO extracts or reuses readable text, then creates a lightweight local extractive summary, a short overview made from the source sentences, and saves it with the document. Ollama is reserved for general chatbot replies. Summary generation is limited to 10 requests per hour.';
        }
    }

    if ($has(['what is a summary', 'what is the summary feature', 'what does generate summary do', 'purpose of a summary', 'summary feature'])) {
        return 'A document summary is a short extractive overview made from readable text in the file. Click Generate Summary on a document page to create or refresh it. Summaries run locally and do not call Ollama.';
    }

    if ($has(['summary', 'summaries']) && $has(['failed', 'failure', 'error', 'not working', 'stuck', 'processing', 'no readable text'])) {
        return 'Summary generation needs readable text. For scans, the server needs Tesseract; scanned PDFs also need Poppler. Check the file type and text preview on its document page. The summary itself runs locally and does not require Ollama.';
    }

    if (($has(['ollama']) && $has(['summary', 'summaries', 'summarize', 'summarise'])) || $has(['summary use ollama', 'ollama summary', 'ollama for summary', 'summary ai', 'how summary works', 'summary generation', 'summary cpu'])) {
        return 'Document summaries do not use Ollama. ECHO selects important sentences locally with a lightweight extractive method. Ollama is used only for general chatbot questions.';
    }

    if ($has(['ocr', 'scanned pdf', 'scanned pdfs', 'scan document', 'scanned document', 'image text', 'no readable text', 'text from image', 'text from scans'])) {
        return 'ECHO can use OCR when a PDF or image has no embedded text. The server needs Tesseract; scanned PDFs also need Poppler to render pages. OCR quality depends on scan clarity and language support. Large scans can take longer.';
    }

    if ($has(['search', 'search kaise karu', 'find a file', 'find my file', 'find files', 'find document', 'locate documents', 'look for a file', 'smart search', 'search my files', 'document search'])) {
        if ($has(['no results', 'nothing found', 'not finding', 'not working', 'no result'])) {
            return 'Smart Search checks document names, categories, extracted text, and saved summaries. Scanned files may not be searchable until OCR has extracted their text. Confirm the document is not in Trash and try a distinctive word from its text.';
        }
        return 'Open Smart Search in the sidebar and enter a word or phrase. Search checks document names, categories, extracted text, and saved summaries. Results only include your documents.';
    }

    if ($has(['download', 'open document', 'view document', 'export document'])) {
        return 'Open Documents, select the file, then use Open or Download on its document page. ECHO checks ownership before serving a file.';
    }

    if ($has(['delete document', 'delete a document', 'remove document', 'remove a document', 'remove a file', 'move to trash', 'trash a file', 'restore document', 'restore a document', 'restore from trash', 'trash se restore', 'recover document', 'deleted file'])) {
        if ($has(['restore', 'recover', 'undelete'])) {
            return 'Open Trash from the top navigation, find the document, and choose Restore. Deleted documents can be restored for 30 days.';
        }
        return 'Use the document’s delete control to move it to Trash. It can be restored from Trash for 30 days; after that, its recovery period expires.';
    }

    if ($has(['trash', '30 days', 'deleted documents'])) {
        return 'Deleted documents appear in Trash and can be restored for 30 days. Open Trash from the top navigation to restore an item.';
    }

    if ($has(['image resizer', 'resize image', 'resize an image', 'change image size', 'image dimensions'])) {
        return 'Open Image Resizer from the sidebar, choose a JPG, PNG, or WebP image, set the output dimensions or options, then process and download the result. The server needs PHP GD enabled.';
    }

    if ($has(['pdf converter', 'convert image to pdf', 'convert images to pdf', 'images to pdf', 'turn images into a pdf', 'photos to pdf', 'make a pdf', 'pdf kaise banau'])) {
        return 'Open PDF Converter to combine up to 10 JPG, PNG, or WebP images into an A4 PDF, with one image per page. PDF merging and PDF-to-image conversion are not available in this installation.';
    }

    if ($has(['microsoft converter', 'office converter', 'convert docx', 'convert doc', 'convert xlsx', 'convert pptx', 'convert an office file', 'file conversion', 'convert file'])) {
        return 'Open Microsoft Converter, choose an input and output format, select your file, and start conversion. LibreOffice must be installed and detected by the server. Layout, formulas, fonts, and embedded content may change during conversion.';
    }

    if ($has(['compress', 'compression', 'file compressor', 'zip file', 'create zip', 'make smaller'])) {
        return 'Open File Compressor to compress supported JPG, PNG, WebP, or PDF files, or create a ZIP archive from supported files. PDF compression requires Ghostscript. Compare the output size before saving or downloading; compression can sometimes increase file size.';
    }

    if ($has(['dark mode', 'light mode', 'theme', 'change theme', 'appearance', 'dark mode kaise on kare'])) {
        return 'Use the theme control in the top navigation to switch between light and dark mode. You can also save a theme preference in Settings. The browser remembers the current theme.';
    }

    if ($has(['change password', 'change my password', 'update password', 'forgot password', 'forgotten password', 'reset password', 'reset a forgotten password', 'change email', 'change name', 'edit profile', 'profile', 'password kaise badle'])) {
        if ($has(['forgot', 'reset'])) {
            return 'Use Forgot Password on the login page and follow the reset-code steps. Password-reset email must be configured on the ECHO server.';
        }
        if ($has(['password'])) {
            return 'Open Profile, enter your current password, then provide and confirm the new password. ECHO requires at least 8 characters.';
        }
        return 'Open Profile to update your name or email. ECHO asks for your current password before saving profile changes.';
    }

    if ($has(['settings', 'notifications', 'notification preference'])) {
        return 'Open Settings to choose a light or dark theme and save your notification preference. Use Profile for your name, email, and password.';
    }

    if ($has(['delete account', 'delete my account', 'close my account', 'remove my account'])) {
        return 'Open Settings and use Delete Account. ECHO asks for your current password to confirm. Account deletion moves your documents to Trash for the 30-day recovery period.';
    }

    if ($has(['chat history', 'conversation history', 'previous chat', 'chatbot history'])) {
        return 'The chatbot loads your recent saved conversations when it opens. ECHO stores chat messages in your account’s chat history.';
    }

    if ($has(['how many questions', 'chat request limit', 'chatbot request limit', 'chatbot limit', 'message limit'])) {
        return 'The chatbot allows up to 30 requests per minute per account. ECHO questions about its features are answered locally; general questions use the local Ollama service.';
    }

    if ($has(['where are my files stored', 'where does echo store files', 'is echo cloud based', 'are my documents uploaded to cloud', 'does echo send my files', 'is echo private', 'who can see my documents', 'is my data private', 'data private', 'privacy'])) {
        return 'ECHO stores uploaded files in the server’s configured uploads folder. Document summaries are generated locally. General chatbot replies, including questions about document content, go to the Ollama service configured for this ECHO server; the deployment determines whether that server is on your own computer or another machine.';
    }

    if ($has(['ollama', 'chatbot slow', 'chatbot cpu', 'assistant slow', 'thinking too long', 'why are you slow'])) {
        if ($has(['not available', 'unavailable', 'offline', 'not responding', 'error'])) {
            return 'The chatbot needs the local Ollama service at 127.0.0.1:11434 and the llama3.2:1b model. Start Ollama and confirm the model is installed. ECHO feature answers and document summaries do not use Ollama.';
        }
        return 'Ollama is used only for general chatbot replies; ECHO feature questions are answered locally. Chat requests use one CPU thread by default and a short response limit to reduce CPU use. Document summaries do not call Ollama.';
    }

    if ($has(['which model', 'what model', 'what ai', 'which ai', 'does echo use ai'])) {
        return 'General chatbot replies use the local Ollama llama3.2:1b model. ECHO feature FAQs and document summaries use local PHP code and do not use Ollama.';
    }

    if ($has(['is echo free', 'how much does echo cost', 'echo pricing', 'subscription'])) {
        return 'This ECHO installation does not show pricing or subscription information. Cost depends on how the server and any required local tools are set up.';
    }

    if ($has(['does echo need internet', 'internet connection', 'offline mode', 'work offline'])) {
        return 'ECHO can run locally with XAMPP, MySQL, and local Ollama. Internet access is needed for Google Search and importing files from public web URLs. Other requirements depend on the server setup.';
    }

    if ($has(['my account', 'account', 'register', 'sign up', 'log in', 'login', 'sign in', 'logout', 'log out', 'sign out'])) {
        return 'You can register or sign in from the ECHO login pages. Use Profile for account details and password changes, Settings for theme and notification preferences, and the Logout button to end your session.';
    }

    if ($has(['where is', 'where can i find', 'open page', 'navigation', 'sidebar'])) {
        return 'Use the sidebar to open Dashboard, Documents, Upload Document, Smart Search, Image Resizer, PDF Converter, Microsoft Converter, and File Compressor. Trash, Profile, and Settings are in the top navigation or account area.';
    }

    // Catch broad ECHO help questions locally, without guessing about user data.
    if ($has(['echo', 'this app', 'this website', 'this site']) && ($howTo || $has(['help', 'work', 'working', 'use', 'features', 'mean', 'stand for']))) {
        return 'ECHO is your document workspace. Use the sidebar to upload, view, search, summarize, resize, convert, or compress files. Ask me a specific question such as “How do I restore a file?” or “Which file types can I upload?”';
    }

    return null;
}
