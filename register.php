
<?php

/**
 * SajhiloEntry - User Registration
 * Registration with Email OTP Verification
 */

require __DIR__ . '/app/bootstrap.php';

if (current_user()) {
    redirect('dashboard.php');
}

$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    csrf_check();

    $name = trim($_POST['name'] ?? '');

    $email = strtolower(trim($_POST['email'] ?? ''));

    $pass = $_POST['password'] ?? '';

    // Validate registration fields.
    if (
        strlen($name) < 2 ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($pass) < 10
    ) {

        $err = 'Enter a valid name/email and password with at least 10 characters.';

    } else {

        // Check existing account.
        $q = db()->prepare(
            'SELECT id FROM users WHERE email = ?'
        );

        $q->execute([$email]);

        if ($q->fetch()) {

            $err = 'An account with this email already exists.';

        } else {

            try {

                // Create account.
                db()->prepare(
                    'INSERT INTO users
                    (name,email,password_hash)
                    VALUES (?,?,?)'
                )->execute([
                    $name,
                    $email,
                    password_hash($pass, PASSWORD_DEFAULT)
                ]);

                $id = (int)db()->lastInsertId();

                // Store pending registration.
                $_SESSION['pending_user'] = $id;

                // Send verification code.
                if (issue_otp($id, $email, 'register')) {

                    flash(
                        'success',
                        'A verification code has been sent to your email.'
                    );

                } else {

                    flash(
                        'warning',
                        'Your account was created, but the verification email could not be sent. Please check your email settings or request a new code.'
                    );
                }

                redirect('verify.php');

            } catch (Throwable $e) {

                error_log(
                    'SajhiloEntry registration error: ' . $e->getMessage()
                );

                $err = 'Registration failed. Please try again.';
            }
        }
    }
}

page_header('Create account');

?>

<div class="auth-wrap">

    <div class="auth-card">

        <span class="eyebrow">START YOUR WORKSPACE</span>

        <h1>Create account</h1>

        <p>Register to access SajhiloEntry.</p>

        <?php if ($err): ?>

            <div class="alert error">
                <?= e($err) ?>
            </div>

        <?php endif; ?>

        <form method="post">

            <input
                type="hidden"
                name="csrf"
                value="<?= e(csrf_token()) ?>"
            >

            <label>Full name</label>

            <input
                type="text"
                name="name"
                required
                autocomplete="name"
                value="<?= e($_POST['name'] ?? '') ?>"
            >

            <label>Email address</label>

            <input
                type="email"
                name="email"
                required
                autocomplete="email"
                value="<?= e($_POST['email'] ?? '') ?>"
            >

            <label>
                Password
                <small>At least 10 characters</small>
            </label>

            <div class="password-field">

                <input
                    type="password"
                    name="password"
                    id="password"
                    minlength="10"
                    required
                    autocomplete="new-password"
                >

                <button
                    type="button"
                    class="eye"
                    data-toggle="password"
                    aria-label="Show password"
                >
                    ◉
                </button>

            </div>

            <button class="btn primary full" type="submit">
                Create account
            </button>

        </form>

        <p class="auth-bottom">
            Already registered?
            <a href="login.php">Sign in</a>
        </p>

    </div>

</div>

<?php page_footer(); ?>
