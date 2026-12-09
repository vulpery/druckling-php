<?php

declare(strict_types=1);

namespace Druckling\Resource;

use Druckling\Internal\Requester;
use Druckling\Model\ListResponse;
use Druckling\Model\Template;
use Druckling\Model\TemplateDetail;

final class Templates
{
    public function __construct(private readonly Requester $requester)
    {
    }

    /**
     * @return ListResponse<Template>
     */
    public function list(): ListResponse
    {
        $response = $this->requester->request('GET', '/templates');
        $templates = [];
        foreach (\is_array($response['data'] ?? null) ? $response['data'] : [] as $item) {
            if (\is_array($item)) {
                $templates[] = Template::fromArray($item);
            }
        }

        return new ListResponse($templates);
    }

    /**
     * A template with its JSON Schema and sample data.
     */
    public function get(string $slug): TemplateDetail
    {
        return TemplateDetail::fromArray($this->requester->request('GET', '/templates/' . rawurlencode($slug)));
    }
}
