
<?php
require_once __DIR__ . '/../includes/session.php';
requireLogin();

require_once __DIR__ . '/../config/database.php';

function e($value) {
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

// 1. Retrieve clothing belonging to the logged-in user
$stmt = $pdo->prepare(
    'SELECT clothing_id, clothing_name, category,
            color, image_path
     FROM clothing_items
     WHERE user_id = ?
     ORDER BY category ASC, clothing_name ASC'
);

$stmt->execute([$_SESSION['user_id']]);

$clothing_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 2. Form options
$occasion_options = [
    'Casual', 'Formal', 'Work', 'Sports', 'Party'
];

// 3. Initial form values
$errors = [];
$outfit_name = '';
$occasion = '';
$notes = '';
$selected_ids = [];

// CSRF token protects the form against forged submissions.
if (!isset($_SESSION['outfit_create_token'])) {
    $_SESSION['outfit_create_token'] =
        bin2hex(random_bytes(32));
}

// 4. Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submitted_token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submitted_token) ||
        !hash_equals(
            $_SESSION['outfit_create_token'],
            $submitted_token
        )
    ) {
        $errors[] = 'Invalid form session. Please refresh the page.';
    }

    $outfit_name = is_string($_POST['outfit_name'] ?? null)
        ? trim($_POST['outfit_name'])
        : '';

    $occasion = is_string($_POST['occasion'] ?? null)
        ? $_POST['occasion']
        : '';

    $notes = is_string($_POST['notes'] ?? null)
        ? trim($_POST['notes'])
        : '';

    $submitted_items = $_POST['clothing_ids'] ?? [];

    // 5. Validate outfit details
    if ($outfit_name === '' ||
        mb_strlen($outfit_name) > 100) {
        $errors[] = 'Enter an outfit name (max 100 characters).';
    }

    if ($occasion !== '' &&
        !in_array($occasion, $occasion_options, true)) {
        $errors[] = 'Please select a valid occasion.';
    }

    if (mb_strlen($notes) > 1000) {
        $errors[] = 'Notes must be 1000 characters or fewer.';
    }

    // 6. Validate selected clothing IDs
    if (!is_array($submitted_items)) {
        $errors[] = 'Invalid clothing selection.';
    } elseif (count($submitted_items) > 20) {
        $errors[] = 'Select no more than 20 clothing items.';
    } else {
        foreach ($submitted_items as $id) {

            $valid_id = filter_var(
                $id,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if ($valid_id === false) {
                $errors[] = 'Invalid clothing selection.';
                break;
            }

            $selected_ids[] = $valid_id;
        }

        // Prevent duplicate clothing IDs
        $selected_ids = array_values(
            array_unique($selected_ids)
        );
    }

    if (empty($selected_ids)) {
        $errors[] = 'Select at least one clothing item.';
    }

    // 7. Save outfit if validation passes
    if (empty($errors)) {

        try {
            $pdo->beginTransaction();

            // Verify all selected clothing belongs to this user.
            $placeholders = implode(
                ',',
                array_fill(0, count($selected_ids), '?')
            );

            $check_sql =
                "SELECT clothing_id
                 FROM clothing_items
                 WHERE user_id = ?
                   AND clothing_id IN ($placeholders)";

            $check_stmt = $pdo->prepare($check_sql);

            $check_stmt->execute(
                array_merge(
                    [$_SESSION['user_id']],
                    $selected_ids
                )
            );

            $owned_ids = $check_stmt->fetchAll(
                PDO::FETCH_COLUMN
            );

            if (count($owned_ids) !== count($selected_ids)) {

                $pdo->rollBack();

                $errors[] =
                    'Some selected clothing items are unavailable. '
                    . 'Please update your selection.';

            } else {

                // 8. Insert into outfits table
                $outfit_stmt = $pdo->prepare(
                    'INSERT INTO outfits
                     (user_id, outfit_name, occasion, notes)
                     VALUES (?, ?, ?, ?)'
                );

                $outfit_stmt->execute([
                    $_SESSION['user_id'],
                    $outfit_name,
                    $occasion !== '' ? $occasion : null,
                    $notes !== '' ? $notes : null
                ]);

                // Get newly created outfit ID
                $outfit_id = (int) $pdo->lastInsertId();

                // 9. Link clothing in outfit_items table
                $item_stmt = $pdo->prepare(
                    'INSERT INTO outfit_items
                     (outfit_id, clothing_id)
                     VALUES (?, ?)'
                );

                foreach ($selected_ids as $clothing_id) {
                    $item_stmt->execute([
                        $outfit_id,
                        $clothing_id
                    ]);
                }

                // Both tables must save successfully.
                $pdo->commit();

                // Go to my outfits after saving
                header('Location: index.php?created=1');
                exit;
            }

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($e->getMessage());

            $errors[] =
                'Unable to save outfit. Please try again.';
        }
    }
}

$created = isset($_GET['created']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Create Outfit | What to Wear?</title>

    <link rel="stylesheet"
          href="../assets/css/style.css">
</head>

<body>
<?php $siteNavActive = 'outfits'; require __DIR__ . '/../includes/site_nav.php'; ?>

<div class="outfit-create-container" id="main-content">

    <div class="outfit-create-header">

        <a href="../dashboard.php" class="back-link">
            ← Back to Dashboard
        </a>

        <h1>Create New Outfit</h1>

        <p>
            Mix and match pieces from your digital wardrobe.
        </p>

    </div>

    <?php if ($created): ?>
        <div class="success-box">
            Outfit saved successfully!
            You can create another outfit.
        </div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="error-box">
            <?php foreach ($errors as $error): ?>
                <p><?= e($error) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (empty($clothing_items)): ?>

        <div class="empty-wardrobe">

            <h2>Your wardrobe is empty</h2>

            <p>
                Add some clothing items before
                creating your first outfit.
            </p>

            <a href="../wardrobe/add.php"
               class="add-clothing-btn">
                + Add Clothing
            </a>

        </div>

    <?php else: ?>

        <form
            method="POST"
            action=""
            class="outfit-create-form"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(
                    $_SESSION['outfit_create_token']
                ) ?>"
            >

            <!-- Outfit Information -->
            <section class="outfit-form-section">

                <h2>Outfit Details</h2>

                <div class="form-group">

                    <label for="outfit_name">
                        Outfit Name *
                    </label>

                    <input
                        type="text"
                        id="outfit_name"
                        name="outfit_name"
                        placeholder="e.g. Casual College Outfit"
                        maxlength="100"
                        value="<?= e($outfit_name) ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label for="occasion">
                        Occasion
                    </label>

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
                                <?= $occasion === $option
                                    ? 'selected' : '' ?>
                            >
                                <?= e($option) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="form-group">

                    <label for="notes">
                        Additional Notes
                    </label>

                    <textarea
                        id="notes"
                        name="notes"
                        rows="3"
                        maxlength="1000"
                        placeholder="e.g. Comfortable outfit for college..."
                    ><?= e($notes) ?></textarea>

                </div>

            </section>

            <!-- Select Clothing -->
            <section class="outfit-form-section">

                <div class="outfit-section-heading">

                    <div>
                        <h2>Select Clothing Items</h2>
                        <p>
                            Click on the pieces you want
                            to include in this outfit.
                        </p>
                    </div>

                    <a href="../wardrobe/index.php"
                       class="outfit-wardrobe-link">
                        View My Wardrobe
                    </a>

                </div>

                <div class="outfit-clothing-grid">

                    <?php foreach ($clothing_items as $item): ?>

                        <?php
                            $id = (int) $item['clothing_id'];
                        ?>

                        <label class="outfit-choice">

                            <input
                                type="checkbox"
                                class="outfit-choice-input"
                                name="clothing_ids[]"
                                value="<?= $id ?>"
                                <?= in_array(
                                    $id,
                                    $selected_ids,
                                    true
                                ) ? 'checked' : '' ?>
                            >

                            <div class="outfit-choice-visual">

                                <?php if (!empty($item['image_path'])): ?>

                                    <img
                                        src="../<?= e(
                                            $item['image_path']
                                        ) ?>"
                                        alt="<?= e(
                                            $item['clothing_name']
                                        ) ?>"
                                        loading="lazy"
                                    >

                                <?php else: ?>

                                    <div class="outfit-no-image">
                                        No Image
                                    </div>

                                <?php endif; ?>

                                <div class="outfit-choice-info">

                                    <h3>
                                        <?= e(
                                            $item['clothing_name']
                                        ) ?>
                                    </h3>

                                    <p>
                                        <?= e($item['category']) ?>
                                    </p>

                                    <?php if (!empty($item['color'])): ?>

                                        <span>
                                            <?= e($item['color']) ?>
                                        </span>

                                    <?php endif; ?>

                                </div>

                            </div>

                        </label>

                    <?php endforeach; ?>

                </div>

            </section>

            <!-- Save -->
            <div class="outfit-submit-section">

                <button type="submit"
                        class="save-outfit-btn">
                    Save Outfit
                </button>

            </div>

        </form>

    <?php endif; ?>

</div>

</body>
</html>
