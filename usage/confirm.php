<?php
require_once __DIR__ . '/../includes/session.php';
requireLogin();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/photo_storage.php';

function confirmEsc($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function exactWearDate($value, DateTimeZone $timezone): ?DateTimeImmutable
{
    if (!is_string($value)) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $timezone);
    return $date && $date->format('Y-m-d') === $value ? $date : null;
}

$tz = new DateTimeZone('Asia/Kuala_Lumpur');
$today = new DateTimeImmutable('today', $tz);
$userId = (int) $_SESSION['user_id'];
$error = '';
$outfit = null;
$garments = [];
$alreadyRecorded = false;

if (empty($_SESSION['wear_csrf_token'])) {
    $_SESSION['wear_csrf_token'] = bin2hex(random_bytes(32));
}

$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$input = $isPost ? $_POST : $_GET;
$outfitId = filter_var($input['outfit_id'] ?? null, FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]);
$dateText = $input['worn_on'] ?? null;
$wornDate = exactWearDate($dateText, $tz);

$returnWeek = $input['return_week'] ?? null;
if (!exactWearDate($returnWeek, $tz)) {
    $returnWeek = null;
}
$backUrl = $returnWeek !== null
    ? '../calendar/index.php?week=' . rawurlencode($returnWeek)
    : ($wornDate !== null
        ? 'index.php?worn_on=' . rawurlencode($wornDate->format('Y-m-d'))
        : 'index.php');

if (!$outfitId) {
    $error = 'Please select an outfit first.';
} elseif (!$wornDate || $wornDate > $today) {
    $error = 'The wear date must be today or an earlier valid date.';
}

if ($isPost && $error === '') {
    $token = $_POST['csrf_token'] ?? null;
    if (!is_string($token) || !hash_equals($_SESSION['wear_csrf_token'], $token)) {
        $error = 'Your session has expired. Reload the page and try again.';
    }
}

// Only allow a wear record when this outfit matches this user's calendar plan.
// Check on both GET and POST; hiding cards in index.php alone is not sufficient.
if ($error === '') {
    $stmt = $pdo->prepare(
        'SELECT outfit_id
         FROM calendar_plans
         WHERE user_id = ? AND plan_date = ?
         LIMIT 1'
    );
    $stmt->execute([$userId, $dateText]);
    $plannedOutfitId = $stmt->fetchColumn();

    if ($plannedOutfitId === false) {
        $error = 'No outfit was planned for this date. Visit Outfit Planner first.';
    } elseif ((int) $plannedOutfitId !== (int) $outfitId) {
        $error = 'This is not the outfit planned for the selected date.';
    }
}

// Never display or record someone else's outfit.
if ($error === '') {
    $stmt = $pdo->prepare(
        'SELECT outfit_id, outfit_name, occasion FROM outfits WHERE outfit_id = ? AND user_id = ?'
    );
    $stmt->execute([$outfitId, $userId]);
    $outfit = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$outfit) {
        $error = 'This outfit was not found in your account.';
    } else {
        $stmt = $pdo->prepare(
            'SELECT c.clothing_id, c.clothing_name, c.category, c.image_path
             FROM outfit_items oi
             INNER JOIN clothing_items c ON c.clothing_id = oi.clothing_id
             WHERE oi.outfit_id = ? AND c.user_id = ?
             ORDER BY c.category, c.clothing_name, c.clothing_id'
        );
        $stmt->execute([$outfitId, $userId]);
        $garments = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!$garments) {
            $error = 'This outfit has no clothing items to record.';
        } else {
            $stmt = $pdo->prepare(
                'SELECT wear_id FROM wear_logs
                 WHERE user_id = ? AND outfit_id = ? AND worn_on = ? LIMIT 1'
            );
            $stmt->execute([$userId, $outfitId, $dateText]);
            $alreadyRecorded = (bool) $stmt->fetchColumn();
        }
    }
}

if ($isPost && $error === '' && $alreadyRecorded) {
    $error = 'You already recorded this outfit as worn on that date.';
}

if ($isPost && $error === '') {
    $photoFilename = null;
    $savedFile = null;
    $upload = $_FILES['wear_photo'] ?? null;

    // Optional photo: a missing file is normal; a failed upload is NOT silently ignored.
    if (is_array($upload) && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $error = 'The photo upload failed. Please choose a JPEG, PNG or WebP image under 5 MB.';
        } elseif (!is_string($upload['tmp_name'] ?? null)
                  || !is_uploaded_file($upload['tmp_name'])
                  || !is_numeric($upload['size'] ?? null)
                  || (int) $upload['size'] <= 0
                  || (int) $upload['size'] > 5 * 1024 * 1024) {
            $error = 'The photo must be a valid image smaller than 5 MB.';
        } else {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
            $allowed = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
            ];
            $dimensions = @getimagesize($upload['tmp_name']);
            if (!isset($allowed[$mime]) || $dimensions === false
                || $dimensions[0] < 1 || $dimensions[1] < 1
                || $dimensions[0] > 8000 || $dimensions[1] > 8000) {
                $error = 'Please upload a valid JPEG, PNG or WebP photo (up to 8000 × 8000 pixels).';
            } else {
                $directory = wearPhotoDirectory();
                if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
                    $error = 'Could not create the private photo folder. Check XAMPP folder permissions.';
                } else {
                    $photoFilename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
                    $savedFile = $directory . DIRECTORY_SEPARATOR . $photoFilename;
                    if (!move_uploaded_file($upload['tmp_name'], $savedFile)) {
                        $error = 'Could not save the photo. Try again without a photo.';
                        $photoFilename = null;
                        $savedFile = null;
                    } else {
                        @chmod($savedFile, 0600);
                    }
                }
            }
        }
    }

    if ($error === '') {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'INSERT INTO wear_logs
                 (user_id, outfit_id, outfit_name_snapshot, photo_filename, worn_on)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$userId, $outfitId, $outfit['outfit_name'], $photoFilename, $dateText]);
            $wearId = (int) $pdo->lastInsertId();

            $stmt = $pdo->prepare(
                'INSERT INTO wear_log_items
                 (wear_id, clothing_id, clothing_name_snapshot, category_snapshot)
                 VALUES (?, ?, ?, ?)'
            );
            foreach ($garments as $item) {
                $stmt->execute([
                    $wearId, $item['clothing_id'], $item['clothing_name'], $item['category']
                ]);
            }
            $pdo->commit();

            if ($returnWeek !== null) {
                header('Location: ../calendar/index.php?week=' . rawurlencode($returnWeek) . '&worn=1');
            } else {
                header('Location: history.php?recorded=1');
            }
            exit;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($savedFile !== null && is_file($savedFile)) {
                @unlink($savedFile);
            }
            error_log('Wear confirmation save failed: ' . $e->getMessage());
            $error = (int) ($e->errorInfo[1] ?? 0) === 1062
                ? 'This outfit was already recorded as worn on that date.'
                : 'Unable to save this wear record. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Confirm Outfit Wear | What to Wear?</title>
<link rel="stylesheet" href="../assets/css/style.css">
<style>
    .confirm-page {
        max-width: 930px;
        margin: 0 auto;
        padding: 44px 20px 80px;
    }

    .confirm-page h1 {
        margin: 14px 0 8px;
        color: #64313E;
        font-size: clamp(28px,4vw,38px);
    }

    .confirm-lead {
        color: #73717A;
        line-height: 1.6;
        margin-bottom: 22px;
    }

    .confirm-panel {
        background: #fff;
        border: 1px solid #E6E3E6;
        border-radius: 16px;
        padding: 24px;
        margin-top: 18px;
    }

    .confirm-panel h2 {
        margin: 0 0 14px;
        color: #2B2D42;
        font-size: 21px;
    }

    .confirm-date {
        background: #E8F3F8;
        padding: 15px 18px;
        border-radius: 10px;
        color: #2B2D42;
        margin: 14px 0;
    }

    .confirm-items {
        display: grid;
        grid-template-columns: repeat(auto-fit,minmax(150px,1fr));
        gap: 12px;
        margin-top: 14px;
    }

    .confirm-item {
        border: 1px solid #E6E3E6;
        border-radius: 12px;
        overflow: hidden;
        background: #fff;
    }

    .confirm-item-image {
        height: 165px;
        background: #F7F8F9;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #73717A;
        font-size: 12px;
    }

    .confirm-item-image img {
        width: 100%;
        height: 100%;
        object-fit: contain;
    }

    .confirm-item-meta {
        padding: 12px;
    }

    .confirm-item-meta strong {
        display: block;
        font-size: 14px;
        color: #2B2D42;
    }

    .confirm-item-meta small {
        color: #73717A;
    }

    .confirm-help {
        color: #73717A;
        font-size: 13px;
        line-height: 1.6;
    }

    .confirm-file {
        display: block;
        width: 100%;
        max-width: 100%;
        margin: 12px 0;
    }

    .confirm-preview {
        display: block;
        max-width: 280px;
        max-height: 280px;
        object-fit: contain;
        border: 1px solid #E6E3E6;
        border-radius: 12px;
        margin: 10px 0;
    }

    .confirm-alert {
        padding: 14px 16px;
        margin: 18px 0;
        border-radius: 10px;
        background: #FFF0F0;
        color: #9F2525;
    }

    .confirm-notice {
        padding: 14px 16px;
        margin: 18px 0;
        border-radius: 10px;
        background: #E8F3F8;
        color: #2B2D42;
    }

    .confirm-action {
        display: block;
        width: 100%;
        min-height: 48px;
        padding: 12px 16px;
        border: 0;
        border-radius: 10px;
        background: #64313E;
        color: #fff;
        font: inherit;
        font-weight: 700;
        cursor: pointer;
    }

    .confirm-action:hover {
        background: #4D2530;
    }

    .confirm-action:focus-visible {
        outline: 3px solid #C1DBE8;
        outline-offset: 2px;
    }

    .confirm-form {
        display: block;
    }

    @media (max-width:560px) {
        .confirm-panel {
            padding: 18px;
        }
        .confirm-items {
            grid-template-columns: repeat(2,minmax(0,1fr));
        }
    }
    /* Remove selected wear photo */
    .confirm-remove-photo {
        display: inline-block;
        width: auto;
        padding: 9px 15px;
        margin: 2px 0 12px;
        background: #FFF0F0;
        color: #9F2525;
        border: 1px solid #E9B7B7;
        border-radius: 9px;
        font: inherit;
        font-size: 14px;
        font-weight: 600;
        cursor: pointer;
    }

    .confirm-remove-photo:hover {
        background: #FCE0E0;
    }
    /* Make hidden elements stay hidden */
    .confirm-remove-photo[hidden],
        .confirm-preview[hidden] {
        display: none !important;
    }

    .confirm-remove-photo:focus-visible {
        outline: 3px solid #C1DBE8;
        outline-offset: 2px;
    }
</style>
</head>
<body>
<?php $siteNavActive = 'usage'; require __DIR__ . '/../includes/site_nav.php'; ?>
<main class="confirm-page" id="main-content">
  <a href="<?= confirmEsc($backUrl) ?>" class="back-link">← Back to <?= $returnWeek !== null ? 'Calendar' : 'Wear Recording' ?></a>
  <h1>Confirm Outfit Wear</h1>
  <p class="confirm-lead">Review the outfit you actually wore. Adding a photo is optional; no face is required.</p>

  <?php if ($error !== ''): ?>
    <div class="confirm-alert" role="alert"><?= confirmEsc($error) ?></div>
  <?php endif; ?>

  <?php if ($outfit && $wornDate): ?>
    <section class="confirm-panel">
      <h2><?= confirmEsc($outfit['outfit_name']) ?></h2>
      <p class="confirm-date">Worn on <strong><?= confirmEsc($wornDate->format('l, j F Y')) ?></strong></p>
      <?php if (!empty($outfit['occasion'])): ?>
        <p class="confirm-help">Occasion: <?= confirmEsc($outfit['occasion']) ?></p>
      <?php endif; ?>

      <h2>Clothing in this outfit</h2>
      <div class="confirm-items">
        <?php foreach ($garments as $item): ?>
          <article class="confirm-item">
            <div class="confirm-item-image">
              <?php if (!empty($item['image_path'])): ?>
                <img src="../<?= confirmEsc($item['image_path']) ?>"
                     alt="<?= confirmEsc($item['clothing_name']) ?>" loading="lazy">
              <?php else: ?>No clothing photo<?php endif; ?>
            </div>
            <div class="confirm-item-meta">
              <strong><?= confirmEsc($item['clothing_name']) ?></strong>
              <small><?= confirmEsc($item['category']) ?></small>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    </section>

    <?php if ($alreadyRecorded): ?>
      <div class="confirm-notice">This outfit has already been recorded as worn on this date.</div>
    <?php elseif ($error === '' || $isPost): ?>
      <section class="confirm-panel">
        <h2>Add a wear photo <small>(Optional)</small></h2>
        <p class="confirm-help">Take a photo or choose one from your device. JPEG, PNG or WebP, up to 5 MB. A photo is for your private wear history and does not automatically verify actual usage.</p>
        <form class="confirm-form" method="POST" action="confirm.php" enctype="multipart/form-data">
          <input type="hidden" name="csrf_token" value="<?= confirmEsc($_SESSION['wear_csrf_token']) ?>">
          <input type="hidden" name="outfit_id" value="<?= (int) $outfitId ?>">
          <input type="hidden" name="worn_on" value="<?= confirmEsc($dateText) ?>">
          <?php if ($returnWeek !== null): ?>
            <input type="hidden" name="return_week" value="<?= confirmEsc($returnWeek) ?>">
          <?php endif; ?>
          <label for="wear_photo">Wear photo (optional)</label>
          <input class="confirm-file" type="file" id="wear_photo" name="wear_photo"
                 accept="image/jpeg,image/png,image/webp">
          <img id="wearPhotoPreview" class="confirm-preview" alt="Selected wear photo preview" hidden>

            <button
                type="button"
                id="removeWearPhoto"
                class="confirm-remove-photo"
                hidden
            >
                Remove Photo
            </button>

          <p class="confirm-help">You can skip the photo and still save the wear record.</p>
          <button class="confirm-action" type="submit">Confirm I Wore This Outfit</button>
        </form>
      </section>
    <?php endif; ?>
  <?php endif; ?>
</main>


<script>
(() => {
    const input = document.getElementById('wear_photo');
    const preview = document.getElementById('wearPhotoPreview');
    const removeButton = document.getElementById('removeWearPhoto');

    if (!input || !preview || !removeButton) return;

    let previewUrl = null;

    // Clear the existing preview
    function clearPreview(clearFileInput = false) {

        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = null;
        }

        preview.removeAttribute('src');
        preview.hidden = true;

        removeButton.hidden = true;

        // Remove the actual file selected in the browser
        if (clearFileInput) {
            input.value = '';
        }
    }

    // When a user selects a photo
    input.addEventListener('change', function () {

        clearPreview();

        const file = input.files && input.files[0];

        if (!file || ![
            'image/jpeg',
            'image/png',
            'image/webp'
        ].includes(file.type)) {
            return;
        }

        previewUrl = URL.createObjectURL(file);

        preview.src = previewUrl;
        preview.hidden = false;

        removeButton.hidden = false;
    });

    // When the user clicks Remove Photo
    removeButton.addEventListener('click', function () {
        clearPreview(true);
    });

    // Release the temporary preview URL
    window.addEventListener('pagehide', function () {
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
        }
    });
})();
</script>

</body>
</html>
