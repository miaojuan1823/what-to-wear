<?php
require_once __DIR__ . '/../includes/session.php';
requireLogin();
require_once __DIR__ . '/../config/database.php';

function reviewEsc($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function reviewDate(?string $value, DateTimeZone $timezone): ?DateTimeImmutable
{
    if ($value === null || $value === '') {
        return null;
    }
    // Database DATETIME values can include a time; the review uses calendar days.
    $dateString = substr($value, 0, 10);
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $dateString, $timezone);
    return ($date && $date->format('Y-m-d') === $dateString) ? $date : null;
}

$timezone = new DateTimeZone('Asia/Kuala_Lumpur');
$today = new DateTimeImmutable('today', $timezone);
$userId = (int) $_SESSION['user_id'];
$threshold = filter_input(INPUT_GET, 'days', FILTER_VALIDATE_INT);
if (!in_array($threshold, [30, 90, 180], true)) {
    $threshold = 90;
}
$cutoff = $today->modify('-' . $threshold . ' days');
$monthFrom = $today->format('Y-m-01');
$monthUntil = $today->modify('first day of next month')->format('Y-m-d');
$monthName = $today->format('F Y');
$reviewLabels = [
    'Undecided' => 'Not Decided',
    'Keep' => 'Keep',
    'Restyle' => 'Restyle',
    'Donate' => 'Consider Donating',
];
$errors = [];
$items = [];
$tableReady = false;
$hasCreatedAt = false;

if (empty($_SESSION['wardrobe_review_csrf'])) {
    $_SESSION['wardrobe_review_csrf'] = bin2hex(random_bytes(32));
}

try {
    // The review page can display read-only insights even before the review
    // table has been installed. Only saving decisions needs that table.
    $tableReady = (bool) $pdo->query("SHOW TABLES LIKE 'wardrobe_reviews'")->fetchColumn();
    $hasCreatedAt = (bool) $pdo->query("SHOW COLUMNS FROM clothing_items LIKE 'created_at'")->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Wardrobe Review schema check: ' . $e->getMessage());
    $errors[] = 'Unable to check the review database structure.';
}

// Save decisions only by POST, with a session token and ownership check.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $token = $_POST['csrf_token'] ?? null;
    $clothingId = filter_var($_POST['clothing_id'] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1]
    ]);
    $decision = $_POST['review_status'] ?? null;

    if (!$tableReady) {
        $errors[] = 'Create the wardrobe_reviews table before saving decisions.';
    } elseif (!is_string($token) || !hash_equals($_SESSION['wardrobe_review_csrf'], $token)) {
        $errors[] = 'This form expired. Refresh the page and try again.';
    } elseif ($action !== 'save_review' || !$clothingId || !is_string($decision)
        || !array_key_exists($decision, $reviewLabels)) {
        $errors[] = 'Choose a valid review decision.';
    } else {
        try {
            $check = $pdo->prepare(
                'SELECT 1 FROM clothing_items WHERE clothing_id = ? AND user_id = ? LIMIT 1'
            );
            $check->execute([$clothingId, $userId]);
            if (!$check->fetchColumn()) {
                $errors[] = 'Clothing item not found in your wardrobe.';
            } else {
                $save = $pdo->prepare(
                    'INSERT INTO wardrobe_reviews (user_id, clothing_id, review_status)
                     VALUES (?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                         review_status = VALUES(review_status),
                         reviewed_at = CURRENT_TIMESTAMP'
                );
                $save->execute([$userId, $clothingId, $decision]);
                header('Location: review.php?days=' . $threshold . '&saved=1');
                exit;
            }
        } catch (PDOException $e) {
            error_log('Wardrobe Review save failed: ' . $e->getMessage());
            $errors[] = 'Could not save your review decision.';
        }
    }
}

try {
    $createdColumn = $hasCreatedAt ? ', c.created_at' : '';
    $reviewColumns = $tableReady
        ? ', wr.review_status'
        : ', NULL AS review_status';
    $reviewJoin = $tableReady
        ? 'LEFT JOIN wardrobe_reviews wr
              ON wr.clothing_id = c.clothing_id AND wr.user_id = c.user_id'
        : '';

    // Wear counts come exclusively from confirmed wear_logs/wear_log_items.
    // The per-item counts also include the current month's confirmed wears.
    $sql = 'SELECT c.clothing_id, c.clothing_name, c.category, c.image_path'
        . $createdColumn . $reviewColumns . ',
           COALESCE(s.total_wears, 0) AS total_wears,
           COALESCE(s.month_wears, 0) AS month_wears,
           s.last_worn
         FROM clothing_items c
         LEFT JOIN (
             SELECT wli.clothing_id,
                    COUNT(*) AS total_wears,
                    SUM(CASE WHEN wl.worn_on >= ? AND wl.worn_on < ?
                             THEN 1 ELSE 0 END) AS month_wears,
                    MAX(wl.worn_on) AS last_worn
             FROM wear_log_items wli
             INNER JOIN wear_logs wl ON wl.wear_id = wli.wear_id
             WHERE wl.user_id = ? AND wli.clothing_id IS NOT NULL
             GROUP BY wli.clothing_id
         ) s ON s.clothing_id = c.clothing_id
         ' . $reviewJoin . '
         WHERE c.user_id = ?
         ORDER BY c.clothing_name ASC, c.clothing_id ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$monthFrom, $monthUntil, $userId, $userId]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Wardrobe Review item query failed: ' . $e->getMessage());
    $errors[] = 'Unable to load your wardrobe review information.';
    $items = [];
}

$wardrobeCount = count($items);
$wornThisMonth = 0;
$inactiveCount = 0;
$unrecordedCount = 0;
foreach ($items as &$item) {
    $lastWorn = reviewDate($item['last_worn'] ?? null, $timezone);
    $dateAdded = reviewDate($item['created_at'] ?? null, $timezone);
    $item['lastWornDate'] = $lastWorn;
    $item['addedDate'] = $dateAdded;
    $item['inactive'] = false;

    if ((int) $item['month_wears'] > 0) {
        $wornThisMonth++;
    }
    if (!$lastWorn) {
        $unrecordedCount++;
    }

    // Never-worn items need a known date-added to be classified inactive.
    // Without it, display "Never recorded" rather than inventing an age.
    if ($lastWorn !== null) {
        $item['inactive'] = ($lastWorn <= $cutoff);
    } elseif ($dateAdded !== null) {
        $item['inactive'] = ($dateAdded <= $cutoff);
    }
    if ($item['inactive']) {
        $inactiveCount++;
    }
}
unset($item);
$utilization = $wardrobeCount > 0
    ? round($wornThisMonth * 100 / $wardrobeCount)
    : 0;
$donationSearchUrl = 'https://www.google.com/maps/search/?api=1&query=clothing%20donation%20near%20me';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Wardrobe Review | What to Wear?</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        /* 1. Page and navigation */
        .review-page {
            max-width: 1100px;
            padding: 42px 20px 80px;
            margin: 0 auto;
        }

        .review-page h1 {
            color: #64313E;
            margin: 22px 0 8px;
        }

        .review-intro, .review-helper {
            color: #73717A;
            line-height: 1.6;
        }
        /* 2. Threshold selection */
        .review-filter {
            display: flex;
            flex-direction: row;
            gap: 12px;
            align-items: flex-end;
            flex-wrap: wrap;
            background: #FFFFFF;
            border: 1px solid #E6E3E6;
            padding: 20px;
            border-radius: 14px;
        }

        .review-filter-field {
            flex: 1 1 220px;
        }

        .review-filter label, .review-form label {
            display: block;
            color: #2B2D42;
            font-weight: 600;
            margin-bottom: 7px;
        }

        .review-filter select, .review-form select {
            width: 100%;
            padding: 11px;
            min-height: 44px;
            font: inherit;
            background: #FFFFFF;
            color: #2B2D42;
            border: 1px solid #D6DCE2;
            border-radius: 9px;
        }

        .review-filter button, .review-form button {
            width: auto;
            min-height: 44px;
            padding: 10px 18px;
            border: 0;
            border-radius: 9px;
            font: inherit;
            font-weight: 600;
            background: #64313E;
            color: #FFFFFF;
            cursor: pointer;
        }

        .review-filter button:hover, .review-form button:hover {
            background: #4D2530;
        }
        /* 3. Summary */
        .review-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            margin: 22px 0 28px;
        }

        .review-stat {
            padding: 20px;
            border: 1px solid #E6E3E6;
            border-radius: 14px;
            background: #FFFFFF;
        }

        .review-stat strong {
            display: block;
            color: #64313E;
            font-size: 30px;
        }

        .review-stat span {
            color: #73717A;
            font-size: 13px;
        }

        .review-section-title {
            color: #2B2D42;
            margin: 26px 0 12px;
        }
        /* 4. Clothing review cards */
        .review-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .review-card {
            background: #FFFFFF;
            border: 1px solid #E6E3E6;
            border-radius: 15px;
            padding: 19px;
            min-width: 0;
        }

        .review-item-head {
            display: flex;
            gap: 14px;
            align-items: flex-start;
        }

        .review-photo {
            width: 105px;
            height: 135px;
            flex: 0 0 105px;
            object-fit: contain;
            border-radius: 10px;
            background: #F7F8F9;
        }

        .review-no-photo {
            display: flex;
            justify-content: center;
            align-items: center;
            text-align: center;
            color: #73717A;
            font-size: 12px;
        }

        .review-item-head h3 {
            color: #2B2D42;
            margin: 0 0 7px;
            font-size: 18px;
        }

        .review-meta {
            margin: 5px 0;
            font-size: 13px;
            color: #73717A;
        }

        .review-flag {
            display: inline-block;
            padding: 5px 9px;
            margin: 8px 0;
            border-radius: 8px;
            background: #E8F3F8;
            color: #2B2D42;
            font-size: 12px;
        }

        .review-flag-inactive {
            background: #FFF0E8;
            color: #955223;
        }

        .review-form {
            display: flex;
            flex-direction: column;
            gap: 12px;
            margin-top: 18px;
            border-top: 1px solid #E6E3E6;
            padding-top: 16px;
        }

        .review-form button {
            align-self: flex-start;
        }

        .review-saved-state {
            color: #276244;
            font-size: 14px;
            font-weight: 600;
        }

        .review-form button[hidden], .review-saved-state[hidden] {
            display: none !important;
        }

        .review-next-action {
            padding: 12px;
            margin-top: 13px;
            border-radius: 10px;
            background: #E8F3F8;
            color: #2B2D42;
        }
        /* Shared button-style links for Restyle and Consider Donating */
        .review-next-action .review-action-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            width: 100%;
            min-height: 52px;
            box-sizing: border-box;
            padding: 12px 16px;
            margin: 10px 0;
            border-radius: 10px;
            background: #64313E;
            color: #FFFFFF;
            text-decoration: none;
            text-align: center;
            font-size: 14px;
            font-weight: 600;
            line-height: 1.35;
            transition: background-color 0.2s ease;
        }

        .review-next-action .review-action-btn:hover {
            background: #4D2530;
        }

        .review-next-action .review-action-btn svg {
            width: 19px;
            height: 19px;
            flex: 0 0 19px;
            fill: none;
            stroke: currentColor;
            stroke-width: 2;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        @media (max-width: 420px) {
            .review-next-action .review-action-btn {
                gap: 7px;
                padding: 11px;
                font-size: 13px;
            }
        }

        .review-next-action p {
            margin: 0 0 7px;
            font-size: 13px;
            line-height: 1.6;
        }

        .review-next-action small {
            display: block;
            color: #73717A;
        }
        /* 5. Feedback and responsiveness */
        .review-success, .review-error, .review-empty {
            padding: 16px;
            border-radius: 10px;
            margin: 15px 0;
        }

        .review-success {
            background: #EAF6ED;
            color: #276244;
            border: 1px solid #B5D5C0;
        }

        .review-error {
            background: #FFF0F0;
            color: #B42318;
            border: 1px solid #E9B7B7;
        }

        .review-empty {
            background: #FFFFFF;
            border: 1px solid #E6E3E6;
        }

        .review-page a:focus-visible, .review-page button:focus-visible,
                .review-page select:focus-visible {
            outline: 3px solid #C1DBE8;
            outline-offset: 2px;
        }

        @media (max-width: 720px) {
            .review-page {
                padding: 25px 16px 60px;
            }
            .review-stats, .review-grid {
                grid-template-columns: 1fr;
            }
            .review-filter {
                flex-direction: column;
                align-items: stretch;
            }
            .review-filter-field, .review-filter button {
                width: 100%;
                flex: none;
            }
            .review-item-head {
                flex-wrap: wrap;
            }
        }
    </style>
</head>
<body>
<?php $siteNavActive = 'usage'; require __DIR__ . '/../includes/site_nav.php'; ?>
<main class="review-page" id="main-content">
    <a href="overview.php" class="back-link">← Back to Usage &amp; Review</a>
    <h1>Wardrobe Review</h1>
    <p class="review-intro">Understand your clothing usage and decide what to do with items you rarely wear.</p>
    <?php if (isset($_GET['saved']) && $tableReady): ?>
        <p class="review-success" role="status">Review decision saved successfully.</p>
    <?php endif; ?>
    <?php foreach ($errors as $message): ?>
        <p class="review-error" role="alert"><?= reviewEsc($message) ?></p>
    <?php endforeach; ?>
    <?php if (!$tableReady): ?>
        <p class="review-error" role="alert">Review decisions are read-only until the <code>wardrobe_reviews</code> table is created. See the setup instructions.</p>
    <?php endif; ?>

    <section aria-labelledby="review-filter-heading">
        <h2 id="review-filter-heading" class="review-section-title">Review Rules</h2>
        <p class="review-helper">Select how many days without a confirmed wear should trigger a review suggestion. Newly added items without wear history are not flagged until the threshold is reached. These are suggestions, not proof that clothing is unused.</p>
        <form class="review-filter" method="GET" action="review.php">
            <div class="review-filter-field">
                <label for="days">Inactivity threshold</label>
                <select id="days" name="days">
                    <?php foreach ([30, 90, 180] as $days): ?>
                        <option value="<?= $days ?>" <?= $threshold === $days ? 'selected' : '' ?>><?= $days ?> days</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit">Apply Filter</button>
        </form>
    </section>

    <?php if (!$errors || $items): ?>
        <div class="review-stats" aria-label="Wardrobe review summary">
            <div class="review-stat"><strong><?= $utilization ?>%</strong><span>Wardrobe utilization — <?= reviewEsc($monthName) ?></span></div>
            <div class="review-stat"><strong><?= $inactiveCount ?></strong><span>Items flagged for review (<?= $threshold ?> days)</span></div>
            <div class="review-stat"><strong><?= $unrecordedCount ?></strong><span>Items never recorded as worn</span></div>
        </div>
        <p class="review-helper"><?= $wornThisMonth ?> of your <?= $wardrobeCount ?> current wardrobe items were recorded as worn at least once this month. "Never recorded" may also mean the tracking feature is new.</p>
    <?php endif; ?>

    <h2 class="review-section-title">Review Your Clothing</h2>
    <?php if (!$items): ?>
        <div class="review-empty">No clothing items are available to review yet. Add clothing in My Wardrobe first.</div>
    <?php else: ?>
        <div class="review-grid">
            <?php foreach ($items as $item): ?>
                <?php
                $itemId = (int) $item['clothing_id'];
                $decision = (string) ($item['review_status'] ?? 'Undecided');
                if (!array_key_exists($decision, $reviewLabels)) {
                    $decision = 'Undecided';
                }
                ?>
                <article class="review-card">
                    <div class="review-item-head">
                        <?php if (!empty($item['image_path'])): ?>
                            <img class="review-photo" src="../<?= reviewEsc($item['image_path']) ?>"
                                 alt="<?= reviewEsc($item['clothing_name']) ?>" loading="lazy">
                        <?php else: ?>
                            <div class="review-photo review-no-photo">No photo</div>
                        <?php endif; ?>
                        <div>
                            <h3><?= reviewEsc($item['clothing_name']) ?></h3>
                            <p class="review-meta"><?= reviewEsc($item['category']) ?></p>
                            <p class="review-meta"><?= (int) $item['total_wears'] ?> total recorded wear(s)</p>
                            <p class="review-meta">Last worn: <?= $item['lastWornDate'] ? reviewEsc($item['lastWornDate']->format('j M Y')) : 'Never recorded' ?></p>
                            <?php if ($item['inactive']): ?>
                                <span class="review-flag review-flag-inactive">Review suggested</span>
                            <?php elseif (!$item['lastWornDate'] && !$item['addedDate']): ?>
                                <span class="review-flag">Date added unavailable</span>
                            <?php else: ?>
                                <span class="review-flag">Not flagged</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if ($tableReady): ?>
                        <form class="review-form" method="POST" action="review.php?days=<?= $threshold ?>"
                              data-saved-status="<?= $item['review_status'] !== null ? '1' : '0' ?>"
                              data-original-decision="<?= reviewEsc($decision) ?>">
                            <input type="hidden" name="action" value="save_review">
                            <input type="hidden" name="csrf_token" value="<?= reviewEsc($_SESSION['wardrobe_review_csrf']) ?>">
                            <input type="hidden" name="clothing_id" value="<?= $itemId ?>">
                            <div>
                                <label for="decision-<?= $itemId ?>">Review decision</label>
                                <select id="decision-<?= $itemId ?>" name="review_status">
                                    <?php foreach ($reviewLabels as $key => $label): ?>
                                        <option value="<?= reviewEsc($key) ?>" <?= $decision === $key ? 'selected' : '' ?>><?= reviewEsc($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <span class="review-saved-state" role="status"
                                  <?= $item['review_status'] === null ? 'hidden' : '' ?>>
                                ✓ Review saved
                            </span>
                            <button type="submit" <?= $item['review_status'] !== null ? 'hidden' : '' ?>>
                                <?= $item['review_status'] !== null ? 'Update Review' : 'Save Review' ?>
                            </button>
                        </form>
                        <?php if ($decision === 'Donate'): ?>
                            <div class="review-next-action">
                                <p>Want to give this garment a second life?</p>
                                <a class="review-action-btn" href="<?= reviewEsc($donationSearchUrl) ?>"
                                   target="_blank" rel="noopener noreferrer">
                                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                        <path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z" />
                                        <circle cx="12" cy="10" r="2.5" />
                                    </svg>
                                    <span>Find Donation Points on Google Maps</span>
                                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                        <path d="M15 3h6v6M10 14 21 3" />
                                        <path d="M21 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h6" />
                                    </svg>
                                </a>
                                <small>Check accepted items, opening hours, and availability before visiting. This does not confirm a donation.</small>
                            </div>
                        <?php elseif ($decision === 'Restyle'): ?>
                            <div class="review-next-action">
                                <p><strong>Give your clothes a fresh look!</strong> Try a new outfit combination for this garment.</p>
                                <a class="review-action-btn" href="../outfits/create.php">
                                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                        <path d="M3 12a9 9 0 0 1 15.36-6.36L21 8M21 3v5h-5" />
                                        <path d="M21 12a9 9 0 0 1-15.36 6.36L3 16M8 16H3v5" />
                                    </svg>
                                    <span>Create a Restyled Outfit</span>
                                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                        <path d="M5 12h14M12 5l7 7-7 7" />
                                    </svg>
                                </a>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <p class="review-helper">Review decisions never delete or donate an item automatically. Usage data comes from confirmed wear records; calendar plans are not counted.</p>
</main>
<script>
    document.querySelectorAll('.review-form').forEach(function (form) {
        const select = form.querySelector('select[name="review_status"]');
        const button = form.querySelector('button[type="submit"]');
        const savedState = form.querySelector('.review-saved-state');
        if (!select || !button) return;

        const hasSaved = form.dataset.savedStatus === '1';
        const originalDecision = form.dataset.originalDecision;

        function updateReviewState() {
            const unchanged = hasSaved && select.value === originalDecision;
            button.hidden = unchanged;
            if (savedState) savedState.hidden = !unchanged;
        }

        select.addEventListener('change', updateReviewState);
        updateReviewState();
    });
</script>
</body>
</html>
