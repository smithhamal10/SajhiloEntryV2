
<?php
/**
 * SajhiloEntry
 * Dashboard - Gemini AI PDF to ASYCUDA XML
 */

require_once __DIR__ . '/app/bootstrap.php';

$u = require_login();

/* =========================================
   CHECK USER ACCESS
========================================= */

if (
    $u['role'] !== 'admin' &&
    ($u['access_status'] ?? '') !== 'active'
) {
    redirect('payment.php');
}

/* =========================================
   LOAD CONVERSION HISTORY
========================================= */

$q = db()->prepare(
    'SELECT * FROM conversions
     WHERE user_id = ?
     ORDER BY id DESC'
);

$q->execute([$u['id']]);

$rows = $q->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   UPLOAD CONFIGURATION
========================================= */

$maxBytes = (int) cfg('upload_max_bytes');

if ($maxBytes <= 0) {
    $maxBytes = 15 * 1024 * 1024;
}

$maxMB = round($maxBytes / 1024 / 1024, 2);

page_header('Dashboard');
?>

<div class="dash-head">

    <div>
        <span class="eyebrow">YOUR WORKSPACE</span>

        <h1>Hello, <?= e($u['name']) ?>.</h1>

        <p>
            Convert supplier invoice PDFs into structured
            ASYCUDA XML files using Gemini AI.
        </p>
    </div>

    <span class="status active">
        ACCESS ACTIVE
    </span>

</div>


<div class="dashboard-grid">

    <!-- =====================================
         PDF UPLOAD PANEL
    ====================================== -->

    <section class="panel upload-panel">

        <div class="panel-icon">⇧</div>

        <h2>New PDF conversion</h2>

        <p>
            Upload a supplier commercial invoice PDF.
            Gemini AI reads the invoice, extracts product
            information and prepares an XML file using
            your configured original ASYCUDA template.
        </p>

        <form
            id="conversionForm"
            action="convert.php"
            method="post"
            enctype="multipart/form-data"
        >

            <input
                type="hidden"
                name="csrf"
                value="<?= e(csrf_token()) ?>"
            >

            <label class="dropzone" for="invoiceFile">

                <input
                    type="file"
                    id="invoiceFile"
                    name="invoice"
                    accept="application/pdf,.pdf"
                    required
                >

                <span class="upload-symbol">＋</span>

                <b id="uploadTitle">
                    Choose invoice PDF
                </b>

                <small id="uploadDescription">
                    PDF only · maximum <?= e($maxMB) ?> MB
                </small>

            </label>

            <div
                id="fileError"
                class="notice"
                style="display:none; margin-top:12px;"
                role="alert"
            ></div>

            <button
                type="submit"
                id="convertButton"
                class="btn primary full"
            >
                Convert to ASYCUDA XML
            </button>

        </form>

        <div class="notice" style="margin-top:16px;">
            <strong>AI processing:</strong>
            Gemini reads invoice details and product rows.
            Please verify all extracted information before
            using the generated XML for customs submission.
        </div>

    </section>


    <!-- =====================================
         CONVERSION CHECKLIST
    ====================================== -->

    <section class="panel">

        <h2>Conversion checklist</h2>

        <ul class="check-list">

            <li>
                Gemini AI reads invoice pages and product information.
            </li>

            <li>
                Product descriptions and printed HS codes are extracted.
            </li>

            <li>
                Quantity × unit rate is compared with printed item amounts.
            </li>

            <li>
                Invoice totals and extraction warnings are checked.
            </li>

            <li>
                Generated XML is checked for valid XML structure.
            </li>

            <li>
                Product count is compared with the extracted invoice rows.
            </li>

        </ul>

        <div class="notice">

            Scanned and image-based PDFs may also be processed
            when supported by the configured Gemini model.

            <br><br>

            AI extraction is not a customs approval.
            Always review product details, HS codes, quantities,
            values, origin, taxes and other declaration fields
            before filing.

        </div>

    </section>

</div>


<!-- =====================================
     CONVERSION HISTORY
====================================== -->

<section class="panel history">

    <div class="panel-head">

        <h2>Recent conversions</h2>

        <span>
            <?= count($rows) ?> files
        </span>

    </div>


    <div class="table-wrap">

        <table>

            <thead>
                <tr>
                    <th>Original PDF</th>
                    <th>Items</th>
                    <th>Date</th>
                    <th>Output</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($rows as $r): ?>

                    <tr>

                        <td>
                            <?= e($r['original_name']) ?>
                        </td>

                        <td>
                            <?= e($r['item_count']) ?>
                        </td>

                        <td>
                            <?= e($r['created_at']) ?>
                        </td>

                        <td>

                            <a
                                class="download-link"
                                href="download.php?id=<?= (int)$r['id'] ?>"
                            >
                                Download XML ↗
                            </a>

                        </td>

                    </tr>

                <?php endforeach; ?>


                <?php if (!$rows): ?>

                    <tr>
                        <td colspan="4">
                            No conversions yet. Upload your first invoice PDF to get started.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>


<!-- =====================================
     UPLOAD FORM JAVASCRIPT
====================================== -->

<script>
(function () {

    const form = document.getElementById('conversionForm');
    const fileInput = document.getElementById('invoiceFile');
    const uploadTitle = document.getElementById('uploadTitle');
    const uploadDescription = document.getElementById('uploadDescription');
    const convertButton = document.getElementById('convertButton');
    const fileError = document.getElementById('fileError');

    const maxBytes = <?= (int)$maxBytes ?>;
    const maxMB = <?= json_encode($maxMB) ?>;

    function showError(message) {
        fileError.textContent = message;
        fileError.style.display = 'block';
    }

    function clearError() {
        fileError.textContent = '';
        fileError.style.display = 'none';
    }

    fileInput.addEventListener('change', function () {

        clearError();

        const file = fileInput.files[0];

        if (!file) {
            uploadTitle.textContent = 'Choose invoice PDF';
            uploadDescription.textContent =
                'PDF only · maximum ' + maxMB + ' MB';
            return;
        }

        const extension = file.name.split('.').pop().toLowerCase();

        if (extension !== 'pdf') {
            fileInput.value = '';
            uploadTitle.textContent = 'Choose invoice PDF';
            showError('Please select a PDF file.');
            return;
        }

        if (file.size <= 0 || file.size > maxBytes) {
            fileInput.value = '';
            uploadTitle.textContent = 'Choose invoice PDF';
            showError('File must be smaller than ' + maxMB + ' MB.');
            return;
        }

        uploadTitle.textContent = file.name;

        uploadDescription.textContent =
            (file.size / 1024 / 1024).toFixed(2) +
            ' MB · Ready to upload';

    });

    form.addEventListener('submit', function (event) {

        clearError();

        const file = fileInput.files[0];

        if (!file) {
            event.preventDefault();
            showError('Please select an invoice PDF first.');
            return;
        }

        if (
            file.name.split('.').pop().toLowerCase() !== 'pdf' ||
            file.size <= 0 ||
            file.size > maxBytes
        ) {
            event.preventDefault();
            showError('Please select a valid PDF within the upload limit.');
            return;
        }

        convertButton.disabled = true;
        convertButton.textContent = 'Gemini AI is processing your invoice...';

    });

})();
</script>

<?php page_footer(); ?>
