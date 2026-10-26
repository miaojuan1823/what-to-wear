<?php

require_once __DIR__ . '/includes/session.php';

// Only authenticated users can enter.
requireLogin();

$full_name = htmlspecialchars(
    $_SESSION['full_name'],
    ENT_QUOTES,
    'UTF-8'
);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Dashboard | What to Wear?</title>

    <link rel="stylesheet"
          href="assets/css/style.css">
</head>

<body>

<div class="dashboard-container">

    <header class="dashboard-header">
        <h1>What to Wear?</h1>

        <form action="auth/logout.php" method="POST">
            <button type="submit"
                    class="logout-btn">
                Log Out
            </button>
        </form>
    </header>

    <main class="dashboard-content">

        <h2>Welcome, <?= $full_name ?>!</h2>

        <p>
            Your personal digital wardrobe
            starts here.
        </p>

        <div class="dashboard-card">
            <h3>My Wardrobe</h3>

            <p>
                Organize your clothing collection
                and manage your digital wardrobe.
            </p>

            <a href="wardrobe/add.php"
            class="back-link">
                + Add Clothing
            </a>
        </div>
        
        <div class="dashboard-card">

            <h3>My Outfits</h3>

            <p>
                View your saved outfit combinations
                or create a new look.
            </p>

            <a href="outfits/index.php"
            class="back-link">
                View My Outfits
            </a>

</div>


    </main>

</div>

</body>
</html>
