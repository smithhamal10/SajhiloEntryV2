
<?php
/**
 * SajhiloEntry - Admin Payment Approval
 */

require __DIR__ . '/app/bootstrap.php';

$admin = require_admin();

// Only POST requests are accepted
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

csrf_check();

$id = (int)($_POST['id'] ?? 0);
$action = $_POST['action'] ?? '';

if ($id < 1 || !in_array($action, ['approve', 'reject'], true)) {
    flash('error', 'Invalid payment action.');
    redirect('admin.php');
}

$db = db();

try {

    $db->beginTransaction();

    // Lock payment row while reviewing
    $q = $db->prepare("
        SELECT *
        FROM payments
        WHERE id = ?
        FOR UPDATE
    ");

    $q->execute([$id]);

    $payment = $q->fetch();

    if (!$payment) {
        throw new RuntimeException('Payment record not found.');
    }

    if ($payment['status'] !== 'pending') {
        throw new RuntimeException(
            'This payment has already been reviewed.'
        );
    }

    $status = $action === 'approve'
        ? 'approved'
        : 'rejected';

    // Update payment status
    $q = $db->prepare("
        UPDATE payments
        SET
            status = ?,
            reviewed_by = ?,
            reviewed_at = NOW()
        WHERE id = ?
    ");

    $q->execute([
        $status,
        $admin['id'],
        $id
    ]);

    // Activate user access after approval
    if ($status === 'approved') {

        $q = $db->prepare("
            UPDATE users
            SET
                access_status = 'active',
                access_until = DATE_ADD(NOW(), INTERVAL 1 YEAR)
            WHERE id = ?
        ");

        $q->execute([
            $payment['user_id']
        ]);
    }

    $db->commit();

    if ($status === 'approved') {

        flash(
            'success',
            'Payment approved successfully. User access activated for one year.'
        );

    } else {

        flash(
            'success',
            'Payment rejected successfully.'
        );
    }

} catch (Throwable $e) {

    if ($db->inTransaction()) {
        $db->rollBack();
    }

    error_log(
        'SajhiloEntry admin payment action error: ' .
        $e->getMessage()
    );

    flash('error', $e->getMessage());
}

redirect('admin.php');
