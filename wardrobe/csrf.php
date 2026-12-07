<?php
// Wardrobe-only CSRF protection. Load after includes/session.php and requireLogin().
if (empty($_SESSION['wardrobe_csrf_token']) || !is_string($_SESSION['wardrobe_csrf_token'])) {
    $_SESSION['wardrobe_csrf_token'] = bin2hex(random_bytes(32));
}

function wardrobeCsrfToken(): string
{
    return $_SESSION['wardrobe_csrf_token'];
}

function wardrobeRequireValidCsrf(): void
{
    $submitted = $_POST['csrf_token'] ?? null;
    if (!is_string($submitted) ||
        !hash_equals($_SESSION['wardrobe_csrf_token'], $submitted)) {
        http_response_code(403);
        exit('Invalid or expired form submission. Refresh the page and try again.');
    }
}
