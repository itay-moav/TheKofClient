<?php

declare(strict_types=1);

namespace TheKof\Demo\Fake;

use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;
use TheKof\Model\CollectorStatus;
use TheKof\Model\CollectorType;

/**
 * A survey with its collectors. The responses are not stored: the same id always gives the same response.
 */
final class Survey
{
    public \DateTimeImmutable $modifiedAt;

    /** @var array<array-key, string> */
    public array $customVariables = [];

    /** @var array<int, Collector> by id */
    public private(set) array $collectors = [];

    private readonly \DateTimeImmutable $createdAt;

    /**
     * @param int                                      $days       for how long the responses came in
     * @param array<string, list<Question>>            $pages      by title
     * @param array<string, array{CollectorType, int}> $collectors the name => type and share of the responses
     */
    public function __construct(
        public readonly int $id,
        public string $title,
        public string $nickname,
        string $created,
        private readonly int $days,
        public readonly int $responseCount,
        private readonly array $pages,
        array $collectors = ['Website' => [CollectorType::WebLink, 1]],
        CollectorStatus $status = CollectorStatus::Open,
    ) {
        $this->createdAt = new \DateTimeImmutable($created, new \DateTimeZone('UTC'));
        $this->modifiedAt = $this->createdAt->modify("+{$days} days");
        foreach ($collectors as $name => [$type, $share]) {
            $this->addCollector($name, $type, $this->createdAt, $status, $share);
        }
    }

    public function addCollector(string $name, CollectorType $type, \DateTimeImmutable $createdAt, CollectorStatus $status = CollectorStatus::Open, int $share = 0): Collector
    {
        $id = $this->id * 10 + count($this->collectors) + 1;

        return $this->collectors[$id] = new Collector($id, $this->id, $name, $type, $status, $createdAt, $share);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => (string) $this->id,
            'title' => $this->title,
            'nickname' => $this->nickname,
            'language' => 'en',
            'question_count' => array_sum(array_map(count(...), $this->pages)),
            'page_count' => count($this->pages),
            'response_count' => $this->responseCount,
            'date_created' => $this->createdAt->format('Y-m-d\TH:i:s'),
            'date_modified' => $this->modifiedAt->format('Y-m-d\TH:i:s'),
            'custom_variables' => (object) $this->customVariables,
            'href' => "https://api.surveymonkey.com/v3/surveys/{$this->id}",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function details(): array
    {
        $pages = [];
        foreach ($this->questions() as $pageNumber => [$title, $questions]) {
            $json = [];
            foreach ($questions as $id => $question) {
                $json[] = $question->toArray($id, count($json) + 1);
            }
            $pages[] = ['id' => (string) ($this->id * 10 + $pageNumber), 'position' => $pageNumber, 'title' => $title, 'description' => '', 'questions' => $json];
        }

        return $this->toArray() + ['pages' => $pages];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function response(int $id): ?array
    {
        $number = $id - $this->id * 1000;
        if ($number < 1 || $number > $this->responseCount) {
            return null;
        }

        $random = $this->random($number);
        $collectorId = $this->collectorOf($random);
        $isComplete = $random->getInt(1, 100) <= 92;
        $createdAt = $this->createdAt->modify('+' . intdiv($this->days * 86400 * $number, $this->responseCount + 1) . ' seconds');
        $seconds = $random->getInt(50, 540);

        $pages = [];
        foreach ($this->questions() as $pageNumber => [, $questions]) {
            if ($pageNumber > 1 && !$isComplete) {
                break;
            }
            $answered = [];
            foreach ($questions as $questionId => $question) {
                $answers = $question->answer($questionId, $random);
                if ($answers !== []) {
                    $answered[] = ['id' => (string) $questionId, 'answers' => $answers];
                }
            }
            $pages[] = ['id' => (string) ($this->id * 10 + $pageNumber), 'questions' => $answered];
        }

        return [
            'id' => (string) $id,
            'survey_id' => (string) $this->id,
            'collector_id' => (string) $collectorId,
            'recipient_id' => '',
            'response_status' => $isComplete ? 'completed' : 'partial',
            'total_time' => $seconds,
            'custom_value' => '',
            'custom_variables' => new \stdClass(),
            'ip_address' => '192.0.2.' . $random->getInt(1, 254),
            'date_created' => $createdAt->format('Y-m-d\TH:i:s+00:00'),
            'date_modified' => $createdAt->modify("+{$seconds} seconds")->format('Y-m-d\TH:i:s+00:00'),
            'pages' => $pages,
        ];
    }

    /**
     * @return list<int> the newest first
     */
    public function responseIds(?int $collectorId = null): array
    {
        $ids = [];
        for ($number = $this->responseCount; $number > 0; $number--) {
            if ($collectorId === null || $this->collectorOf($this->random($number)) === $collectorId) {
                $ids[] = $this->id * 1000 + $number;
            }
        }

        return $ids;
    }

    /**
     * @return array<int, array{string, array<int, Question>}> by the number of the page: its title, and its questions by id
     */
    private function questions(): array
    {
        $pages = [];
        $questionNumber = 0;
        foreach ($this->pages as $title => $questions) {
            $byId = [];
            foreach ($questions as $question) {
                $byId[($this->id * 100 + ++$questionNumber) * 100] = $question;
            }
            $pages[count($pages) + 1] = [$title, $byId];
        }

        return $pages;
    }

    private function random(int $responseNumber): Randomizer
    {
        return new Randomizer(new Xoshiro256StarStar($this->id * 1000 + $responseNumber));
    }

    private function collectorOf(Randomizer $random): int
    {
        $left = $random->getInt(1, max(1, array_sum(array_column($this->collectors, 'share'))));
        foreach ($this->collectors as $id => $collector) {
            $left -= $collector->share;
            if ($left <= 0) {
                return $id;
            }
        }

        return 0;
    }
}
