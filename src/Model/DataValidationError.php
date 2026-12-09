<?php

declare(strict_types=1);

namespace Druckling\Model;

use Druckling\Internal\Fields;

/**
 * One problem with the data passed to Documents::validate().
 */
final class DataValidationError
{
    /**
     * @param string $field Dotted path in the data, e.g. `line_items.2.qty`; `(root)` for the payload itself.
     * @param string $code What a render would fail with: `schema_validation_failed` for the JSON Schema,
     *                     `validation_failed` for an e-invoice business rule.
     * @param string|null $rule The e-invoice business rule broken, e.g. `BR-CO-25`.
     */
    public function __construct(
        public readonly string $field,
        public readonly string $message,
        public readonly string $code,
        public readonly ?string $rule,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = new Fields($data, 'data_validation.errors');

        return new self($f->string('field'), $f->string('message'), $f->string('code'), $f->nullableString('rule'));
    }
}
