
<?php
require_once __DIR__ . '/../config/database.php';

$errors = [];
$full_name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    // Validate name
    if ($full_name === '') {
        $errors[] = 'Full name is required.';
    }

    // Validate email
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    // Validate password
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }

    // Check password confirmation
    if ($password !== $confirm_password) {
        $errors[] = 'Passwords do not match.';
    }

    // Save user if validation passes
    if (empty($errors)) {

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO users
                 (full_name, email, password_hash)
                 VALUES (?, ?, ?)'
            );

            $hashed_password = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $stmt->execute([
                $full_name,
                $email,
                $hashed_password
            ]);

            header('Location: login.php?registered=1');
            exit;

        } catch (PDOException $e) {

            // MySQL duplicate email error
            if ($e->getCode() === '23000') {
                $errors[] = 'This email is already registered.';
            } else {
                error_log($e->getMessage());
                $errors[] = 'Registration failed. Please try again.';
            }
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

    <title>Sign Up | What to Wear?</title>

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
        <h2>Create an Account</h2>

        <p>Start organizing your wardrobe today.</p>

        <?php if (!empty($errors)): ?>
            <div class="error-box">
                <?php foreach ($errors as $error): ?>
                    <p>
                        <?= htmlspecialchars(
                            $error,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>
                    </p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">

            <label for="full_name">Full Name</label>
            <input
                type="text"
                id="full_name"
                name="full_name"
                value="<?= htmlspecialchars(
                    $full_name,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>"
                required
            >

            <label for="email">Email Address</label>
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

            <label for="password">Password</label>
            <input
                type="password"
                id="password"
                name="password"
                minlength="8"
                required
            >

            <label for="confirm_password">
                Confirm Password
            </label>
            <input
                type="password"
                id="confirm_password"
                name="confirm_password"
                minlength="8"
                required
            >

            <button type="submit">
                Create Account
            </button>

        </form>

        <p class="auth-link">
            Already have an account?
            <a href="login.php">Log In</a>
        </p>

    </div>

</div>

</body>
</html>
