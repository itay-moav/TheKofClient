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
     * The exception of the HTTP client is not kept as the previous one: it holds the request, and the access token is in
     * its headers. The query is cut from the message, it can have the name or the email of a respondent.
     *
     * @internal
     */
    public static function during(ApiRequest $request, string $class, string $message): self
    {
        $query = strstr($request->url, '?');
        $message = $query === false ? $message : str_replace($query, '', $message);

        return new self("No answer from SurveyMonkey ({$request->method->value} {$request->path}): {$message} [{$class}]");
    }
}
