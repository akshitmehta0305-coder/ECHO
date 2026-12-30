<aside class="sidebar" id="sidebar">
    <div class="sidebar-inner">

        <div class="sidebar-label">WORKSPACE</div>

        <a class="<?= basename($_SERVER['PHP_SELF']) === 'dashboard.php' ? 'active' : '' ?>"
           href="dashboard.php">
            ▦ <span>Dashboard</span>
        </a>

        <a class="<?= basename($_SERVER['PHP_SELF']) === 'documents.php' ? 'active' : '' ?>"
           href="documents.php">
            ▤ <span>Documents</span>
        </a>

        <a class="<?= basename($_SERVER['PHP_SELF']) === 'trash.php' ? 'active' : '' ?>"
           href="trash.php">
            <span aria-hidden="true">🗑️</span> <span>Trash</span>
        </a>

        <a class="<?= basename($_SERVER['PHP_SELF']) === 'camera.php' ? 'active' : '' ?>"
           href="camera.php">
            📷 <span>Camera</span>
        </a>

        <a class="<?= basename($_SERVER['PHP_SELF']) === 'camera-gallery.php' ? 'active' : '' ?>"
           href="camera-gallery.php">
            ▧ <span>Camera Gallery</span>
        </a>

        <a class="<?= basename($_SERVER['PHP_SELF']) === 'photo-intelligence.php' ? 'active' : '' ?>"
           href="photo-intelligence.php">
            ✦ <span>Photo Intelligence</span>
        </a>

        <a class="<?= basename($_SERVER['PHP_SELF']) === 'media-player.php' ? 'active' : '' ?>"
           href="media-player.php">
            ▶ <span>Media Player</span>
        </a>

        <a class="<?= basename($_SERVER['PHP_SELF']) === 'music.php' ? 'active' : '' ?>"
           href="music.php">
            ♫ <span>Music</span>
        </a>

        <a class="<?= basename($_SERVER['PHP_SELF']) === 'railway-services.php' ? 'active' : '' ?>"
           href="railway-services.php">
            🚆 <span>Railway Services</span>
        </a>

        <a class="<?= basename($_SERVER['PHP_SELF']) === 'upload.php' ? 'active' : '' ?>"
           href="upload.php">
            ＋ <span>Upload Document</span>
        </a>

        <a class="<?= basename($_SERVER['PHP_SELF']) === 'search.php' ? 'active' : '' ?>"
           href="search.php">
            ⌕ <span>Smart Search</span>
        </a>

        <a class="<?= basename($_SERVER['PHP_SELF']) === 'image-resizer.php' ? 'active' : '' ?>"
           href="image-resizer.php">
            ▧ <span>Image Resizer</span>
        </a>

        <a class="<?= basename($_SERVER['PHP_SELF']) === 'frame-fixer.php' ? 'active' : '' ?>"
           href="frame-fixer.php">
            ▧ <span>Frame Fixer</span>
        </a>

        <a class="<?= basename($_SERVER['PHP_SELF']) === 'pdf-converter.php' ? 'active' : '' ?>" href="pdf-converter.php">▧ <span>PDF Converter</span></a>
        <a class="<?= basename($_SERVER['PHP_SELF']) === 'microsoft-file-converter.php' ? 'active' : '' ?>" href="microsoft-file-converter.php">▤ <span>Microsoft Converter</span></a>
        <a class="<?= basename($_SERVER['PHP_SELF']) === 'file-compressor.php' ? 'active' : '' ?>" href="file-compressor.php">⇩ <span>File Compressor</span></a>

        <div class="sidebar-label">ACCOUNT</div>

        <a class="<?= basename($_SERVER['PHP_SELF']) === 'profile.php' ? 'active' : '' ?>"
           href="profile.php">
            ◉ <span>Profile</span>
        </a>

        <a class="<?= basename($_SERVER['PHP_SELF']) === 'settings.php' ? 'active' : '' ?>"
           href="settings.php">
            ⚙ <span>Settings</span>
        </a>

        <form method="post" action="logout.php" style="margin:0;">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <button type="submit" style="width:100%;padding:10px 14px;border:0;background:transparent;color:inherit;text-align:left;font:inherit;cursor:pointer;">
                ↪ <span>Logout</span>
            </button>
        </form>

    </div>
</aside>
