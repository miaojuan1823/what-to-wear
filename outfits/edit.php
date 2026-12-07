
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

// 1. Identify the outfit being edited
$outfit_id = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if (!$outfit_id) {
    http_response_code(400);
    exit('Invalid outfit ID.');
}

// 2. Retrieve the user's existing outfit
$stmt = $pdo->prepare(
    'SELECT outfit_id, outfit_name, occasion, notes
     FROM outfits
     WHERE outfit_id = ?
       AND user_id = ?'
);

$stmt->execute([
    $outfit_id,
    $_SESSION['user_id']
]);

$outfit = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$outfit) {
    http_response_code(404);
    exit('Outfit not found.');
}

// 3. Retrieve available clothing
$stmt = $pdo->prepare(
    'SELECT clothing_id, clothing_name,
            category, color, image_path
     FROM clothing_items
     WHERE user_id = ?
     ORDER BY category ASC, clothing_name ASC'
);

$stmt->execute([$_SESSION['user_id']]);

$clothing_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 4. Retrieve clothing currently in this outfit
$stmt = $pdo->prepare(
    'SELECT oi.clothing_id
     FROM outfit_items oi
     INNER JOIN clothing_items c
         ON oi.clothing_id = c.clothing_id
     WHERE oi.outfit_id = ?
       AND c.user_id = ?'
);

$stmt->execute([
    $outfit_id,
    $_SESSION['user_id']
]);

$selected_ids = array_map(
    'intval',
    $stmt->fetchAll(PDO::FETCH_COLUMN)
);

// 5. Pre-fill outfit details
$outfit_name = $outfit['outfit_name'];
$occasion = $outfit['occasion'] ?? '';
$notes = $outfit['notes'] ?? '';

$occasion_options = [
    'Casual', 'Formal', 'Work', 'Sports', 'Party'
];

$errors = [];

// Use the shared outfit action token
if (!isset($_SESSION['outfit_action_token'])) {
    $_SESSION['outfit_action_token'] =
        bin2hex(random_bytes(32));
}

// 6. Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submitted_token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submitted_token) ||
        !hash_equals(
            $_SESSION['outfit_action_token'],
            $submitted_token
        )
    ) {
        $errors[] =
            'Invalid form session. Please refresh the page.';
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

    // Validate outfit name
    if ($outfit_name === '' ||
        mb_strlen($outfit_name) > 100) {
        $errors[] =
            'Enter an outfit name (max 100 characters).';
    }

    // Validate occasion
    if ($occasion !== '' &&
        !in_array($occasion, $occasion_options, true)) {
        $errors[] = 'Please select a valid occasion.';
    }

    // Validate notes
    if (mb_strlen($notes) > 1000) {
        $errors[] =
            'Notes must be 1000 characters or fewer.';
    }

    // 7. Validate clothing selection
    $submitted_items = $_POST['clothing_ids'] ?? [];

    $selected_ids = [];

    if (!is_array($submitted_items)) {
        $errors[] = 'Invalid clothing selection.';
    } elseif (count($submitted_items) > 20) {
        $errors[] =
            'Select no more than 20 clothing items.';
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

        $selected_ids = array_values(
            array_unique($selected_ids)
        );
    }

    if (empty($selected_ids)) {
        $errors[] =
            'Select at least one clothing item.';
    }

    // 8. Save changes if validation passes
    if (empty($errors)) {

        try {
            $pdo->beginTransaction();

            // Lock and verify the owned outfit
            $stmt = $pdo->prepare(
                'SELECT outfit_id
                 FROM outfits
                 WHERE outfit_id = ?
                   AND user_id = ?
                 FOR UPDATE'
            );

            $stmt->execute([
                $outfit_id,
                $_SESSION['user_id']
            ]);

            if (!$stmt->fetch()) {
                throw new RuntimeException(
                    'Outfit is no longer available.'
                );
            }

            // Verify ownership of ALL selected clothing
            $placeholders = implode(
                ',',
                array_fill(0, count($selected_ids), '?')
            );

            $stmt = $pdo->prepare(
                "SELECT clothing_id
                 FROM clothing_items
                 WHERE user_id = ?
                   AND clothing_id IN ($placeholders)"
            );

            $stmt->execute(
                array_merge(
                    [$_SESSION['user_id']],
                    $selected_ids
                )
            );

            $owned_ids = $stmt->fetchAll(
                PDO::FETCH_COLUMN
            );

            if (count($owned_ids) !== count($selected_ids)) {
                throw new RuntimeException(
                    'Some selected clothing is unavailable.'
                );
            }

            // 9. Update the outfit details
            $stmt = $pdo->prepare(
                'UPDATE outfits
                 SET outfit_name = ?,
                     occasion = ?,
                     notes = ?
                 WHERE outfit_id = ?
                   AND user_id = ?'
            );

            $stmt->execute([
                $outfit_name,
                $occasion !== '' ? $occasion : null,
                $notes !== '' ? $notes : null,
                $outfit_id,
                $_SESSION['user_id']
            ]);

            // 10. Remove previous outfit associations
            $stmt = $pdo->prepare(
                'DELETE FROM outfit_items
                 WHERE outfit_id = ?'
            );

            $stmt->execute([$outfit_id]);

            // 11. Insert the updated clothing selection
            $stmt = $pdo->prepare(
                'INSERT INTO outfit_items
                 (outfit_id, clothing_id)
                 VALUES (?, ?)'
            );

            foreach ($selected_ids as $clothing_id) {
                $stmt->execute([
                    $outfit_id,
                    $clothing_id
                ]);
            }

            // 12. Confirm all database changes
            $pdo->commit();

            header('Location: index.php?updated=1');
            exit;

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($e->getMessage());

            $errors[] =
                'Unable to update outfit. Please try again.';
        }
    }
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Edit Outfit | What to Wear?</title>

    <link rel="stylesheet"
          href="../assets/css/style.css">
</head>

<body>
<?php $siteNavActive = 'outfits'; require __DIR__ . '/../includes/site_nav.php'; ?>

<div class="outfit-create-container" id="main-content">

    <!-- Page Header -->
    <div class="outfit-create-header">

        <a href="index.php" class="back-link">
            ← Back to My Outfits
        </a>

        <h1>Edit Outfit</h1>

        <p>
            Update your outfit details and clothing selection.
        </p>

    </div>

    <!-- Validation Errors -->
    <?php if (!empty($errors)): ?>

        <div class="error-box">

            <?php foreach ($errors as $error): ?>
                <p><?= e($error) ?></p>
            <?php endforeach; ?>

        </div>

    <?php endif; ?>

    <form
        method="POST"
        action="edit.php?id=<?= (int) $outfit_id ?>"
        class="outfit-create-form"
    >

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e(
                $_SESSION['outfit_action_token']
            ) ?>"
        >

        <!-- Outfit Details -->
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
                ><?= e($notes) ?></textarea>

            </div>

        </section>

        <!-- Clothing Selection -->
        <section class="outfit-form-section">

            <div class="outfit-section-heading">

                <div>
                    <h2>Update Clothing Selection</h2>

                    <p>
                        Select or deselect items to
                        modify this outfit.
                    </p>
                </div>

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

        <!-- Save Changes -->
        <div class="outfit-submit-section">

            <button
                type="submit"
                class="save-outfit-btn"
            >
                Save Changes
            </button>

        </div>

    </form>

</div>

</body>
</html>
