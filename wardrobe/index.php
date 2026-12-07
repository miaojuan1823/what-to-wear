<?php
require_once __DIR__ . '/../includes/session.php';
requireLogin();
require_once __DIR__ . '/csrf.php';

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/tag_helpers.php';

// 1. Get search and filter values
$search = trim($_GET['search'] ?? '');
$category = $_GET['category'] ?? '';
$weather = $_GET['weather'] ?? '';
$occasion = $_GET['occasion'] ?? '';

// 2. Define allowed filter options
$categories = [
    'Tops', 'Bottoms', 'Dresses',
    'Outerwear', 'Shoes', 'Accessories'
];

$weather_options = [
    'Hot', 'Mild', 'Cold', 'All Weather'
];

$occasion_options = [
    'Casual', 'Formal', 'Work',
    'Sports', 'Party'
];

// 3. Validate filter values
if (!in_array($category, $categories, true)) {
    $category = '';
}

if (!in_array($weather, $weather_options, true)) {
    $weather = '';
}

if (!in_array($occasion, $occasion_options, true)) {
    $occasion = '';
}

// 4. Start with the base SQL query
$sql = "SELECT clothing_id, clothing_name, category,
               color, occasion, image_path
        FROM clothing_items
        WHERE user_id = ?";

// One placeholder = one parameter
$params = [$_SESSION['user_id']];

// 5. Add search condition
if ($search !== '') {
    $sql .= " AND (clothing_name LIKE ?
               OR color LIKE ?)";

    $search_term = '%' . $search . '%';

    $params[] = $search_term;
    $params[] = $search_term;
}

// 6. Add category filter
if ($category !== '') {
    $sql .= " AND category = ?";
    $params[] = $category;
}

// 7. Add weather filter
if ($weather !== '') {
    $sql .= " AND weather_suitability = ?";
    $params[] = $weather;
}

// 8. Add occasion filter
if ($occasion !== '') {
    $sql .= " AND FIND_IN_SET(?, REPLACE(occasion, ', ', ',')) > 0";
    $params[] = $occasion;
}

// 9. Sort newest clothing first
$sql .= " ORDER BY clothing_id DESC";

// 10. Execute the completed query
$stmt = $pdo->prepare($sql);
$stmt->execute($params);

// 11. Retrieve clothing records
$clothing_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 12. Success message for adding clothing
$success = isset($_GET['success']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>My Wardrobe | What to Wear?</title>

    <link rel="stylesheet"
          href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/wardrobe_tags.css">
</head>

<body>
<?php $siteNavActive = 'wardrobe'; require __DIR__ . '/../includes/site_nav.php'; ?>

<div class="my-wardrobe-container" id="main-content">

    <div class="my-wardrobe-header">
        <div>
            <h1>My Wardrobe</h1>
            <p>Explore your clothing collection.</p>
        </div>

        <a href="add.php" class="add-clothing-btn">
            + Add Clothing
        </a>
    </div>

    <?php if ($success): ?>
        <div class="success-box">
            Clothing item added successfully!
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['deleted'])): ?>
        <div class="success-box">
            Clothing item deleted successfully!
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['updated'])): ?>
        <div class="success-box">
            Clothing item updated successfully!
        </div>
    <?php endif; ?>

    <!-- Search and Filter Section -->
    <form
        method="GET"
        action="index.php"
        class="wardrobe-filter-form"
    >

        <div class="filter-search">
            <label for="search">Search Clothing</label>

            <input
                type="search"
                id="search"
                name="search"
                placeholder="Search by name or colour..."
                value="<?= htmlspecialchars(
                    $search,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>"
            >
        </div>

        <div class="filter-options">

            <!-- Category Filter -->
            <div class="form-group">
                <label for="filter_category">Category</label>

                <select
                    id="filter_category"
                    name="category"
                >
                    <option value="">All Categories</option>

                    <?php foreach ($categories as $option): ?>
                        <option
                            value="<?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?>"
                            <?= $category === $option ? 'selected' : '' ?>
                        >
                            <?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Weather Filter -->
            <div class="form-group">
                <label for="filter_weather">Weather</label>

                <select
                    id="filter_weather"
                    name="weather"
                >
                    <option value="">All Weather</option>

                    <?php foreach ($weather_options as $option): ?>
                        <option
                            value="<?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?>"
                            <?= $weather === $option ? 'selected' : '' ?>
                        >
                            <?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Occasion Filter -->
            <div class="form-group">
                <label for="filter_occasion">Occasion</label>

                <select
                    id="filter_occasion"
                    name="occasion"
                >
                    <option value="">All Occasions</option>

                    <?php foreach ($occasion_options as $option): ?>
                        <option
                            value="<?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?>"
                            <?= $occasion === $option ? 'selected' : '' ?>
                        >
                            <?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

        </div>

        <div class="filter-actions">
            <button type="submit" class="apply-filter-btn">
                Apply Filters
            </button>

            <a href="index.php" class="clear-filter-btn">
                Clear Filters
            </a>
        </div>

    </form>


    <?php if (empty($clothing_items)): ?>
  
    <div class="empty-wardrobe">

        <?php if (
            $search !== '' ||
            $category !== '' ||
            $weather !== '' ||
            $occasion !== ''
        ): ?>

            <h2>No matching clothing found</h2>

            <p>
                Try a different search term or adjust your filters.
            </p>

            <a href="index.php" class="add-clothing-btn">
                Clear Filters
            </a>

        <?php else: ?>

            <h2>Your wardrobe is empty</h2>

            <p>
                Add your first clothing item to get started.
            </p>

            <a href="add.php" class="add-clothing-btn">
                Add Clothing
            </a>

        <?php endif; ?>

    </div>

    <?php else: ?>

        <div class="clothing-grid">

            <?php foreach ($clothing_items as $item): ?>

                <div class="clothing-card">

                    <?php if (!empty($item['image_path'])): ?>
                        <img
                            src="../<?= htmlspecialchars(
                                $item['image_path'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>"
                            alt="<?= htmlspecialchars(
                                $item['clothing_name'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>"
                        >
                    <?php else: ?>
                        <div class="no-image">
                            No Image
                        </div>
                    <?php endif; ?>

                    <div class="clothing-card-content">

                        <h3>
                            <?= htmlspecialchars(
                                $item['clothing_name'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </h3>

                        <p>
                            <?= htmlspecialchars(
                                $item['category'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </p>

                        <?php if (!empty($item['color'])): ?>
                            <div class="wardrobe-card-tag-list">
                                <div class="wardrobe-tag-caption">Colours</div>
                                <?php foreach (wardrobeSplitTags($item['color']) as $tag): ?>
                                    <span class="wardrobe-card-tag"><?= wardrobeTagEsc($tag) ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($item['occasion'])): ?>
                            <div class="wardrobe-card-tag-list">
                                <div class="wardrobe-tag-caption">Occasions</div>
                                <?php foreach (wardrobeSplitTags($item['occasion']) as $tag): ?>
                                    <span class="wardrobe-card-tag wardrobe-card-tag--occasion"><?= wardrobeTagEsc($tag) ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        
                        <div class="clothing-actions">

                            <a
                                href="edit.php?id=<?= (int) $item['clothing_id'] ?>"
                                class="edit-clothing-btn"
                            >
                                Edit
                            </a>

                            <form
                                action="delete.php"
                                method="POST"
                                class="delete-clothing-form"
                                onsubmit="return confirm('Are you sure you want to delete this clothing item?');"
                            >
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(wardrobeCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                <input
                                    type="hidden"
                                    name="clothing_id"
                                    value="<?= (int) $item['clothing_id'] ?>"
                                >

                                <button
                                    type="submit"
                                    class="delete-clothing-btn"
                                >
                                    Delete
                                </button>
                            </form>

                        </div>


                    </div>
                </div>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

    <a href="../dashboard.php" class="back-link">
        ← Back to Dashboard
    </a>

</div>

</body>
</html>
