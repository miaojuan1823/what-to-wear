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

// Use Malaysia's local date and timezone
$timezone = new DateTimeZone('Asia/Kuala_Lumpur');
$today = new DateTimeImmutable('today', $timezone);
//Get the user's saved birthday (MM-DD)
$birthdayStmt = $pdo->prepare(
    'SELECT birthday_md
     FROM users
     WHERE user_id = ?
     LIMIT 1'
);

$birthdayStmt->execute([
    (int) $_SESSION['user_id']
]);

$birthdayMd = $birthdayStmt->fetchColumn();

$birthdayMd = is_string($birthdayMd)
    ? $birthdayMd
    : '';
// Safely parse dates in YYYY-MM-DD format
function parsePlanDate($value, $timezone) {

    if (!is_string($value)) {
        return null;
    }

    $date = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $value,
        $timezone
    );

    if (!$date || $date->format('Y-m-d') !== $value) {
        return null;
    }

    return $date;
}

// 1. Identify the week to display
$requested_week = parsePlanDate(
    $_GET['week'] ?? null,
    $timezone
);

$reference_date = $requested_week ?? $today;

// Always start the week on Monday
$monday = $reference_date->modify('monday this week');
$sunday = $monday->modify('+6 days');

$previous_monday = $monday->modify('-7 days');
$next_monday = $monday->modify('+7 days');

// Build the seven calendar dates
$days = [];

for ($i = 0; $i < 7; $i++) {
    $days[] = $monday->modify("+$i days");
}

// 2. Create a CSRF token for calendar forms
if (!isset($_SESSION['calendar_csrf_token'])) {
    $_SESSION['calendar_csrf_token'] =
        bin2hex(random_bytes(32));
}

// Share the usage module's CSRF token with calendar wear forms.
if (empty($_SESSION['wear_csrf_token'])) {
    $_SESSION['wear_csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';

// 3. Handle saving or clearing a planned outfit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals(
            $_SESSION['calendar_csrf_token'],
            $token
        )
    ) {
        $error = 'Invalid form session. Refresh and try again.';
    }

    $plan_date = parsePlanDate(
        $_POST['plan_date'] ?? null,
        $timezone
    );

    if (!$plan_date) {
        $error = 'Please select a valid date.';
    }

    $action = $_POST['action'] ?? '';

    // Prevent saving or changing outfits on past dates
    if (
        $error === '' &&
        $action === 'save' &&
        $plan_date < $today
    ) {
        $error = 'You cannot plan outfits for past dates.';
    }

    // Prevent changes to a plan already confirmed as worn
    if (
        $error === '' &&
        in_array($action, ['save', 'remove'], true)
    ) {
        $stmt = $pdo->prepare(
            'SELECT 1
            FROM calendar_plans cp
            INNER JOIN wear_logs wl
                ON wl.user_id = cp.user_id
                AND wl.outfit_id = cp.outfit_id
                AND wl.worn_on = cp.plan_date
            WHERE cp.user_id = ?
            AND cp.plan_date = ?
            LIMIT 1'
        );

        $stmt->execute([
            $_SESSION['user_id'],
            $plan_date->format('Y-m-d')
        ]);

        if ($stmt->fetchColumn()) {
            $error = 'This outfit is already recorded as worn. Delete the wear record first if you need to make changes.';
        }
    }

    if ($error === '' && $action === 'save') {

        $outfit_id = filter_var(
            $_POST['outfit_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if (!$outfit_id) {
            $error = 'Please select an outfit before saving.';
        } else {

            try {
                // Verify this outfit belongs to the user
                $stmt = $pdo->prepare(
                    'SELECT outfit_id
                     FROM outfits
                     WHERE outfit_id = ?
                       AND user_id = ?'
                );

                $stmt->execute([
                    $outfit_id,
                    $_SESSION['user_id']
                ]);

                if (!$stmt->fetch()) {
                    $error = 'Selected outfit is unavailable.';
                } else {

                    // Insert new plan OR replace existing plan
                    $stmt = $pdo->prepare(
                        'INSERT INTO calendar_plans
                         (user_id, outfit_id, plan_date)
                         VALUES (?, ?, ?)
                         ON DUPLICATE KEY UPDATE
                         outfit_id = VALUES(outfit_id)'
                    );

                    $stmt->execute([
                        $_SESSION['user_id'],
                        $outfit_id,
                        $plan_date->format('Y-m-d')
                    ]);

                    header(
                        'Location: index.php?week=' .
                        $monday->format('Y-m-d') .
                        '&saved=1'
                    );
                    exit;
                }

            } catch (PDOException $e) {
                error_log($e->getMessage());
                $error = 'Unable to save the outfit plan.';
            }
        }

    } elseif ($error === '' && $action === 'remove') {

        try {
            $stmt = $pdo->prepare(
                'DELETE FROM calendar_plans
                 WHERE user_id = ?
                   AND plan_date = ?'
            );

            $stmt->execute([
                $_SESSION['user_id'],
                $plan_date->format('Y-m-d')
            ]);

            header(
                'Location: index.php?week=' .
                $monday->format('Y-m-d') .
                '&removed=1'
            );
            exit;

        } catch (PDOException $e) {
            error_log($e->getMessage());
            $error = 'Unable to remove the outfit plan.';
        }

    } elseif ($error === '') {
        $error = 'Invalid calendar action.';
    }
}

// 4. Retrieve this user's saved outfits
$stmt = $pdo->prepare(
    'SELECT outfit_id, outfit_name, occasion
     FROM outfits
     WHERE user_id = ?
     ORDER BY outfit_name ASC'
);

$stmt->execute([$_SESSION['user_id']]);

$outfits = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 5. Retrieve existing plans for the selected week
$stmt = $pdo->prepare(
    'SELECT cp.plan_date,
            cp.outfit_id,
            o.outfit_name,
            o.occasion
     FROM calendar_plans cp
     INNER JOIN outfits o
         ON cp.outfit_id = o.outfit_id
        AND cp.user_id = o.user_id
     WHERE cp.user_id = ?
       AND cp.plan_date BETWEEN ? AND ?
     ORDER BY cp.plan_date ASC'
);

$stmt->execute([
    $_SESSION['user_id'],
    $monday->format('Y-m-d'),
    $sunday->format('Y-m-d')
]);

$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Group saved plans by their date
$plans = [];

foreach ($rows as $row) {
    $plans[$row['plan_date']] = $row;
}

// Confirmed wear records for this week. Match by BOTH date and outfit.
// A calendar plan itself is not evidence that the outfit was worn.
$worn_stmt = $pdo->prepare(
    'SELECT worn_on, outfit_id
     FROM wear_logs
     WHERE user_id = ?
       AND worn_on BETWEEN ? AND ?'
);
$worn_stmt->execute([
    $_SESSION['user_id'],
    $monday->format('Y-m-d'),
    $sunday->format('Y-m-d')
]);
$worn_by_date = [];
foreach ($worn_stmt->fetchAll(PDO::FETCH_ASSOC) as $wornRow) {
    if ($wornRow['outfit_id'] !== null) {
        $worn_by_date[$wornRow['worn_on']][(int) $wornRow['outfit_id']] = true;
    }
}

/* Retrieve clothing images for planned outfits */

$preview_stmt = $pdo->prepare(
    'SELECT cp.plan_date,
            c.clothing_name,
            c.image_path
     FROM calendar_plans cp
     INNER JOIN outfits o
         ON cp.outfit_id = o.outfit_id
        AND cp.user_id = o.user_id
     INNER JOIN outfit_items oi
         ON oi.outfit_id = o.outfit_id
     INNER JOIN clothing_items c
         ON c.clothing_id = oi.clothing_id
        AND c.user_id = cp.user_id
     WHERE cp.user_id = ?
       AND cp.plan_date BETWEEN ? AND ?
     ORDER BY cp.plan_date, c.clothing_id'
);

$preview_stmt->execute([
    $_SESSION['user_id'],
    $monday->format('Y-m-d'),
    $sunday->format('Y-m-d')
]);

$preview_by_date = [];
$preview_count_by_date = [];

foreach ($preview_stmt->fetchAll(PDO::FETCH_ASSOC) as $clothing) {

    $date = $clothing['plan_date'];

    $preview_count_by_date[$date] =
        ($preview_count_by_date[$date] ?? 0) + 1;

    if (!isset($preview_by_date[$date])) {
        $preview_by_date[$date] = [];
    }

    // Only display the first 3 clothing images
    if (count($preview_by_date[$date]) < 3) {
        $preview_by_date[$date][] = $clothing;
    }
}

$saved = isset($_GET['saved']);
$removed = isset($_GET['removed']);
$worn_saved = isset($_GET['worn']);
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Outfit Planner | What to Wear?</title>

    <link rel="stylesheet"
          href="../assets/css/style.css">
</head>

<body>
<?php $siteNavActive = 'planner'; require __DIR__ . '/../includes/site_nav.php'; ?>

<div class="planner-container" id="main-content">

    <!-- Header -->
    <header class="planner-header">

        <div>
            <a href="../dashboard.php" class="back-link">
                ← Back to Dashboard
            </a>

            <h1>Outfit Planner</h1>

            <p>
                Plan your outfits for the week ahead.
            </p>
        </div>

        <a href="../outfits/index.php"
           class="planner-outfits-link">
            My Outfits
        </a>

    </header>

    <!-- Feedback -->
    <?php if ($saved): ?>
        <div class="success-box">
            Outfit plan saved successfully!
        </div>
    <?php endif; ?>

    <?php if ($removed): ?>
        <div class="success-box">
            Outfit plan removed successfully!
        </div>
    <?php endif; ?>

    <?php if ($worn_saved): ?>
        <div class="success-box" role="status">
            Outfit recorded as worn successfully!
        </div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="error-box">
            <p><?= e($error) ?></p>
        </div>
    <?php endif; ?>

    <!-- Week Navigation -->
    <div class="planner-week-nav">

        <a
            href="index.php?week=<?= e(
                $previous_monday->format('Y-m-d')
            ) ?>"
            class="planner-nav-btn"
        >
            ← Previous
        </a>

        <div class="planner-week-title">
            <h2>
                <?= e($monday->format('j M')) ?>
                –
                <?= e($sunday->format('j M Y')) ?>
            </h2>

            <?php
            // Get the Monday of the actual current week
            $currentMonday = $today->modify('monday this week');

            // Check if the displayed week is the current week
            $isCurrentWeek =
                $monday->format('Y-m-d') ===
                $currentMonday->format('Y-m-d');
            ?>

            <?php if ($isCurrentWeek): ?>
                <span class="planner-week-status">
                    Current Week
                </span>
            <?php endif; ?>
        </div>


        <a
            href="index.php?week=<?= e(
                $next_monday->format('Y-m-d')
            ) ?>"
            class="planner-nav-btn"
        >
            Next →
        </a>

    </div>

    <!-- No Outfits Yet -->
    <?php if (empty($outfits)): ?>

        <div class="planner-empty-notice">
            <h3>You haven't created any outfits yet</h3>

            <p>
                Create a saved outfit first,
                then assign it to your calendar.
            </p>

            <a href="../outfits/create.php"
               class="add-clothing-btn">
                + Create Outfit
            </a>
        </div>

    <?php endif; ?>

    <!-- Seven-Day Calendar -->
    <div class="planner-grid">

        <?php foreach ($days as $day): ?>

            <?php
                $date_key = $day->format('Y-m-d');

                $plan = $plans[$date_key] ?? null;

                $is_today =
                    $date_key === $today->format('Y-m-d');

                $is_past = $day < $today;

                /* Check whether this calendar day is the user's birthday */
                $is_birthday = $birthdayMd !== ''
                    && $day->format('m-d') === $birthdayMd;

                $is_worn = $plan && isset(
                    $worn_by_date[$date_key][(int) $plan['outfit_id']]
                );

            ?>

            <article class="planner-day-card
                <?= $is_today ? 'planner-day-today' : '' ?>">

                <div class="planner-day-heading">

                    <span class="planner-day-name">
                        <?= e($day->format('D')) ?>
                    </span>

                    <strong class="planner-day-date">
                        <?= e($day->format('j M')) ?>
                    </strong>

                    <?php if ($is_today): ?>
                        <span class="planner-today-badge">
                            Today
                        </span>
                    <?php endif; ?>

                    <?php if ($is_birthday): ?>
                        <span class="planner-birthday-badge">
                            🎂 My Birthday!
                        </span>
                    <?php endif; ?>


                </div>

                <!-- Current Plan -->
                <div class="planner-current-plan">

                    <?php if ($plan): ?>

                        <span class="planner-plan-label">
                            Planned Outfit
                        </span>

                        <h3>
                            <?= e($plan['outfit_name']) ?>
                        </h3>

                        <?php if (!empty($plan['occasion'])): ?>

                            <span class="planner-occasion">
                                <?= e($plan['occasion']) ?>
                            </span>

                        <?php endif; ?>

                        <!-- Preview clothing items in the planned outfit -->

                        <?php
                            $preview_items = $preview_by_date[$date_key] ?? [];
                        ?>

                        <?php if (!empty($preview_items)): ?>

                            <div class="planner-outfit-preview">

                                <?php foreach ($preview_items as $clothing): ?>

                                    <div class="planner-outfit-thumb">

                                        <?php if (!empty($clothing['image_path'])): ?>

                                            <img
                                                src="../<?= e($clothing['image_path']) ?>"
                                                alt="<?= e($clothing['clothing_name']) ?>"
                                                title="<?= e($clothing['clothing_name']) ?>"
                                                loading="lazy"
                                            >

                                        <?php else: ?>

                                            <span>No photo</span>

                                        <?php endif; ?>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                            <?php
                                $extra = ($preview_count_by_date[$date_key] ?? 0)
                                    - count($preview_items);
                            ?>

                            <?php if ($extra > 0): ?>
                                <p class="planner-preview-more">
                                    +<?= (int) $extra ?> more item<?= $extra === 1 ? '' : 's' ?>
                                </p>
                            <?php endif; ?>

                        <?php endif; ?>


                    <?php else: ?>

                        <span class="planner-plan-label">
                            No outfit planned
                        </span>

                        <p>
                            Choose an outfit to plan this day.
                        </p>

                    <?php endif; ?>

                </div>

                <!-- Schedule future outfits; record confirmed wear for today/past days -->
                <div class="planner-day-controls">

                    <?php if ($is_past && !$plan): ?>
                        <div class="planner-past-message">
                            Past date — planning unavailable
                        </div>
                    <?php elseif (!$is_past && !$is_worn): ?>
                        <a
                            href="../outfits/index.php?select_date=<?= e($date_key) ?>"
                            class="planner-choose-btn"
                        >
                            <?= $plan ? 'Change Outfit' : 'Choose Outfit' ?>
                        </a>
                    <?php endif; ?>

                    <?php if ($plan): ?>
                        <?php if ($is_worn): ?>
                            <div class="planner-worn-status" role="status">
                                ✓ Recorded as Worn
                            </div>
                        <?php elseif ($is_past || $is_today): ?>
                            <form
                                method="GET"
                                action="../usage/confirm.php"
                                class="planner-worn-form"
                            >
                                <input
                                    type="hidden"
                                    name="outfit_id"
                                    value="<?= (int) $plan['outfit_id'] ?>"
                                >

                                <input
                                    type="hidden"
                                    name="worn_on"
                                    value="<?= e($date_key) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="return_week"
                                    value="<?= e($monday->format('Y-m-d')) ?>"
                                >

                                <button
                                    type="submit"
                                    class="planner-worn-btn"
                                >
                                    Record as Worn
                                </button>
                            </form>

                        <?php endif; ?>

                        <?php if (!$is_past && !$is_today): ?>
                            <!-- Clearing is still useful for future plans. -->
                            <form
                                method="POST"
                                action="index.php?week=<?= e($monday->format('Y-m-d')) ?>"
                                class="planner-clear-form"
                            >
                                <input type="hidden" name="csrf_token"
                                       value="<?= e($_SESSION['calendar_csrf_token']) ?>">
                                <input type="hidden" name="plan_date"
                                       value="<?= e($date_key) ?>">
                                <button type="submit" name="action" value="remove"
                                        class="planner-remove-btn"
                                        onclick="return confirm('Clear this planned outfit?');">
                                    Clear Plan
                                </button>
                            </form>
                        <?php endif; ?>
                    <?php endif; ?>

                </div>

            </article>

        <?php endforeach; ?>

    </div>

</div>

</body>
</html>