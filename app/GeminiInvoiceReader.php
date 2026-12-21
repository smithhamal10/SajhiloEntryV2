
<?php
/**
 * SajhiloEntry
 * Gemini PDF Invoice Reader
 * Includes automatic retry for temporary Gemini API errors.
 */

class GeminiInvoiceReader
{
    private string $apiKey;
    private string $model;
    private int $timeout;

    private array $warnings = [];

    private int $maxAttempts = 4;

    public function __construct(array $config)
    {
        $this->apiKey = trim((string)($config['api_key'] ?? ''));
        $this->model = trim((string)($config['model'] ?? 'gemini-3.5-flash-lite'));
        $this->timeout = max(30, (int)($config['timeout'] ?? 180));

        if ($this->apiKey === '') {
            throw new RuntimeException('Gemini API key is missing. Check config.php.');
        }

        if ($this->model === '') {
            throw new RuntimeException('Gemini model is missing. Check config.php.');
        }

        if (!function_exists('curl_init')) {
            throw new RuntimeException('PHP cURL extension is required.');
        }
    }

    public function getWarnings(): array
    {
        return $this->warnings;
    }

    public function readPdf(string $pdfPath, string $originalFilename = ''): array
    {
        $this->warnings = [];

        if (!is_file($pdfPath) || !is_readable($pdfPath)) {
            throw new RuntimeException('Uploaded PDF file cannot be read.');
        }

        $size = filesize($pdfPath);

        if (!$size || $size > 15 * 1024 * 1024) {
            throw new RuntimeException('PDF is empty or exceeds the 15 MB upload limit.');
        }

        $handle = fopen($pdfPath, 'rb');

        if (!$handle) {
            throw new RuntimeException('Unable to open uploaded PDF.');
        }

        $signature = fread($handle, 5);
        fclose($handle);

        if ($signature !== '%PDF-') {
            throw new RuntimeException('The uploaded file is not a valid PDF.');
        }

        $pdfData = file_get_contents($pdfPath);

        if ($pdfData === false) {
            throw new RuntimeException('Unable to read PDF contents.');
        }

        $prompt = $this->buildPrompt($originalFilename);

        $payload = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        [
                            'text' => $prompt
                        ],
                        [
                            'inlineData' => [
                                'mimeType' => 'application/pdf',
                                'data' => base64_encode($pdfData)
                            ]
                        ]
                    ]
                ]
            ],
            'generationConfig' => [
                'temperature' => 0,
                'responseMimeType' => 'application/json',
                'maxOutputTokens' => 16000
            ]
        ];

        $url = 'https://generativelanguage.googleapis.com/v1beta/models/'
            . rawurlencode($this->model)
            . ':generateContent';

        $responseData = $this->sendWithRetry($url, $payload);

        $decoded = json_decode($responseData['body'], true);

        if (!is_array($decoded)) {
            throw new RuntimeException('Gemini returned invalid response JSON.');
        }

        $text = '';

        foreach (($decoded['candidates'][0]['content']['parts'] ?? []) as $part) {
            if (isset($part['text'])) {
                $text .= $part['text'];
            }
        }

        if (trim($text) === '') {
            $reason = $decoded['promptFeedback']['blockReason']
                ?? $decoded['candidates'][0]['finishReason']
                ?? 'No response text returned';

            throw new RuntimeException(
                'Gemini could not read the invoice: ' . $reason
            );
        }

        $result = $this->decodeJson($text);

        return $this->validateResult($result);
    }

    /**
     * Send the Gemini request and retry temporary errors.
     */
    private function sendWithRetry(string $url, array $payload): array
    {
        $jsonPayload = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );

        if ($jsonPayload === false) {
            throw new RuntimeException('Unable to prepare PDF for Gemini.');
        }

        $lastError = 'Unknown Gemini API error';

        $retryableHttpCodes = [
            408,
            429,
            500,
            502,
            503,
            504
        ];

        for ($attempt = 1; $attempt <= $this->maxAttempts; $attempt++) {

            $ch = curl_init($url);

            if ($ch === false) {
                throw new RuntimeException('Unable to initialize Gemini connection.');
            }

            $retryAfter = null;

            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'x-goog-api-key: ' . $this->apiKey
                ],
                CURLOPT_POSTFIELDS => $jsonPayload,
                CURLOPT_CONNECTTIMEOUT => 30,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_HEADERFUNCTION => function ($curl, $header) use (&$retryAfter) {
                    $length = strlen($header);
                    $parts = explode(':', $header, 2);

                    if (
                        count($parts) === 2 &&
                        strtolower(trim($parts[0])) === 'retry-after'
                    ) {
                        $retryAfter = trim($parts[1]);
                    }

                    return $length;
                }
            ]);

            $response = curl_exec($ch);
            $curlError = curl_error($ch);
            $curlNumber = curl_errno($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

            curl_close($ch);

            if ($response === false) {
                $lastError = 'Gemini connection failed: ' . $curlError;

                // Retry connection timeouts and temporary network failures.
                $retryableCurlErrors = [
                    CURLE_OPERATION_TIMEDOUT,
                    CURLE_COULDNT_CONNECT,
                    CURLE_RECV_ERROR,
                    CURLE_SEND_ERROR,
                    CURLE_GOT_NOTHING
                ];

                if (
                    !in_array($curlNumber, $retryableCurlErrors, true) ||
                    $attempt >= $this->maxAttempts
                ) {
                    throw new RuntimeException($lastError);
                }

                $this->waitBeforeRetry($attempt);

                continue;
            }

            $decoded = json_decode($response, true);

            if ($httpCode >= 200 && $httpCode < 300) {
                return [
                    'body' => $response,
                    'http_code' => $httpCode
                ];
            }

            $lastError = $decoded['error']['message']
                ?? 'Unknown Gemini API error';

            if (
                !in_array($httpCode, $retryableHttpCodes, true) ||
                $attempt >= $this->maxAttempts
            ) {
                throw new RuntimeException(
                    'Gemini API error (' . $httpCode . '): ' . $lastError
                );
            }

            $this->waitBeforeRetry($attempt, $retryAfter);
        }

        throw new RuntimeException(
            'Gemini request failed after multiple attempts: ' . $lastError
        );
    }

    /**
     * Wait before the next retry.
     */
    private function waitBeforeRetry(int $attempt, ?string $retryAfter = null): void
    {
        // Exponential backoff: approximately 2, 4, then 8 seconds.
        $delay = min(15, 2 ** $attempt);

        if ($retryAfter !== null && $retryAfter !== '') {
            if (is_numeric($retryAfter)) {
                $delay = max($delay, min(30, (int)$retryAfter));
            } else {
                $timestamp = strtotime($retryAfter);

                if ($timestamp !== false) {
                    $serverDelay = $timestamp - time();
                    $delay = max($delay, min(30, $serverDelay));
                }
            }
        }

        $delay = max(1, min(30, $delay));

        sleep($delay);
    }

    private function buildPrompt(string $filename): string
    {
        return <<<'PROMPT'
You are a commercial invoice document extraction system for SajhiloEntry.

Read every page of the attached PDF invoice carefully.

Extract ALL invoice information and ALL product rows. Do not skip products.
A product description may wrap onto multiple lines. Join wrapped lines belonging
to the same product. Do not mistake headers, footers, subtotal rows, or totals
for products.

IMPORTANT RULES:
1. Never invent missing values.
2. Never guess HS codes, country codes, origin, weights, or quantities.
3. Preserve printed descriptions and numbers as accurately as possible.
4. Use numeric values without currency symbols or thousands separators.
5. If a field is unreadable or absent, return null.
6. Do not create product rows from subtotal or total lines.
7. Keep the invoice's printed line amount separate from calculated amount.
8. Include all product rows from all pages.
9. Do not calculate customs duty, CIF, taxes, or exchange rates.
10. Return ONLY valid JSON. No Markdown fences or explanation.

Return this exact JSON structure:

{
  "invoice": {
    "invoice_number": null,
    "invoice_date": null,
    "currency": null,
    "exporter_name": null,
    "exporter_address": null,
    "exporter_code": null,
    "importer_name": null,
    "importer_address": null,
    "importer_code": null,
    "invoice_total": null,
    "packages": null,
    "gross_weight": null,
    "net_weight": null,
    "country_of_origin": null,
    "destination_country": null,
    "trading_country": null,
    "delivery_terms": null,
    "delivery_place": null,
    "payment_terms": null,
    "vehicle_number": null,
    "manifest_number": null
  },
  "items": [
    {
      "line_number": null,
      "description": null,
      "hs_code": null,
      "quantity": null,
      "unit": null,
      "unit_rate": null,
      "line_amount": null,
      "country_of_origin": null,
      "gross_weight": null,
      "net_weight": null,
      "confidence": null,
      "review_note": null
    }
  ],
  "warnings": []
}

For confidence, use a number from 0 to 1 based on how clearly the row
was printed and extracted.

For review_note, mention any uncertainty about the product row.

If no products are found, return an empty items array and explain why in warnings.
PROMPT;
    }

    private function decodeJson(string $text): array
    {
        $text = trim($text);

        $text = preg_replace('/^```(?:json)?\s*/i', '', $text);
        $text = preg_replace('/\s*```$/', '', $text);

        $result = json_decode($text, true);

        if (is_array($result)) {
            return $result;
        }

        $start = strpos($text, '{');
        $end = strrpos($text, '}');

        if ($start !== false && $end !== false && $end > $start) {
            $candidate = substr($text, $start, $end - $start + 1);
            $result = json_decode($candidate, true);

            if (is_array($result)) {
                return $result;
            }
        }

        throw new RuntimeException(
            'Gemini returned invalid invoice JSON. Please try the PDF again.'
        );
    }

    private function validateResult(array $result): array
    {
        $invoice = $result['invoice'] ?? [];
        $items = $result['items'] ?? [];
        $warnings = $result['warnings'] ?? [];

        if (!is_array($invoice)) {
            $invoice = [];
        }

        if (!is_array($items)) {
            $items = [];
        }

        if (!is_array($warnings)) {
            $warnings = [];
        }

        if (count($items) === 0) {
            throw new RuntimeException(
                'Gemini did not identify any invoice products.'
            );
        }

        $cleanItems = [];

        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                continue;
            }

            $clean = [
                'line_number' => $item['line_number'] ?? ($index + 1),
                'description' => $this->cleanText($item['description'] ?? null),
                'hs_code' => $this->cleanText($item['hs_code'] ?? null),
                'quantity' => $this->cleanNumber($item['quantity'] ?? null),
                'unit' => $this->cleanText($item['unit'] ?? null),
                'unit_rate' => $this->cleanNumber($item['unit_rate'] ?? null),
                'line_amount' => $this->cleanNumber($item['line_amount'] ?? null),
                'country_of_origin' => $this->cleanText($item['country_of_origin'] ?? null),
                'gross_weight' => $this->cleanNumber($item['gross_weight'] ?? null),
                'net_weight' => $this->cleanNumber($item['net_weight'] ?? null),
                'confidence' => $this->cleanNumber($item['confidence'] ?? null),
                'review_note' => $this->cleanText($item['review_note'] ?? null)
            ];

            if ($clean['description'] === null) {
                $warnings[] = 'Product row ' . ($index + 1) . ' has no description.';
            }

            if ($clean['quantity'] === null) {
                $warnings[] = 'Product row ' . ($index + 1) . ' has no readable quantity.';
            }

            if ($clean['unit_rate'] === null) {
                $warnings[] = 'Product row ' . ($index + 1) . ' has no readable unit rate.';
            }

            if ($clean['line_amount'] === null) {
                $warnings[] = 'Product row ' . ($index + 1) . ' has no printed line amount.';
            }

            if (
                $clean['quantity'] !== null &&
                $clean['unit_rate'] !== null &&
                $clean['line_amount'] !== null
            ) {
                $calculated = $clean['quantity'] * $clean['unit_rate'];

                if (abs($calculated - $clean['line_amount']) > 0.02) {
                    $warnings[] =
                        'Product row ' . ($index + 1) .
                        ': quantity multiplied by unit rate differs from printed amount.';
                }
            }

            if (
                $clean['confidence'] !== null &&
                $clean['confidence'] < 0.75
            ) {
                $warnings[] =
                    'Product row ' . ($index + 1) .
                    ' has low extraction confidence. Review manually.';
            }

            $cleanItems[] = $clean;
        }

        if (count($cleanItems) === 0) {
            throw new RuntimeException('No valid product rows were extracted.');
        }

        $invoiceTotal = $this->cleanNumber(
            $invoice['invoice_total'] ?? null
        );

        $sum = 0;
        $canCompare = true;

        foreach ($cleanItems as $item) {
            if ($item['line_amount'] === null) {
                $canCompare = false;
                break;
            }

            $sum += $item['line_amount'];
        }

        if (
            $invoiceTotal !== null &&
            $canCompare &&
            abs($sum - $invoiceTotal) > 0.05
        ) {
            $warnings[] =
                'Sum of printed product amounts does not match invoice total. Review invoice charges and totals.';
        }

        return [
            'invoice' => $invoice,
            'items' => $cleanItems,
            'warnings' => array_values(array_unique($warnings))
        ];
    }

    private function cleanText($value): ?string
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }

        $value = trim((string)$value);

        if ($value === '' || strtolower($value) === 'null') {
            return null;
        }

        return $value;
    }

    private function cleanNumber($value): ?float
    {
        if ($value === null || $value === '' || is_array($value)) {
            return null;
        }

        if (!is_numeric($value)) {
            return null;
        }

        return (float)$value;
    }
}
