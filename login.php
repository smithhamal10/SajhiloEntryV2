
<?php
require __DIR__ . '/app/bootstrap.php';

/* =========================================
   LOGIN PAGE
========================================= */

// Already logged-in users
if (current_user()) {
    $user = current_user();

    redirect(
        ($user['role'] ?? '') === 'admin'
            ? 'admin.php'
            : 'dashboard.php'
    );
}

$err = '';

/* =========================================
   PROCESS LOGIN
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    csrf_check();

    $email = strtolower(trim($_POST['email'] ?? ''));
    $pass = $_POST['password'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $err = 'Please enter a valid email address.';

    } elseif ($pass === '') {

        $err = 'Please enter your password.';

    } else {

        try {

            $q = db()->prepare(
                'SELECT *
                 FROM users
                 WHERE email = ?
                 LIMIT 1'
            );

            $q->execute([$email]);

            $u = $q->fetch();

            if (
                !$u ||
                !password_verify($pass, $u['password_hash'])
            ) {

                $err = 'Incorrect email or password.';

            } elseif (empty($u['email_verified_at'])) {

                $_SESSION['pending_user'] = (int) $u['id'];

                redirect('verify.php');

            } else {

                // Prevent session fixation.
                session_regenerate_id(true);

                $_SESSION['user_id'] = (int) $u['id'];

                unset($_SESSION['pending_user']);

                if (($u['role'] ?? '') === 'admin') {
                    redirect('admin.php');
                }

                redirect('dashboard.php');
            }

        } catch (Throwable $exception) {

            error_log(
                'SajhiloEntry LOGIN ERROR: ' .
                $exception->getMessage()
            );

            $err = 'Unable to sign in right now. Please try again.';
        }
    }
}

/* =========================================
   PAGE
========================================= */

page_header('Sign in');

?>

<div class="auth-wrap">

    <div class="auth-card">

        <span class="eyebrow">WELCOME BACK</span>

        <h1>Sign in</h1>

        <p>Continue to your document workspace.</p>

        <?php if ($err): ?>

            <div class="alert error">
                <?= e($err) ?>
            </div>

        <?php endif; ?>

        <form method="post"
              action="<?= e(app_url('login.php')) ?>">

            <input
                type="hidden"
                name="csrf"
                value="<?= e(csrf_token()) ?>"
            >

            <label>Email address</label>

            <input
                type="email"
                name="email"
                required
                autocomplete="username"
                value="<?= e($_POST['email'] ?? '') ?>"
            >

            <label>Password</label>

            <div class="password-field">

                <input
                    type="password"
                    name="password"
                    id="password"
                    required
                    autocomplete="current-password"
                >

                <button
                    type="button"
                    class="eye"
                    data-toggle="password"
                    aria-label="Show password"
                >◉</button>

            </div>

            <div class="form-row">

                <span></span>

                <a href="<?= e(app_url('forgot.php')) ?>">
                    Forgot password?
                </a>

            </div>

            <button
                type="submit"
                class="btn primary full"
            >
                Sign in
            </button>

        </form>

        <p class="auth-bottom">
            New to SajhiloEntry?

            <a href="<?= e(app_url('register.php')) ?>">
                Create account
            </a>
        </p>

    </div>

</div>

<?php page_footer(); ?>
