<?php

declare(strict_types=1);

namespace TheKof\Exception;

use TheKof\Http\ApiRequest;

/**
 * There was no answer: DNS, a timeout, a broken connection. A POST or a PATCH may still have worked.
 */
final class ConnectionException extends \RuntimeException implements TheKofException
{
    /**
     * @internal
     */
    public static function during(ApiRequest $request, \Throwable $cause): self
    {
        return new self("No answer from SurveyMonkey ({$request->method->value} {$request->path}): {$cause->getMessage()}", 0, $cause);
    }
}
