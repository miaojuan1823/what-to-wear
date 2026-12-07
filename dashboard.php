<?php
require_once __DIR__ . '/includes/session.php';
requireLogin();
require_once __DIR__ . '/config/database.php';

function dashboardEsc($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$timezone = new DateTimeZone('Asia/Kuala_Lumpur');
$today = new DateTimeImmutable('today', $timezone);
$todayString = $today->format('Y-m-d');
$userId = (int) $_SESSION['user_id'];
$firstName = explode(' ', trim((string) ($_SESSION['full_name'] ?? 'there')))[0] ?: 'there';

// The calendar month can be browsed without changing today's outfit card.
$selectedMonth = $_GET['month'] ?? $today->format('Y-m');
$monthDate = null;
if (is_string($selectedMonth) && preg_match('/\\A20\\d{2}-(0[1-9]|1[0-2])\\z/', $selectedMonth)) {
    $candidate = DateTimeImmutable::createFromFormat('!Y-m', $selectedMonth, $timezone);
    if ($candidate && $candidate->format('Y-m') === $selectedMonth) {
        $monthDate = $candidate;
    }
}
$monthDate ??= $today->modify('first day of this month');
$monthStart = $monthDate->format('Y-m-d');
$monthEnd = $monthDate->modify('+1 month')->format('Y-m-d');
$previousMonth = $monthDate->modify('-1 month')->format('Y-m');
$nextMonth = $monthDate->modify('+1 month')->format('Y-m');

$calendarPlans = [];
$todayPlan = null;
$todayItems = [];
$recentClothes = [];
$wardrobeCount = 0;
$outfitCount = 0;
$wearCountThisMonth = 0;
$dataError = '';
$birthdayMd = '';

try {
    // Get the user's birthday from My Profile
    $birthdayStmt = $pdo->prepare(
        'SELECT birthday_md
         FROM users
         WHERE user_id = ?
         LIMIT 1'
    );

    $birthdayStmt->execute([$userId]);
    $savedBirthday = $birthdayStmt->fetchColumn();

    if (
        is_string($savedBirthday) &&
        preg_match('/^\d{2}-\d{2}$/', $savedBirthday) &&
        checkdate(
            (int) substr($savedBirthday, 0, 2),
            (int) substr($savedBirthday, 3, 2),
            2000
        )
    ) {
        $birthdayMd = $savedBirthday;
    }

    // Calendar indicators are based on saved plans, not confirmed wears.
    $stmt = $pdo->prepare(
        'SELECT cp.plan_date, o.outfit_name
         FROM calendar_plans cp
         INNER JOIN outfits o ON o.outfit_id = cp.outfit_id AND o.user_id = cp.user_id
         WHERE cp.user_id = ? AND cp.plan_date >= ? AND cp.plan_date < ?'
    );
    $stmt->execute([$userId, $monthStart, $monthEnd]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $calendarPlans[(string) $row['plan_date']] = (string) $row['outfit_name'];
    }

    // Today's planned outfit, if one exists. This is NOT an AI recommendation.
    $stmt = $pdo->prepare(
        'SELECT o.outfit_id, o.outfit_name, o.occasion,
                EXISTS(SELECT 1 FROM wear_logs wl
                       WHERE wl.user_id = cp.user_id AND wl.outfit_id = cp.outfit_id
                             AND wl.worn_on = cp.plan_date) AS recorded
         FROM calendar_plans cp
         INNER JOIN outfits o ON o.outfit_id = cp.outfit_id AND o.user_id = cp.user_id
         WHERE cp.user_id = ? AND cp.plan_date = ? LIMIT 1'
    );
    $stmt->execute([$userId, $todayString]);
    $todayPlan = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($todayPlan !== null) {
        $stmt = $pdo->prepare(
            'SELECT c.clothing_name, c.category, c.color, c.image_path
             FROM outfit_items oi
             INNER JOIN clothing_items c ON c.clothing_id = oi.clothing_id AND c.user_id = ?
             WHERE oi.outfit_id = ?
             ORDER BY c.category, c.clothing_name LIMIT 8'
        );
        $stmt->execute([$userId, $todayPlan['outfit_id']]);
        $todayItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    $stmt = $pdo->prepare(
        'SELECT clothing_id, clothing_name, category, color, image_path
         FROM clothing_items WHERE user_id = ? ORDER BY clothing_id DESC LIMIT 3'
    );
    $stmt->execute([$userId]);
    $recentClothes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM clothing_items WHERE user_id = ?');
    $stmt->execute([$userId]);
    $wardrobeCount = (int) $stmt->fetchColumn();
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM outfits WHERE user_id = ?');
    $stmt->execute([$userId]);
    $outfitCount = (int) $stmt->fetchColumn();
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM wear_logs WHERE user_id = ? AND worn_on >= ? AND worn_on < ?'
    );
    $stmt->execute([$userId, $today->format('Y-m-01'), $today->modify('first day of next month')->format('Y-m-d')]);
    $wearCountThisMonth = (int) $stmt->fetchColumn();
} catch (PDOException $error) {
    error_log('Dashboard data load failed: ' . $error->getMessage());
    $dataError = 'Some dashboard information is temporarily unavailable.';
}

// Keep weather entirely optional: the full weather page has location controls.
// On the dashboard, Kuala Lumpur is explicitly labelled as the default city.
$weatherReading = null;
$cacheKey = 'dashboard_weather_kl';
$cached = $_SESSION[$cacheKey] ?? null;
if (is_array($cached) && isset($cached['at']) && array_key_exists('data', $cached)
    && (time() - (int) $cached['at'] < ($cached['data'] === null ? 120 : 600))) {
    $weatherReading = $cached['data'];
} elseif (function_exists('curl_init')) {
    $weatherUrl = 'https://api.open-meteo.com/v1/forecast?'
        . http_build_query([
            'latitude' => 3.1390, 'longitude' => 101.6869,
            'current' => 'temperature_2m,weather_code',
            'timezone' => 'Asia/Kuala_Lumpur',
            'forecast_days' => 1,
        ]);
    $ch = curl_init($weatherUrl);
    if ($ch !== false) {
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 4,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (is_string($response) && $status === 200) {
            $decoded = json_decode($response, true);
            if (isset($decoded['current']['temperature_2m'])
                && is_numeric($decoded['current']['temperature_2m'])) {
                $weatherReading = [
                    'temperature' => round((float) $decoded['current']['temperature_2m']),
                    'code' => (int) ($decoded['current']['weather_code'] ?? 0),
                ];
                $_SESSION[$cacheKey] = ['at' => time(), 'data' => $weatherReading];
            }
        }
    }
}
// Avoid repeating a slow failed weather request on each dashboard refresh.
if ($weatherReading === null && (!is_array($cached) || !isset($cached['at'])
    || time() - (int) $cached['at'] >= 120)) {
    $_SESSION[$cacheKey] = ['at' => time(), 'data' => null];
}
$weatherCode = (int) ($weatherReading['code'] ?? 0);
$weatherSymbol = $weatherCode >= 51 ? '☂' : ($weatherCode >= 2 ? '☁' : '☀');
$weatherDescription = $weatherCode >= 80 ? 'Showers possible'
    : ($weatherCode >= 51 ? 'Rain possible'
    : ($weatherCode >= 2 ? 'Cloudy or partly cloudy' : 'Clear conditions'));

$firstWeekday = (int) $monthDate->format('w'); // Sunday-first calendar like the wireframe
$daysInMonth = (int) $monthDate->format('t');
$numberOfCells = (int) (ceil(($firstWeekday + $daysInMonth) / 7) * 7);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | What to Wear?</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<?php $siteNavActive = 'dashboard'; require __DIR__ . '/includes/site_nav.php'; ?>
<main class="wtw-dashboard" id="main-content">
    <div class="wtw-dashboard-intro">
        <div>
            <p class="wtw-eyebrow">YOUR PERSONAL WARDROBE</p>
            <h1>How are you feeling today, <?= dashboardEsc($firstName) ?>?</h1>
            <p>Check your plan for today, explore your wardrobe, and find your next outfit.</p>
        </div>
        <a class="ui-btn ui-btn-primary" href="outfits/create.php">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
            Create a New Outfit
        </a>
    </div>
    <?php if ($dataError !== ''): ?>
        <p class="wtw-dashboard-alert" role="alert"><?= dashboardEsc($dataError) ?></p>
    <?php endif; ?>

    <div class="wtw-dashboard-grid">
        <div class="wtw-dashboard-left">
            <section class="wtw-dash-panel wtw-weather-panel" aria-labelledby="dashboard-weather-heading">
                <div class="wtw-weather-mark" aria-hidden="true"><?= $weatherSymbol ?></div>
                <div class="wtw-weather-details">
                    <p class="wtw-eyebrow" id="dashboard-weather-heading">TODAY’S WEATHER</p>
                    <?php if ($weatherReading !== null): ?>
                        <p class="wtw-weather-temperature"><?= (int) $weatherReading['temperature'] ?><span>°C</span></p>
                        <p class="wtw-weather-place">Kuala Lumpur <span>(default city)</span></p>
                        <p class="wtw-muted"><?= dashboardEsc($weatherDescription) ?></p>
                    <?php else: ?>
                        <p class="wtw-weather-temperature wtw-weather-unavailable">Weather unavailable</p>
                        <p class="wtw-weather-place">Kuala Lumpur <span>(default city)</span></p>
                    <?php endif; ?>
                    <a href="weather/index.php" class="wtw-small-link">View forecast &amp; choose a location →</a>
                </div>
            </section>

            <section class="wtw-dash-panel wtw-calendar-panel" aria-labelledby="dashboard-calendar-heading">
                <div class="wtw-panel-heading">
                    <h2 id="dashboard-calendar-heading">Calendar</h2>
                    <span class="wtw-small-badge"><?= count($calendarPlans) ?> planned</span>
                </div>
                <div class="wtw-calendar-box">
                    <div class="wtw-calendar-controls">
                        <a href="dashboard.php?month=<?= $previousMonth ?>" aria-label="Previous month" class="wtw-calendar-nav">‹</a>
                        <strong><?= dashboardEsc($monthDate->format('F Y')) ?></strong>
                        <a href="dashboard.php?month=<?= $nextMonth ?>" aria-label="Next month" class="wtw-calendar-nav">›</a>
                    </div>
                    <div class="wtw-calendar-weekdays" aria-hidden="true">
                        <?php foreach (['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'] as $dayName): ?>
                            <span><?= $dayName ?></span>
                        <?php endforeach; ?>
                    </div>
                    <div class="wtw-calendar-days">
                        <?php for ($cell = 0; $cell < $numberOfCells; $cell++): ?>
                            <?php $dayNumber = $cell - $firstWeekday + 1; ?>
                            <?php if ($dayNumber < 1 || $dayNumber > $daysInMonth): ?>
                                <span class="wtw-calendar-blank" aria-hidden="true"></span>
                            <?php else: ?>
                                <?php
                                $date = $monthDate->setDate((int) $monthDate->format('Y'), (int) $monthDate->format('m'), $dayNumber);
                                $dayString = $date->format('Y-m-d');
                                $hasPlan = isset($calendarPlans[$dayString]);
                                $isToday = $dayString === $todayString;
                                $isBirthday = $birthdayMd !== ''
                                    && $date->format('m-d') === $birthdayMd;
                                $dateLabel = $date->format('j F Y');
                                ?>

                                <a
                                    class="wtw-calendar-day
                                        <?= $hasPlan ? 'has-plan' : '' ?>
                                        <?= $isToday ? 'is-today' : '' ?>
                                        <?= $isBirthday ? 'is-birthday' : '' ?>"

                                    href="calendar/index.php?week=<?= $dayString ?>"

                                    aria-label="<?= dashboardEsc(
                                        $dateLabel
                                        . ($hasPlan ? ', outfit planned' : '')
                                        . ($isToday ? ', today' : '')
                                        . ($isBirthday ? ', your birthday' : '')
                                    ) ?>"

                                    title="<?= dashboardEsc(
                                        ($isBirthday ? '🎂 My Birthday! — ' : '')
                                        . ($hasPlan
                                            ? $calendarPlans[$dayString]
                                            : 'Open outfit planner')
                                    ) ?>"

                                    <?= $isToday ? 'aria-current="date"' : '' ?>
                                >
                                    <?= $dayNumber ?>
                                </a>

                            <?php endif; ?>
                        <?php endfor; ?>
                    </div>
                </div>
                <div class="wtw-calendar-foot">
                    <span><span class="wtw-calendar-dot"></span> Planned outfit</span>
                    <span>🎂 Birthday</span>
                    <a class="wtw-small-link" href="calendar/index.php">Open Full Planner →</a>
                </div>
            </section>
        </div>

        <div class="wtw-dashboard-right">
            <section class="wtw-today-section" aria-labelledby="dashboard-outfit-heading">
                <div class="wtw-panel-heading wtw-outfit-title-row">
                    <h2 id="dashboard-outfit-heading">Today’s Outfit Combination</h2>
                    <span class="wtw-small-badge"><?= $todayPlan !== null ? ((int) $todayPlan['recorded'] === 1 ? '✓ Recorded as worn' : 'Planned for today') : 'No plan yet' ?></span>
                </div>
                <div class="wtw-dash-panel wtw-outfit-panel">
                    <?php if ($todayPlan !== null): ?>
                        <div class="wtw-outfit-summary">
                            <div>
                                <h3><?= dashboardEsc($todayPlan['outfit_name']) ?></h3>
                                <?php if (!empty($todayPlan['occasion'])): ?>
                                    <p><?= dashboardEsc($todayPlan['occasion']) ?> occasion</p>
                                <?php endif; ?>
                            </div>
                            <a class="ui-btn ui-btn-outline" href="calendar/index.php?week=<?= $todayString ?>">View Plan</a>
                        </div>
                        <?php if ($todayItems): ?>
                            <div class="wtw-outfit-items">
                                <?php foreach ($todayItems as $item): ?>
                                    <article class="wtw-clothing-tile">
                                        <div class="wtw-clothing-photo">
                                            <?php if (!empty($item['image_path'])): ?>
                                                <img src="<?= dashboardEsc($item['image_path']) ?>" alt="<?= dashboardEsc($item['clothing_name']) ?>" loading="lazy">
                                            <?php else: ?>
                                                <span>No photo</span>
                                            <?php endif; ?>
                                            <span class="wtw-category-chip"><?= dashboardEsc($item['category']) ?></span>
                                        </div>
                                        <div class="wtw-clothing-meta">
                                            <strong><?= dashboardEsc($item['clothing_name']) ?></strong>
                                            <span><?= dashboardEsc($item['color'] ?? '') ?></span>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <p class="wtw-muted">The outfit has no available clothing items.</p>
                        <?php endif; ?>
                        <?php if ((int) $todayPlan['recorded'] !== 1): ?>
                            <a class="ui-btn ui-btn-primary wtw-record-today" href="usage/index.php?worn_on=<?= $todayString ?>">Record Today’s Outfit as Worn</a>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="wtw-dash-empty">
                            <div class="wtw-dash-empty-icon" aria-hidden="true">✦</div>
                            <h3>No outfit planned for today</h3>
                            <p>Choose an outfit for today in your calendar, then return here to see the full combination.</p>
                            <a class="ui-btn ui-btn-primary" href="calendar/index.php?week=<?= $todayString ?>">Plan Today’s Outfit →</a>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <section class="wtw-recent-section" aria-labelledby="dashboard-recent-heading">
                <div class="wtw-panel-heading">
                    <h2 id="dashboard-recent-heading">Wardrobe Quick Access</h2>
                    <a class="wtw-small-link" href="wardrobe/add.php">+ Add New</a>
                </div>
                <div class="wtw-dash-panel wtw-recent-panel">
                    <?php if ($recentClothes): ?>
                        <div class="wtw-recent-grid">
                            <?php foreach ($recentClothes as $item): ?>
                                <a class="wtw-recent-item" href="wardrobe/edit.php?id=<?= (int) $item['clothing_id'] ?>">
                                    <div class="wtw-clothing-photo">
                                        <?php if (!empty($item['image_path'])): ?>
                                            <img src="<?= dashboardEsc($item['image_path']) ?>" alt="<?= dashboardEsc($item['clothing_name']) ?>" loading="lazy">
                                        <?php else: ?>
                                            <span>No photo</span>
                                        <?php endif; ?>
                                        <span class="wtw-category-chip"><?= dashboardEsc($item['category']) ?></span>
                                    </div>
                                    <strong><?= dashboardEsc($item['clothing_name']) ?></strong>
                                    <small><?= dashboardEsc($item['category']) ?></small>
                                </a>
                            <?php endforeach; ?>
                        </div>
                        <div class="wtw-recent-bottom">
                            <span><?= $wardrobeCount ?> clothing items · <?= $outfitCount ?> saved outfits</span>
                            <a class="wtw-small-link" href="wardrobe/index.php">View My Wardrobe →</a>
                        </div>
                    <?php else: ?>
                        <div class="wtw-dash-empty wtw-dash-empty-small">
                            <h3>Your wardrobe is ready for its first item</h3>
                            <p>Add a photo of a clothing item to start building outfits.</p>
                            <a class="ui-btn ui-btn-primary" href="wardrobe/add.php">Add Clothing →</a>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
    <div class="wtw-dashboard-shortcuts" aria-label="Quick actions">
        <a class="wtw-shortcut" href="usage/overview.php"><span aria-hidden="true">↗</span> Usage &amp; Review <small><?= $wearCountThisMonth ?> outfits recorded this month</small></a>
        <a class="wtw-shortcut" href="weather/index.php"><span aria-hidden="true">☁</span> Weather &amp; Outfit Suggestions <small>Explore the 7-day forecast</small></a>
    </div>
</main>
<footer class="wtw-footer">© <?= (int) $today->format('Y') ?> What to Wear? · Your personal smart wardrobe</footer>
</body>
</html>
