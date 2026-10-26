
<?php
require_once __DIR__ . '/../includes/session.php';
requireLogin();

require_once __DIR__ . '/../config/database.php';

// 1. Validate clothing ID from URL
$clothing_id = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$clothing_id || $clothing_id <= 0) {
    http_response_code(400);
    exit('Invalid clothing ID.');
}

// 2. Retrieve only clothing owned by this user
$stmt = $pdo->prepare(
    'SELECT *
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

$errors = [];

$categories = [
    'Tops', 'Bottoms', 'Dresses',
    'Outerwear', 'Shoes', 'Accessories'
];

$weather_options = [
    'Hot', 'Mild', 'Cold', 'All Weather'
];

$occasion_options = [
    'Casual', 'Formal', 'Work', 'Sports', 'Party'
];

// 3. Process submitted changes
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $clothing_name = trim($_POST['clothing_name'] ?? '');
    $category = $_POST['category'] ?? '';
    $color = trim($_POST['color'] ?? '');
    $weather = $_POST['weather_suitability'] ?? '';
    $occasion = $_POST['occasion'] ?? '';
    $notes = trim($_POST['notes'] ?? '');

    // Validate submitted fields
    if ($clothing_name === '' ||
        mb_strlen($clothing_name) > 100) {
        $errors[] = 'Enter a clothing name (max 100 characters).';
    }

    if (!in_array($category, $categories, true)) {
        $errors[] = 'Please select a valid category.';
    }

    if (mb_strlen($color) > 50) {
        $errors[] = 'Colour must be 50 characters or fewer.';
    }

    if ($weather !== '' &&
        !in_array($weather, $weather_options, true)) {
        $errors[] = 'Invalid weather suitability.';
    }

    if ($occasion !== '' &&
        !in_array($occasion, $occasion_options, true)) {
        $errors[] = 'Invalid occasion.';
    }

    // Keep submitted values visible if validation fails
    $item['clothing_name'] = $clothing_name;
    $item['category'] = $category;
    $item['color'] = $color;
    $item['weather_suitability'] = $weather;
    $item['occasion'] = $occasion;
    $item['notes'] = $notes;

    // 4. Optional replacement image
    $new_image = $_FILES['image'] ?? null;
    $new_image_path = null;
    $saved_file = null;
    $extension = null;

    if ($new_image &&
        $new_image['error'] !== UPLOAD_ERR_NO_FILE) {

        if ($new_image['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Image upload failed.';
        } elseif ($new_image['size'] > 5 * 1024 * 1024) {
            $errors[] = 'Image must be 5 MB or smaller.';
        } else {

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($new_image['tmp_name']);

            $allowed_types = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($allowed_types[$mime]) ||
                getimagesize($new_image['tmp_name']) === false) {
                $errors[] = 'Upload a valid JPG, PNG or WebP image.';
            } else {
                $extension = $allowed_types[$mime];
            }
        }
    }

    // 5. Update MySQL
    if (empty($errors)) {

        try {
            $image_path = $item['image_path'];

            if ($extension !== null) {

                $upload_dir = __DIR__ . '/../uploads/';

                $filename = bin2hex(random_bytes(16))
                          . '.' . $extension;

                $saved_file = $upload_dir . $filename;

                if (!move_uploaded_file(
                    $new_image['tmp_name'],
                    $saved_file
                )) {
                    throw new RuntimeException(
                        'Unable to save new image.'
                    );
                }

                $new_image_path = 'uploads/' . $filename;
                $image_path = $new_image_path;
            }

            $stmt = $pdo->prepare(
                'UPDATE clothing_items
                 SET clothing_name = ?,
                     category = ?,
                     color = ?,
                     weather_suitability = ?,
                     occasion = ?,
                     image_path = ?,
                     notes = ?
                 WHERE clothing_id = ?
                   AND user_id = ?'
            );

            $stmt->execute([
                $clothing_name,
                $category,
                $color !== '' ? $color : null,
                $weather !== '' ? $weather : null,
                $occasion !== '' ? $occasion : null,
                $image_path,
                $notes !== '' ? $notes : null,
                $clothing_id,
                $_SESSION['user_id']
            ]);

            // Delete old image after successful update
            if ($new_image_path !== null &&
                !empty($item['image_path'])) {

                $old_filename = basename($item['image_path']);
                $old_file = __DIR__ . '/../uploads/' . $old_filename;

                if (is_file($old_file)) {
                    unlink($old_file);
                }
            }

            header('Location: index.php?updated=1');
            exit;

        } catch (Throwable $e) {

            if ($saved_file !== null &&
                is_file($saved_file)) {
                unlink($saved_file);
            }

            error_log($e->getMessage());
            $errors[] = 'Unable to update clothing item.';
        }
    }
}

// Escape output safely
function e($value) {
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Edit Clothing | What to Wear?</title>

    <link rel="stylesheet"
          href="../assets/css/style.css">
</head>

<body>

<div class="wardrobe-container">

    <div class="wardrobe-form-card">

        <h1>Edit Clothing Item</h1>

        <p>
            Update the details of your clothing item.
        </p>

        <?php if (!empty($errors)): ?>
            <div class="error-box">
                <?php foreach ($errors as $error): ?>
                    <p><?= e($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form
            class="clothing-form"
            method="POST"
            enctype="multipart/form-data"
        >

            <!-- Clothing Name -->
            <div class="form-group">
                <label for="clothing_name">
                    Clothing Name
                </label>

                <input
                    type="text"
                    id="clothing_name"
                    name="clothing_name"
                    maxlength="100"
                    value="<?= e($item['clothing_name']) ?>"
                    required
                >
            </div>

            <!-- Category and Colour -->
            <div class="form-row">

                <div class="form-group">
                    <label for="category">Category</label>

                    <select
                        id="category"
                        name="category"
                        required
                    >
                        <?php foreach ($categories as $option): ?>
                            <option
                                value="<?= e($option) ?>"
                                <?= $item['category'] === $option
                                    ? 'selected' : '' ?>
                            >
                                <?= e($option) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="color">Colour</label>

                    <input
                        type="text"
                        id="color"
                        name="color"
                        maxlength="50"
                        value="<?= e($item['color']) ?>"
                    >
                </div>

            </div>

            <!-- Weather and Occasion -->
            <div class="form-row">

                <div class="form-group">
                    <label for="weather_suitability">
                        Weather Suitability
                    </label>

                    <select
                        id="weather_suitability"
                        name="weather_suitability"
                    >
                        <option value="">
                            Select Weather
                        </option>

                        <?php foreach ($weather_options as $option): ?>
                            <option
                                value="<?= e($option) ?>"
                                <?= $item['weather_suitability'] === $option
                                    ? 'selected' : '' ?>
                            >
                                <?= e($option) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="occasion">Occasion</label>

                    <select
                        id="occasion"
                        name="occasion"
                    >
                        <option value="">
                            Select Occasion
                        </option>

                        <?php foreach ($occasion_options as $option): ?>
                            <option
                                value="<?= e($option) ?>"
                                <?= $item['occasion'] === $option
                                    ? 'selected' : '' ?>
                            >
                                <?= e($option) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

            </div>

            <!-- Current Image -->
            <?php if (!empty($item['image_path'])): ?>
                <div class="form-group">
                    <label>Current Clothing Image</label>

                    <img
                        class="current-clothing-image"
                        src="../<?= e($item['image_path']) ?>"
                        alt="Current clothing image"
                    >
                </div>
            <?php endif; ?>

            <!-- Optional New Image -->
            <div class="form-group">
                <label for="image">
                    Replace Clothing Image (Optional)
                </label>

                <input
                    type="file"
                    id="image"
                    name="image"
                    accept="image/jpeg,image/png,image/webp"
                >
            </div>

            <!-- Notes -->
            <div class="form-group">
                <label for="notes">
                    Additional Notes
                </label>

                <textarea
                    id="notes"
                    name="notes"
                    rows="4"
                ><?= e($item['notes']) ?></textarea>
            </div>

            <button type="submit">
                Save Changes
            </button>

        </form>

        <a href="index.php" class="back-link">
            ← Back to My Wardrobe
        </a>

    </div>

</div>

</body>
</html>
