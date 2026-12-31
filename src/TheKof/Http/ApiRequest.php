<?php

declare(strict_types=1);

namespace TheKof\Http;

use TheKof\Exception\InvalidArgumentException;
use Uri\Rfc3986\Uri;

/**
 * One request to SurveyMonkey, not sent yet. The access token is not in it, so it is safe to log or dump.
 */
final class ApiRequest
{
    public string $url {
        get => $this->baseUri . $this->path . ($this->query === [] ? '' : '?' . http_build_query($this->query, '', '&', PHP_QUERY_RFC3986));
    }

    /**
     * @param array<string, int|string> $query
     * @param array<string, mixed>|null $body
     */
    public function __construct(
        public readonly string $baseUri,
        public readonly string $path,
        public readonly Method $method = Method::Get,
        public readonly array $query = [],
        public readonly ?array $body = null,
    ) {}

    #[\Override]
    public function __toString(): string
    {
        return "{$this->method->value} {$this->url}";
    }

    /**
     * @param array<string, int|string> $query added to the query, replaces what is there under the same name
     */
    #[\NoDiscard('withQuery() returns a new request')]
    public function withQuery(array $query): self
    {
        return clone($this, ['query' => array_replace($this->query, $query)]);
    }

    /**
     * Copies the query of a link that SurveyMonkey returned. The host is ignored on purpose: a link can come from a
     * browser, and the access token must never go to another server.
     *
     * @throws InvalidArgumentException if the link is for another resource
     */
    #[\NoDiscard('withLink() returns a new request')]
    public function withLink(string $link): self
    {
        $uri = Uri::parse($link) ?? throw new InvalidArgumentException("[{$link}] is not a valid URL");
        $expected = Uri::parse($this->baseUri . $this->path)?->getPath() ?? '';
        // Behind a proxy the base path can be another one, but the links of SurveyMonkey still have its own.
        if (!in_array(rtrim($uri->getPath(), '/'), [$expected, "/v3{$this->path}"], true)) {
            throw new InvalidArgumentException("[{$link}] is not a link to {$this->path}");
        }

        parse_str($uri->getQuery() ?? '', $parsed);
        $query = [];
        foreach ($parsed as $name => $value) {
            if (is_string($value)) {
                $query[(string) $name] = $value;
            }
        }

        return clone($this, ['query' => $query]);
    }

    /**
     * @throws InvalidArgumentException if the body has something that JSON cannot have
     */
    public function json(): string
    {
        try {
            return $this->body === null ? '' : json_encode($this->body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (\JsonException $e) {
            throw new InvalidArgumentException("The body of {$this->method->value} {$this->path} is not valid JSON: {$e->getMessage()}", 0, $e);
        }
    }
}
