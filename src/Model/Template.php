<?php

declare(strict_types=1);

namespace Druckling\Model;

use Druckling\Internal\Fields;

class Template
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';

    /**
     * @param string $status `draft` or `published`; only published templates render.
     * @param list<string> $requiredFields Dotted paths the data must contain, e.g. `customer.name`, `line_items[].qty`.
     * @param string $language Default language, used when a render names none, e.g. `en`.
     * @param list<string> $languages Every language the template renders in, default first, e.g. `['en', 'de', 'fr']`.
     * @param array<mixed> $raw
     */
    public function __construct(
        public readonly string $id,
        public readonly string $object,
        public readonly string $slug,
        public readonly string $name,
        public readonly string $status,
        public readonly ?int $latestVersion,
        public readonly array $requiredFields,
        public readonly string $language,
        public readonly array $languages,
        public readonly \DateTimeImmutable $updatedAt,
        public readonly array $raw = [],
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = new Fields($data, 'template');

        return new self(
            id: $f->string('id'),
            object: $f->string('object'),
            slug: $f->string('slug'),
            name: $f->string('name'),
            status: $f->string('status'),
            latestVersion: $f->nullableInt('latest_version'),
            requiredFields: $f->stringList('required_fields'),
            language: $f->string('language'),
            languages: $f->stringList('languages'),
            updatedAt: $f->dateTime('updated_at'),
            raw: $data,
        );
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }
}
