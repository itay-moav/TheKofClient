<?php

declare(strict_types=1);

namespace TheKof;

use TheKof\Exception\InvalidArgumentException;
use Uri\Rfc3986\Uri;

final readonly class Config
{
    private const array LOCAL_HOSTS = ['localhost', '127.0.0.1', '[::1]'];

    /** Without a slash at the end. */
    public string $baseUri;

    /**
     * @param string            $accessToken   from the settings page of your SurveyMonkey app
     * @param DataCenter|string $server        a data center, the "access_url" of the OAuth response, or the full URL of a proxy or a fake server, "/v3" included
     * @param int               $maxRetries    how many times to repeat a request that failed for a passing reason
     * @param int               $maxRetryDelay in seconds. If SurveyMonkey asks to wait longer, the request fails at once
     *
     * @throws InvalidArgumentException
     */
    public function __construct(
        #[\SensitiveParameter]
        private string $accessToken,
        DataCenter|string $server = DataCenter::UnitedStates,
        public int $maxRetries = 2,
        public int $maxRetryDelay = 10,
    ) {
        if (preg_match('/^[\x21-\x7E]+$/D', $accessToken) !== 1) {
            throw new InvalidArgumentException('The access token is empty, or has spaces or characters that a header cannot have');
        }
        if (min($maxRetries, $maxRetryDelay) < 0) {
            throw new InvalidArgumentException('maxRetries and maxRetryDelay cannot be negative');
        }

        $this->baseUri = self::checkedBaseUri($server instanceof DataCenter ? $server->value : $server);
    }

    /**
     * The value of the Authorization header.
     *
     * @internal
     */
    public function authorization(): string
    {
        return "Bearer {$this->accessToken}";
    }

    /**
     * Keeps the token out of var_dump() and print_r().
     *
     * @return array<string, int|string>
     */
    public function __debugInfo(): array
    {
        return [
            'accessToken' => '[REDACTED]',
            'baseUri' => $this->baseUri,
            'maxRetries' => $this->maxRetries,
            'maxRetryDelay' => $this->maxRetryDelay,
        ];
    }

    private static function checkedBaseUri(string $url): string
    {
        $uri = Uri::parse($url);
        $host = $uri?->getHost() ?? '';
        if ($uri === null || $host === '') {
            throw new InvalidArgumentException("[{$url}] is not a full URL");
        }
        if ($uri->getScheme() !== 'https' && !($uri->getScheme() === 'http' && in_array($host, self::LOCAL_HOSTS, true))) {
            throw new InvalidArgumentException("[{$url}] must use https, the access token is sent to it");
        }
        if ($uri->getQuery() !== null || $uri->getFragment() !== null || $uri->getUserInfo() !== null) {
            throw new InvalidArgumentException("[{$url}] cannot have a query, a fragment or a user");
        }

        $url = rtrim($url, '/');

        return DataCenter::tryFrom("{$url}/v3")->value ?? $url;
    }
}
