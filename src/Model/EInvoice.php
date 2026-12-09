<?php

declare(strict_types=1);

namespace Druckling\Model;

use Druckling\Internal\Fields;

/**
 * Set on documents from e-invoicing templates: a Factur-X / ZUGFeRD PDF/A-3 with the CII XML
 * embedded, or an XRechnung / Peppol BIS Billing XML document.
 */
final class EInvoice
{
    /**
     * @param string $format `factur-x`, `xrechnung` or `peppol`
     * @param string $profile e.g. `EN 16931`, `XRechnung 3.0` or `Peppol BIS Billing 3.0`
     * @param string|null $attachment File name of the XML embedded in the PDF, e.g. `factur-x.xml`; null when the document is the XML itself.
     * @param string $syntax `cii` or `ubl`
     * @param string $customizationId Specification identifier (BT-24) in the XML.
     */
    public function __construct(
        public readonly string $format,
        public readonly string $profile,
        public readonly ?string $attachment,
        public readonly string $syntax = 'cii',
        public readonly string $customizationId = '',
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = new Fields($data, 'document.einvoice');

        return new self(
            $f->string('format'),
            $f->string('profile'),
            $f->nullableString('attachment'),
            $f->nullableString('syntax') ?? 'cii',
            $f->nullableString('customization_id') ?? '',
        );
    }
}
