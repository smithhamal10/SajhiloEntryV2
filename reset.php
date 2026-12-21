
<?php
require __DIR__ . '/app/bootstrap.php';

$id = (int)($_SESSION['reset_user'] ?? 0);

if ($id <= 0) {
    redirect('forgot.php');
}

$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $code = trim($_POST['code'] ?? '');
    $pass = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (!preg_match('/^[0-9]{6}$/', $code)) {
        $err = 'Please enter your valid 6-digit code.';
    } elseif (strlen($pass) < 10) {
        $err = 'Password must be at least 10 characters.';
    } elseif ($pass !== $confirm) {
        $err = 'Passwords do not match.';
    } else {
        try {
            $pdo = db();

            $pdo->beginTransaction();

            $q = $pdo->prepare("
                SELECT *
                FROM otp_codes
                WHERE user_id = ?
                  AND purpose = 'reset'
                  AND used_at IS NULL
                  AND expires_at > NOW()
                ORDER BY id DESC
                LIMIT 1
                FOR UPDATE
            ");

            $q->execute([$id]);
            $otp = $q->fetch(PDO::FETCH_ASSOC);

            if (!$otp || !password_verify($code, $otp['code_hash'])) {
                $pdo->rollBack();
                $err = 'Invalid or expired verification code.';
            } else {
                $newHash = password_hash($pass, PASSWORD_DEFAULT);

                $updateUser = $pdo->prepare("
                    UPDATE users
                    SET password_hash = ?
                    WHERE id = ?
                ");

                $updateUser->execute([$newHash, $id]);

                $updateOtp = $pdo->prepare("
                    UPDATE otp_codes
                    SET used_at = NOW()
                    WHERE id = ?
                ");

                $updateOtp->execute([$otp['id']]);

                $pdo->commit();

                unset($_SESSION['reset_user']);

                session_regenerate_id(true);

                flash('success', 'Password reset successfully. Please sign in.');

                redirect('login.php');
            }

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('SajhiloEntry reset password error: ' . $e->getMessage());

            $err = 'Something went wrong. Please try again.';
        }
    }
}

page_header('Reset password');
?>

<div class="auth-wrap">
    <div class="auth-card">

        <span class="eyebrow">SECURE RESET</span>

        <h1>Choose a new password</h1>

        <p>
            Enter the 6-digit code sent to your email
            and create your new password.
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

            <label>6-digit email code</label>

            <input
                type="text"
                name="code"
                maxlength="6"
                inputmode="numeric"
                pattern="[0-9]{6}"
                placeholder="Enter verification code"
                required
            >

            <label>New password</label>

            <div class="password-field">
                <input
                    type="password"
                    id="password"
                    name="password"
                    minlength="10"
                    autocomplete="new-password"
                    required
                >

                <button
                    type="button"
                    class="eye"
                    data-toggle="password"
                    aria-label="Show password"
                >◉</button>
            </div>

            <label>Confirm new password</label>

            <input
                type="password"
                name="confirm_password"
                minlength="10"
                autocomplete="new-password"
                required
            >

            <button type="submit" class="btn primary full">
                Reset password
            </button>

        </form>

        <p class="auth-bottom">
            <a href="forgot.php">Request another reset code</a>
        </p>

    </div>
</div>

<?php page_footer(); ?>
