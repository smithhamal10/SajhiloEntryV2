
<?php
require __DIR__ . '/app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('verify.php');
}

csrf_check();

$id = (int)($_SESSION['pending_user'] ?? 0);

if (!$id) {
    redirect('register.php');
}

$q = db()->prepare(
    'SELECT email, email_verified_at FROM users WHERE id = ? LIMIT 1'
);

$q->execute([$id]);
$u = $q->fetch();

if (!$u) {
    unset($_SESSION['pending_user']);
    redirect('register.php');
}

if (!empty($u['email_verified_at'])) {
    unset($_SESSION['pending_user']);
    redirect('login.php');
}

// Basic resend cooldown.
$lastSent = (int)($_SESSION['otp_last_sent'] ?? 0);

if (time() - $lastSent < 60) {
    flash('warning', 'Please wait 60 seconds before requesting another code.');
    redirect('verify.php');
}

$ok = issue_otp($id, $u['email'], 'register');

if ($ok) {
    $_SESSION['otp_last_sent'] = time();

    flash('success', 'A new verification code has been sent to your email.');
} else {
    flash('error', 'Could not send email. Check Gmail SMTP configuration.');
}

redirect('verify.php');
