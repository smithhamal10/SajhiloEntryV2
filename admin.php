
<?php
/**
 * SajhiloEntry - Admin Dashboard
 */

require __DIR__ . '/app/bootstrap.php';

$admin = require_admin();

$db = db();

// Dashboard statistics
$stats = $db->query("
    SELECT COUNT(*) AS users
    FROM users
    WHERE role = 'user'
")->fetch();

$rev = $db->query("
    SELECT COALESCE(SUM(amount), 0)
    FROM payments
    WHERE status = 'approved'
")->fetchColumn();

$pending = $db->query("
    SELECT COUNT(*)
    FROM payments
    WHERE status = 'pending'
")->fetchColumn();

$approved = $db->query("
    SELECT COUNT(*)
    FROM payments
    WHERE status = 'approved'
")->fetchColumn();

// Latest payments
$payments = $db->query("
    SELECT
        p.*,
        u.name,
        u.email
    FROM payments p
    INNER JOIN users u ON u.id = p.user_id
    ORDER BY p.created_at DESC, p.id DESC
    LIMIT 100
")->fetchAll();

// Latest users
$users = $db->query("
    SELECT
        id,
        name,
        email,
        access_status,
        created_at
    FROM users
    WHERE role = 'user'
    ORDER BY id DESC
    LIMIT 100
")->fetchAll();

page_header('Admin panel');
?>

<div class="dash-head">
    <div>
        <span class="eyebrow">CONTROL CENTER</span>
        <h1>Admin dashboard</h1>
        <p>
            Manage account access, payment verification
            and platform revenue.
        </p>
    </div>

    <span class="status pending">
        <?= number_format((int)$pending) ?> pending
    </span>
</div>

<!-- DASHBOARD STATISTICS -->

<div class="metric-grid">

    <div class="metric">
        <small>Registered users</small>
        <b><?= number_format((int)$stats['users']) ?></b>
    </div>

    <div class="metric">
        <small>Approved revenue</small>
        <b>
            NPR <?= number_format((float)$rev, 2) ?>
        </b>
    </div>

    <div class="metric">
        <small>Awaiting review</small>
        <b><?= number_format((int)$pending) ?></b>
    </div>

    <div class="metric">
        <small>Approved payments</small>
        <b><?= number_format((int)$approved) ?></b>
    </div>

</div>

<!-- PAYMENT MANAGEMENT -->

<section class="panel history">

    <h2>Payment notifications & approvals</h2>

    <div class="table-wrap">

        <table>

            <thead>
                <tr>
                    <th>User</th>
                    <th>Method / Reference</th>
                    <th>Amount</th>
                    <th>Proof</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

            <?php if (!$payments): ?>

                <tr>
                    <td colspan="6">No payment records found.</td>
                </tr>

            <?php else: ?>

                <?php foreach ($payments as $p): ?>

                    <tr>

                        <td>
                            <?= e($p['name']) ?>
                            <small class="block">
                                <?= e($p['email']) ?>
                            </small>
                        </td>

                        <td>
                            <?= e(strtoupper($p['method'])) ?>
                            <small class="block">
                                <?= e($p['reference_no']) ?>
                            </small>
                        </td>

                        <td>
                            NPR <?= number_format((float)$p['amount'], 2) ?>
                        </td>

                        <td>
                            <?php if (!empty($p['proof_file'])): ?>

                                <a
                                    href="admin-proof.php?id=<?= (int)$p['id'] ?>"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    View receipt
                                </a>

                            <?php else: ?>

                                <span>Not uploaded</span>

                            <?php endif; ?>
                        </td>

                        <td>
                            <span class="status <?= e($p['status']) ?>">
                                <?= e(ucfirst($p['status'])) ?>
                            </span>
                        </td>

                        <td>

                            <?php if ($p['status'] === 'pending'): ?>

                                <form
                                    method="post"
                                    action="admin-payment-action.php"
                                    class="action-form"
                                    onsubmit="return confirm('Are you sure you want to process this payment?');"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf"
                                        value="<?= e(csrf_token()) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="id"
                                        value="<?= (int)$p['id'] ?>"
                                    >

                                    <button
                                        type="submit"
                                        name="action"
                                        value="approve"
                                        class="mini-btn approve"
                                    >
                                        Approve
                                    </button>

                                    <button
                                        type="submit"
                                        name="action"
                                        value="reject"
                                        class="mini-btn reject"
                                    >
                                        Reject
                                    </button>

                                </form>

                            <?php else: ?>

                                —

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

<!-- USER MANAGEMENT -->

<section class="panel history">

    <h2>User access management</h2>

    <div class="table-wrap">

        <table>

            <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Access</th>
                    <th>Joined</th>
                </tr>
            </thead>

            <tbody>

            <?php if (!$users): ?>

                <tr>
                    <td colspan="4">No registered users found.</td>
                </tr>

            <?php else: ?>

                <?php foreach ($users as $x): ?>

                    <tr>

                        <td><?= e($x['name']) ?></td>

                        <td><?= e($x['email']) ?></td>

                        <td>
                            <span class="status <?= e($x['access_status']) ?>">
                                <?= e(ucfirst($x['access_status'])) ?>
                            </span>
                        </td>

                        <td><?= e($x['created_at']) ?></td>

                    </tr>

                <?php endforeach; ?>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

<?php page_footer(); ?>
