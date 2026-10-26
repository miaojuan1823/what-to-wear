
<?php
require_once __DIR__ . '/../includes/session.php';
requireLogin();

require_once __DIR__ . '/../config/database.php';

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

// Validate CSRF token
$submitted_token = $_POST['csrf_token'] ?? '';

if (
    !isset($_SESSION['outfit_action_token']) ||
    !is_string($submitted_token) ||
    !hash_equals(
        $_SESSION['outfit_action_token'],
        $submitted_token
    )
) {
    http_response_code(403);
    exit('Invalid form session.');
}

// Validate outfit ID
$outfit_id = filter_input(
    INPUT_POST,
    'outfit_id',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($outfit_id === false || $outfit_id === null) {
    http_response_code(400);
    exit('Invalid outfit ID.');
}

try {
    // Delete only an outfit owned by this user
    $stmt = $pdo->prepare(
        'DELETE FROM outfits
         WHERE outfit_id = ?
           AND user_id = ?'
    );

    $stmt->execute([
        $outfit_id,
        $_SESSION['user_id']
    ]);

    if ($stmt->rowCount() !== 1) {
        http_response_code(404);
        exit('Outfit not found.');
    }

    // Redirect back to My Outfits
    header('Location: index.php?deleted=1');
    exit;

} catch (PDOException $e) {

    error_log($e->getMessage());

    http_response_code(500);
    exit('Unable to delete outfit.');
}
