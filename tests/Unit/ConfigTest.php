<?php

declare(strict_types=1);

namespace TheKof\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TheKof\Config;
use TheKof\DataCenter;
use TheKof\Exception\InvalidArgumentException;

#[CoversClass(Config::class)]
final class ConfigTest extends TestCase
{
    public function testDefaults(): void
    {
        $config = new Config('test-token');

        self::assertSame('Bearer test-token', $config->authorization());
        self::assertSame('https://api.surveymonkey.com/v3', $config->baseUri);
        self::assertSame(2, $config->maxRetries);
        self::assertSame(10, $config->maxRetryDelay);
    }

    #[DataProvider('servers')]
    public function testServer(DataCenter|string $server, string $baseUri): void
    {
        self::assertSame($baseUri, new Config('test-token', $server)->baseUri);
    }

    /**
     * @return iterable<string, array{DataCenter|string, string}>
     */
    public static function servers(): iterable
    {
        yield 'United States' => [DataCenter::UnitedStates, 'https://api.surveymonkey.com/v3'];
        yield 'Europe' => [DataCenter::Europe, 'https://api.eu.surveymonkey.com/v3'];
        yield 'Canada' => [DataCenter::Canada, 'https://api.surveymonkey.ca/v3'];
        yield 'a proxy' => ['https://proxy.example.com/sm/v3', 'https://proxy.example.com/sm/v3'];
        yield 'a slash at the end' => ['https://proxy.example.com/v3/', 'https://proxy.example.com/v3'];
        yield 'access_url of the OAuth response' => ['https://api.eu.surveymonkey.com', 'https://api.eu.surveymonkey.com/v3'];
        yield 'access_url with a slash' => ['https://api.surveymonkey.ca/', 'https://api.surveymonkey.ca/v3'];
        yield 'http on localhost' => ['http://localhost:8080/v3', 'http://localhost:8080/v3'];
        yield 'http on 127.0.0.1' => ['http://127.0.0.1:8080/v3', 'http://127.0.0.1:8080/v3'];
        yield 'http on ::1' => ['http://[::1]:8080/v3', 'http://[::1]:8080/v3'];
    }

    #[DataProvider('badServers')]
    public function testBadServer(string $server, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains($message);

        new Config('test-token', $server);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badServers(): iterable
    {
        yield 'empty' => ['', '[] is not a full URL'];
        yield 'no host' => ['/v3', '[/v3] is not a full URL'];
        yield 'not a URL' => ['https://exa mple.com', '[https://exa mple.com] is not a full URL'];
        yield 'http' => ['http://api.surveymonkey.com/v3', '[http://api.surveymonkey.com/v3] must use https'];
        yield 'another scheme on localhost' => ['ftp://localhost/v3', 'must use https'];
        yield 'no scheme on localhost' => ['//localhost/v3', 'must use https'];
        yield 'http on a host that looks local' => ['http://localhost.example.com/v3', 'must use https'];
        yield 'no scheme' => ['//api.surveymonkey.com/v3', 'must use https'];
        yield 'a query' => ['https://example.com/v3?a=1', 'cannot have a query, a fragment or a user'];
        yield 'a fragment' => ['https://example.com/v3#a', 'cannot have a query, a fragment or a user'];
        yield 'a user' => ['https://me:pass@example.com/v3', 'cannot have a query, a fragment or a user'];
    }

    #[DataProvider('badTokens')]
    public function testBadToken(#[\SensitiveParameter] string $token): void
    {
        try {
            new Config($token);
            self::fail('The token was accepted');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('The access token is empty, or has spaces', $e->getMessage());
            self::assertStringNotContainsString('secret', (string) $e);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badTokens(): iterable
    {
        yield 'empty' => [''];
        yield 'a space' => ['secret token'];
        yield 'a new line at the end' => ["secret\n"];
        yield 'another header' => ["secret\r\nX-Evil: 1"];
        yield 'not ASCII' => ['secreté'];
    }

    #[DataProvider('negativeNumbers')]
    public function testNegativeNumbers(int $maxRetries, int $maxRetryDelay): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('maxRetries and maxRetryDelay cannot be negative');

        new Config('test-token', maxRetries: $maxRetries, maxRetryDelay: $maxRetryDelay);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function negativeNumbers(): iterable
    {
        yield 'maxRetries' => [-1, 10];
        yield 'maxRetryDelay' => [2, -1];
    }

    public function testZeroIsAllowed(): void
    {
        $config = new Config('test-token', maxRetries: 0, maxRetryDelay: 0);

        self::assertSame([0, 0], [$config->maxRetries, $config->maxRetryDelay]);
    }

    public function testADumpHidesTheToken(): void
    {
        $dump = print_r(new Config('test-token', DataCenter::Europe, 3, 4), true);

        self::assertStringNotContainsString('test-token', $dump);
        self::assertStringContainsString('[accessToken] => [REDACTED]', $dump);
        self::assertStringContainsString('[baseUri] => https://api.eu.surveymonkey.com/v3', $dump);
        self::assertStringContainsString('[maxRetries] => 3', $dump);
        self::assertStringContainsString('[maxRetryDelay] => 4', $dump);
    }
}
