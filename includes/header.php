<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$pageTitle = $pageTitle ?? 'ECHO';
?><!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="description" content="ECHO AI Digital Memory Companion">
<title><?= e($pageTitle) ?> · ECHO</title>
<link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/../css/style.css') ?>"><link rel="stylesheet" href="css/dashboard.css"><link rel="stylesheet" href="css/documents.css?v=<?= filemtime(__DIR__ . '/../css/documents.css') ?>"><link rel="stylesheet" href="css/responsive.css">
<?php if ($pageTitle === 'Music'): ?><link rel="stylesheet" href="css/music.css?v=<?= filemtime(__DIR__ . '/../css/music.css') ?>"><?php endif; ?>
<?php if ($pageTitle === 'Photo Intelligence'): ?><link rel="stylesheet" href="css/photo-intelligence.css?v=<?= filemtime(__DIR__ . '/../css/photo-intelligence.css') ?>"><?php endif; ?>
<?php if ($pageTitle === 'Railway Services'): ?><link rel="stylesheet" href="css/railway-services.css?v=<?= filemtime(__DIR__ . '/../css/railway-services.css') ?>"><?php endif; ?>
<link rel="stylesheet" href="chatbot/chatbot.css?v=<?= filemtime(__DIR__ . '/../chatbot/chatbot.css') ?>">
<link rel="icon" type="image/svg+xml" href="assets/echo-mark.svg">
<link rel="stylesheet" href="css/echo-refresh.css?v=<?= filemtime(__DIR__ . '/../css/echo-refresh.css') ?>">
<link rel="stylesheet" href="css/music-remote.css?v=<?= filemtime(__DIR__ . '/../css/music-remote.css') ?>">
</head><body class="<?= !empty($_SESSION['user_id']) ? 'app-body' : '' ?>">
