
<?php
/**
 * SajhiloEntry
 * PDF Invoice -> Google Gemini -> ASYCUDA XML
 *
 * Secure upload, AI extraction, XML generation,
 * validation, storage and conversion history.
 */

ob_start();

require_once __DIR__ . '/app/bootstrap.php';

$u = require_active();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard.php');
}

csrf_check();

/* =========================================
   HELPER: SAFE REDIRECT ERROR
========================================= */

function conversion_error(string $message): void
{
    flash('error', $message);
    redirect('dashboard.php');
}

/* =========================================
   VALIDATE UPLOAD
========================================= */

if (
    !isset($_FILES['invoice']) ||
    !isset($_FILES['invoice']['error']) ||
    $_FILES['invoice']['error'] !== UPLOAD_ERR_OK
) {
    conversion_error('Please select a valid PDF to upload.');
}

$f = $_FILES['invoice'];

$maxBytes = (int) cfg('upload_max_bytes');

if ($maxBytes <= 0) {
    $maxBytes = 15 * 1024 * 1024;
}

$originalName = basename((string)($f['name'] ?? ''));

if (
    empty($f['tmp_name']) ||
    !is_uploaded_file($f['tmp_name']) ||
    (int)$f['size'] < 1 ||
    (int)$f['size'] > $maxBytes ||
    strtolower(pathinfo($originalName, PATHINFO_EXTENSION)) !== 'pdf'
) {
    conversion_error('The PDF is invalid or exceeds the upload limit.');
}

/* =========================================
   CHECK PDF SIGNATURE
========================================= */

$fp = fopen($f['tmp_name'], 'rb');

if (!$fp) {
    conversion_error('Could not read the uploaded PDF.');
}

$signature = fread($fp, 5);
fclose($fp);

if ($signature !== '%PDF-') {
    conversion_error('The uploaded file is not a valid PDF.');
}

/* =========================================
   INITIALIZE FILE PATHS
========================================= */

$pdfPath = null;
$xmlPath = null;

try {

    /* =========================================
       LOAD DEPENDENCIES
    ========================================= */

    $autoload = __DIR__ . '/vendor/autoload.php';

    if (is_file($autoload)) {
        require_once $autoload;
    }

    if (!class_exists(DOMDocument::class)) {
        throw new RuntimeException(
            'PHP DOM extension is not enabled.'
        );
    }

    if (!function_exists('curl_init')) {
        throw new RuntimeException(
            'PHP cURL extension is not enabled.'
        );
    }

    /* =========================================
       GEMINI CONFIGURATION
    ========================================= */

    $readerConfig = [
        'api_key' => trim((string)cfg('gemini.api_key')),
        'model' => trim((string)cfg('gemini.model')),
        'timeout' => (int)(cfg('gemini.timeout') ?: 180)
    ];

    if ($readerConfig['api_key'] === '') {
        throw new RuntimeException(
            'Gemini API key is missing. Configure gemini.api_key in config.php.'
        );
    }

    if (
        $readerConfig['api_key'] === 'YOUR_GEMINI_API_KEY' ||
        $readerConfig['model'] === ''
    ) {
        throw new RuntimeException(
            'Gemini configuration is incomplete. Check config.php.'
        );
    }

    if ($readerConfig['timeout'] < 30) {
        $readerConfig['timeout'] = 180;
    }

    /* =========================================
       LOAD GEMINI INVOICE READER
    ========================================= */

    $readerPath = __DIR__ . '/app/GeminiInvoiceReader.php';

    if (!is_file($readerPath)) {
        throw new RuntimeException(
            'GeminiInvoiceReader.php was not found in the app folder.'
        );
    }

    require_once $readerPath;

    if (!class_exists('GeminiInvoiceReader')) {
        throw new RuntimeException(
            'GeminiInvoiceReader class could not be loaded.'
        );
    }

    /* =========================================
       READ PDF WITH GEMINI
    ========================================= */

    error_log(
        'SajhiloEntry: Starting Gemini conversion. User ID='
        . (int)$u['id']
    );

    $reader = new GeminiInvoiceReader($readerConfig);

    $aiResult = $reader->readPdf(
        $f['tmp_name'],
        $originalName
    );

    if (
        !is_array($aiResult) ||
        !isset($aiResult['invoice']) ||
        !is_array($aiResult['invoice']) ||
        !isset($aiResult['items']) ||
        !is_array($aiResult['items']) ||
        count($aiResult['items']) < 1
    ) {
        throw new RuntimeException(
            'Gemini could not extract complete invoice product information. Please check the PDF.'
        );
    }

    $aiItemCount = count($aiResult['items']);

    /* =========================================
       LOAD ASYCUDA CONVERTER
    ========================================= */

    $converterPath = __DIR__ . '/app/AsycudaInvoiceConverter.php';

    if (!is_file($converterPath)) {
        throw new RuntimeException(
            'AsycudaInvoiceConverter.php was not found.'
        );
    }

    require_once $converterPath;

    if (!class_exists('AsycudaInvoiceConverter')) {
        throw new RuntimeException(
            'ASYCUDA converter class could not be loaded.'
        );
    }

    /* =========================================
       CHECK ORIGINAL ASYCUDA TEMPLATE
    ========================================= */

    $templatePath = __DIR__ . '/templates/asycuda-template.xml';

    if (!is_file($templatePath)) {
        throw new RuntimeException(
            'ASYCUDA XML template was not found.'
        );
    }

    $converter = new AsycudaInvoiceConverter($templatePath);

    /* =========================================
       GENERATE XML
    ========================================= */

    $xml = $converter->convertFromAI($aiResult);

    if (!is_string($xml) || trim($xml) === '') {
        throw new RuntimeException(
            'The converter did not generate XML output.'
        );
    }

    /* =========================================
       VALIDATE XML
    ========================================= */

    $check = new DOMDocument();

    $check->preserveWhiteSpace = true;

    $previous = libxml_use_internal_errors(true);

    try {
        $valid = $check->loadXML($xml, LIBXML_NONET);
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }

    if (
        !$valid ||
        !$check->documentElement ||
        $check->documentElement->tagName !== 'ASYCUDA'
    ) {
        throw new RuntimeException(
            'Generated XML validation failed.'
        );
    }

    /* =========================================
       VERIFY PRODUCT ITEM COUNT
    ========================================= */

    $xpath = new DOMXPath($check);

    $items = $xpath->query('/ASYCUDA/Item');

    if (!$items || $items->length < 1) {
        throw new RuntimeException(
            'Generated XML contains no product items.'
        );
    }

    $itemCount = $items->length;

    if ($itemCount !== $aiItemCount) {
        throw new RuntimeException(
            'The number of generated XML products does not match Gemini extraction. Please review the invoice.'
        );
    }

    /* =========================================
       COLLECT WARNINGS
    ========================================= */

    $warnings = [];

    if (isset($aiResult['warnings']) && is_array($aiResult['warnings'])) {
        $warnings = array_merge($warnings, $aiResult['warnings']);
    }

    if (method_exists($reader, 'getWarnings')) {
        $readerWarnings = $reader->getWarnings();

        if (is_array($readerWarnings)) {
            $warnings = array_merge($warnings, $readerWarnings);
        }
    }

    if (method_exists($converter, 'getWarnings')) {
        $converterWarnings = $converter->getWarnings();

        if (is_array($converterWarnings)) {
            $warnings = array_merge($warnings, $converterWarnings);
        }
    }

    $warnings = array_values(array_unique($warnings));

    /* =========================================
       CREATE UPLOAD DIRECTORIES
    ========================================= */

    $pdfDirectory = __DIR__ . '/uploads/pdfs';
    $xmlDirectory = __DIR__ . '/uploads/xml';

    foreach ([$pdfDirectory, $xmlDirectory] as $directory) {

        if (
            !is_dir($directory) &&
            !mkdir($directory, 0755, true) &&
            !is_dir($directory)
        ) {
            throw new RuntimeException(
                'Could not create the required upload directory.'
            );
        }

        if (!is_writable($directory)) {
            throw new RuntimeException(
                'Upload directory is not writable.'
            );
        }
    }

    /* =========================================
       GENERATE RANDOM FILE NAMES
    ========================================= */

    $pdfName = bin2hex(random_bytes(16)) . '.pdf';
    $xmlName = bin2hex(random_bytes(16)) . '.xml';

    $pdfPath = $pdfDirectory . '/' . $pdfName;
    $xmlPath = $xmlDirectory . '/' . $xmlName;

    /* =========================================
       SAVE ORIGINAL PDF
    ========================================= */

    if (!move_uploaded_file($f['tmp_name'], $pdfPath)) {
        throw new RuntimeException(
            'Could not store the uploaded PDF.'
        );
    }

    /* =========================================
       SAVE GENERATED XML
    ========================================= */

    $saved = file_put_contents(
        $xmlPath,
        $xml,
        LOCK_EX
    );

    if ($saved === false || $saved !== strlen($xml)) {
        throw new RuntimeException(
            'Could not save the generated XML file.'
        );
    }

    /* =========================================
       SAVE CONVERSION HISTORY
    ========================================= */

    db()->prepare(
        'INSERT INTO conversions
        (user_id, original_name, xml_name, item_count)
        VALUES (?, ?, ?, ?)'
    )->execute([
        $u['id'],
        $originalName,
        $xmlName,
        $itemCount
    ]);

    /* =========================================
       LOG CONVERSION
    ========================================= */

    error_log(
        'SajhiloEntry: Gemini conversion completed. '
        . 'User ID=' . (int)$u['id']
        . ', items=' . $itemCount
        . ', warnings=' . count($warnings)
    );

    foreach ($warnings as $warning) {
        error_log(
            'SajhiloEntry warning: ' . (string)$warning
        );
    }

    /* =========================================
       SUCCESS MESSAGE
    ========================================= */

    $message = "Gemini conversion complete. {$itemCount} product items generated.";

    if (count($warnings) > 0) {
        $message .= ' There are ' . count($warnings)
            . ' review warnings. Check the XML carefully.';
    } else {
        $message .= ' Please review the XML carefully before customs submission.';
    }

    flash('success', $message);

    redirect('dashboard.php');

} catch (Throwable $ex) {

    /* =========================================
       CLEAN UP INCOMPLETE FILES
    ========================================= */

    if ($pdfPath !== null && is_file($pdfPath)) {
        @unlink($pdfPath);
    }

    if ($xmlPath !== null && is_file($xmlPath)) {
        @unlink($xmlPath);
    }

    error_log(
        'SajhiloEntry Gemini conversion error: '
        . $ex->getMessage()
    );

    /* Do not expose internal server details to users. */
    flash(
        'error',
        'Conversion failed. Please try again. If the problem continues, contact the administrator.'
    );

    redirect('dashboard.php');
}
