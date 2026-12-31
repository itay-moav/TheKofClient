<?php

declare(strict_types=1);

namespace TheKof\Model;

/**
 * A collector to create with CollectorsEndpoint::create().
 */
final readonly class NewCollector
{
    /**
     * @param array<string, mixed> $fields any other field from SurveyMonkey's docs: close_date, response_limit, from_collector_id ...
     */
    public function __construct(
        public string $name,
        public CollectorType $type = CollectorType::WebLink,
        public ?string $redirectUrl = null,
        public ?RedirectType $redirectType = null,
        public ?bool $allowMultipleResponses = null,
        public array $fields = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'type' => $this->type->value,
            'name' => $this->name,
            'redirect_url' => $this->redirectUrl,
            'redirect_type' => $this->redirectType?->value,
            'allow_multiple_responses' => $this->allowMultipleResponses,
        ], static fn(bool|string|null $value): bool => $value !== null) + $this->fields;
    }
}
