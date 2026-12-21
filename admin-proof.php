
<?php
/**
 * SajhiloEntry - Secure Payment Proof Viewer
 */

require __DIR__ . '/app/bootstrap.php';

require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    exit('Method not allowed.');
}

$id = (int)($_GET['id'] ?? 0);

if ($id < 1) {
    http_response_code(400);
    exit('Invalid payment ID.');
}

// Find payment receipt
$q = db()->prepare("
    SELECT proof_file
    FROM payments
    WHERE id = ?
    LIMIT 1
");

$q->execute([$id]);

$p = $q->fetch();

if (!$p || empty($p['proof_file'])) {
    http_response_code(404);
    exit('Payment proof not found.');
}

// Only allow a filename, not a supplied directory path
$name = basename($p['proof_file']);

$path = __DIR__ . '/uploads/proofs/' . $name;

if (!is_file($path)) {
    http_response_code(404);
    exit('Payment proof file is missing.');
}

// Verify actual file MIME type
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($path);

$allowed = [
    'image/jpeg',
    'image/png',
    'application/pdf'
];

if (!in_array($mime, $allowed, true)) {
    http_response_code(415);
    exit('Unsupported payment proof format.');
}

// Prevent browser caching and content sniffing
header('Content-Type: ' . $mime);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="payment-proof"');

readfile($path);
exit;
