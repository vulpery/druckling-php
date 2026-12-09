<?php

declare(strict_types=1);

namespace Druckling\Exception;

final class FieldError
{
    /**
     * @param string $field Dotted path of the offending field, e.g. `customer.name` or `line_items.2.qty`.
     * @param string|null $rule Broken business rule for e-invoices, e.g. `BR-CO-25`.
     */
    public function __construct(
        public readonly string $field,
        public readonly string $message,
        public readonly ?string $rule = null,
    ) {
    }
}
