<?php
require_once __DIR__ . '/../includes/session.php';
requireLogin();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clothing Usage &amp; Review | What to Wear?</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .usage-hub {
            max-width: 1080px;
            margin: 0 auto;
            padding: 44px 20px 80px;
        }

        .usage-hub h1 {
            margin: 22px 0 10px;
            color: #64313E;
            font-size: clamp(28px, 4vw, 36px);
        }

        .usage-hub-lead {
            margin: 0 0 30px;
            color: #73717A;
            line-height: 1.7;
        }

        .usage-hub-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .usage-hub-card {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 12px;
            min-height: 225px;
            padding: 26px;
            background: #FFFFFF;
            border: 1px solid #E6E3E6;
            border-radius: 18px;
            color: inherit;
            text-decoration: none;
            transition: border-color .2s ease, box-shadow .2s ease, transform .2s ease;
        }

        .usage-hub-card:hover {
            border-color: #C1DBE8;
            box-shadow: 0 10px 28px rgba(43, 45, 66, .07);
            transform: translateY(-2px);
        }

        .usage-hub-card:focus-visible {
            outline: 3px solid #C1DBE8;
            outline-offset: 3px;
        }

        .usage-hub-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 48px;
            height: 48px;
            background: #E8F3F8;
            color: #64313E;
            border-radius: 13px;
        }

        .usage-hub-icon svg {
            width: 24px;
            height: 24px;
            fill: none;
            stroke: currentColor;
            stroke-width: 2;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        .usage-hub-card h2 {
            margin: 0;
            font-size: 19px;
            color: #2B2D42;
        }

        .usage-hub-card p {
            margin: 0;
            color: #73717A;
            font-size: 14px;
            line-height: 1.6;
        }

        .usage-hub-action {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-top: auto;
            padding-top: 4px;
            color: #64313E;
            font-size: 14px;
            font-weight: 700;
        }

        @media (max-width: 640px) {
            .usage-hub {
                padding: 28px 16px 60px;
            }
            .usage-hub-grid {
                grid-template-columns: 1fr;
            }
            .usage-hub-card {
                min-height: 0;
                padding: 22px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .usage-hub-card {
                transition: none;
            }
            .usage-hub-card:hover {
                transform: none;
            }
        }
    </style>
</head>
<body>
<?php $siteNavActive = 'usage'; require __DIR__ . '/../includes/site_nav.php'; ?>
<main class="usage-hub" id="main-content">
    <a href="../dashboard.php" class="back-link">← Back to Dashboard</a>
    <h1>Clothing Usage &amp; Review</h1>
    <p class="usage-hub-lead">
        Record what you wore, explore your wear history, and review how you use your wardrobe.
    </p>

    <nav class="usage-hub-grid" aria-label="Clothing usage and review features">
        <a class="usage-hub-card" href="index.php">
            <span class="usage-hub-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/></svg>
            </span>
            <h2>Record Outfit as Worn</h2>
            <p>Confirm that you wore an outfit planned on your calendar.</p>
            <span class="usage-hub-action">Record a Wear <span aria-hidden="true">→</span></span>
        </a>

        <a class="usage-hub-card" href="history.php">
            <span class="usage-hub-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5M12 7v5l4 2"/></svg>
            </span>
            <h2>Wear History</h2>
            <p>View confirmed wear records and remove an incorrect entry if needed.</p>
            <span class="usage-hub-action">View History <span aria-hidden="true">→</span></span>
        </a>

        <a class="usage-hub-card" href="monthly.php">
            <span class="usage-hub-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24"><path d="M4 20V12M10 20V5M16 20v-9M22 20V8"/><path d="M2 20h21"/></svg>
            </span>
            <h2>Monthly Clothing Usage</h2>
            <p>See how often each garment was recorded as worn in a selected month.</p>
            <span class="usage-hub-action">View Statistics <span aria-hidden="true">→</span></span>
        </a>

        <a class="usage-hub-card" href="review.php">
            <span class="usage-hub-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24"><path d="M8 4c0 2 1.5 3 4 3s4-1 4-3l4 3-2 5-3-1v9H9v-9l-3 1-2-5z"/></svg>
            </span>
            <h2>Wardrobe Review</h2>
            <p>Discover underused clothing and decide whether to keep, restyle, or consider donating.</p>
            <span class="usage-hub-action">Review Clothing <span aria-hidden="true">→</span></span>
        </a>
    </nav>
</main>
</body>
</html>
