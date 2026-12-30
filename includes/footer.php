<?php if (!empty($_SESSION['user_id'])) include __DIR__ . '/../chatbot/chatbot.php'; ?>
<footer class="footer"><img src="assets/echo-mark.svg" alt="" width="24" height="24"><span>ECHO</span><span>·</span><span>AI Digital Memory Companion</span></footer>
<div class="echo-music-dock" id="echo-music-dock" hidden role="region" aria-label="ECHO music controls">
    <span class="echo-music-dock-note" aria-hidden="true">♫</span>
    <div class="echo-music-dock-copy"><strong id="echo-music-dock-title">Music</strong><span id="echo-music-dock-status">Ready</span></div>
    <button type="button" class="echo-music-dock-button" id="echo-music-dock-toggle" aria-label="Pause music" title="Pause or resume">❚❚</button>
    <button type="button" class="echo-music-dock-button echo-music-stop" id="echo-music-dock-stop" aria-label="Stop music and close player" title="Stop music">■</button>
</div>
<script src="js/theme.js"></script><script src="js/main.js"></script>
<?php if (!empty($_SESSION['user_id'])): ?><script src="chatbot/chatbot.js?v=<?= filemtime(__DIR__ . '/../chatbot/chatbot.js') ?>"></script><?php endif; ?>
<script src="js/music-remote.js?v=<?= filemtime(__DIR__ . '/../js/music-remote.js') ?>" defer></script>
