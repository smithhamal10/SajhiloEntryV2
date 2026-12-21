
<?php
/**
 * SajhiloEntry - AI Invoice to ASYCUDA XML Converter
 * Uses the original ASYCUDA template.
 */

if (!class_exists('AsycudaInvoiceConverter', false)) {

final class AsycudaInvoiceConverter
{
    private DOMDocument $dom;
    private DOMXPath $xpath;
    private array $warnings = [];

    public function __construct(string $templatePath)
    {
        if (!class_exists(DOMDocument::class)) {
            throw new RuntimeException('PHP DOM extension is not enabled.');
        }

        if (!is_file($templatePath) || !is_readable($templatePath)) {
            throw new RuntimeException('ASYCUDA XML template was not found.');
        }

        $xml = file_get_contents($templatePath);

        if ($xml === false || trim($xml) === '') {
            throw new RuntimeException('ASYCUDA XML template is empty.');
        }

        $this->dom = new DOMDocument('1.0', 'UTF-8');
        $this->dom->preserveWhiteSpace = false;
        $this->dom->formatOutput = true;

        $previous = libxml_use_internal_errors(true);

        try {
            $loaded = $this->dom->loadXML($xml, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (
            !$loaded ||
            !$this->dom->documentElement ||
            $this->dom->documentElement->tagName !== 'ASYCUDA'
        ) {
            throw new RuntimeException('Invalid ASYCUDA XML template.');
        }

        $this->xpath = new DOMXPath($this->dom);
    }

    private function clean($value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        $value = str_replace(
            ["\xc2\xa0", "\xe2\x80\xaf", "\t"],
            ' ',
            (string)$value
        );

        $value = trim(preg_replace('/\s+/u', ' ', $value));

        return $value === '' ? null : $value;
    }

    private function number($value): ?float
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }

        $number = (float)$value;

        return is_finite($number) ? $number : null;
    }

    private function money(float $value): string
    {
        return number_format(round($value, 2), 2, '.', '');
    }

    private function nodes(string $path, ?DOMNode $context = null): DOMNodeList
    {
        $result = $this->xpath->query($path, $context);

        if (!$result) {
            throw new RuntimeException('Invalid XML field path: ' . $path);
        }

        return $result;
    }

    private function writeNode(DOMElement $node, ?string $value): void
    {
        while ($node->firstChild) {
            $node->removeChild($node->firstChild);
        }

        if ($value !== null && trim($value) !== '') {
            $node->appendChild($this->dom->createTextNode(trim($value)));
        }
    }

    private function set(string $path, $value): void
    {
        $value = $this->clean($value);

        if ($value === null) {
            return;
        }

        $nodes = $this->nodes($path);

        if ($nodes->length === 0) {
            $this->warnings[] = 'Template field not found: ' . $path;
            return;
        }

        foreach ($nodes as $node) {
            if ($node instanceof DOMElement) {
                $this->writeNode($node, $value);
            }
        }
    }

    private function setItem(DOMElement $item, string $path, $value): void
    {
        $value = $this->clean($value);

        if ($value === null) {
            return;
        }

        $nodes = $this->nodes('.' . $path, $item);

        if ($nodes->length === 0) {
            $this->warnings[] = 'Item template field not found: ' . $path;
            return;
        }

        foreach ($nodes as $node) {
            if ($node instanceof DOMElement) {
                $this->writeNode($node, $value);
            }
        }
    }

    private function clear(string $path, ?DOMNode $context = null): void
    {
        foreach ($this->nodes($path, $context) as $node) {
            if ($node instanceof DOMElement) {
                $this->writeNode($node, null);
            }
        }
    }

    private function clearInvoiceSampleValues(): void
    {
        $paths = [
            '/ASYCUDA/Traders/Exporter/Exporter_code',
            '/ASYCUDA/Traders/Exporter/Exporter_name',
            '/ASYCUDA/Traders/Consignee/Consignee_code',
            '/ASYCUDA/Traders/Consignee/Consignee_name',
            '/ASYCUDA/Traders/Financial/Financial_code',
            '/ASYCUDA/Traders/Financial/Financial_name',
            '/ASYCUDA/Identification/Manifest_reference_number',
            '/ASYCUDA/Transport/Means_of_transport/Departure_arrival_information/Identity',
            '/ASYCUDA/Transport/Border_information/Identity',
            '/ASYCUDA/Transport/Delivery_terms/Place',
            '/ASYCUDA/Financial/Total_invoice',
            '/ASYCUDA/Valuation/Total_cost',
            '/ASYCUDA/Valuation/Total_CIF',
            '/ASYCUDA/Valuation/Weight/Gross_weight',
            '/ASYCUDA/Valuation/Gs_Invoice/Amount_national_currency',
            '/ASYCUDA/Valuation/Gs_Invoice/Amount_foreign_currency',
            '/ASYCUDA/Valuation/Total/Total_invoice',
            '/ASYCUDA/Valuation/Total/Total_weight',
            '/ASYCUDA/Property/Nbers/Total_number_of_items',
            '/ASYCUDA/Property/Nbers/Total_number_of_packages',
            '/ASYCUDA/General_information/Additional_information',
            '/ASYCUDA/General_information/Country/Country_first_destination',
            '/ASYCUDA/General_information/Country/Trading_country',
            '/ASYCUDA/General_information/Country/Export/Export_country_code',
            '/ASYCUDA/General_information/Country/Export/Export_country_name',
            '/ASYCUDA/General_information/Country/Destination/Destination_country_code',
            '/ASYCUDA/General_information/Country/Destination/Destination_country_name',
            '/ASYCUDA/General_information/Country/Country_of_origin_name'
        ];

        foreach ($paths as $path) {
            $this->clear($path);
        }
    }

    private function clearItemValues(DOMElement $item): void
    {
        $paths = [
            './Packages/Number_of_packages',
            './Tarification/HScode/Commodity_code',
            './Tarification/Supplementary_unit[1]/Suppplementary_unit_code',
            './Tarification/Supplementary_unit[1]/Suppplementary_unit_name',
            './Tarification/Supplementary_unit[1]/Suppplementary_unit_quantity',
            './Tarification/Supplementary_unit[2]/Suppplementary_unit_code',
            './Tarification/Supplementary_unit[2]/Suppplementary_unit_name',
            './Tarification/Supplementary_unit[2]/Suppplementary_unit_quantity',
            './Tarification/Supplementary_unit[3]/Suppplementary_unit_code',
            './Tarification/Supplementary_unit[3]/Suppplementary_unit_name',
            './Tarification/Supplementary_unit[3]/Suppplementary_unit_quantity',
            './Tarification/Item_price',
            './Goods_description/Country_of_origin_code',
            './Goods_description/Description_of_goods',
            './Goods_description/Commercial_Description',
            './Previous_doc/Previous_document_reference',
            './Free_text_1',
            './Free_text_2',
            './Valuation_item/Weight_itm/Gross_weight_itm',
            './Valuation_item/Weight_itm/Net_weight_itm',
            './Valuation_item/Item_Invoice/Amount_national_currency',
            './Valuation_item/Item_Invoice/Amount_foreign_currency',
            './Valuation_item/Total_cost_itm',
            './Valuation_item/Total_CIF_itm',
            './Valuation_item/Statistical_value'
        ];

        foreach ($paths as $path) {
            $this->clear($path, $item);
        }

        $this->clear('.//Taxation_line/Duty_tax_code', $item);
        $this->clear('.//Taxation_line/Duty_tax_Base', $item);
        $this->clear('.//Taxation_line/Duty_tax_rate', $item);
        $this->clear('.//Taxation_line/Duty_tax_amount', $item);
    }

    private function mapUnit(string $unit): ?array
    {
        $map = [
            'PCS' => ['UNT', 'Unit'],
            'PC' => ['UNT', 'Unit'],
            'PCE' => ['UNT', 'Unit'],
            'PIECE' => ['UNT', 'Unit'],
            'PIECES' => ['UNT', 'Unit'],
            'UNIT' => ['UNT', 'Unit'],
            'UNITS' => ['UNT', 'Unit'],
            'NOS' => ['UNT', 'Unit'],
            'NO' => ['UNT', 'Unit'],
            'KG' => ['KGM', 'Kilogram'],
            'KGS' => ['KGM', 'Kilogram'],
            'KILOGRAM' => ['KGM', 'Kilogram'],
            'G' => ['GRM', 'Gram'],
            'GM' => ['GRM', 'Gram'],
            'GMS' => ['GRM', 'Gram'],
            'GRAM' => ['GRM', 'Gram'],
            'M' => ['MTR', 'Meter'],
            'MTR' => ['MTR', 'Meter'],
            'METER' => ['MTR', 'Meter'],
            'METRE' => ['MTR', 'Meter'],
            'LTR' => ['LTR', 'Litre'],
            'LITER' => ['LTR', 'Litre'],
            'LITRE' => ['LTR', 'Litre'],
            'SET' => ['SET', 'Set'],
            'SETS' => ['SET', 'Set'],
            'DOZ' => ['DZN', 'Dozen'],
            'DOZEN' => ['DZN', 'Dozen'],
            'PAIR' => ['PRS', 'Pair'],
            'PAIRS' => ['PRS', 'Pair']
        ];

        $key = strtoupper(trim($unit));

        return $map[$key] ?? null;
    }

    private function populateInvoice(array $invoice): void
    {
        $this->set('/ASYCUDA/Traders/Exporter/Exporter_name', $invoice['exporter_name'] ?? null);
        $this->set('/ASYCUDA/Traders/Exporter/Exporter_code', $invoice['exporter_code'] ?? null);
        $this->set('/ASYCUDA/Traders/Consignee/Consignee_name', $invoice['importer_name'] ?? null);
        $this->set('/ASYCUDA/Traders/Consignee/Consignee_code', $invoice['importer_code'] ?? null);

        $invoiceNumber = $this->clean($invoice['invoice_number'] ?? null);
        $invoiceDate = $this->clean($invoice['invoice_date'] ?? null);

        if ($invoiceNumber !== null) {
            $financialName = 'INVOICE NO. ' . $invoiceNumber;

            if ($invoiceDate !== null) {
                $financialName .= ' DT-' . $invoiceDate;
            }

            $this->set('/ASYCUDA/Traders/Financial/Financial_name', $financialName);
        }

        $this->set(
            '/ASYCUDA/Identification/Manifest_reference_number',
            $invoice['manifest_number'] ?? null
        );

        $this->set(
            '/ASYCUDA/Transport/Means_of_transport/Departure_arrival_information/Identity',
            $invoice['vehicle_number'] ?? null
        );

        $this->set(
            '/ASYCUDA/Transport/Delivery_terms/Code',
            isset($invoice['delivery_terms']) ? strtoupper((string)$invoice['delivery_terms']) : null
        );

        $this->set('/ASYCUDA/Transport/Delivery_terms/Place', $invoice['delivery_place'] ?? null);
        $this->set('/ASYCUDA/General_information/Additional_information', $invoice['payment_terms'] ?? null);

        $this->set('/ASYCUDA/General_information/Country/Country_first_destination', $invoice['destination_country_code'] ?? null);
        $this->set('/ASYCUDA/General_information/Country/Trading_country', $invoice['trading_country_code'] ?? null);
        $this->set('/ASYCUDA/General_information/Country/Export/Export_country_code', $invoice['export_country_code'] ?? null);
        $this->set('/ASYCUDA/General_information/Country/Country_of_origin_name', $invoice['country_of_origin'] ?? null);

        $packages = $this->number($invoice['packages'] ?? null);

        if ($packages !== null && $packages >= 0) {
            $this->set('/ASYCUDA/Property/Nbers/Total_number_of_packages', (string)$packages);
        }

        $gross = $this->number($invoice['gross_weight'] ?? null);

        if ($gross !== null && $gross >= 0) {
            $this->set('/ASYCUDA/Valuation/Weight/Gross_weight', (string)$gross);
        }

        $invoiceTotal = $this->number($invoice['invoice_total'] ?? null);

        if ($invoiceTotal !== null && $invoiceTotal >= 0) {
            $this->set('/ASYCUDA/Financial/Total_invoice', $this->money($invoiceTotal));
            $this->set('/ASYCUDA/Valuation/Gs_Invoice/Amount_foreign_currency', $this->money($invoiceTotal));
        } else {
            $this->warnings[] = 'Invoice total is missing or invalid.';
        }

        if ($this->clean($invoice['currency'] ?? null) === null) {
            $this->warnings[] = 'Invoice currency was not identified.';
        }

        if ($this->clean($invoice['destination_country'] ?? null) !== null &&
            $this->clean($invoice['destination_country_code'] ?? null) === null) {
            $this->warnings[] = 'Destination country was read as text, but no verified country code was supplied.';
        }

        if ($this->clean($invoice['trading_country'] ?? null) !== null &&
            $this->clean($invoice['trading_country_code'] ?? null) === null) {
            $this->warnings[] = 'Trading country was read as text, but no verified country code was supplied.';
        }
    }

    private function populateItem(DOMElement $item, array $product, int $index): void
    {
        $description = $this->clean($product['description'] ?? null);
        $quantity = $this->number($product['quantity'] ?? null);
        $rate = $this->number($product['unit_rate'] ?? null);
        $amount = $this->number($product['line_amount'] ?? null);
        $unit = $this->clean($product['unit'] ?? null);
        $hsCode = $this->clean($product['hs_code'] ?? null);

        if ($description === null) {
            throw new RuntimeException('Product ' . $index . ' has no description.');
        }

        if ($quantity === null || $quantity <= 0) {
            throw new RuntimeException('Product ' . $index . ' has a missing or invalid quantity.');
        }

        if ($rate === null || $rate < 0) {
            throw new RuntimeException('Product ' . $index . ' has a missing or invalid unit rate.');
        }

        $calculated = round($quantity * $rate, 2);

        if ($amount === null) {
            $this->warnings[] = 'Product ' . $index . ': printed line amount is missing; quantity × rate is used as a provisional amount.';
            $amount = $calculated;
        } elseif (abs(round($amount, 2) - $calculated) > 0.02) {
            $this->warnings[] =
                'Product ' . $index . ': printed amount ' . $this->money($amount)
                . ' differs from quantity × rate ' . $this->money($calculated) . '.';
        }

        $this->setItem($item, '/Goods_description/Description_of_goods', $description);
        $this->setItem($item, '/Goods_description/Commercial_Description', $description);

        if ($hsCode !== null) {
            $this->setItem($item, '/Tarification/HScode/Commodity_code', $hsCode);
        } else {
            $this->warnings[] = 'Product ' . $index . ': HS code is missing and needs manual verification.';
        }

        $origin = $this->clean($product['country_of_origin_code'] ?? null);

        if ($origin !== null) {
            $this->setItem($item, '/Goods_description/Country_of_origin_code', $origin);
        } else {
            $this->warnings[] = 'Product ' . $index . ': verified country-of-origin code was not supplied.';
        }

        if ($unit !== null) {
            $mapped = $this->mapUnit($unit);

            if ($mapped !== null) {
                $this->setItem($item, '/Tarification/Supplementary_unit[1]/Suppplementary_unit_code', $mapped[0]);
                $this->setItem($item, '/Tarification/Supplementary_unit[1]/Suppplementary_unit_name', $mapped[1]);
                $this->setItem($item, '/Tarification/Supplementary_unit[1]/Suppplementary_unit_quantity', (string)$quantity);
            } else {
                $this->warnings[] = 'Product ' . $index . ': unit "' . $unit . '" has no configured ASYCUDA unit mapping.';
            }
        } else {
            $this->warnings[] = 'Product ' . $index . ': unit is missing.';
        }

        // Existing project requirement: Item_price = quantity × rate.
        $this->setItem($item, '/Tarification/Item_price', $this->money($calculated));

        // Keep printed line amount as foreign-currency invoice amount.
        $this->setItem(
            $item,
            '/Valuation_item/Item_Invoice/Amount_foreign_currency',
            $this->money($amount)
        );

        $gross = $this->number($product['gross_weight'] ?? null);
        $net = $this->number($product['net_weight'] ?? null);

        if ($gross !== null && $gross >= 0) {
            $this->setItem($item, '/Valuation_item/Weight_itm/Gross_weight_itm', (string)$gross);
        }

        if ($net !== null && $net >= 0) {
            $this->setItem($item, '/Valuation_item/Weight_itm/Net_weight_itm', (string)$net);
        }

        if (strtolower((string)($product['confidence'] ?? '')) === 'low') {
            $this->warnings[] = 'Product ' . $index . ': AI extraction confidence is low.';
        }

        $reviewNote = $this->clean($product['review_note'] ?? null);

        if ($reviewNote !== null) {
            $this->warnings[] = 'Product ' . $index . ': ' . $reviewNote;
        }
    }

    private function rebuildItems(array $products): void
    {
        $oldItems = $this->nodes('/ASYCUDA/Item');

        if ($oldItems->length === 0) {
            throw new RuntimeException('The ASYCUDA template has no Item template element.');
        }

        $template = $oldItems->item(0);

        if (!$template instanceof DOMElement) {
            throw new RuntimeException('The ASYCUDA Item template is invalid.');
        }

        $templateClone = $template->cloneNode(true);

        $remove = [];

        foreach ($oldItems as $old) {
            $remove[] = $old;
        }

        foreach ($remove as $old) {
            if ($old->parentNode) {
                $old->parentNode->removeChild($old);
            }
        }

        foreach ($products as $index => $product) {
            if (!is_array($product)) {
                throw new RuntimeException('Invalid product data at row ' . ($index + 1) . '.');
            }

            $item = $templateClone->cloneNode(true);

            if (!$item instanceof DOMElement) {
                throw new RuntimeException('Could not clone ASYCUDA Item template.');
            }

            $this->clearItemValues($item);
            $this->dom->documentElement->appendChild($item);
            $this->populateItem($item, $product, $index + 1);
        }

        $this->set('/ASYCUDA/Property/Nbers/Total_number_of_items', (string)count($products));
    }

    public function convertFromAI(array $aiResult): string
    {
        $this->warnings = [];

        // Accept the reader's actual structure.
        if (
            isset($aiResult['invoice']) &&
            is_array($aiResult['invoice'])
        ) {
            $invoice = $aiResult['invoice'];
            $products = $aiResult['items'] ?? [];
            $aiWarnings = $aiResult['warnings'] ?? [];
        } else {
            // Also accept an already flattened structure.
            $invoice = $aiResult;
            $products = $aiResult['items'] ?? [];
            $aiWarnings = $aiResult['warnings'] ?? [];
        }

        if (!is_array($products) || count($products) === 0) {
            throw new RuntimeException('AI did not return any product items.');
        }

        foreach ($aiWarnings as $warning) {
            if (is_string($warning) && trim($warning) !== '') {
                $this->warnings[] = trim($warning);
            }
        }

        $this->clearInvoiceSampleValues();
        $this->populateInvoice($invoice);
        $this->rebuildItems($products);

        $xml = $this->dom->saveXML();

        if (!is_string($xml) || trim($xml) === '') {
            throw new RuntimeException('Could not generate ASYCUDA XML.');
        }

        $check = new DOMDocument();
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
            throw new RuntimeException('Generated ASYCUDA XML failed validation.');
        }

        $checkXPath = new DOMXPath($check);
        $checkItems = $checkXPath->query('/ASYCUDA/Item');

        if (!$checkItems || $checkItems->length !== count($products)) {
            throw new RuntimeException('Generated XML item count does not match extracted product count.');
        }

        return $xml;
    }

    public function getWarnings(): array
    {
        return array_values(array_unique($this->warnings));
    }

    public function convert(string $invoiceText, array $pdfPages = []): string
    {
        throw new RuntimeException(
            'Text-only conversion is disabled. Use OpenAIInvoiceReader and convertFromAI().'
        );
    }
}

}
