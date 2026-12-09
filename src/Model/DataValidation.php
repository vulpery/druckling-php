<?php

declare(strict_types=1);

namespace Druckling\Model;

use Druckling\Internal\Fields;

/**
 * The answer of Documents::validate(): `valid` is true when Documents::create() would accept the data.
 */
final class DataValidation
{
    /**
     * @param int|null $version The template version a render would use now.
     * @param int $errorCount Every problem found; `errors` lists the first 100.
     * @param list<DataValidationError> $errors
     */
    public function __construct(
        public readonly bool $valid,
        public readonly string $template,
        public readonly ?int $version,
        public readonly int $errorCount,
        public readonly array $errors,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = new Fields($data, 'data_validation');
        $errors = [];
        foreach ($f->array('errors') as $error) {
            if (\is_array($error)) {
                $errors[] = DataValidationError::fromArray($error);
            }
        }

        return new self($f->bool('valid'), $f->string('template'), $f->nullableInt('version'), $f->nullableInt('error_count') ?? \count($errors), $errors);
    }
}
