<?php
// Serve a private wear photo ONLY to the user who owns its wear record.
require_once __DIR__ . '/../includes/session.php';
requireLogin();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/photo_storage.php';

$wearId = filter_input(INPUT_GET, 'wear_id', FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]);
if (!$wearId) {
    http_response_code(400);
    exit('Invalid wear record.');
}

$stmt = $pdo->prepare('SELECT photo_filename FROM wear_logs WHERE wear_id = ? AND user_id = ?');
$stmt->execute([$wearId, (int) $_SESSION['user_id']]);
$record = $stmt->fetch(PDO::FETCH_ASSOC);

$filename = $record['photo_filename'] ?? null;
if (!is_string($filename) || !preg_match('/\A[a-f0-9]{32}\.(jpg|png|webp)\z/', $filename, $matches)) {
    http_response_code(404);
    exit('Photo not found.');
}

$filePath = wearPhotoDirectory() . DIRECTORY_SEPARATOR . $filename;
if (!is_file($filePath) || !is_readable($filePath)) {
    http_response_code(404);
    exit('Photo not found.');
}

$mimeTypes = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
$mime = $mimeTypes[$matches[1]];
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($filePath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Disposition: inline; filename="wear-photo.' . $matches[1] . '"');
readfile($filePath);
