
<?php
/**
 * SajhiloEntry - Payment Page
 * eSewa and Bank QR Payment
 */

require __DIR__ . '/app/bootstrap.php';

$u = require_login();

if ($u['role'] === 'admin') {
    redirect('admin.php');
}

$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    csrf_check();

    $method = $_POST['method'] ?? '';
    $ref = trim($_POST['reference_no'] ?? '');

    if (!in_array($method, ['esewa', 'bank'], true) || $ref === '') {

        $err = 'Choose a payment method and enter its transaction/reference number.';

    } elseif (
        empty($_FILES['proof']['tmp_name']) ||
        $_FILES['proof']['error'] !== UPLOAD_ERR_OK
    ) {

        $err = 'Upload your payment screenshot or receipt.';

    } else {

        $f = $_FILES['proof'];

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);

        $allowed = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'application/pdf' => 'pdf'
        ];

        if (!isset($allowed[$mime]) || $f['size'] > 5 * 1024 * 1024) {

            $err = 'Proof must be JPG, PNG or PDF up to 5 MB.';

        } else {

            $uploadDir = __DIR__ . '/uploads/proofs/';

            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }

            $name = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];

            if (!move_uploaded_file($f['tmp_name'], $uploadDir . $name)) {

                $err = 'Could not upload payment proof. Please try again.';

            } else {

                try {

                    db()->prepare(
                        "INSERT INTO payments
                        (user_id, amount, method, reference_no, proof_file)
                        VALUES (?, ?, ?, ?, ?)"
                    )->execute([
                        $u['id'],
                        cfg('access_price'),
                        $method,
                        $ref,
                        $name
                    ]);

                    $adminEmail = cfg('admin_email');

                    if ($adminEmail) {

                        send_mail_message(
                            $adminEmail,
                            'New SajhiloEntry payment submitted',
                            "A user submitted a payment for review.\n" .
                            "User: {$u['name']} ({$u['email']})\n" .
                            "Method: {$method}\n" .
                            "Reference: {$ref}\n" .
                            "Amount: NPR " .
                            number_format((float)cfg('access_price')) .
                            "\nPlease sign in to the admin panel to review the receipt."
                        );
                    }

                    flash(
                        'success',
                        'Payment submitted. Admin has been notified; access activates after verification.'
                    );

                    redirect('payment.php');

                } catch (Throwable $e) {

                    if (is_file($uploadDir . $name)) {
                        unlink($uploadDir . $name);
                    }

                    error_log('SajhiloEntry payment error: ' . $e->getMessage());

                    $err = 'Payment submission failed. Please try again.';
                }
            }
        }
    }
}

$q = db()->prepare(
    'SELECT * FROM payments WHERE user_id = ? ORDER BY id DESC'
);

$q->execute([$u['id']]);

$payments = $q->fetchAll();

$p = cfg('payment');

page_header('Activate access');
?>

<div class="page-title">
    <span class="eyebrow">ACCOUNT ACTIVATION</span>

    <h1>Activate your access</h1>

    <p>
        One-time payment of NPR
        <?= number_format((float)cfg('access_price')) ?>.
        Access starts after manual verification.
    </p>
</div>

<div class="payment-layout">

    <!-- PAYMENT DETAILS -->

    <section class="panel">

        <h2>Payment details</h2>

        <!-- ESEWA PAYMENT -->

        <div class="pay-method">

            <h3>eSewa Payment</h3>

            <p>
                Account name:
                <?= e($p['esewa_name']) ?><br>

                eSewa ID:
                <b><?= e($p['esewa_id']) ?></b>
            </p>

            <?php if (!empty($p['esewa_qr_image'])): ?>

                <div class="qr-wrapper">

                    <h4>Scan eSewa QR</h4>

                    <img
                        class="qr"
                        src="<?= e($p['esewa_qr_image']) ?>"
                        alt="eSewa Payment QR Code"
                    >

                </div>

            <?php endif; ?>

        </div>

        <!-- BANK PAYMENT -->

        <div class="pay-method">

            <h3>Bank Transfer</h3>

            <p>
                Bank:
                <?= e($p['bank_name']) ?><br>

                Account name:
                <?= e($p['bank_account_name']) ?><br>

                Account number:
                <b><?= e($p['bank_account_number']) ?></b><br>

                Branch:
                <?= e($p['bank_branch']) ?>
            </p>

            <?php if (!empty($p['bank_qr_image'])): ?>

                <div class="qr-wrapper">

                    <h4>Scan Bank QR</h4>

                    <img
                        class="qr"
                        src="<?= e($p['bank_qr_image']) ?>"
                        alt="Bank Payment QR Code"
                    >

                </div>

            <?php endif; ?>

        </div>

    </section>


    <!-- PAYMENT SUBMISSION FORM -->

    <section class="panel">

        <h2>Submit payment proof</h2>

        <?php if ($err): ?>

            <div class="alert error">
                <?= e($err) ?>
            </div>

        <?php endif; ?>

        <form method="post" enctype="multipart/form-data">

            <input
                type="hidden"
                name="csrf"
                value="<?= e(csrf_token()) ?>"
            >

            <label>Payment method</label>

            <select name="method" required>

                <option value="esewa">eSewa</option>

                <option value="bank">Bank transfer</option>

            </select>


            <label>Transaction / reference number</label>

            <input
                type="text"
                name="reference_no"
                maxlength="150"
                required
                placeholder="Enter transaction reference"
            >


            <label>Receipt screenshot or PDF</label>

            <input
                type="file"
                name="proof"
                accept=".jpg,.jpeg,.png,.pdf"
                required
            >

            <button class="btn primary full" type="submit">
                Submit for approval
            </button>

        </form>

    </section>

</div>


<!-- PAYMENT HISTORY -->

<section class="panel history">

    <h2>Payment history</h2>

    <div class="table-wrap">

        <table>

            <tr>
                <th>Date</th>
                <th>Method</th>
                <th>Amount</th>
                <th>Reference</th>
                <th>Status</th>
            </tr>

            <?php foreach ($payments as $x): ?>

                <tr>

                    <td><?= e($x['created_at']) ?></td>

                    <td><?= e(strtoupper($x['method'])) ?></td>

                    <td>
                        NPR <?= number_format((float)$x['amount']) ?>
                    </td>

                    <td><?= e($x['reference_no']) ?></td>

                    <td>
                        <span class="status <?= e($x['status']) ?>">
                            <?= e($x['status']) ?>
                        </span>
                    </td>

                </tr>

            <?php endforeach; ?>

        </table>

    </div>

</section>

<?php page_footer(); ?>
