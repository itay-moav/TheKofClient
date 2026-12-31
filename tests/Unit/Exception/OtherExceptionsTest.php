<?php

declare(strict_types=1);

namespace TheKof\Tests\Unit\Exception;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use TheKof\Exception\ConnectionException;
use TheKof\Exception\InvalidResponseException;
use TheKof\Http\ApiRequest;
use TheKof\Http\Method;

#[CoversClass(ConnectionException::class)]
#[CoversClass(InvalidResponseException::class)]
final class OtherExceptionsTest extends TestCase
{
    public function testConnectionException(): void
    {
        $request = new ApiRequest('https://api.surveymonkey.com/v3', '/surveys', Method::Post);

        self::assertSame(
            'No answer from SurveyMonkey (POST /surveys): timed out [RuntimeException]',
            ConnectionException::during($request, \RuntimeException::class, 'timed out')->getMessage(),
        );
    }

    public function testTheQueryIsNotInAConnectionException(): void
    {
        $request = new ApiRequest('https://api.surveymonkey.com/v3', '/surveys', query: ['title' => 'jane']);

        self::assertSame(
            'No answer from SurveyMonkey (GET /surveys): cannot reach /surveys [RuntimeException]',
            ConnectionException::during($request, \RuntimeException::class, "cannot reach {$request->url}")->getMessage(),
        );
    }

    public function testNotAnObject(): void
    {
        $error = InvalidResponseException::notAnObject(new ApiRequest('https://api.surveymonkey.com/v3', '/surveys'), 200, '<html>');

        self::assertSame('SurveyMonkey answered GET /surveys with 200 and 6 bytes that are not a JSON object', $error->getMessage());
        self::assertSame(200, $error->getCode());
    }

    public function testMissing(): void
    {
        self::assertSame('SurveyMonkey sent an item without a valid [id]', InvalidResponseException::missing('id')->getMessage());
    }
}
