<?php

declare(strict_types=1);

namespace Druckling\Model;

use Druckling\Internal\Fields;

/**
 * A template with the JSON Schema its data must match and sample data that renders.
 */
final class TemplateDetail extends Template
{
    /**
     * @param list<string> $requiredFields
     * @param list<string> $languages
     * @param array<mixed> $jsonSchema
     * @param array<mixed> $sampleData
     * @param array<mixed> $raw
     */
    public function __construct(
        string $id,
        string $object,
        string $slug,
        string $name,
        string $status,
        ?int $latestVersion,
        array $requiredFields,
        string $language,
        array $languages,
        \DateTimeImmutable $updatedAt,
        public readonly array $jsonSchema,
        public readonly array $sampleData,
        array $raw = [],
    ) {
        parent::__construct($id, $object, $slug, $name, $status, $latestVersion, $requiredFields, $language, $languages, $updatedAt, $raw);
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $template = Template::fromArray($data);
        $f = new Fields($data, 'template');

        return new self(
            $template->id,
            $template->object,
            $template->slug,
            $template->name,
            $template->status,
            $template->latestVersion,
            $template->requiredFields,
            $template->language,
            $template->languages,
            $template->updatedAt,
            jsonSchema: $f->array('json_schema'),
            sampleData: $f->array('sample_data'),
            raw: $data,
        );
    }
}
