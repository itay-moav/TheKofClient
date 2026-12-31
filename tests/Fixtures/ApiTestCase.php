<?php

declare(strict_types=1);

namespace TheKof\Tests\Fixtures;

use Psr\Http\Message\RequestInterface;
use TheKof\Http\ApiRequest;
use TheKof\Tests\Support\KofTestCase;

/**
 * Answers with the JSON files of this folder, and compares requests as text: "PATCH https://... {"title":"x"}".
 */
abstract class ApiTestCase extends KofTestCase
{
    protected const string API = 'https://api.surveymonkey.com/v3';

    /**
     * @param array<string, mixed> $changes replace fields of the file
     */
    protected function answer(string $fixture, array $changes = []): void
    {
        $this->http->json($changes + self::fixture($fixture));
    }

    /**
     * Objects stay objects, so an empty one is not sent as a list.
     *
     * @return array<string, mixed>
     */
    protected static function fixture(string $name): array
    {
        $json = json_decode((string) file_get_contents(__DIR__ . "/{$name}.json"), flags: JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $json);

        $fields = [];
        foreach (get_object_vars($json) as $field => $value) {
            $fields[(string) $field] = $value;
        }

        return $fields;
    }

    protected static function describe(ApiRequest $request): string
    {
        return rtrim("{$request} {$request->json()}");
    }

    protected function assertSent(string ...$expected): void
    {
        self::assertSame(array_values($expected), array_map(
            static fn(RequestInterface $request): string => rtrim("{$request->getMethod()} {$request->getUri()} {$request->getBody()}"),
            $this->http->sent,
        ));
    }
}
