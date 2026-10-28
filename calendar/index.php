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

$saved = isset($_GET['saved']);
$removed = isset($_GET['removed']);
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

<div class="planner-container">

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

            <a href="index.php" class="planner-today-link">
                Current Week
            </a>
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

                    <?php else: ?>

                        <span class="planner-plan-label">
                            No outfit planned
                        </span>

                        <p>
                            Choose an outfit to plan this day.
                        </p>

                    <?php endif; ?>

                </div>

                <!-- Visual outfit selection and clear action -->
                <div class="planner-day-controls">

                    <?php if (!empty($outfits)): ?>
                        <a
                            class="planner-choose-btn"
                            href="../outfits/index.php?select_date=<?= e($date_key) ?>"
                        >
                            <?= $plan ? 'Change Outfit' : 'Choose Outfit' ?>
                        </a>
                    <?php endif; ?>

                    <?php if ($plan): ?>
                        <form
                            method="POST"
                            action="index.php?week=<?= e($monday->format('Y-m-d')) ?>"
                            class="planner-clear-form"
                        >
                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e($_SESSION['calendar_csrf_token']) ?>"
                            >

                            <input
                                type="hidden"
                                name="plan_date"
                                value="<?= e($date_key) ?>"
                            >

                            <button
                                type="submit"
                                name="action"
                                value="remove"
                                class="planner-remove-btn"
                                onclick="return confirm('Clear this planned outfit?');"
                            >
                                Clear Plan
                            </button>
                        </form>
                    <?php endif; ?>

                </div>

            </article>

        <?php endforeach; ?>

    </div>

</div>

</body>
</html>
