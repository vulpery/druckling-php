<?php

declare(strict_types=1);

namespace Druckling\Exception;

/**
 * HTTP 400/422: the request or the template data is invalid. `$errors` lists every
 * offending field; `$field` is the first one; `$documentId` is the failed document, if one was recorded.
 */
class ValidationException extends ApiException
{
    /**
     * @return array<string, list<string>> Messages grouped by dotted field path.
     */
    public function messagesByField(): array
    {
        $grouped = [];
        foreach ($this->errors as $error) {
            $grouped[$error->field][] = $error->message;
        }

        return $grouped;
    }
}
