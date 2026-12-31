<?php

declare(strict_types=1);

namespace TheKof\Demo\Fake;

use TheKof\Model\CollectorStatus;
use TheKof\Model\CollectorType;

final readonly class Collector
{
    /**
     * @param int $share how many of the responses came from here, compared to the other collectors
     */
    public function __construct(
        public int $id,
        public int $surveyId,
        public string $name,
        public CollectorType $type,
        public CollectorStatus $status,
        public \DateTimeImmutable $createdAt,
        public int $share = 0,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(int $responseCount): array
    {
        return [
            'id' => (string) $this->id,
            'survey_id' => (string) $this->surveyId,
            'name' => $this->name,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'response_count' => $responseCount,
            'url' => $this->type === CollectorType::WebLink ? 'https://surveys.example.com/r/' . strtoupper(base_convert((string) $this->id, 10, 36)) : null,
            'redirect_type' => 'close',
            'redirect_url' => null,
            'allow_multiple_responses' => false,
            'date_created' => $this->createdAt->format('Y-m-d\TH:i:s+00:00'),
            'date_modified' => $this->createdAt->format('Y-m-d\TH:i:s+00:00'),
            'href' => "https://api.surveymonkey.com/v3/collectors/{$this->id}",
        ];
    }
}
