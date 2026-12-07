
<?php
require_once __DIR__ . '/../includes/session.php';
requireLogin();
require_once __DIR__ . '/csrf.php';

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/tag_helpers.php';

$errors = [];
$success = false;
$selectedColors = [];
$selectedOccasions = [];

$categories = [
    'Tops', 'Bottoms', 'Dresses',
    'Outerwear', 'Shoes', 'Accessories'
];

$weather_options = [
    'Hot', 'Mild', 'Cold', 'All Weather'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    wardrobeRequireValidCsrf();

    // Get submitted clothing details
    $clothing_name = trim($_POST['clothing_name'] ?? '');
    $category = $_POST['category'] ?? '';
    $selectedColors = wardrobeCollectColours(
        $_POST['colors'] ?? [], $_POST['custom_colors'] ?? '', $errors
    );
    $selectedOccasions = wardrobeCollectOccasions(
        $_POST['occasions'] ?? [], $errors
    );
    $color = implode(',', $selectedColors);
    $weather = $_POST['weather_suitability'] ?? '';
    $occasion = implode(',', $selectedOccasions);
    $notes = trim($_POST['notes'] ?? '');

    // 1. Validate form fields
    if ($clothing_name === '' ||
        mb_strlen($clothing_name) > 100) {
        $errors[] = 'Enter a clothing name (max 100 characters).';
    }

    if (!in_array($category, $categories, true)) {
        $errors[] = 'Please select a valid category.';
    }

    if ($weather !== '' &&
        !in_array($weather, $weather_options, true)) {
        $errors[] = 'Invalid weather suitability.';
    }

    // 2. Validate the uploaded image
    $image = $_FILES['image'] ?? null;
    $image_path = null;
    $temporary_image = null;
    $extension = null;

    if ($image &&
        $image['error'] !== UPLOAD_ERR_NO_FILE) {

        if ($image['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Image upload failed.';
        } elseif ($image['size'] > 5 * 1024 * 1024) {
            $errors[] = 'Image must be 5 MB or smaller.';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($image['tmp_name']);

            $allowed_types = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($allowed_types[$mime]) ||
                !getimagesize($image['tmp_name'])) {
                $errors[] = 'Upload a valid JPG, PNG or WebP image.';
            } else {
                $extension = $allowed_types[$mime];
                $temporary_image = $image['tmp_name'];
            }
        }
    }

    // 3. Save image and database record
    if (empty($errors)) {

        $saved_file = null;

        try {
            if ($temporary_image !== null) {

                $upload_dir = __DIR__ . '/../uploads/';

                if (!is_dir($upload_dir)) {
                    throw new RuntimeException(
                        'Upload directory does not exist.'
                    );
                }

                $filename = bin2hex(random_bytes(16))
                          . '.' . $extension;

                $saved_file = $upload_dir . $filename;

                if (!move_uploaded_file(
                    $temporary_image,
                    $saved_file
                )) {
                    throw new RuntimeException(
                        'Unable to save uploaded image.'
                    );
                }

                $image_path = 'uploads/' . $filename;
            }

            $stmt = $pdo->prepare(
                'INSERT INTO clothing_items
                 (user_id, clothing_name, category,
                  color, weather_suitability,
                  occasion, image_path, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );

            $stmt->execute([
                $_SESSION['user_id'],
                $clothing_name,
                $category,
                $color !== '' ? $color : null,
                $weather !== '' ? $weather : null,
                $occasion !== '' ? $occasion : null,
                $image_path,
                $notes !== '' ? $notes : null
            ]);

            // Redirect to My Wardrobe after saving
            header('Location: index.php?success=1');
            exit;

        } catch (Throwable $e) {

            // Remove uploaded file if database saving failed
            if ($saved_file !== null &&
                is_file($saved_file)) {
                unlink($saved_file);
            }

            error_log($e->getMessage());
            $errors[] = 'Unable to save clothing item. Please try again.';
        }
    }
}

$success = isset($_GET['success']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Add Clothing | What to Wear?</title>

    <link rel="stylesheet"
          href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/wardrobe_tags.css">
</head>

<body>
<?php $siteNavActive = 'wardrobe'; require __DIR__ . '/../includes/site_nav.php'; ?>

<div class="wardrobe-container" id="main-content">

    <div class="wardrobe-form-card">

        <h1>Add Clothing Item</h1>

        <p>
            Add a new piece to your digital wardrobe.
        </p>

        <?php if ($success): ?>
            <div class="success-box">
                Clothing item added successfully!
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="error-box">
                <?php foreach ($errors as $error): ?>
                    <p>
                        <?= htmlspecialchars(
                            $error,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>
                    </p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>


        <form class="clothing-form"
              method="POST"
              enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(wardrobeCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">

            <!-- Clothing Name -->
            <div class="form-group">
                <label for="clothing_name">
                    Clothing Name
                </label>

                <input
                    type="text"
                    id="clothing_name"
                    name="clothing_name"
                    placeholder="e.g. White Oversized Shirt"
                    required
                >
            </div>

            <!-- Row 1: Category and Colour -->
            <div class="form-row">

                <div class="form-group">
                    <label for="category">
                        Category
                    </label>

                    <select
                        id="category"
                        name="category"
                        required
                    >
                        <option value="">
                            Select Category
                        </option>
                        <option value="Tops">Tops</option>
                        <option value="Bottoms">Bottoms</option>
                        <option value="Dresses">Dresses</option>
                        <option value="Outerwear">Outerwear</option>
                        <option value="Shoes">Shoes</option>
                        <option value="Accessories">Accessories</option>
                    </select>
                </div>

                <fieldset class="form-group wardrobe-tag-group">
                    <legend>Colour (select all that apply)</legend>

                    <!-- Tags appear here after the user selects an option. -->
                    <div class="wardrobe-tag-selected" aria-live="polite"></div>

                    <details class="wardrobe-tag-picker" data-placeholder="Select colours">
                        <summary class="wardrobe-tag-summary">
                            <span class="wardrobe-tag-summary-text">Select colours</span>
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"
                                 fill="none" stroke="currentColor" stroke-width="2"
                                 stroke-linecap="round" stroke-linejoin="round">
                                <path d="m6 9 6 6 6-6" />
                            </svg>
                        </summary>

                        <div class="wardrobe-tag-dropdown">
                            <label class="wardrobe-tag-search-label">
                                <span class="wardrobe-visually-hidden">Search colours...</span>
                                <input type="search" class="wardrobe-tag-search"
                                       autocomplete="off" placeholder="Search colours..."
                                       aria-label="Search colours...">
                            </label>

                            <div class="wardrobe-tag-options">
                                <?php foreach (wardrobeColourOptions() as $choice): ?>
                                    <label class="wardrobe-tag-choice">
                                        <input type="checkbox" name="colors[]"
                                               value="<?= wardrobeTagEsc($choice) ?>"
                                               <?= wardrobeHasTag($selectedColors, $choice) ? 'checked' : '' ?>>
                                        <span class="wardrobe-tag-option-name"><?= wardrobeTagEsc($choice) ?></span>
                                        <span class="wardrobe-tag-option-check" aria-hidden="true">✓</span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <p class="wardrobe-tag-no-results" hidden>No matching colours found.</p>
                        </div>
                    </details>

                    <label class="wardrobe-custom-label" for="custom_colors">Other shades (optional)</label>
                    <input class="wardrobe-custom-colour" type="text"
                           id="custom_colors" name="custom_colors" maxlength="150"
                           placeholder="e.g. Light Blue, Tan"
                           value="<?= wardrobeTagEsc(wardrobeCustomColours($selectedColors)) ?>">

                    <p class="wardrobe-tag-hint">Choose several colours. You can also enter custom shades below.</p>
                </fieldset>

            </div>

            <!-- Row 2: Weather and Occasion -->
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
                        <option value="Hot">Hot</option>
                        <option value="Mild">Mild</option>
                        <option value="Cold">Cold</option>
                        <option value="All Weather">
                            All Weather
                        </option>
                    </select>
                </div>

                <fieldset class="form-group wardrobe-tag-group">
                    <legend>Occasion (select all that apply)</legend>

                    <!-- Tags appear here after the user selects an option. -->
                    <div class="wardrobe-tag-selected" aria-live="polite"></div>

                    <details class="wardrobe-tag-picker" data-placeholder="Select occasions">
                        <summary class="wardrobe-tag-summary">
                            <span class="wardrobe-tag-summary-text">Select occasions</span>
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"
                                 fill="none" stroke="currentColor" stroke-width="2"
                                 stroke-linecap="round" stroke-linejoin="round">
                                <path d="m6 9 6 6 6-6" />
                            </svg>
                        </summary>

                        <div class="wardrobe-tag-dropdown">
                            <label class="wardrobe-tag-search-label">
                                <span class="wardrobe-visually-hidden">Search occasions...</span>
                                <input type="search" class="wardrobe-tag-search"
                                       autocomplete="off" placeholder="Search occasions..."
                                       aria-label="Search occasions...">
                            </label>

                            <div class="wardrobe-tag-options">
                                <?php foreach (wardrobeOccasionOptions() as $choice): ?>
                                    <label class="wardrobe-tag-choice">
                                        <input type="checkbox" name="occasions[]"
                                               value="<?= wardrobeTagEsc($choice) ?>"
                                               <?= wardrobeHasTag($selectedOccasions, $choice) ? 'checked' : '' ?>>
                                        <span class="wardrobe-tag-option-name"><?= wardrobeTagEsc($choice) ?></span>
                                        <span class="wardrobe-tag-option-check" aria-hidden="true">✓</span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <p class="wardrobe-tag-no-results" hidden>No matching occasions found.</p>
                        </div>
                    </details>

                    <p class="wardrobe-tag-hint">Choose every occasion suitable for this garment.</p>
                </fieldset>

            </div>

            <!-- Clothing Image -->
            <div class="form-group">
                <label for="image">
                    Clothing Image
                </label>

                <input
                    type="file"
                    id="image"
                    name="image"
                    accept="image/jpeg,image/png,image/webp"
                >
            </div>

            <!-- Additional Notes -->
            <div class="form-group">
                <label for="notes">
                    Additional Notes
                </label>

                <textarea
                    id="notes"
                    name="notes"
                    rows="4"
                    placeholder="Any additional details..."
                ></textarea>
            </div>

            <!-- Submit Button -->
            <button type="submit">
                Add to Wardrobe
            </button>

        </form>

        <!-- Back to Dashboard -->
        <a href="../dashboard.php"
           class="back-link">
            ← Back to Dashboard
        </a>

    </div>

</div>

<script src="../assets/js/wardrobe_tags.js" defer></script>
</body>
</html>

