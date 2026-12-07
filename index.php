<?php
/**
 * Public welcome page for What to Wear?
 * Signed-in users continue directly to their Dashboard.
 * This page does not query the database.
 */
require_once __DIR__ . '/includes/session.php';

if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#F7F8F9">
    <meta name="description" content="What to Wear? — your personal digital wardrobe and outfit planner.">
    <title>Welcome | What to Wear?</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/welcome_entry.css">
</head>
<body class="welcome-page">
    <div class="welcome-layout">
        <header class="welcome-header">
            <a href="index.php" class="welcome-brand" aria-label="What to Wear? welcome page">
                <span class="welcome-brand-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M9 6a3 3 0 0 1 6 0c0 1.4-1 2.1-3 3v2" />
                        <path d="m12 11-8.2 6a2 2 0 0 0 1.3 3.6h13.8a2 2 0 0 0 1.3-3.6L12 11Z" />
                    </svg>
                </span>
                <span>What to Wear?</span>
            </a>
            <a class="welcome-header-login" href="auth/login.php">Log In <span aria-hidden="true">↗</span></a>
        </header>

        <main class="welcome-main" id="main">
            <section class="welcome-copy" aria-labelledby="welcome-title">
                <span class="welcome-eyebrow"><span class="welcome-dot" aria-hidden="true"></span> YOUR PERSONAL STYLE COMPANION</span>
                <h1 id="welcome-title">Wear what you own,<br><span>Dress how you want.</span></h1>
                <p class="welcome-intro">Make the most of the clothes you already own. Save your wardrobe, put together outfits, plan ahead, and dress for the weather — all in one place.</p>

                <div class="welcome-actions">
                    <a class="welcome-btn welcome-btn-primary" href="auth/register.php">
                        Get Started <span aria-hidden="true">→</span>
                    </a>
                    <a class="welcome-btn welcome-btn-secondary" href="auth/login.php">I Have an Account</a>
                </div>
                <p class="welcome-footnote">No download required. Designed for your phone and laptop.</p>

                <div class="welcome-highlights" aria-label="What you can do">
                    <span><span aria-hidden="true">✓</span> Organize your closet</span>
                    <span><span aria-hidden="true">✓</span> Plan your outfits</span>
                    <span><span aria-hidden="true">✓</span> Track what you wear</span>
                </div>
            </section>

            <section class="welcome-art" aria-label="Illustration of an organized digital wardrobe">
                <div class="welcome-art-orb welcome-art-orb-one" aria-hidden="true"></div>
                <div class="welcome-art-orb welcome-art-orb-two" aria-hidden="true"></div>
                <div class="welcome-lookbook" aria-hidden="true">
                    <div class="lookbook-header">
                        <span class="lookbook-title">My Wardrobe</span>
                        <span class="lookbook-dots"><i></i><i></i><i></i></span>
                    </div>
                    <div class="lookbook-subtitle">A little more organized, every day.</div>
                    <div class="lookbook-items">
                        <div class="lookbook-item">
                            <svg viewBox="0 0 140 160" role="img" aria-label="illustration of a pink blouse">
                                <path d="M46 28 57 21h26l11 7 27 18-14 30-17-10v69H50V66L33 76 19 46Z" fill="#D7A6B0" stroke="#8D5868" stroke-width="2" stroke-linejoin="round" />
                                <path d="m57 21 13 18 13-18" fill="#F4D8DE" stroke="#8D5868" stroke-width="2" stroke-linejoin="round" />
                                <path d="M70 40v83" stroke="#B57888" stroke-width="2" stroke-dasharray="3 6" />
                            </svg>
                        </div>
                        <div class="lookbook-item">
                            <svg viewBox="0 0 140 160" role="img" aria-label="illustration of blue trousers">
                                <path d="M43 20h54l9 115H81L70 69l-11 66H34Z" fill="#7F9EB7" stroke="#4E718E" stroke-width="2" stroke-linejoin="round" />
                                <path d="M43 39h54M70 39v31" stroke="#4E718E" stroke-width="2" />
                            </svg>
                        </div>
                        <div class="lookbook-item">
                            <svg viewBox="0 0 140 160" role="img" aria-label="illustration of a brown cardigan">
                                <path d="M45 28 56 20h28l11 8 25 17-11 29-17-10v70H48V64L31 74 20 45Z" fill="#B39782" stroke="#7F6250" stroke-width="2" stroke-linejoin="round" />
                                <path d="M56 20 70 47 84 20 75 132H65Z" fill="#E0CBBC" stroke="#7F6250" stroke-width="2" stroke-linejoin="round" />
                                <circle cx="69" cy="62" r="2" fill="#7F6250"/><circle cx="69" cy="82" r="2" fill="#7F6250"/><circle cx="69" cy="102" r="2" fill="#7F6250"/>
                            </svg>
                        </div>
                    </div>
                    <div class="lookbook-bottom">
                        <div><span class="lookbook-swatch lookbook-swatch-1"></span><span class="lookbook-swatch lookbook-swatch-2"></span><span class="lookbook-swatch lookbook-swatch-3"></span></div>
                        <span>Find your style ✦</span>
                    </div>
                </div>
                <div class="welcome-floating-note" aria-hidden="true"><span class="welcome-floating-icon">✦</span><span>Outfit ready<br><strong>for today!</strong></span></div>
            </section>
        </main>

        <footer class="welcome-footer">Your clothes. Your style. Your everyday.</footer>
    </div>
</body>
</html>
