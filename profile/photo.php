<?php
require_once __DIR__ . '/../includes/session.php';
requireLogin();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/storage.php';

// The URL has no user_id parameter. Only the signed-in account's image is served.
try {
    $stmt = $pdo->prepare('SELECT profile_photo_filename FROM users WHERE user_id = ? LIMIT 1');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $filename = $stmt->fetchColumn();
} catch (PDOException $e) {
    error_log('Profile photo lookup failed: ' . $e->getMessage());
    http_response_code(404);
    exit;
}

if (!validProfilePhotoFilename($filename)) {
    http_response_code(404);
    exit;
}

$path = profilePhotoDirectory() . DIRECTORY_SEPARATOR . $filename;
if (!is_file($path) || !is_readable($path)) {
    http_response_code(404);
    exit;
}

$extension = pathinfo($filename, PATHINFO_EXTENSION);
$contentTypes = [
    'jpg' => 'image/jpeg',
    'png' => 'image/png',
    'webp' => 'image/webp',
];

header('Content-Type: ' . $contentTypes[$extension]);
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Resource-Policy: same-origin');
readfile($path);
