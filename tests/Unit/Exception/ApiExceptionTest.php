<?php

declare(strict_types=1);

namespace TheKof\Tests\Unit\Exception;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TheKof\Exception\ApiException;
use TheKof\Exception\AuthenticationException;
use TheKof\Exception\NotFoundException;
use TheKof\Exception\PermissionException;
use TheKof\Exception\RateLimitException;
use TheKof\Exception\ServerException;
use TheKof\Http\ApiRequest;
use TheKof\Http\Method;

#[CoversClass(ApiException::class)]
final class ApiExceptionTest extends TestCase
{
    /**
     * @param class-string<ApiException> $class
     */
    #[DataProvider('statuses')]
    public function testClassOfAStatus(int $status, string $class): void
    {
        $error = self::from(new Response($status), '{}');

        self::assertSame($class, $error::class);
        self::assertSame($status, $error->status);
        self::assertSame($status, $error->getCode());
    }

    /**
     * @return iterable<int, array{int, class-string<ApiException>}>
     */
    public static function statuses(): iterable
    {
        yield 302 => [302, ApiException::class];
        yield 400 => [400, ApiException::class];
        yield 401 => [401, AuthenticationException::class];
        yield 403 => [403, PermissionException::class];
        yield 404 => [404, NotFoundException::class];
        yield 409 => [409, ApiException::class];
        yield 429 => [429, RateLimitException::class];
        yield 500 => [500, ServerException::class];
        yield 503 => [503, ServerException::class];
    }

    public function testAllDetails(): void
    {
        $error = self::from(
            new Response(404, ['Retry-After' => '5']),
            '{"error":{"id":"1020","name":"Resource Not Found","message":"No such survey.","docs":"https://example.com/docs","http_status_code":404}}',
        );

        self::assertSame('404 Resource Not Found [1020]: No such survey. (PATCH /surveys/1)', $error->getMessage());
        self::assertSame(1020, $error->errorId);
        self::assertSame('Resource Not Found', $error->errorName);
        self::assertSame('https://example.com/docs', $error->docs);
        self::assertSame(5, $error->retryAfter);
    }

    #[DataProvider('bodies')]
    public function testMessage(int $status, string $body, string $message): void
    {
        self::assertSame($message, self::from(new Response($status), $body)->getMessage());
    }

    /**
     * @return iterable<string, array{int, string, string}>
     */
    public static function bodies(): iterable
    {
        yield 'a revoked token' => [401, '{"status":1,"errmsg":"Client revoked access grant"}', '401 Unauthorized: Client revoked access grant (PATCH /surveys/1)'];
        yield 'details without an error object' => [400, '{"id":1000,"name":"Bad","message":"Wrong"}', '400 Bad [1000]: Wrong (PATCH /surveys/1)'];
        yield 'nothing' => [500, '{}', '500 Internal Server Error: no details (PATCH /surveys/1)'];
        yield 'other types than expected' => [500, '{"error":{"id":[],"name":5,"message":{}}}', '500 Internal Server Error: no details (PATCH /surveys/1)'];
        yield 'a status without a name' => [599, '{}', '599: no details (PATCH /surveys/1)'];
    }

    public function testWithoutDetailsTheFieldsAreNull(): void
    {
        $error = self::from(new Response(599), '{}');

        self::assertSame([null, null, null, null], [$error->errorId, $error->errorName, $error->docs, $error->retryAfter]);
    }

    public function testTheQueryIsNotInTheMessage(): void
    {
        self::assertStringNotContainsString('jane', (string) self::from(new Response(400), '{}'));
    }

    private static function from(Response $response, string $body): ApiException
    {
        $json = json_decode($body);
        self::assertInstanceOf(\stdClass::class, $json);
        $request = new ApiRequest('https://api.surveymonkey.com/v3', '/surveys/1', Method::Patch, ['email' => 'jane@example.com']);

        return ApiException::fromResponse($request, $response, $json);
    }
}
