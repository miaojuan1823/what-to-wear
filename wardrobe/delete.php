
<?php
require_once __DIR__ . '/../includes/session.php';
requireLogin();
require_once __DIR__ . '/csrf.php';

require_once __DIR__ . '/../config/database.php';

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

wardrobeRequireValidCsrf();

// Check the clothing ID
$clothing_id = filter_input(
    INPUT_POST,
    'clothing_id',
    FILTER_VALIDATE_INT
);

if (!$clothing_id || $clothing_id <= 0) {
    http_response_code(400);
    exit('Invalid clothing ID.');
}

try {
    // Check that this item belongs to the logged-in user
    $stmt = $pdo->prepare(
        'SELECT image_path
         FROM clothing_items
         WHERE clothing_id = ?
           AND user_id = ?'
    );

    $stmt->execute([
        $clothing_id,
        $_SESSION['user_id']
    ]);

    $item = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$item) {
        http_response_code(404);
        exit('Clothing item not found.');
    }

    // Delete the record belonging to this user
    $stmt = $pdo->prepare(
        'DELETE FROM clothing_items
         WHERE clothing_id = ?
           AND user_id = ?'
    );

    $stmt->execute([
        $clothing_id,
        $_SESSION['user_id']
    ]);

    // Remove the image only if deletion succeeded
    if ($stmt->rowCount() === 1 &&
        !empty($item['image_path'])) {

        $filename = basename($item['image_path']);
        $image_file = __DIR__ . '/../uploads/' . $filename;

        if (is_file($image_file)) {
            unlink($image_file);
        }
    }

    header('Location: index.php?deleted=1');
    exit;

} catch (PDOException $e) {
    error_log($e->getMessage());

    http_response_code(500);
    exit('Unable to delete clothing item.');
}
