<?php
require_once __DIR__ . '/../includes/session.php';
requireLogin();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/storage.php';

function profileEsc($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$userId = (int) $_SESSION['user_id'];
$errors = [];
$profile = null;
$memberSince = null;
$schemaReady = false;

if (empty($_SESSION['profile_csrf_token'])) {
    $_SESSION['profile_csrf_token'] = bin2hex(random_bytes(32));
}

// Detect whether the one-time SQL migration was applied.
$columnCheck = $pdo->query("SHOW COLUMNS FROM users LIKE 'profile_photo_filename'");
$schemaReady = (bool) $columnCheck->fetch(PDO::FETCH_ASSOC);

if ($schemaReady) {
    $stmt = $pdo->prepare(

        'SELECT user_id, full_name, email, gender, birthday_md,
                profile_photo_filename
        FROM users WHERE user_id = ? LIMIT 1'

    );
    $stmt->execute([$userId]);
    $profile = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$profile) {
        // Handle stale session accounts without exposing personal information.
        header('Location: ../auth/login.php');
        exit;
    }

    $createdAtColumn = $pdo->query("SHOW COLUMNS FROM users LIKE 'created_at'")->fetch(PDO::FETCH_ASSOC);
    if ($createdAtColumn) {
        $dateStmt = $pdo->prepare('SELECT created_at FROM users WHERE user_id = ? LIMIT 1');
        $dateStmt->execute([$userId]);
        $createdAt = $dateStmt->fetchColumn();
        if (is_string($createdAt) && $createdAt !== '') {
            try {
                $memberSince = (new DateTimeImmutable($createdAt))->format('j F Y');
            } catch (Exception $e) {
                $memberSince = null;
            }
        }
    }
}

$nameInput = $profile['full_name'] ?? '';
$emailInput = $profile['email'] ?? '';
$genderInput = $profile['gender'] ?? '';

$birthdayMonthInput = !empty($profile['birthday_md'])
    ? substr($profile['birthday_md'], 0, 2)
    : '';

$birthdayDayInput = !empty($profile['birthday_md'])
    ? substr($profile['birthday_md'], 3, 2)
    : '';


if ($_SERVER['REQUEST_METHOD'] === 'POST' && $schemaReady && $profile) {
    $token = $_POST['csrf_token'] ?? null;
    $nameInput = is_string($_POST['full_name'] ?? null) ? trim($_POST['full_name']) : '';
    $emailInput = is_string($_POST['email'] ?? null) ? strtolower(trim($_POST['email'])) : '';
    $genderInput = is_string($_POST['gender'] ?? null)
        ? trim($_POST['gender'])
        : '';

    $birthdayMonthInput = is_string($_POST['birthday_month'] ?? null)
        ? trim($_POST['birthday_month'])
        : '';

    $birthdayDayInput = is_string($_POST['birthday_day'] ?? null)
        ? trim($_POST['birthday_day'])
        : '';

    $birthdayMd = null;
    $removePhoto = ($_POST['remove_photo'] ?? '0') === '1';

    if (!is_string($token) || !hash_equals($_SESSION['profile_csrf_token'], $token)) {
        $errors[] = 'Your form session expired. Refresh and try again.';
    }
    if ($nameInput === '' || strlen($nameInput) > 80) {
        $errors[] = 'Enter a name up to 80 characters.';
    }
    if (!filter_var($emailInput, FILTER_VALIDATE_EMAIL) || strlen($emailInput) > 190) {
        $errors[] = 'Enter a valid email address up to 190 characters.';
    }

    // Validate optional gender
    $allowedGenders = [
        '',
        'Female',
        'Male',
        'Prefer not to say'
    ];

    if (!in_array($genderInput, $allowedGenders, true)) {
        $errors[] = 'Please select a valid gender option.';
    }

    // Validate optional birthday (month and day only)
    if ($birthdayMonthInput !== '' || $birthdayDayInput !== '') {

        if (
            !ctype_digit($birthdayMonthInput) ||
            !ctype_digit($birthdayDayInput) ||
            !checkdate(
                (int) $birthdayMonthInput,
                (int) $birthdayDayInput,
                2000
            )
        ) {
            $errors[] = 'Please choose a valid birthday month and day.';
        } else {
            $birthdayMd = sprintf(
                '%02d-%02d',
                (int) $birthdayMonthInput,
                (int) $birthdayDayInput
            );
        }
    }


    if (!$errors) {
        $checkEmail = $pdo->prepare('SELECT user_id FROM users WHERE email = ? AND user_id <> ? LIMIT 1');
        $checkEmail->execute([$emailInput, $userId]);
        if ($checkEmail->fetchColumn()) {
            $errors[] = 'This email is already registered to another account.';
        }
    }

    $newFilename = null;
    $newPath = null;
    $upload = $_FILES['profile_photo'] ?? null;
    $hasNewUpload = is_array($upload)
        && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

    if (!$errors && $hasNewUpload) {
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $errors[] = 'Could not upload the photo. Please use JPG, PNG or WebP under 2 MB.';
        } elseif (!is_string($upload['tmp_name'] ?? null)
            || !is_uploaded_file($upload['tmp_name'])
            || !is_numeric($upload['size'] ?? null)
            || (int) $upload['size'] < 1
            || (int) $upload['size'] > 2 * 1024 * 1024) {
            $errors[] = 'Choose a valid image smaller than 2 MB.';
        } else {
            $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
            $dimensions = @getimagesize($upload['tmp_name']);
            if (!isset($allowed[$mime]) || $dimensions === false
                || $dimensions[0] < 1 || $dimensions[1] < 1
                || $dimensions[0] > 4000 || $dimensions[1] > 4000) {
                $errors[] = 'Choose a JPG, PNG or WebP image up to 4000 × 4000 pixels.';
            }
        }
    }

    if (!$errors) {
        $oldFilename = $profile['profile_photo_filename'];
        $targetFilename = $removePhoto ? null : $oldFilename;

        if ($hasNewUpload) {
            $directory = profilePhotoDirectory();
            if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
                $errors[] = 'Could not prepare private photo storage. Check your XAMPP folder permissions.';
            } else {
                $newFilename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
                $newPath = $directory . DIRECTORY_SEPARATOR . $newFilename;
                if (!move_uploaded_file($upload['tmp_name'], $newPath)) {
                    $errors[] = 'Could not save your image. Please try again.';
                    $newPath = null;
                } else {
                    @chmod($newPath, 0600);
                    $targetFilename = $newFilename;
                }
            }
        }

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $save = $pdo->prepare(
                    'UPDATE users
                    SET full_name = ?,
                        email = ?,
                        gender = ?,
                        birthday_md = ?,
                        profile_photo_filename = ?
                    WHERE user_id = ?'
                );

                $save->execute([
                    $nameInput,
                    $emailInput,
                    $genderInput !== '' ? $genderInput : null,
                    $birthdayMd,
                    $targetFilename,
                    $userId
                ]);

                $pdo->commit();

                // Keep the current login session and navbar in sync.
                $_SESSION['full_name'] = $nameInput;

                // The old file is removed only after the database update succeeded.
                if ($oldFilename !== $targetFilename && validProfilePhotoFilename($oldFilename)) {
                    $oldPath = profilePhotoDirectory() . DIRECTORY_SEPARATOR . $oldFilename;
                    if (is_file($oldPath)) {
                        @unlink($oldPath);
                    }
                }

                header('Location: index.php?saved=1');
                exit;
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($newPath !== null && is_file($newPath)) {
                    @unlink($newPath);
                }
                error_log('Profile save failed: ' . $e->getMessage());
                $errors[] = $e->getCode() === '23000'
                    ? 'This email is already registered to another account.'
                    : 'Unable to save your profile right now. Please try again.';
            }
        }
    }
}

$initial = strtoupper(substr(trim($nameInput) ?: 'U', 0, 1));
$hasPhoto = $profile && validProfilePhotoFilename($profile['profile_photo_filename']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My Profile | What to Wear?</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/profile.css">
</head>
<body>
<?php $siteNavActive = 'profile'; require __DIR__ . '/../includes/site_nav.php'; ?>
<main class="profile-page" id="main-content">
    <a href="../dashboard.php" class="back-link">← Back to Dashboard</a>
    <h1>My Profile</h1>
    <p class="profile-lead">Update your account details and profile picture.</p>

    <?php if (!$schemaReady): ?>
        <div class="profile-alert profile-alert--error" role="alert">
            One-time database setup is needed. Run <strong>database/01_add_profile_photo.sql</strong>
            in phpMyAdmin, then refresh this page.
        </div>
    <?php else: ?>
        <?php if (isset($_GET['saved'])): ?>
            <div class="profile-alert profile-alert--success" role="status">✓ Your profile has been updated successfully!</div>
        <?php endif; ?>
        <?php if ($errors): ?>
            <div class="profile-alert profile-alert--error" role="alert">
                <?php foreach ($errors as $message): ?><p><?= profileEsc($message) ?></p><?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form class="profile-panel" method="POST" action="index.php" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= profileEsc($_SESSION['profile_csrf_token']) ?>">
            <input type="hidden" name="remove_photo" id="profileRemoveFlag" value="0">

            <section class="profile-photo-section" aria-labelledby="profilePhotoHeading">
                <div class="profile-large-avatar" id="profileAvatarPreview">
                    <img id="profilePhotoPreview" alt="Your profile picture"
                         <?= $hasPhoto ? 'src="photo.php"' : '' ?> <?= $hasPhoto ? '' : 'hidden' ?>>
                    <span id="profileInitialPreview" <?= $hasPhoto ? 'hidden' : '' ?>><?= profileEsc($initial) ?></span>
                </div>
                <div class="profile-photo-actions">
                    <h2 id="profilePhotoHeading">Profile Picture</h2>
                    <p>Use a clear photo or keep the default initials avatar.</p>
                    <label for="profile_photo" class="profile-photo-upload">Choose Photo</label>
                    <input type="file" id="profile_photo" name="profile_photo"
                           accept="image/jpeg,image/png,image/webp" class="profile-file-input">
                    <button class="profile-remove-photo" type="button" id="profileRemoveButton"
                            <?= $hasPhoto ? '' : 'hidden' ?>>Remove Photo</button>
                    <small>JPG, PNG or WebP · Maximum 2 MB</small>
                </div>
            </section>

            <div class="profile-fields">
                <h2>Account Information</h2>
                <!-- Profile -->
                <label for="profileFullName">Full Name</label>
                <input type="text" id="profileFullName" name="full_name"
                       maxlength="80" autocomplete="name" required value="<?= profileEsc($nameInput) ?>">

                <!-- Email -->
                <label for="profileEmail">Email Address</label>
                <input type="email" id="profileEmail" name="email"
                       maxlength="190" autocomplete="email" required value="<?= profileEsc($emailInput) ?>">

                <!-- Gender -->
                <label for="profileGender"> Gender (Optional) </label>
                <select id="profileGender" name="gender">
                    <option value="">Select Gender</option>
                    <?php
                    $genderOptions = [
                        'Female',
                        'Male',
                        'Prefer not to say'
                    ];
                    ?>

                    <?php foreach ($genderOptions as $option): ?>
                        <option
                            value="<?= profileEsc($option) ?>"
                            <?= $genderInput === $option ? 'selected' : '' ?>
                        >
                            <?= profileEsc($option) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <!-- Birthday -->
                <label for="profileBirthMonth">
                    Birthday (Optional)
                </label>

                <div class="profile-birthday-row">

                    <!-- Birthday Month -->
                    <select
                        id="profileBirthMonth"
                        name="birthday_month"
                        aria-label="Birthday month"
                    >
                        <option value="">Month</option>

                        <?php for ($month = 1; $month <= 12; $month++): ?>
                            <?php
                            $monthValue = sprintf('%02d', $month);
                            $monthName = DateTimeImmutable::createFromFormat(
                                '!m', $monthValue
                            )->format('F');
                            ?>

                            <option
                                value="<?= $monthValue ?>"
                                <?= $birthdayMonthInput === $monthValue ? 'selected' : '' ?>
                            >
                                <?= profileEsc($monthName) ?>
                            </option>
                        <?php endfor; ?>

                    </select>

                    <!-- Birthday Day -->
                    <select
                        id="profileBirthDay"
                        name="birthday_day"
                        aria-label="Birthday day"
                    >
                        <option value="">Day</option>

                        <?php for ($day = 1; $day <= 31; $day++): ?>
                            <?php $dayValue = sprintf('%02d', $day); ?>

                            <option
                                value="<?= $dayValue ?>"
                                <?= $birthdayDayInput === $dayValue ? 'selected' : '' ?>
                            >
                                <?= $day ?>
                            </option>
                        <?php endfor; ?>

                    </select>

                </div>

                <small class="profile-birthday-help">
                    Only your birthday's month and day are saved.
                </small>


                <?php if ($memberSince !== null): ?>
                    <div class="profile-member-since"><span>Member Since</span><strong><?= profileEsc($memberSince) ?></strong></div>
                <?php endif; ?>
            </div>

            <div class="profile-footer-actions">
                <button class="profile-save" type="submit">Save Changes</button>
            </div>
        </form>
    <?php endif; ?>
</main>
<script>
(() => {
    const input = document.getElementById('profile_photo');
    const image = document.getElementById('profilePhotoPreview');
    const initials = document.getElementById('profileInitialPreview');
    const remove = document.getElementById('profileRemoveButton');
    const removeFlag = document.getElementById('profileRemoveFlag');
    if (!input || !image || !initials || !remove || !removeFlag) return;
    let previewUrl = null;
    const savedSrc = image.getAttribute('src');
    function clearUrl() {
        if (previewUrl) { URL.revokeObjectURL(previewUrl); previewUrl = null; }
    }
    input.addEventListener('change', () => {
        clearUrl();
        const file = input.files && input.files[0];
        if (!file) return;
        if (!['image/jpeg','image/png','image/webp'].includes(file.type) || file.size > 2 * 1024 * 1024) {
            alert('Choose a JPG, PNG or WebP photo under 2 MB.');
            input.value = '';
            // Restore the saved picture, not a now-revoked temporary preview.
            if (savedSrc && removeFlag.value !== '1') {
                image.src = savedSrc;
                image.hidden = false;
                initials.hidden = true;
                remove.hidden = false;
            } else {
                image.removeAttribute('src');
                image.hidden = true;
                initials.hidden = false;
                remove.hidden = true;
            }
            return;
        }
        previewUrl = URL.createObjectURL(file);
        image.src = previewUrl;
        image.hidden = false;
        initials.hidden = true;
        remove.hidden = false;
        removeFlag.value = '0';
    });
    remove.addEventListener('click', () => {
        clearUrl();
        input.value = '';
        image.removeAttribute('src');
        image.hidden = true;
        initials.hidden = false;
        remove.hidden = true;
        removeFlag.value = '1';
    });
    window.addEventListener('pagehide', clearUrl);
})();
</script>
</body>
</html>
