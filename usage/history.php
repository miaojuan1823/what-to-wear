<?php
require_once __DIR__ . '/../includes/session.php';
requireLogin();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/photo_storage.php';

function historyEsc($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function historyDate($value): string
{
    $text = (string) $value;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $text);
    return $date && $date->format('Y-m-d') === $text
        ? $date->format('l, j F Y')
        : $text;
}

$userId = (int) $_SESSION['user_id'];
$wearHistory = [];
$clothesByWearId = [];
$error = '';

// Use a separate token so only deliberate forms on this page can delete records.
if (empty($_SESSION['wear_history_csrf_token'])) {
    $_SESSION['wear_history_csrf_token'] = bin2hex(random_bytes(32));
}

// Only POST can remove a confirmed wear record; never delete via a URL or GET.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? null;
    $token = $_POST['csrf_token'] ?? null;
    $wearIdToDelete = filter_var(
        $_POST['wear_id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($action !== 'delete' || !is_string($token)
        || !hash_equals($_SESSION['wear_history_csrf_token'], $token)) {
        $error = 'Invalid action or expired form session. Reload the page and try again.';
    } elseif ($wearIdToDelete === false || $wearIdToDelete === null) {
        $error = 'Please choose a valid wear record.';
    } else {
        try {
            $pdo->beginTransaction();

            // Lock and identify the record, and check ownership before deleting.
            $stmt = $pdo->prepare(
                'SELECT photo_filename FROM wear_logs
                 WHERE wear_id = ? AND user_id = ? FOR UPDATE'
            );
            $stmt->execute([$wearIdToDelete, $userId]);
            $recordToDelete = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$recordToDelete) {
                $pdo->rollBack();
                $error = 'Wear record not found in your account.';
            } else {
                $stmt = $pdo->prepare(
                    'DELETE FROM wear_logs WHERE wear_id = ? AND user_id = ?'
                );
                $stmt->execute([$wearIdToDelete, $userId]);

                // The wear_log_items FK uses ON DELETE CASCADE.
                // So garment wear entries for this log are deleted automatically.
                $pdo->commit();

                // Remove the private photo only after the database deletion succeeds.
                // Restrict the filename to the format created by confirm.php.
                $filename = $recordToDelete['photo_filename'] ?? null;
                if (is_string($filename)
                    && preg_match('/\A[a-f0-9]{32}\.(jpg|png|webp)\z/', $filename)) {
                    $path = wearPhotoDirectory() . DIRECTORY_SEPARATOR . $filename;
                    if (is_file($path) && !@unlink($path)) {
                        error_log('Unable to remove private wear photo for deleted record ' . $wearIdToDelete);
                    }
                }

                // PRG: prevent accidental repeat deletion on browser refresh.
                header('Location: history.php?deleted=1');
                exit;
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Wear history delete failed: ' . $e->getMessage());
            $error = 'Unable to delete this wear record. Please try again.';
        }
    }
}

try {
    // Read only the current user's most recent 50 wear records.
    $stmt = $pdo->prepare(
        'SELECT wear_id, outfit_name_snapshot, worn_on, photo_filename
         FROM wear_logs
         WHERE user_id = ?
         ORDER BY worn_on DESC, wear_id DESC
         LIMIT 50'
    );
    $stmt->execute([$userId]);
    $wearHistory = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Retrieve the garment-name snapshots for just those records.
    if ($wearHistory) {
        $wearIds = array_map('intval', array_column($wearHistory, 'wear_id'));
        $placeholders = implode(',', array_fill(0, count($wearIds), '?'));

        $stmt = $pdo->prepare(
            'SELECT wear_id, clothing_name_snapshot, category_snapshot
             FROM wear_log_items
             WHERE wear_id IN (' . $placeholders . ')
             ORDER BY wear_id, wear_item_id'
        );
        $stmt->execute($wearIds);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $clothing) {
            $wearId = (int) $clothing['wear_id'];
            $clothesByWearId[$wearId][] = $clothing;
        }
    }
} catch (PDOException $e) {
    error_log('Wear history load failed: ' . $e->getMessage());
    $error = 'Unable to load your wear history right now.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Wear History | What to Wear?</title>
    <link rel="stylesheet" href="../assets/css/style.css">
        <style>
            /* 1. Page Layout*/
            .history-page {
                max-width: 1050px;
                margin: 0 auto;
                padding: 44px 20px 80px;
            }

            .history-page h1 {
                color: #64313E;
                margin: 24px 0 8px;
            }

            .history-lead {
                color: #73717A;
                line-height: 1.6;
                margin: 0 0 24px;
            }
            /* 3. Wear History Card */
            .history-record {
                display: grid;
                grid-template-columns: minmax(0, 1fr) 200px;
                gap: 20px;
                margin: 16px 0;
                padding: 22px;
                background: #FFFFFF;
                border: 1px solid #E6E3E6;
                border-radius: 16px;
            }

            .history-record h2 {
                color: #2B2D42;
                font-size: 20px;
                margin: 7px 0 10px;
            }

            .history-date {
                color: #64313E;
                font-size: 13px;
                font-weight: 700;
            }

            .history-label {
                color: #73717A;
                font-size: 13px;
                margin: 14px 0 8px;
            }
            /* 4. Clothing item list */
            .history-clothes {
                display: flex;
                flex-wrap: wrap;
                gap: 8px;
                list-style: none;
                padding: 0;
                margin: 0;
            }

            .history-clothes li {
                padding: 7px 11px;
                background: #F7F8F9;
                color: #2B2D42;
                border-radius: 9px;
                font-size: 13px;
            }

            .history-clothes small {
                color: #73717A;
            }
            /* 5. Wear photo Display */
            .history-photo {
                display: flex;
                align-items: center;
                justify-content: center;
                width: 100%;
                min-height: 170px;
                background: #F7F8F9;
                color: #73717A;
                border-radius: 12px;
                overflow: hidden;
                text-align: center;
            }

            .history-photo img {
                width: 100%;
                height: 180px;
                object-fit: contain;
            }

            .history-photo-link {
                display: block;
                border-radius: 12px;
            }

            .history-photo-link:focus-visible {
                outline: 3px solid #C1DBE8;
                outline-offset: 2px;
            }
            /* 6. Delete wear Record*/
            .history-delete-form {
                grid-column: 1 / -1;
                display: flex;
                justify-content: center;
                align-items: center;
                width: 100%;
                margin-top: 4px;
            }

            .history-delete-btn {
                display: block;
                width: auto;
                max-width: 100%;
                padding: 10px 15px;
                background: #FFF0F0;
                color: #9F2525;
                border: 1px solid #E9B7B7;
                border-radius: 9px;
                font: inherit;
                font-weight: 600;
                cursor: pointer;
            }

            .history-delete-btn:hover {
                background: #FCE0E0;
            }

            .history-delete-btn:focus-visible {
                outline: 3px solid #C1DBE8;
                outline-offset: 2px;
            }
            /* 7. Status & Feedback Messages */
            /* Empty History / General Error */
            .history-empty,
                        .history-error {
                background: #FFFFFF;
                color: #2B2D42;
                border: 1px solid #E6E3E6;
                border-radius: 14px;
                padding: 24px;
            }
            /* Error Message */
            .history-error {
                background: #FFF0F0;
                color: #B42318;
            }
            /* Success Message */
            .history-success {
                margin: 12px 0;
                padding: 13px 16px;
                background: #EAF6ED;
                color: #276244;
                border: 1px solid #B5D5C0;
                border-radius: 10px;
            }
            /* Small Informational Notes */
            .history-note {
                color: #73717A;
                font-size: 12px;
                margin-top: 20px;
            }
            /* 8. Responsive Design */
            @media (max-width: 640px) {
                /* Stack history card content */
                .history-record {
                    grid-template-columns: minmax(0, 1fr);
                    padding: 18px;
                }
                /* Resize photo section */
                .history-photo {
                    max-width: 250px;
                }
                /* Keep delete button within screen */
                .history-delete-btn {
                    max-width: 100%;
                }
            }
        </style>

</head>
<body>
<?php $siteNavActive = 'usage'; require __DIR__ . '/../includes/site_nav.php'; ?>
<main class="history-page" id="main-content">
    <a href="overview.php" class="back-link">← Back to Usage &amp; Review</a>
    <h1>My Wear History</h1>
    <p class="history-lead">Review the outfits you confirmed wearing. Photos are optional and private to your account.</p>

    <?php if (($_GET['recorded'] ?? null) === '1'): ?>
        <p class="history-success" role="status">Outfit successfully recorded as worn! You can find it in your wear history below.</p>
    <?php endif; ?>

    <?php if (($_GET['deleted'] ?? null) === '1'): ?>
        <p class="history-success" role="status">Wear record deleted successfully. Its garment wear counts have been updated.</p>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <p class="history-error" role="alert"><?= historyEsc($error) ?></p>
    <?php elseif (!$wearHistory): ?>
        <div class="history-empty">
            <strong>No wear records yet.</strong>
            <p>Once you confirm that you wore an outfit, it will appear here.</p>
        </div>
    <?php else: ?>
        <p class="history-note">Showing your latest <?= count($wearHistory) ?> wear record(s), newest first.</p>

        <?php foreach ($wearHistory as $entry): ?>
            <?php
                $wearId = (int) $entry['wear_id'];
                $clothes = $clothesByWearId[$wearId] ?? [];
            ?>
            <article class="history-record">
                <div>
                    <div class="history-date"><?= historyEsc(historyDate($entry['worn_on'])) ?></div>
                    <h2><?= historyEsc($entry['outfit_name_snapshot']) ?></h2>
                    <p class="history-label">Clothing worn (<?= count($clothes) ?>):</p>
                    <?php if ($clothes): ?>
                        <ul class="history-clothes">
                            <?php foreach ($clothes as $item): ?>
                                <li>
                                    <?= historyEsc($item['clothing_name_snapshot']) ?>
                                    <small>· <?= historyEsc($item['category_snapshot']) ?></small>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p>No clothing details stored for this entry.</p>
                    <?php endif; ?>
                </div>

                <div>
                    <?php if (!empty($entry['photo_filename'])): ?>
                        <a class="history-photo-link" href="wear_photo.php?wear_id=<?= $wearId ?>"
                           target="_blank" rel="noopener" aria-label="View private wear photo for <?= historyEsc($entry['outfit_name_snapshot']) ?>">
                            <div class="history-photo">
                                <img src="wear_photo.php?wear_id=<?= $wearId ?>"
                                     alt="Wear photo attached to <?= historyEsc($entry['outfit_name_snapshot']) ?>"
                                     loading="lazy">
                            </div>
                        </a>
                    <?php else: ?>
                        <div class="history-photo">No wear photo added</div>
                    <?php endif; ?>
                </div>

                <!-- DeleteButton -->
                <form
                    class="history-delete-form"
                    action="history.php"
                    method="POST"
                    onsubmit="return confirm('Delete this wear record? Its clothing usage counts will decrease.');"
                >
                    <input type="hidden" name="action" value="delete">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= historyEsc($_SESSION['wear_history_csrf_token']) ?>"
                    >

                    <input
                        type="hidden"
                        name="wear_id"
                        value="<?= $wearId ?>"
                    >

                    <button type="submit" class="history-delete-btn">
                        Delete Wear Record
                    </button>
                </form>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</main>
</body>
</html>
