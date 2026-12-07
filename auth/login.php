<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';

// Already logged in? Go to dashboard.
if (isset($_SESSION['user_id'])) {
    header('Location: ../dashboard.php');
    exit;
}

$error = '';
$email = '';
$registered = isset($_GET['registered']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = 'Please enter your email and password.';
    } else {

        try {
            // Find the account by email.
            $stmt = $pdo->prepare(
                'SELECT user_id, full_name, password_hash
                 FROM users
                 WHERE email = ?'
            );

            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            // Verify the submitted password.
            if (
                $user &&
                password_verify(
                    $password,
                    $user['password_hash']
                )
            ) {
                // Prevent session fixation.
                session_regenerate_id(true);

                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['full_name'] = $user['full_name'];

                header('Location: ../dashboard.php');
                exit;

            } else {
                $error = 'Invalid email or password.';
            }

        } catch (PDOException $e) {
            error_log($e->getMessage());
            $error = 'Unable to log in right now.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Log In | What to Wear?</title>

    <link rel="stylesheet"
          href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/welcome_entry.css">
</head>

<body>

<div class="auth-container">
    <div class="auth-card">

        <a class="auth-back-link" href="../index.php" aria-label="Back to welcome page" title="Back to welcome page">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m15 18-6-6 6-6" />
                <path d="M9 12h11" />
            </svg>
        </a>



        <h1>What to Wear?</h1>
        <h2>Welcome Back</h2>

        <p>Log in to manage your digital wardrobe.</p>

        <?php if ($registered): ?>
            <div class="success-box">
                Registration successful!
                You can now log in.
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="error-box">
                <?= htmlspecialchars(
                    $error,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">

            <label for="email">
                Email Address
            </label>

            <input
                type="email"
                id="email"
                name="email"
                value="<?= htmlspecialchars(
                    $email,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>"
                required
            >

            <label for="password">
                Password
            </label>

            <input
                type="password"
                id="password"
                name="password"
                required
            >

            <button type="submit">
                Log In
            </button>

        </form>

        <p class="auth-link">
            Don't have an account?
            <a href="register.php">Sign Up</a>
        </p>

    </div>
</div>

</body>
</html>

