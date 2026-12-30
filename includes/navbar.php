<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$currentPage = basename($_SERVER['PHP_SELF']);
$isActive = static fn (string $page): string => $currentPage === $page ? 'active' : '';
?>
<nav class="app-navbar" aria-label="Primary navigation">
    <div class="navbar-inner">
        <a href="dashboard.php" class="navbar-brand" aria-label="ECHO home">
            <img src="assets/echo-mark.svg" alt="" width="38" height="38">
            <span>ECHO<small>YOUR DIGITAL MEMORY</small></span>
        </a>
        <button class="mobile-menu" id="mobileMenu" type="button" aria-label="Toggle workspace menu" aria-controls="sidebar">☰</button>
        <div class="navbar-links">
            <a href="dashboard.php" class="<?= e($isActive('dashboard.php')) ?>">Dashboard</a>
            <a href="documents.php" class="<?= e($isActive('documents.php')) ?>">Documents</a>
            <a href="search.php" class="<?= e($isActive('search.php')) ?>">Smart Search</a>
            <a href="media-player.php" class="<?= e($isActive('media-player.php')) ?>">Media Player</a>
            <a href="photo-intelligence.php" class="<?= e($isActive('photo-intelligence.php')) ?>">Photo Intelligence</a>
        </div>
        <div class="navbar-account">
            <a href="profile.php" class="navbar-profile <?= e($isActive('profile.php')) ?>">Profile</a>
            <form method="post" action="logout.php">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <button type="submit" class="navbar-logout">Sign out</button>
            </form>
        </div>
    </div>
</nav>
