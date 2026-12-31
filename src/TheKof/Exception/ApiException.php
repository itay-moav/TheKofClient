<?php

declare(strict_types=1);

namespace TheKof\Exception;

use Psr\Http\Message\ResponseInterface;
use TheKof\Http\ApiRequest;
use TheKof\Http\RateLimit;
use TheKof\Json;

/**
 * SurveyMonkey answered with an error. The common ones have a class of their own.
 *
 * @see https://api.surveymonkey.com/v3/docs#error-codes
 */
class ApiException extends \RuntimeException implements TheKofException
{
    /**
     * @param int         $status     of the HTTP response, also in getCode()
     * @param int|null    $errorId    SurveyMonkey's own number, for example 1020
     * @param string|null $docs       a link to an explanation
     * @param int|null    $retryAfter in seconds, if SurveyMonkey said when to try again
     */
    final public function __construct(
        string $message,
        public readonly int $status,
        public readonly ?int $errorId = null,
        public readonly ?string $errorName = null,
        public readonly ?string $docs = null,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message, $status);
    }

    /**
     * @internal
     */
    public static function fromResponse(ApiRequest $request, ResponseInterface $response, \stdClass $body): self
    {
        $status = $response->getStatusCode();
        $json = new Json($body);
        $error = $json->object('error') ?? $json;
        $name = $error->string('name') ?? $response->getReasonPhrase();
        $id = $error->int('id');
        // A revoked token has a format of its own: {"status":1,"errmsg":"Client revoked access grant"}
        $reason = $error->string('message') ?? $json->string('errmsg') ?? 'no details';

        $class = match (true) {
            $status === 401 => AuthenticationException::class,
            $status === 403 => PermissionException::class,
            $status === 404 => NotFoundException::class,
            $status === 429 => RateLimitException::class,
            $status >= 500 => ServerException::class,
            default => self::class,
        };

        return new $class(
            trim("{$status} {$name}") . ($id === null ? '' : " [{$id}]") . ": {$reason} ({$request->method->value} {$request->path})",
            $status,
            $id,
            $name === '' ? null : $name,
            $error->string('docs'),
            RateLimit::retryAfter($response),
        );
    }
}
