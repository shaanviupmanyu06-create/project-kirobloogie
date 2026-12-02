<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    $statement = $db->prepare('SELECT id, username, password_hash, role, must_change_password FROM `user` WHERE username = ?');
    $statement->bind_param('s', $username);
    $statement->execute();
    $user = $statement->get_result()->fetch_assoc();

    if (strlen($password) <= 72 && $user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'] ?: 'member';
        $_SESSION['must_change_password'] = (bool) $user['must_change_password'];
        header('Location: dashboard.php');
        exit;
    }

    $error = 'Username or password is incorrect.';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f5f9fc">
    <meta name="description" content="Sign in to your Kirobloogie account.">
    <title>Sign in | Kirobloogie</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="signin-theme.css?v=<?= (string) filemtime(__DIR__ . '/signin-theme.css') ?>">
</head>
<body class="signin-page">
    <main class="signin-shell">
        <section class="signin-art" aria-labelledby="welcome-heading">
            <div class="signin-art-copy">
                <p class="signin-eyebrow">YOUR SPACE, SECURED</p>
                <h1 id="welcome-heading">A simpler way to manage your account.</h1>
                <p>Sign in to pick up where you left off, or create an account in just a moment.</p>
            </div>
            <p class="signin-art-foot"><span aria-hidden="true">✦</span> A little space that's all yours</p>
        </section>

        <section class="signin-form-panel" aria-labelledby="signin-heading">
            <div class="signin-form-wrap">
                <p class="signin-form-eyebrow">WELCOME BACK</p>
                <h2 id="signin-heading">Sign in</h2>
                <p class="signin-form-subtitle">Enter your details to access your account.</p>

                <?php if ($error !== ''): ?>
                    <p class="signin-error" role="alert"><?= e($error) ?></p>
                <?php endif; ?>

                <form class="signin-form" method="post" action="login.php">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <div>
                        <label for="username">Username</label>
                        <input id="username" name="username" type="text" autocomplete="username" required maxlength="32" placeholder="Enter your username" value="<?= e((string) ($_POST['username'] ?? '')) ?>">
                    </div>

                    <div>
                        <label for="password">Password</label>
                        <input id="password" name="password" type="password" autocomplete="current-password" inputmode="numeric" pattern="[0-9]{6}" required minlength="6" maxlength="6" placeholder="Enter your 6-digit password">
                    </div>

                    <button class="signin-submit" type="submit">
                        <span>Sign in</span><span aria-hidden="true">&rarr;</span>
                    </button>
                </form>

                <p class="signin-register">New here? <a href="register.php">Create an account</a></p>
            </div>
        </section>
    </main>
    <footer class="site-security-note" role="note">Posts stay private until you choose to share them. We use safeguards to protect your account; no online service can guarantee perfect security.</footer>
</body>
</html>
