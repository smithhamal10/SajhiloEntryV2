
<?php
/**
 * SajhiloEntry - Application Bootstrap
 * Composer + PDF Parser + PHPMailer + Gmail SMTP + OTP
 *
 * Updated:
 * - Fixed CSS and JavaScript asset paths
 * - Added base_url() helper for reliable navigation
 * - Supports registration and password-reset OTP
 * - Improved session and security handling
 * - Preserves existing CSS classes and website layout
 */

/* =========================================
   LOAD CONFIGURATION
========================================= */

$configFile = dirname(__DIR__) . '/config.php';

if (!is_file($configFile)) {
    http_response_code(500);
    exit('SajhiloEntry configuration file is missing.');
}

$config = require $configFile;

if (!is_array($config)) {
    http_response_code(500);
    exit('SajhiloEntry configuration is invalid.');
}

date_default_timezone_set(
    $config['timezone'] ?? 'Asia/Kathmandu'
);

/* =========================================
   LOAD COMPOSER AUTOLOADER
========================================= */

$composerAutoload = dirname(__DIR__) . '/vendor/autoload.php';

if (is_file($composerAutoload)) {
    require_once $composerAutoload;
} else {
    error_log('SajhiloEntry ERROR: Composer autoload.php is missing.');
}

/* =========================================
   CHECK PDF PARSER
========================================= */

if (!class_exists(\Smalot\PdfParser\Parser::class)) {
    error_log('SajhiloEntry ERROR: Smalot PDF Parser is unavailable.');
}

/* =========================================
   CONFIGURATION HELPER
========================================= */

function cfg(?string $key = null)
{
    global $config;

    if ($key === null || $key === '') {
        return $config;
    }

    $parts = explode('.', $key);
    $value = $config;

    foreach ($parts as $part) {
        if (
            !is_array($value) ||
            !array_key_exists($part, $value)
        ) {
            return null;
        }

        $value = $value[$part];
    }

    return $value;
}

/* =========================================
   BASE URL HELPER
========================================= */

/**
 * Generates a URL using config.php base_url.
 *
 * Example:
 * app_url('assets/style.css')
 * app_url('dashboard.php')
 */

function app_url(string $path = ''): string
{
    $base = rtrim(
        (string) cfg('base_url'),
        '/'
    );

    $path = ltrim($path, '/');

    if ($base === '') {
        return $path;
    }

    return $base . ($path !== '' ? '/' . $path : '');
}

/* =========================================
   ASSET URL HELPER
========================================= */

function asset_url(string $file): string
{
    $file = ltrim($file, '/');

    $basePath = dirname(__DIR__);
    $filePath = $basePath . '/' . $file;

    $version = '1';

    if (is_file($filePath)) {
        $modified = filemtime($filePath);

        if ($modified !== false) {
            $version = (string) $modified;
        }
    }

    return app_url($file) . '?v=' . rawurlencode($version);
}

/* =========================================
   SESSION CONFIGURATION
========================================= */

$isHttps =
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
    (($_SERVER['SERVER_PORT'] ?? '') == 443);

if (session_status() !== PHP_SESSION_ACTIVE) {

    session_name('sajhilo_session');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

/* =========================================
   DATABASE CONNECTION
========================================= */

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $d = cfg('db');

    if (!is_array($d)) {
        throw new RuntimeException(
            'Database configuration missing.'
        );
    }

    $required = [
        'host',
        'name',
        'user',
        'pass',
        'charset'
    ];

    foreach ($required as $key) {
        if (!array_key_exists($key, $d)) {
            throw new RuntimeException(
                'Database configuration missing: ' . $key
            );
        }
    }

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        $d['host'],
        $d['name'],
        $d['charset']
    );

    $pdo = new PDO(
        $dsn,
        $d['user'],
        $d['pass'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    return $pdo;
}

/* =========================================
   SECURITY HELPERS
========================================= */

function e($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function redirect(string $to): never
{
    // Preserve explicitly supplied external URLs.
    if (
        preg_match('~^https?://~i', $to) ||
        str_starts_with($to, '/')
    ) {
        header('Location: ' . $to);
    } else {
        header('Location: ' . app_url($to));
    }

    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf'];
}

function csrf_check(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return;
    }

    $sessionToken = $_SESSION['csrf'] ?? '';
    $postedToken = $_POST['csrf'] ?? '';

    if (
        !is_string($sessionToken) ||
        !is_string($postedToken) ||
        $sessionToken === '' ||
        $postedToken === '' ||
        !hash_equals($sessionToken, $postedToken)
    ) {
        http_response_code(419);
        exit('Session expired. Refresh the page and try again.');
    }
}

/* =========================================
   FLASH MESSAGES
========================================= */

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        $type,
        $message
    ];
}

function get_flash(): ?array
{
    $f = $_SESSION['flash'] ?? null;

    unset($_SESSION['flash']);

    return is_array($f) ? $f : null;
}

/* =========================================
   USER AUTHENTICATION
========================================= */

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $q = db()->prepare(
        'SELECT
            id,
            name,
            email,
            role,
            access_status,
            access_until
         FROM users
         WHERE id = ?
         LIMIT 1'
    );

    $q->execute([
        (int) $_SESSION['user_id']
    ]);

    $user = $q->fetch();

    if (!$user) {
        unset($_SESSION['user_id']);
        return null;
    }

    return $user;
}

function require_login(): array
{
    $u = current_user();

    if (!$u) {
        redirect('login.php');
    }

    return $u;
}

function require_admin(): array
{
    $u = require_login();

    if (($u['role'] ?? '') !== 'admin') {
        http_response_code(403);
        exit('Forbidden: Administrator access required.');
    }

    return $u;
}

function require_active(): array
{
    $u = require_login();

    if (($u['role'] ?? '') === 'admin') {
        return $u;
    }

    $active = ($u['access_status'] ?? '') === 'active';

    $expired = !empty($u['access_until']) &&
        strtotime($u['access_until']) < time();

    if (!$active || $expired) {
        redirect('payment.php');
    }

    return $u;
}

/* =========================================
   SMTP CONFIGURATION CHECK
========================================= */

function smtp_configuration_valid(): bool
{
    $m = cfg('mail');

    if (!is_array($m)) {
        error_log('SajhiloEntry SMTP ERROR: Mail configuration missing.');
        return false;
    }

    $required = [
        'from_email',
        'smtp_host',
        'smtp_username',
        'smtp_password'
    ];

    foreach ($required as $key) {
        if (empty($m[$key])) {
            error_log(
                'SajhiloEntry SMTP ERROR: Missing configuration: ' . $key
            );

            return false;
        }
    }

    if (
        !filter_var($m['from_email'], FILTER_VALIDATE_EMAIL) ||
        !filter_var($m['smtp_username'], FILTER_VALIDATE_EMAIL)
    ) {
        error_log('SajhiloEntry SMTP ERROR: Invalid email address.');
        return false;
    }

    if ($m['from_email'] !== $m['smtp_username']) {
        error_log('SajhiloEntry SMTP ERROR: Sender and SMTP username must match.');
        return false;
    }

    if (!in_array(
        strtolower($m['smtp_encryption'] ?? 'tls'),
        ['tls', 'ssl'],
        true
    )) {
        error_log('SajhiloEntry SMTP ERROR: Invalid encryption setting.');
        return false;
    }

    return true;
}

/* =========================================
   EMAIL SENDING
========================================= */

function send_mail_message(
    string $email,
    string $subject,
    string $body
): bool {

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        error_log('SajhiloEntry SMTP ERROR: Invalid recipient.');
        return false;
    }

    if (!smtp_configuration_valid()) {
        return false;
    }

    if (!class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
        error_log('SajhiloEntry SMTP ERROR: PHPMailer is unavailable.');
        return false;
    }

    $m = cfg('mail');

    try {

        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

        $mail->isSMTP();

        $mail->Host = $m['smtp_host'];
        $mail->SMTPAuth = true;
        $mail->Username = trim($m['smtp_username']);

        $mail->Password = str_replace(
            ' ',
            '',
            trim($m['smtp_password'])
        );

        $mail->Port = (int) ($m['smtp_port'] ?? 587);

        if (strtolower($m['smtp_encryption'] ?? 'tls') === 'ssl') {
            $mail->SMTPSecure =
                \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        } else {
            $mail->SMTPSecure =
                \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        }

        $mail->Timeout = 30;
        $mail->SMTPKeepAlive = false;
        $mail->SMTPDebug = 0;
        $mail->CharSet = 'UTF-8';

        $mail->setFrom(
            $m['from_email'],
            $m['from_name'] ?? 'SajhiloEntry'
        );

        $mail->addAddress($email);

        $mail->isHTML(false);
        $mail->Subject = $subject;
        $mail->Body = $body;

        $mail->send();

        error_log('SajhiloEntry SMTP SUCCESS: Email sent.');

        return true;

    } catch (\Throwable $exception) {

        error_log(
            'SajhiloEntry EMAIL ERROR: ' .
            $exception->getMessage()
        );

        return false;
    }
}

/* =========================================
   OTP EMAIL CONTENT
========================================= */

function send_code(
    string $email,
    string $subject,
    string $code
): bool {

    $body =
        "Hello,\n\n" .
        "Your SajhiloEntry verification code is:\n\n" .
        $code .
        "\n\n" .
        "This code is valid for 10 minutes.\n\n" .
        "Please do not share this code with anyone.\n\n" .
        "If you did not request this code, please ignore this email.\n\n" .
        "Regards,\n" .
        "SajhiloEntry Team";

    return send_mail_message(
        $email,
        $subject,
        $body
    );
}

/* =========================================
   ISSUE OTP
   Supports registration and password reset.
========================================= */

function issue_otp(
    int $userId,
    string $email,
    string $purpose
): bool {

    if (
        $userId <= 0 ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        !in_array($purpose, ['register', 'reset'], true)
    ) {
        error_log('SajhiloEntry OTP ERROR: Invalid OTP request.');
        return false;
    }

    try {

        $code = (string) random_int(100000, 999999);

        $hash = password_hash(
            $code,
            PASSWORD_DEFAULT
        );

        $pdo = db();

        $q = $pdo->prepare(
            "INSERT INTO otp_codes
            (
                user_id,
                email,
                purpose,
                code_hash,
                expires_at
            )
            VALUES (
                ?, ?, ?, ?,
                DATE_ADD(NOW(), INTERVAL 10 MINUTE)
            )"
        );

        $q->execute([
            $userId,
            $email,
            $purpose,
            $hash
        ]);

        $newOtpId = (int) $pdo->lastInsertId();

        $subject = $purpose === 'reset'
            ? 'SajhiloEntry Password Reset Code'
            : 'SajhiloEntry Email Verification';

        $sent = send_code(
            $email,
            $subject,
            $code
        );

        if (!$sent) {

            $pdo->prepare(
                'DELETE FROM otp_codes WHERE id = ?'
            )->execute([$newOtpId]);

            error_log('SajhiloEntry OTP ERROR: Email delivery failed.');

            return false;
        }

        // Invalidate older OTP codes after successful delivery.
        $pdo->prepare(
            "UPDATE otp_codes
             SET used_at = NOW()
             WHERE user_id = ?
               AND purpose = ?
               AND id != ?
               AND used_at IS NULL"
        )->execute([
            $userId,
            $purpose,
            $newOtpId
        ]);

        return true;

    } catch (\Throwable $exception) {

        error_log(
            'SajhiloEntry OTP ERROR: ' .
            $exception->getMessage()
        );

        return false;
    }
}

/* =========================================
   PAGE HEADER
========================================= */

function page_header(string $title): void
{
    $u = current_user();
    $f = get_flash();

    $cssUrl = asset_url('assets/style.css');

    echo '<!doctype html>
    <html lang="en">

    <head>

        <meta charset="utf-8">

        <meta name="viewport"
              content="width=device-width, initial-scale=1">

        <meta name="theme-color" content="#111827">

        <title>' . e($title) . ' · SajhiloEntry</title>

        <link rel="stylesheet"
              href="' . e($cssUrl) . '">

    </head>

    <body>

    <nav class="nav">

        <a class="brand" href="' . e(app_url('index.php')) . '">

            <span class="brand-mark">S</span>

            SajhiloEntry

        </a>

        <div class="navlinks">';

    if ($u) {

        echo '<a href="' . e(app_url('dashboard.php')) . '">
                Dashboard
              </a>';

        if (($u['role'] ?? '') === 'admin') {

            echo '<a href="' . e(app_url('admin.php')) . '">
                    Admin
                  </a>';
        }

        echo '<a href="' . e(app_url('logout.php')) . '">
                Logout
              </a>';

    } else {

        echo '<a href="' . e(app_url('login.php')) . '">
                Login
              </a>

              <a class="nav-cta"
                 href="' . e(app_url('register.php')) . '">
                 Get started
              </a>';
    }

    echo '</div>
    </nav>

    <main class="container">';

    if ($f) {

        echo '<div class="alert ' . e($f[0]) . '">'
            . e($f[1]) .
            '</div>';
    }
}

/* =========================================
   PAGE FOOTER
========================================= */

function page_footer(): void
{
    $jsUrl = asset_url('assets/app.js');

    echo '</main>

    <footer>
        © ' . date('Y') . ' SajhiloEntry · PDF to ASYCUDA XML workspace
    </footer>

    <script src="' . e($jsUrl) . '" defer></script>

    </body>
    </html>';
}
