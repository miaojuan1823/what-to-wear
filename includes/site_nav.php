<?php
$siteNavActive = $siteNavActive ?? '';
$siteNavRoot = '/CAPSTONEPROJECT/';
$siteNavName = trim((string) ($_SESSION['full_name'] ?? 'My Account'));
$siteNavParts = preg_split('/\s+/', $siteNavName);
$siteNavInitial = strtoupper(substr($siteNavParts[0] ?? 'U', 0, 1));

// Keep the existing, signed-in user's private profile photo behavior.
$siteNavProfilePhoto = false;
if (isset($pdo) && $pdo instanceof PDO && isset($_SESSION['user_id'])) {
    try {
        $siteNavPhotoStmt = $pdo->prepare(
            'SELECT profile_photo_filename FROM users WHERE user_id = ? LIMIT 1'
        );
        $siteNavPhotoStmt->execute([(int) $_SESSION['user_id']]);
        $siteNavPhotoName = $siteNavPhotoStmt->fetchColumn();
        $siteNavProfilePhoto = is_string($siteNavPhotoName)
            && preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/D', $siteNavPhotoName) === 1;
    } catch (PDOException $e) {
        $siteNavProfilePhoto = false;
    }
}

$siteNavSections = [
    ['dashboard', 'Home', 'dashboard.php'],
    ['wardrobe', 'Wardrobe', 'wardrobe/index.php'],
    ['outfits', 'My Outfits', 'outfits/index.php'],
    ['planner', 'Outfit Planner', 'calendar/index.php'],
    ['weather', 'Weather', 'weather/index.php'],
    ['usage', 'Usage & Review', 'usage/overview.php'],
];
?>
<style>
    /* All drawer-specific rules live here, so this file can replace the old navbar
       without requiring new edits to assets/css/style.css. */
    .site-navbar .site-profile-link {
        display: inline-flex;
        width: 38px;
        height: 38px;
        flex: 0 0 auto;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        text-decoration: none;
    }

    .site-navbar .site-profile-link .site-user-avatar {
        display: inline-flex;
        width: 38px;
        height: 38px;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        overflow: hidden;
        transition: box-shadow .2s ease;
    }

    .site-navbar .site-profile-link img {
        display: block;
        width: 100%;
        height: 100%;
        object-fit: cover;
        border-radius: 50%;
    }

    .site-navbar .site-profile-link:hover .site-user-avatar,
    .site-navbar .site-profile-link[aria-current="page"] .site-user-avatar {
        box-shadow: 0 0 0 3px #C1DBE8;
    }

    .site-navbar .site-profile-link:focus-visible,
    .wtw-nav-toggle:focus-visible,
    .wtw-drawer-close:focus-visible,
    .wtw-drawer-links a:focus-visible {
        outline: 3px solid #C1DBE8;
        outline-offset: 2px;
    }
    /* The button is not shown on desktop. */
    .site-navbar .wtw-nav-toggle {
        display: none !important;
        flex: 0 0 auto;
        align-items: center;
        justify-content: center;
        width: 38px;
        height: 38px;
        border: 1px solid #E6E3E6;
        border-radius: 9px;
        padding: 0;
        background: #FFFFFF;
        color: #64313E;
        cursor: pointer;
    }

    .site-navbar .wtw-nav-toggle svg {
        width: 19px;
        height: 19px;
        stroke: currentColor;
        fill: none;
        stroke-width: 2;
        stroke-linecap: round;
    }
    /* Positioned OUTSIDE the header, so it cannot become an inline header row. */
    #wtwDrawerBackdrop {
        position: fixed !important;
        inset: 0 !important;
        z-index: 10000 !important;
        background: rgba(30, 27, 40, .45) !important;
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        transition: opacity .25s ease, visibility .25s ease;
    }

    #wtwSideDrawer {
        position: fixed !important;
        top: 0 !important;
        right: 0 !important;
        bottom: 0 !important;
        left: auto !important;
        z-index: 10001 !important;
        display: flex !important;
        flex-direction: column !important;
        width: min(310px, 86vw) !important;
        max-width: 100vw;
        height: 100vh;
        height: 100dvh;
        box-sizing: border-box;
        padding: 22px 18px;
        margin: 0 !important;
        background: #FFFFFF !important;
        color: #2B2D42;
        box-shadow: -10px 0 35px rgba(43, 45, 66, .16);
        transform: translateX(105%) !important;
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        transition: transform .25s ease, opacity .25s ease, visibility .25s ease;
        overflow-y: auto;
        overscroll-behavior: contain;
    }

    .wtw-drawer-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin-bottom: 20px;
        padding-bottom: 15px;
        border-bottom: 1px solid #E6E3E6;
    }

    .wtw-drawer-header strong {
        color: #64313E;
        font-size: 17px;
        font-weight: 800;
    }

    .wtw-drawer-close {
        display: inline-flex;
        width: 36px;
        height: 36px;
        flex: 0 0 auto;
        align-items: center;
        justify-content: center;
        border: 1px solid #E6E3E6;
        border-radius: 9px;
        background: #FFFFFF;
        color: #64313E;
        font-size: 25px;
        line-height: 1;
        cursor: pointer;
    }

    #wtwSideDrawer .wtw-drawer-links {
        display: flex !important;
        flex-direction: column !important;
        align-items: stretch !important;
        width: 100%;
        gap: 7px;
    }

    #wtwSideDrawer .wtw-drawer-links a {
        display: flex !important;
        width: 100%;
        min-height: 44px;
        box-sizing: border-box;
        align-items: center;
        padding: 11px 13px;
        border-radius: 10px;
        background: #F7F8F9;
        color: #2B2D42;
        font-size: 14px;
        font-weight: 650;
        line-height: 1.35;
        text-decoration: none !important;
        white-space: normal;
    }

    #wtwSideDrawer .wtw-drawer-links a:hover,
    #wtwSideDrawer .wtw-drawer-links a.is-active {
        background: #FBF2F5;
        color: #64313E;
    }

    #wtwSideDrawer .wtw-drawer-links a.is-active {
        font-weight: 800;
    }

    body.wtw-drawer-open {
        overflow: hidden !important;
    }

    body.wtw-drawer-open #wtwDrawerBackdrop {
        opacity: 1;
        visibility: visible;
        pointer-events: auto;
    }

    body.wtw-drawer-open #wtwSideDrawer {
        transform: translateX(0) !important;
        opacity: 1;
        visibility: visible;
        pointer-events: auto;
    }
    /* At smaller viewports, put brand + avatar + logout + menu on ONE row. */
    @media (max-width: 900px) {
        .site-navbar .site-navbar-inner {
            display: flex !important;
            flex-direction: row !important;
            align-items: center !important;
            flex-wrap: nowrap !important;
            justify-content: space-between !important;
            gap: 8px !important;
            min-height: 56px;
            padding: 9px 12px !important;
        }
        .site-navbar .site-brand {
            order: 0;
            flex: 0 1 auto !important;
            min-width: 0;
            gap: 7px;
            font-size: 14px;
            white-space: nowrap;
        }
        .site-navbar .site-brand-icon {
            width: 31px;
            height: 31px;
            flex: 0 0 31px;
        }
        .site-navbar .site-brand-icon svg {
            width: 21px;
            height: 21px;
        }
        .site-navbar .site-primary-nav {
            display: none !important;
        }
        .site-navbar .site-user-controls {
            display: flex !important;
            order: 1;
            flex: 0 0 auto !important;
            align-items: center !important;
            flex-wrap: nowrap !important;
            justify-content: flex-end !important;
            margin-left: auto !important;
            min-width: 0;
            gap: 7px !important;
        }
        .site-navbar .site-user-name {
            display: none !important;
        }
        .site-navbar .site-profile-link,
        .site-navbar .site-profile-link .site-user-avatar {
            width: 32px;
            height: 32px;
        }
        .site-navbar .site-logout-form {
            flex: 0 0 auto;
            width: auto !important;
            margin: 0 !important;
            padding: 0 !important;
        }
        .site-navbar .site-logout-form .site-logout-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: auto !important;
            min-height: 34px;
            padding: 7px 9px !important;
            font-size: 11px !important;
            line-height: 1.15;
            white-space: nowrap !important;
        }
        .site-navbar .wtw-nav-toggle {
            display: inline-flex !important;
            order: 3;
        }
    }

    @media (max-width: 380px) {
        .site-navbar .site-navbar-inner {
            padding: 9px 8px !important;
            gap: 5px !important;
        }
        .site-navbar .site-brand {
            font-size: 12px !important;
            gap: 5px !important;
        }
        .site-navbar .site-user-controls {
            gap: 5px !important;
        }
        .site-navbar .wtw-nav-toggle {
            width: 35px;
            height: 35px;
        }
        .site-navbar .site-logout-form .site-logout-btn {
            padding: 7px 8px !important;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        #wtwSideDrawer, #wtwDrawerBackdrop {
            transition: none;
        }
    }
</style>

<a class="site-skip-link" href="#main-content">Skip to main content</a>
<header class="site-navbar">
    <div class="site-navbar-inner">
        <a class="site-brand" href="<?= $siteNavRoot ?>dashboard.php" aria-label="What to Wear? Home">
            <span class="site-brand-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M9 6a3 3 0 0 1 6 0c0 1.4-1 2.1-3 3v2"/>
                    <path d="m12 11-8.2 6a2 2 0 0 0 1.3 3.6h13.8a2 2 0 0 0 1.3-3.6L12 11Z"/>
                </svg>
            </span>
            <span>What to Wear?</span>
        </a>

        <nav class="site-primary-nav" aria-label="Main navigation">
            <?php foreach ($siteNavSections as [$key, $label, $path]): ?>
                <a href="<?= htmlspecialchars($siteNavRoot . $path, ENT_QUOTES, 'UTF-8') ?>"
                   class="site-nav-link<?= $siteNavActive === $key ? ' is-active' : '' ?>"
                   <?= $siteNavActive === $key ? 'aria-current="page"' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></a>
            <?php endforeach; ?>
        </nav>

        <div class="site-user-controls">
            <a href="<?= $siteNavRoot ?>profile/index.php"
               class="site-profile-link" title="My Profile" aria-label="My Profile"
               <?= $siteNavActive === 'profile' ? 'aria-current="page"' : '' ?>>
                <span class="site-user-avatar" aria-hidden="true">
                    <?php if ($siteNavProfilePhoto): ?>
                        <img src="<?= $siteNavRoot ?>profile/photo.php" alt="">
                    <?php else: ?>
                        <?= htmlspecialchars($siteNavInitial, ENT_QUOTES, 'UTF-8') ?>
                    <?php endif; ?>
                </span>
            </a>
            <span class="site-user-name" title="<?= htmlspecialchars($siteNavName, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($siteNavName, ENT_QUOTES, 'UTF-8') ?></span>

            <!-- Logout must be a POST form (auth/logout.php rejects GET requests). -->
            <form action="<?= $siteNavRoot ?>auth/logout.php" method="POST" class="site-logout-form">
                <button type="submit" class="site-logout-btn">Log out</button>
            </form>

            <button type="button" class="wtw-nav-toggle" id="wtwNavToggle"
                    aria-label="Open navigation menu" aria-controls="wtwSideDrawer" aria-expanded="false">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
        </div>
    </div>
</header>

<!-- Siblings of the header: avoids old navbar flex rules making these inline. -->
<div id="wtwDrawerBackdrop" aria-hidden="true"></div>
<aside id="wtwSideDrawer" role="dialog" aria-modal="true"
       aria-labelledby="wtwDrawerTitle" aria-hidden="true" inert>
    <div class="wtw-drawer-header">
        <strong id="wtwDrawerTitle">Navigation</strong>
        <button type="button" class="wtw-drawer-close" id="wtwDrawerClose" aria-label="Close navigation menu">&times;</button>
    </div>
    <nav class="wtw-drawer-links" aria-label="Mobile navigation">
        <?php foreach ($siteNavSections as [$key, $label, $path]): ?>
            <a href="<?= htmlspecialchars($siteNavRoot . $path, ENT_QUOTES, 'UTF-8') ?>"
               class="<?= $siteNavActive === $key ? 'is-active' : '' ?>"
               <?= $siteNavActive === $key ? 'aria-current="page"' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></a>
        <?php endforeach; ?>
    </nav>
</aside>

<script>
(function () {
    'use strict';
    const toggle = document.getElementById('wtwNavToggle');
    const drawer = document.getElementById('wtwSideDrawer');
    const closeButton = document.getElementById('wtwDrawerClose');
    const backdrop = document.getElementById('wtwDrawerBackdrop');
    if (!toggle || !drawer || !closeButton || !backdrop) return;

    function openDrawer() {
        drawer.removeAttribute('inert');
        drawer.setAttribute('aria-hidden', 'false');
        document.body.classList.add('wtw-drawer-open');
        toggle.setAttribute('aria-expanded', 'true');
        toggle.setAttribute('aria-label', 'Close navigation menu');
        closeButton.focus();
    }

    function closeDrawer(restoreFocus) {
        document.body.classList.remove('wtw-drawer-open');
        toggle.setAttribute('aria-expanded', 'false');
        toggle.setAttribute('aria-label', 'Open navigation menu');
        if (restoreFocus) toggle.focus();
        drawer.setAttribute('inert', '');
        drawer.setAttribute('aria-hidden', 'true');
    }

    toggle.addEventListener('click', function () {
        if (document.body.classList.contains('wtw-drawer-open')) {
            closeDrawer(true);
        } else {
            openDrawer();
        }
    });
    closeButton.addEventListener('click', function () { closeDrawer(true); });
    backdrop.addEventListener('click', function () { closeDrawer(true); });
    drawer.querySelectorAll('a').forEach(function (link) {
        link.addEventListener('click', function () { closeDrawer(false); });
    });
    document.addEventListener('keydown', function (event) {
        if (!document.body.classList.contains('wtw-drawer-open')) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            closeDrawer(true);
        } else if (event.key === 'Tab') {
            const focusable = Array.from(drawer.querySelectorAll('button, a[href]'));
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
    });
    window.addEventListener('resize', function () {
        if (window.innerWidth > 900 && document.body.classList.contains('wtw-drawer-open')) {
            closeDrawer(false);
        }
    });
})();
</script>
