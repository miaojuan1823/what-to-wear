<?php
require_once __DIR__ . '/../includes/session.php';
requireLogin();
require_once __DIR__ . '/../config/database.php';

function wearEsc($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$timezone = new DateTimeZone('Asia/Kuala_Lumpur');
$today = new DateTimeImmutable('today', $timezone);
$todayString = $today->format('Y-m-d');
$userId = (int) $_SESSION['user_id'];
$error = '';

// This page is only an outfit picker. confirm.php handles verified wear saving.
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit('Please use the confirmation page to record an outfit.');
}

// Part 4 — Load the user's saved outfits and one picture per outfit.
$stmt = $pdo->prepare(
    'SELECT o.outfit_id, o.outfit_name, o.occasion,
            COUNT(c.clothing_id) AS item_count,
            MIN(c.image_path) AS preview_image
     FROM outfits o
     LEFT JOIN outfit_items oi ON oi.outfit_id = o.outfit_id
     LEFT JOIN clothing_items c
         ON c.clothing_id = oi.clothing_id AND c.user_id = o.user_id
     WHERE o.user_id = ?
     GROUP BY o.outfit_id, o.outfit_name, o.occasion
     ORDER BY o.outfit_id DESC'
);
$stmt->execute([$userId]);
$outfits = $stmt->fetchAll(PDO::FETCH_ASSOC);
// An outfit can be worn on many dates, but only once per selected date.
// Load only THIS user's confirmed outfit/date pairs for the date-aware picker.
$stmt = $pdo->prepare(
    'SELECT outfit_id, worn_on
     FROM wear_logs
     WHERE user_id = ? AND outfit_id IS NOT NULL'
);
$stmt->execute([$userId]);
$recordedByDate = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $recorded) {
    $recordedByDate[$recorded['worn_on']][] = (int) $recorded['outfit_id'];
}

// Only the outfit actually planned for a date should appear in this picker.
// A date with no plan will have no available outfit to record.
$stmt = $pdo->prepare(
    'SELECT plan_date, outfit_id
     FROM calendar_plans
     WHERE user_id = ? AND plan_date <= ?'
);
$stmt->execute([$userId, $todayString]);
$plannedByDate = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $planned) {
    $plannedByDate[(string) $planned['plan_date']] = (int) $planned['outfit_id'];
}

$dateCandidate = $_GET['worn_on'] ?? null;
$submittedDate = $todayString;
if (is_string($dateCandidate)) {
    $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $dateCandidate, $timezone);
    if ($parsedDate && $parsedDate->format('Y-m-d') === $dateCandidate
        && $parsedDate <= $today) {
        $submittedDate = $dateCandidate;
    }
}

// A previous selection can be restored when a user returns to this page.
$submittedId = filter_var($_GET['outfit_id'] ?? null, FILTER_VALIDATE_INT);

// Set initial HTML visibility correctly even before JavaScript runs.
$initialPlannedId = $plannedByDate[$submittedDate] ?? null;
$hasAvailablePlannedOutfit = false;
foreach ($outfits as $outfit) {
    if ($initialPlannedId !== null
        && (int) $outfit['outfit_id'] === $initialPlannedId
        && (int) $outfit['item_count'] > 0
        && !in_array($initialPlannedId, $recordedByDate[$submittedDate] ?? [], true)) {
        $hasAvailablePlannedOutfit = true;
        break;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Record Outfit as Worn | What to Wear?</title>
  <link rel="stylesheet" href="../assets/css/style.css">
  <style>
      .wear-page {
          max-width: 1050px;
          margin: 0 auto;
          padding: 42px 20px 80px;
      }

      .wear-page h1 {
          color: #64313E;
          margin: 22px 0 8px;
      }

      .wear-intro {
          color: #73717A;
          line-height: 1.6;
      }

      .wear-panel {
          background: #fff;
          border: 1px solid #E6E3E6;
          border-radius: 18px;
          padding: 26px;
          margin-top: 24px;
      }

      .wear-panel h2 {
          margin-top: 0;
          color: #2B2D42;
          font-size: 20px;
      }

      .wear-panel form {
          margin-top: 0;
      }

      .wear-date {
          display: block;
          width: 100%;
          max-width: 310px;
      }

      .wear-grid {
          display: grid;
          grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
          gap: 16px;
          margin: 18px 0 22px;
      }

      .wear-card {
          display: block;
          cursor: pointer;
          background: #fff;
          border: 2px solid #E6E3E6;
          border-radius: 14px;
          overflow: hidden;
      }

      .wear-card:has(input:checked) {
          border-color: #64313E;
          background: #FBF5F7;
      }

      .wear-card:has(input:focus-visible) {
          outline: 3px solid #C1DBE8;
          outline-offset: 2px;
      }

      .wear-photo {
          height: 158px;
          background: #F7F8F9;
          display: flex;
          align-items: center;
          justify-content: center;
          color: #73717A;
      }

      .wear-photo img {
          width: 100%;
          height: 100%;
          object-fit: contain;
      }

      .wear-card-info {
          padding: 14px;
      }

      .wear-card-info input[type="radio"] {
          width: auto;
          margin: 0 8px 0 0;
          accent-color: #64313E;
      }

      .wear-card-info strong {
          color: #2B2D42;
          font-size: 14px;
      }

      .wear-card-info small {
          display: block;
          margin: 8px 0 0 26px;
          color: #73717A;
      }

      .wear-card--disabled {
          opacity: .6;
          cursor: not-allowed;
      }

      .wear-card[hidden], .wear-unavailable[hidden] {
          display: none !important;
      }

      .wear-form-btn {
          width: auto;
          min-width: 205px;
      }

      .wear-form-btn:disabled {
          opacity: .5;
          cursor: not-allowed;
      }

      .wear-unavailable {
          margin: 0 0 18px;
          padding: 13px 16px;
          border-radius: 10px;
          background: #E8F3F8;
          color: #2B2D42;
      }

      .wear-help {
          margin-top: 10px;
          color: #73717A;
          font-size: 13px;
      }

      .wear-alert {
          margin-top: 18px;
          padding: 14px 16px;
          border-radius: 10px;
      }

      .wear-alert--error {
          color: #B42318;
          background: #FFF0F0;
      }

      .wear-alert--success {
          color: #2B2D42;
          background: #E8F3F8;
      }

      .usage-empty-state {
          background: #E8F3F8;
          border: 1px solid #CFE2EC;
          border-radius: 16px;
          padding: 28px 24px;
          text-align: center;
          margin-top: 12px;
      }

      .usage-empty-state[hidden] {
          display: none !important;
      }

      .usage-empty-icon {
          font-size: 34px;
          margin-bottom: 12px;
      }

      .usage-empty-state h3 {
          margin: 0 0 10px;
          color: #2B2D42;
          font-size: 22px;
          font-weight: 700;
      }

      .usage-empty-state p {
          margin: 0 0 18px;
          color: #73717A;
          font-size: 15px;
          line-height: 1.6;
      }

      .usage-empty-btn {
          display: inline-flex;
          align-items: center;
          justify-content: center;
          padding: 12px 20px;
          border-radius: 10px;
          background: #64313E;
          color: #FFFFFF;
          text-decoration: none;
          font-weight: 700;
          transition: background 0.2s ease;
      }

      .usage-empty-btn:hover {
          background: #4D2530;
      }

      .usage-empty-btn:focus-visible {
          outline: 3px solid #C1DBE8;
          outline-offset: 3px;
      }

      @media (max-width: 560px) {
          .wear-panel {
              padding: 18px;
          }
          .wear-form-btn {
              width: 100%;
          }
      }
  </style>
</head>
<body>
<?php $siteNavActive = 'usage'; require __DIR__ . '/../includes/site_nav.php'; ?>
<main class="wear-page" id="main-content">
  <a href="overview.php" class="back-link">← Back to Usage &amp; Review</a>
  <h1>Record Outfit as Worn</h1>
  <p class="wear-intro">Record an outfit you actually wore. Only outfits planned on the calendar for the selected date are available. A plan alone does not count as wearing it.</p>

  <?php if (isset($_GET['recorded'])): ?>
    <div class="wear-alert wear-alert--success" role="status">Outfit successfully recorded as worn!</div>
  <?php endif; ?>
  <?php if ($error !== ''): ?>
    <div class="wear-alert wear-alert--error" role="alert"><?= wearEsc($error) ?></div>
  <?php endif; ?>

  <section class="wear-panel">
    <h2>Choose a wear date and planned outfit</h2>
    <?php if (!$outfits): ?>
      <p>No saved outfits yet. <a href="../outfits/create.php">Create your first outfit</a>.</p>
    <?php else: ?>
      <!-- This form ONLY navigates to confirm.php. Saving happens there via POST. -->
      <form method="GET" action="confirm.php" id="wearSelectionForm">
        <label for="worn_on">Date actually worn</label>
        <input class="wear-date" type="date" id="worn_on" name="worn_on"
               max="<?= wearEsc($todayString) ?>" value="<?= wearEsc($submittedDate) ?>" required>
        <p class="wear-help">Today or an earlier date only. You cannot record future wear.</p>

        <h2>Which planned outfit did you wear?</h2>
        <div class="wear-grid">
          <?php foreach ($outfits as $outfit): ?>
            <?php
              $empty = (int) $outfit['item_count'] === 0;
              $outfitId = (int) $outfit['outfit_id'];
              $isPlanned = ($plannedByDate[$submittedDate] ?? null) === $outfitId;
              $alreadyWorn = in_array(
                  $outfitId,
                  $recordedByDate[$submittedDate] ?? [],
                  true
              );
              $hideOutfit = !$isPlanned || $alreadyWorn;
            ?>
            <label class="wear-card<?= $empty ? ' wear-card--disabled' : '' ?>"
                   data-outfit-id="<?= (int) $outfit['outfit_id'] ?>"
                   data-empty="<?= $empty ? '1' : '0' ?>"
                   <?= $hideOutfit ? 'hidden' : '' ?>>
              <div class="wear-photo">
                <?php if (!empty($outfit['preview_image'])): ?>
                  <img src="../<?= wearEsc($outfit['preview_image']) ?>"
                       alt="Clothing preview for <?= wearEsc($outfit['outfit_name']) ?>" loading="lazy">
                <?php else: ?>No clothing photo<?php endif; ?>
              </div>
              <div class="wear-card-info">
                <input type="radio" name="outfit_id" value="<?= (int) $outfit['outfit_id'] ?>"
                       <?= ($empty || $hideOutfit) ? 'disabled' : '' ?>
                       <?= (!$empty && !$hideOutfit && (int) $submittedId === $outfitId) ? 'checked' : '' ?>
                       required>
                <strong><?= wearEsc($outfit['outfit_name']) ?></strong>
                <small><?= (int) $outfit['item_count'] ?> clothing item(s)<?= $empty ? ' · Empty outfit' : '' ?><?= !empty($outfit['occasion']) ? ' · ' . wearEsc($outfit['occasion']) : '' ?></small>
              </div>
            </label>
          <?php endforeach; ?>
        </div>
        <div id="wearNoAvailable" class="usage-empty-state" role="status"
             <?= $hasAvailablePlannedOutfit ? 'hidden' : '' ?>>
            <div class="usage-empty-icon" aria-hidden="true">📅</div>
            <h3 id="wearEmptyTitle">No outfit available for this date</h3>
            <p id="wearEmptyMessage">
                Choose another date with a planned outfit, or plan an outfit for today or a future date.
            </p>
            <a id="wearEmptyAction" href="../calendar/index.php" class="usage-empty-btn">
                Plan Outfit Now
            </a>
        </div>
        <button class="wear-form-btn" id="wearContinueBtn" type="submit"
                <?= $hasAvailablePlannedOutfit ? '' : 'disabled' ?>>
          Review &amp; Confirm Wear
        </button>
      </form>
    <?php endif; ?>
  </section>
</main>
<script>
// Update the outfit picker as soon as the user changes the wear date.
// The database and confirm.php still enforce the duplicate restriction.
(() => {
  const dateInput = document.getElementById('worn_on');
  const cards = document.querySelectorAll('.wear-card[data-outfit-id]');
  const noAvailable = document.getElementById('wearNoAvailable');
  const emptyTitle = document.getElementById('wearEmptyTitle');
  const emptyMessage = document.getElementById('wearEmptyMessage');
  const emptyAction = document.getElementById('wearEmptyAction');
  const continueButton = document.getElementById('wearContinueBtn');
  if (!dateInput || !noAvailable || !continueButton) return;

  const alreadyRecorded = <?= json_encode($recordedByDate,
      JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}' ?>;
  const plannedByDate = <?= json_encode($plannedByDate,
      JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}' ?>;

  function updateOutfitsForDate() {
    const wornIds = new Set(alreadyRecorded[dateInput.value] || []);
    const plannedId = Number(plannedByDate[dateInput.value] || 0);
    let availableCount = 0;

    cards.forEach(card => {
      const radio = card.querySelector('input[name="outfit_id"]');
      const outfitId = Number(card.dataset.outfitId);
      const isPlanned = plannedId > 0 && outfitId === plannedId;
      const recorded = wornIds.has(outfitId);
      const empty = card.dataset.empty === '1';
      card.hidden = !isPlanned || recorded;
      if (radio) {
        radio.disabled = !isPlanned || recorded || empty;
        if (radio.disabled) radio.checked = false;
      }
      if (isPlanned && !recorded && !empty) availableCount++;
    });

    noAvailable.hidden = availableCount > 0;
    continueButton.disabled = availableCount === 0;

    if (availableCount === 0 && emptyTitle && emptyMessage && emptyAction) {
      if (plannedId > 0 && wornIds.has(plannedId)) {
        emptyTitle.textContent = 'Already recorded as worn';
        emptyMessage.textContent = 'This date’s planned outfit is already in your wear history. Choose another date to record a different wear.';
        emptyAction.href = 'history.php';
        emptyAction.textContent = 'View Wear History';
      } else if (plannedId > 0) {
        emptyTitle.textContent = 'Planned outfit unavailable';
        emptyMessage.textContent = 'The planned outfit has no available clothing items. Check your saved outfits before recording a wear.';
        emptyAction.href = '../outfits/index.php';
        emptyAction.textContent = 'View My Outfits';
      } else {
        emptyTitle.textContent = 'No outfit planned for this date';
        emptyMessage.textContent = 'Choose another date with a plan, or plan an outfit for today or a future date.';
        emptyAction.href = '../calendar/index.php';
        emptyAction.textContent = 'Plan Outfit Now';
      }
    }
  }

  dateInput.addEventListener('change', updateOutfitsForDate);
  dateInput.addEventListener('input', updateOutfitsForDate);
  updateOutfitsForDate();
})();
</script>
</body>
</html>
