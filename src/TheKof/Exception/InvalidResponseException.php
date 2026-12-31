<?php

declare(strict_types=1);

namespace TheKof\Exception;

use TheKof\Http\ApiRequest;

/**
 * SurveyMonkey answered with something that this library does not understand.
 */
final class InvalidResponseException extends \RuntimeException implements TheKofException
{
    /**
     * @internal
     */
    public static function notAnObject(ApiRequest $request, int $status, string $body): self
    {
        $size = strlen($body);

        return new self("SurveyMonkey answered {$request->method->value} {$request->path} with {$status} and {$size} bytes that are not a JSON object", $status);
    }

    /**
     * @internal
     */
    public static function missing(string $field): self
    {
        return new self("SurveyMonkey sent an answer without a valid [{$field}]");
    }
}
