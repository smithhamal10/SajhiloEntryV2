
<?php
require __DIR__ . '/app/bootstrap.php';

$id = (int)($_SESSION['pending_user'] ?? 0);

if (!$id) {
    redirect('register.php');
}

$q = db()->prepare('SELECT email FROM users WHERE id = ? LIMIT 1');
$q->execute([$id]);
$u = $q->fetch();

if (!$u) {
    unset($_SESSION['pending_user']);
    redirect('register.php');
}

$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $code = trim($_POST['code'] ?? '');

    if (!preg_match('/^[0-9]{6}$/', $code)) {
        $err = 'Please enter a valid 6-digit code.';
    } else {
        $q = db()->prepare("
            SELECT *
            FROM otp_codes
            WHERE user_id = ?
              AND purpose = 'register'
              AND used_at IS NULL
              AND expires_at > NOW()
            ORDER BY id DESC
            LIMIT 1
        ");

        $q->execute([$id]);
        $otp = $q->fetch();

        if (!$otp || !password_verify($code, $otp['code_hash'])) {
            $err = 'The code is invalid or expired.';
        } else {
            db()->prepare(
                'UPDATE otp_codes SET used_at = NOW() WHERE id = ?'
            )->execute([$otp['id']]);

            db()->prepare(
                'UPDATE users SET email_verified_at = NOW() WHERE id = ?'
            )->execute([$id]);

            unset($_SESSION['pending_user']);

            session_regenerate_id(true);
            $_SESSION['user_id'] = $id;

            flash(
                'success',
                'Email verified. Submit your NPR 5,000 payment to activate access.'
            );

            redirect('payment.php');
        }
    }
}

page_header('Verify email');
?>

<div class="auth-wrap">
    <div class="auth-card">

        <span class="eyebrow">EMAIL VERIFICATION</span>

        <h1>Check your inbox</h1>

        <p>
            Enter the 6-digit code sent to
            <b><?= e($u['email']) ?></b>.
        </p>

        <?php if ($err): ?>
            <div class="alert error"><?= e($err) ?></div>
        <?php endif; ?>

        <form method="post">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

            <label>Verification code</label>

            <input
                name="code"
                inputmode="numeric"
                pattern="[0-9]{6}"
                maxlength="6"
                required
                placeholder="000000"
                autocomplete="one-time-code"
            >

            <button class="btn primary full" type="submit">
                Verify email
            </button>
        </form>

        <form method="post" action="resend-otp.php" class="inline-form">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

            <button class="text-button" type="submit">
                Resend code
            </button>
        </form>

    </div>
</div>

<?php page_footer(); ?>
