
<?php
require_once __DIR__ . '/../includes/session.php';
requireLogin();

require_once __DIR__ . '/../config/database.php';

// Shared security token for outfit editing and deletion
if (!isset($_SESSION['outfit_action_token'])) {
    $_SESSION['outfit_action_token'] =
        bin2hex(random_bytes(32));
}

// Function to safely display database values
function e($value) {
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

// 1. Retrieve saved outfits for this user
$stmt = $pdo->prepare(
    'SELECT outfit_id, outfit_name, occasion,
            notes, created_at
     FROM outfits
     WHERE user_id = ?
     ORDER BY outfit_id DESC'
);

$stmt->execute([$_SESSION['user_id']]);

$outfits = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 2. Retrieve clothing associated with those outfits
$stmt = $pdo->prepare(
    'SELECT oi.outfit_id,
            c.clothing_id,
            c.clothing_name,
            c.image_path
     FROM outfit_items oi
     INNER JOIN outfits o
         ON oi.outfit_id = o.outfit_id
     INNER JOIN clothing_items c
         ON oi.clothing_id = c.clothing_id
         AND c.user_id = o.user_id
     WHERE o.user_id = ?
     ORDER BY oi.outfit_id DESC, c.clothing_id ASC'
);

$stmt->execute([$_SESSION['user_id']]);

$outfit_clothing = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 3. Group clothing items by outfit ID
$items_by_outfit = [];

foreach ($outfit_clothing as $item) {

    $outfit_id = $item['outfit_id'];

    if (!isset($items_by_outfit[$outfit_id])) {
        $items_by_outfit[$outfit_id] = [];
    }

    $items_by_outfit[$outfit_id][] = $item;
}

// 4. Check whether a new outfit was created
$created = isset($_GET['created']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>My Outfits | What to Wear?</title>

    <link rel="stylesheet"
          href="../assets/css/style.css">
</head>

<body>

<div class="my-outfits-container">

    <!-- Page Header -->
    <div class="my-outfits-header">

        <div>
            <h1>My Outfits</h1>
            <p>
                Explore your saved outfit combinations.
            </p>
        </div>

        <a href="create.php"
           class="add-clothing-btn">
            + Create Outfit
        </a>

    </div>

    <!-- Success Message -->
    <?php if ($created): ?>
        <div class="success-box">
            Outfit created successfully!
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['deleted'])): ?>
        <div class="success-box">
            Outfit deleted successfully!
            Your clothing items are still in My Wardrobe.
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['updated'])): ?>
        <div class="success-box">
            Outfit updated successfully!
        </div>
    <?php endif; ?>


    <!-- Empty State -->
    <?php if (empty($outfits)): ?>

        <div class="empty-wardrobe">

            <h2>No outfits created yet</h2>

            <p>
                Start mixing and matching clothing
                from your digital wardrobe.
            </p>

            <a href="create.php"
               class="add-clothing-btn">
                Create Your First Outfit
            </a>

        </div>

    <?php else: ?>

        <!-- Outfit Grid -->
        <div class="outfits-grid">

            <?php foreach ($outfits as $outfit): ?>

                <?php
                    $outfit_id = (int) $outfit['outfit_id'];

                    $items = $items_by_outfit[$outfit_id] ?? [];

                    $item_count = count($items);

                    // Show up to 4 clothing images per card
                    $preview_items = array_slice($items, 0, 4);
                ?>

                <article class="saved-outfit-card">

                    <!-- Clothing Image Collage -->
                    <div class="outfit-image-collage">

                        <?php foreach ($preview_items as $item): ?>

                            <div class="outfit-collage-item">

                                <?php if (!empty($item['image_path'])): ?>

                                    <img
                                        src="../<?= e($item['image_path']) ?>"
                                        alt="<?= e($item['clothing_name']) ?>"
                                        loading="lazy"
                                    >

                                <?php else: ?>

                                    <div class="outfit-placeholder">
                                        No Image
                                    </div>

                                <?php endif; ?>

                            </div>

                        <?php endforeach; ?>

                        <?php if ($item_count === 0): ?>

                            <div class="outfit-placeholder">
                                No Clothing
                            </div>

                        <?php endif; ?>

                    </div>

                    <!-- Outfit Information -->
                    <div class="saved-outfit-info">

                        <h3>
                            <?= e($outfit['outfit_name']) ?>
                        </h3>

                        <p class="outfit-item-count">
                            <?= $item_count ?>
                            clothing item<?= $item_count === 1 ? '' : 's' ?>
                        </p>

                        <?php if (!empty($outfit['occasion'])): ?>

                            <span class="outfit-occasion-badge">
                                <?= e($outfit['occasion']) ?>
                            </span>

                        <?php endif; ?>

                        <?php if (!empty($outfit['notes'])): ?>

                            <p class="saved-outfit-notes">
                                <?= e($outfit['notes']) ?>
                            </p>

                        <?php endif; ?>

                        <!-- Clothing Names -->
                        <?php if (!empty($items)): ?>

                            <p class="outfit-clothing-names">
                                <?php
                                    $names = array_column(
                                        $items,
                                        'clothing_name'
                                    );

                                    echo e(implode(', ', $names));
                                ?>
                            </p>

                        <?php endif; ?>

                        <?php if ($item_count > 4): ?>
                            <p class="outfit-more-items">
                                +<?= $item_count - 4 ?>
                                more clothing items
                            </p>
                        <?php endif; ?>

                    </div>
                    
                    <div class="outfit-card-actions">

                        <a
                            href="edit.php?id=<?= $outfit_id ?>"
                            class="edit-outfit-btn"
                        >
                            Edit Outfit
                        </a>

                        <form
                            method="POST"
                            action="delete.php"
                            class="delete-outfit-form"
                            onsubmit="return confirm('Delete this outfit? Your clothing items will remain in My Wardrobe.');"
                        >
                            <input
                                type="hidden"
                                name="outfit_id"
                                value="<?= $outfit_id ?>"
                            >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e($_SESSION['outfit_action_token']) ?>"
                            >

                            <button type="submit" class="delete-outfit-btn">
                                Delete
                            </button>
                        </form>

                    </div>


                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

    <a href="../dashboard.php" class="back-link">
        ← Back to Dashboard
    </a>

</div>

</body>
</html>
