<?php

declare(strict_types=1);

namespace TheKof\Tests\Unit\Http;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TheKof\Exception\InvalidArgumentException;
use TheKof\Http\ApiRequest;
use TheKof\Http\Method;

#[CoversClass(ApiRequest::class)]
final class ApiRequestTest extends TestCase
{
    private const string BASE = 'https://api.surveymonkey.com/v3';

    public function testUrl(): void
    {
        $request = new ApiRequest(self::BASE, '/surveys', query: ['title' => 'a b&c/é', 'page' => 2]);

        self::assertSame(self::BASE . '/surveys?title=a%20b%26c%2F%C3%A9&page=2', $request->url);
        self::assertSame(self::BASE . '/surveys', new ApiRequest(self::BASE, '/surveys')->url);
    }

    public function testToString(): void
    {
        self::assertSame('PATCH ' . self::BASE . '/surveys/1', (string) new ApiRequest(self::BASE, '/surveys/1', Method::Patch));
    }

    public function testWithQueryAddsAndReplaces(): void
    {
        $request = new ApiRequest(self::BASE, '/surveys', query: ['page' => 1, 'title' => 'a']);
        $changed = $request->withQuery(['page' => 2, 'per_page' => 10]);

        self::assertSame(['page' => 2, 'title' => 'a', 'per_page' => 10], $changed->query);
        self::assertSame(['page' => 1, 'title' => 'a'], $request->query);
    }

    #[DataProvider('links')]
    public function testWithLink(string $link, string $url): void
    {
        $request = new ApiRequest(self::BASE, '/surveys', query: ['title' => 'old']);

        self::assertSame($url, $request->withLink($link)->url);
        self::assertSame(['title' => 'old'], $request->query);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function links(): iterable
    {
        yield 'the query replaces the old one' => [self::BASE . '/surveys?page=2&per_page=5', self::BASE . '/surveys?page=2&per_page=5'];
        yield 'encoded values' => [self::BASE . '/surveys?title=a%20b+c%26d', self::BASE . '/surveys?title=a%20b%20c%26d'];
        yield 'no query' => [self::BASE . '/surveys', self::BASE . '/surveys'];
        yield 'a slash at the end' => [self::BASE . '/surveys/?page=2', self::BASE . '/surveys?page=2'];
        yield 'only a path' => ['/v3/surveys?page=2', self::BASE . '/surveys?page=2'];
        yield 'another host never gets the request' => ['https://evil.example.com/v3/surveys?page=2', self::BASE . '/surveys?page=2'];
        yield 'an array in the query is dropped' => [self::BASE . '/surveys?a%5B%5D=1&page=2', self::BASE . '/surveys?page=2'];
        yield 'a number as a name' => [self::BASE . '/surveys?5=x', self::BASE . '/surveys?5=x'];
    }

    #[DataProvider('badLinks')]
    public function testBadLink(string $link, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $_ = new ApiRequest(self::BASE, '/surveys')->withLink($link);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badLinks(): iterable
    {
        yield 'garbage' => ['http://[oops', '[http://[oops] is not a valid URL'];
        yield 'empty' => ['', '[] is not a link to /surveys'];
        yield 'another resource' => [self::BASE . '/collectors?page=2', '[' . self::BASE . '/collectors?page=2] is not a link to /surveys'];
        yield 'below the resource' => [self::BASE . '/surveys/1', 'is not a link to /surveys'];
        yield 'another version' => ['https://api.surveymonkey.com/v4/surveys', 'is not a link to /surveys'];
    }

    public function testALinkOfAProxy(): void
    {
        $request = new ApiRequest('https://proxy.example.com/sm/v3', '/surveys');

        self::assertSame('https://proxy.example.com/sm/v3/surveys?page=2', $request->withLink('/sm/v3/surveys?page=2')->url);
    }

    public function testJson(): void
    {
        self::assertSame('', new ApiRequest(self::BASE, '/surveys')->json());
        self::assertSame(
            '{"title":"é","url":"https://example.com/a"}',
            new ApiRequest(self::BASE, '/surveys', Method::Post, body: ['title' => 'é', 'url' => 'https://example.com/a'])->json(),
        );
    }

    public function testABodyThatIsNotValidJson(): void
    {
        $request = new ApiRequest(self::BASE, '/surveys', Method::Post, body: ['title' => "\xFF"]);

        try {
            $request->json();
            self::fail('Broken UTF-8 was accepted');
        } catch (InvalidArgumentException $e) {
            self::assertStringStartsWith('The body of POST /surveys is not valid JSON: Malformed UTF-8', $e->getMessage());
            self::assertInstanceOf(\JsonException::class, $e->getPrevious());
        }
    }

    public function testALinkOfSurveyMonkeyBehindAProxyWithAnotherPath(): void
    {
        $request = new ApiRequest('https://proxy.example.com/sm', '/surveys')->withLink('https://api.surveymonkey.com/v3/surveys?page=2');

        self::assertSame('https://proxy.example.com/sm/surveys?page=2', $request->url);
    }
}
