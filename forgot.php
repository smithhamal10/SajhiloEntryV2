
<?php
require __DIR__ . '/app/bootstrap.php';

if (current_user()) {
    redirect('dashboard.php');
}

$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $email = strtolower(trim($_POST['email'] ?? ''));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $err = 'Please enter a valid email address.';
    } else {
        try {
            $q = db()->prepare(
                'SELECT id, name, email FROM users WHERE email = ? LIMIT 1'
            );
            $q->execute([$email]);
            $user = $q->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                $err = 'No account was found with this email address.';
            } else {
                $userId = (int)$user['id'];

                // Send OTP using the existing application function.
                $sent = issue_otp($userId, $user['email'], 'reset');

                if ($sent === true) {
                    $_SESSION['reset_user'] = $userId;
                    redirect('reset.php');
                } else {
                    $err = 'OTP email could not be sent. Please check your email configuration and try again.';
                }
            }
        } catch (Throwable $e) {
            error_log(
                'SajhiloEntry forgot password error: ' . $e->getMessage()
            );

            $err = 'Something went wrong. Please try again later.';
        }
    }
}

page_header('Forgot password');
?>

<div class="auth-wrap">
    <div class="auth-card">

        <span class="eyebrow">ACCOUNT RECOVERY</span>

        <h1>Forgot password?</h1>

        <p>
            Enter your registered email address.
            We will send you a six-digit verification code.
        </p>

        <?php if ($err): ?>
            <div class="alert error"><?= e($err) ?></div>
        <?php endif; ?>

        <form method="post">

            <input
                type="hidden"
                name="csrf"
                value="<?= e(csrf_token()) ?>"
            >

            <label>Email address</label>

            <input
                type="email"
                name="email"
                placeholder="Enter your registered email"
                autocomplete="email"
                required
            >

            <button type="submit" class="btn primary full">
                Send reset code
            </button>

        </form>

        <p class="auth-bottom">
            Remember your password?
            <a href="login.php">Sign in</a>
        </p>

    </div>
</div>

<?php page_footer(); ?>
