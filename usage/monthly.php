<?php
require_once __DIR__ . '/../includes/session.php';
requireLogin();
require_once __DIR__ . '/../config/database.php';

function monthlyEsc($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$timezone = new DateTimeZone('Asia/Kuala_Lumpur');
$today = new DateTimeImmutable('today', $timezone);
$currentMonth = $today->format('Y-m');

// Validate YYYY-MM from the month picker. Do not calculate statistics for a future month.
$requestedMonth = $_GET['month'] ?? $currentMonth;
$monthStart = null;
if (is_string($requestedMonth) && preg_match('/\A\d{4}-(0[1-9]|1[0-2])\z/', $requestedMonth)) {
    $candidate = DateTimeImmutable::createFromFormat('!Y-m', $requestedMonth, $timezone);
    if ($candidate && $candidate->format('Y-m') === $requestedMonth && $requestedMonth <= $currentMonth) {
        $monthStart = $candidate;
    }
}
if (!$monthStart) {
    $monthStart = DateTimeImmutable::createFromFormat('!Y-m', $currentMonth, $timezone);
}
$month = $monthStart->format('Y-m');
$from = $monthStart->format('Y-m-d');
$until = $monthStart->modify('+1 month')->format('Y-m-d');
$monthTitle = $monthStart->format('F Y');
$userId = (int) $_SESSION['user_id'];

$outfitsWorn = 0;
$garmentWears = 0;
$uniqueGarments = 0;
$wardrobeTotal = 0;
$unwornThisMonth = 0;
$garments = [];
$maxWearCount = 1;
$error = '';

try {
    // Count real wear records; calendar_plans is deliberately not used.
    $statement = $pdo->prepare(
        'SELECT COUNT(*)
         FROM wear_logs
         WHERE user_id = ? AND worn_on >= ? AND worn_on < ?'
    );
    $statement->execute([$userId, $from, $until]);
    $outfitsWorn = (int) $statement->fetchColumn();

    // Start from current wardrobe items so clothes with ZERO wears also appear.
    // The date condition belongs in the JOIN, not WHERE; otherwise zero-wear
    // wardrobe items would disappear from the result.
    $statement = $pdo->prepare(
        'SELECT c.clothing_id, c.clothing_name, c.category, c.image_path,
                COUNT(wl.wear_id) AS wear_count
         FROM clothing_items c
         LEFT JOIN wear_log_items wli
                ON wli.clothing_id = c.clothing_id
         LEFT JOIN wear_logs wl
                ON wl.wear_id = wli.wear_id
               AND wl.user_id = c.user_id
               AND wl.worn_on >= ? AND wl.worn_on < ?
         WHERE c.user_id = ?
         GROUP BY c.clothing_id, c.clothing_name, c.category, c.image_path
         ORDER BY wear_count DESC, c.clothing_name ASC'
    );
    $statement->execute([$from, $until, $userId]);
    $garments = $statement->fetchAll(PDO::FETCH_ASSOC);

    $wardrobeTotal = count($garments);
    foreach ($garments as $garment) {
        $count = (int) $garment['wear_count'];
        $garmentWears += $count;
        if ($count > 0) {
            $uniqueGarments++;
        } else {
            $unwornThisMonth++;
        }
        $maxWearCount = max($maxWearCount, $count);
    }
} catch (PDOException $exception) {
    error_log('Monthly wear statistics query failed: ' . $exception->getMessage());
    $error = 'Monthly statistics could not be loaded. Please try again.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monthly Clothing Usage | What to Wear?</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        /* Page layout */
        .monthly-page {
            max-width: 1080px;
            padding: 42px 20px 80px;
            margin: 0 auto;
        }

        .monthly-page h1 {
            margin: 22px 0 8px;
            color: #64313E;
        }

        .monthly-lead {
            margin: 0 0 24px;
            color: #73717A;
            line-height: 1.6;
        }
        /* Month chooser */
        .monthly-filter {
            display: flex;
            flex-direction: row;
            align-items: flex-end;
            flex-wrap: wrap;
            gap: 12px;
            padding: 20px;
            background: #FFFFFF;
            border: 1px solid #E6E3E6;
            border-radius: 14px;
        }

        .monthly-filter-field {
            flex: 1 1 220px;
        }

        .monthly-filter label {
            display: block;
            margin-bottom: 7px;
            font-weight: 600;
            color: #2B2D42;
        }

        .monthly-filter input {
            width: 100%;
            min-height: 45px;
            padding: 10px;
            border: 1px solid #D6DCE2;
            border-radius: 9px;
            font: inherit;
            background: #FFFFFF;
        }

        .monthly-filter button {
            width: auto;
            min-height: 45px;
            padding: 10px 22px;
            background: #64313E;
            color: #FFFFFF;
            border: 0;
            border-radius: 9px;
            font: inherit;
            font-weight: 600;
            cursor: pointer;
        }

        .monthly-filter button:hover {
            background: #4D2530;
        }
        /* Summary cards */
        .monthly-section-title {
            color: #2B2D42;
            margin: 28px 0 16px;
            font-size: 22px;
        }

        .monthly-summary {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
        }

        .monthly-summary-card {
            padding: 22px;
            border: 1px solid #E6E3E6;
            background: #FFFFFF;
            border-radius: 14px;
        }

        .monthly-summary-card strong {
            display: block;
            color: #64313E;
            font-size: 30px;
        }

        .monthly-summary-card span {
            display: block;
            color: #73717A;
            font-size: 13px;
            margin-top: 5px;
        }
        /* Clothing frequency list */
        .monthly-garments {
            background: #FFFFFF;
            border: 1px solid #E6E3E6;
            border-radius: 14px;
            padding: 6px 22px;
        }

        .monthly-garment {
            display: grid;
            grid-template-columns: 70px minmax(0, 1fr) auto;
            align-items: center;
            gap: 16px;
            padding: 16px 0;
        }

        .monthly-garment + .monthly-garment {
            border-top: 1px solid #E6E3E6;
        }

        .monthly-garment-img {
            width: 70px;
            height: 78px;
            object-fit: contain;
            background: #F7F8F9;
            border-radius: 10px;
        }

        .monthly-placeholder {
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            color: #73717A;
            text-align: center;
        }

        .monthly-garment-name {
            display: block;
            color: #2B2D42;
            font-weight: 700;
        }

        .monthly-category {
            display: block;
            color: #73717A;
            font-size: 12px;
            margin: 4px 0 10px;
        }

        .monthly-bar-track {
            height: 10px;
            border-radius: 8px;
            background: #EDF0F2;
            overflow: hidden;
        }

        .monthly-bar {
            height: 100%;
            border-radius: 8px;
            background: #64313E;
        }

        .monthly-wear-count {
            font-weight: 700;
            color: #64313E;
            white-space: nowrap;
        }

        .monthly-note {
            margin: 18px 0 0;
            font-size: 13px;
            color: #73717A;
            line-height: 1.6;
        }

        .monthly-empty, .monthly-error {
            padding: 22px;
            border-radius: 14px;
            border: 1px solid #E6E3E6;
            background: #FFFFFF;
            color: #2B2D42;
        }

        .monthly-error {
            color: #B42318;
            background: #FFF0F0;
        }

        @media (max-width: 640px) {
            .monthly-page {
                padding: 24px 16px 60px;
            }
            .monthly-summary {
                grid-template-columns: 1fr;
            }
            .monthly-filter {
                align-items: stretch;
                flex-direction: column;
            }
            .monthly-filter-field, .monthly-filter button {
                flex: none;
                width: 100%;
            }
            .monthly-garments {
                padding: 4px 14px;
            }
            .monthly-garment {
                grid-template-columns: 58px minmax(0, 1fr);
                gap: 10px;
            }
            .monthly-garment-img {
                width: 58px;
                height: 65px;
            }
            .monthly-wear-count {
                grid-column: 2;
                font-size: 13px;
            }
        }
    </style>
</head>
<body>
<?php $siteNavActive = 'usage'; require __DIR__ . '/../includes/site_nav.php'; ?>
<main class="monthly-page" id="main-content">
    <a href="overview.php" class="back-link">← Back to Usage &amp; Review</a>
    <h1>Monthly Clothing Usage</h1>
    <p class="monthly-lead">See how often you actually wore each clothing item, based on confirmed wear records.</p>

    <form class="monthly-filter" method="GET" action="monthly.php">
        <div class="monthly-filter-field">
            <label for="month">Select month</label>
            <input id="month" type="month" name="month"
                   value="<?= monthlyEsc($month) ?>"
                   max="<?= monthlyEsc($currentMonth) ?>" required>
        </div>
        <button type="submit">View Usage</button>
    </form>

    <?php if ($error !== ''): ?>
        <p class="monthly-error" role="alert"><?= monthlyEsc($error) ?></p>
    <?php else: ?>
        <h2 class="monthly-section-title">Usage Summary — <?= monthlyEsc($monthTitle) ?></h2>
        <div class="monthly-summary">
            <div class="monthly-summary-card"><strong><?= $outfitsWorn ?></strong><span>Outfit wears recorded</span></div>
            <div class="monthly-summary-card"><strong><?= $garmentWears ?></strong><span>Garment wears (current wardrobe)</span></div>
            <div class="monthly-summary-card"><strong><?= $uniqueGarments ?> / <?= $wardrobeTotal ?></strong><span>Unique current garments worn</span></div>
        </div>

        <h2 class="monthly-section-title">Clothing Wear Frequency</h2>
        <?php if (!$garments): ?>
            <div class="monthly-empty">Your digital wardrobe is empty. Add clothing first to view garment usage.</div>
        <?php else: ?>
            <div class="monthly-garments">
                <?php foreach ($garments as $garment): ?>
                    <?php
                    $wearCount = (int) $garment['wear_count'];
                    $barWidth = $wearCount > 0 ? max(3, round(100 * $wearCount / $maxWearCount)) : 0;
                    ?>
                    <article class="monthly-garment">
                        <?php if (!empty($garment['image_path'])): ?>
                            <img class="monthly-garment-img"
                                 src="../<?= monthlyEsc($garment['image_path']) ?>"
                                 alt="<?= monthlyEsc($garment['clothing_name']) ?>"
                                 loading="lazy">
                        <?php else: ?>
                            <div class="monthly-garment-img monthly-placeholder">No photo</div>
                        <?php endif; ?>
                        <div>
                            <span class="monthly-garment-name"><?= monthlyEsc($garment['clothing_name']) ?></span>
                            <span class="monthly-category"><?= monthlyEsc($garment['category']) ?></span>
                            <div class="monthly-bar-track" role="img"
                                 aria-label="<?= $wearCount ?> confirmed wears in <?= monthlyEsc($monthTitle) ?>">
                                <div class="monthly-bar" style="width: <?= $barWidth ?>%"></div>
                            </div>
                        </div>
                        <span class="monthly-wear-count"><?= $wearCount ?> <?= $wearCount === 1 ? 'wear' : 'wears' ?></span>
                    </article>
                <?php endforeach; ?>
            </div>
            <p class="monthly-note">
                <?= $unwornThisMonth ?> of your <?= $wardrobeTotal ?> current clothing items have no confirmed wear during <?= monthlyEsc($monthTitle) ?>.
                <strong>Zero wears this month does not mean an item has never been worn.</strong>
                Deleted clothing items remain in historical wear records but are not displayed in this current-wardrobe breakdown.
            </p>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
