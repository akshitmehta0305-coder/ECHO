<?php
if (empty($_SESSION['user_id'])) return;
if (defined('ECHO_CHATBOT_MARKUP_RENDERED')) return;
define('ECHO_CHATBOT_MARKUP_RENDERED', true);
?>
<script>window.ECHO_CSRF = window.ECHO_CSRF || <?= json_encode(csrf_token()) ?>;</script>
<div class="chatbot" id="echoChatbot"><button class="chat-fab" id="chatOpen" type="button" aria-label="Open ECHO AI Assistant">🤖</button>
<div class="chat-window" id="chatWindow" aria-hidden="true"><div class="chat-head"><div><b>ECHO AI Assistant</b><small>Document and ECHO help</small></div><button id="chatClose" type="button">×</button></div>
<div class="chat-messages" id="chatMessages"><div class="chat-msg bot">Hi! I’m ECHO. Ask me about your documents, uploads, search, summaries, or settings.</div></div>
<div class="chat-suggestions"><button type="button">What can ECHO do?</button><button type="button">How do I generate a summary?</button><button type="button">Which files can I upload?</button><button type="button">How do I restore a file?</button></div>
<form class="chat-form" id="chatForm"><input id="chatInput" autocomplete="off" placeholder="Ask ECHO…" required><button type="submit">↑</button></form></div></div>
