<?php

declare(strict_types=1);

namespace TheKof\Endpoint;

use TheKof\Exception\InvalidArgumentException;
use TheKof\Exception\InvalidResponseException;
use TheKof\Exception\TheKofException;
use TheKof\Http\ApiRequest;
use TheKof\Http\Transport;
use TheKof\Json;
use TheKof\Model\Model;
use TheKof\Page;
use TheKof\SortOrder;

/**
 * A list of items. filter() and sortBy() return a new object, so a list can be kept and reused.
 *
 * @template T of Model
 */
abstract readonly class ListEndpoint
{
    protected ApiRequest $request;

    /**
     * @internal
     */
    public function __construct(protected Transport $transport, string $path)
    {
        $this->request = new ApiRequest($transport->config->baseUri, $path);
    }

    /**
     * @param string                                                           $name  as in SurveyMonkey's docs: title, status, start_modified_at ...
     * @param array<int|string>|bool|\DateTimeInterface|int|string|\BackedEnum $value a date is sent in UTC, an array with commas
     */
    #[\NoDiscard('filter() returns a new list')]
    public function filter(string $name, array|bool|\DateTimeInterface|int|string|\BackedEnum $value): static
    {
        return $this->withRequest($this->request->withQuery([$name => match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_array($value) => implode(',', $value),
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \DateTimeInterface => \DateTimeImmutable::createFromInterface($value)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s'),
            default => $value,
        }]));
    }

    #[\NoDiscard('sortBy() returns a new list')]
    public function sortBy(string $field, SortOrder $order = SortOrder::Ascending): static
    {
        return $this->filter('sort_by', $field)->filter('sort_order', $order);
    }

    /**
     * Continues from Page::$nextLink, for example after it was in a browser. The filters come from the link.
     *
     * @throws InvalidArgumentException if it is not a link to this list
     */
    #[\NoDiscard('fromLink() returns a new list')]
    public function fromLink(string $link): static
    {
        return $this->withRequest($this->request->withLink($link));
    }

    /**
     * What get() would send.
     *
     * @throws InvalidArgumentException if a number is less than 1
     */
    public function request(?int $page = null, ?int $perPage = null): ApiRequest
    {
        if (min($page ?? 1, $perPage ?? 1) < 1) {
            throw new InvalidArgumentException('page and perPage start at 1');
        }

        return $this->request->withQuery(array_filter(['page' => $page, 'per_page' => $perPage], is_int(...)));
    }

    /**
     * One page. Without arguments SurveyMonkey decides: the first page, 50 items.
     *
     * @return Page<T>
     *
     * @throws TheKofException
     */
    public function get(?int $page = null, ?int $perPage = null): Page
    {
        $request = $this->request($page, $perPage);
        $json = new Json($this->transport->send($request));
        if (!is_array($json->data->data ?? null)) {
            throw InvalidResponseException::missing('data');
        }
        $links = $json->object('links');
        $items = array_map($this->hydrate(...), $json->objects('data'));

        return new Page(
            $items,
            $json->int('total') ?? count($items),
            $json->int('page') ?? (int) ($request->query['page'] ?? 1),
            $json->int('per_page') ?? $perPage ?? count($items),
            $links?->string('next'),
            $links?->string('prev'),
            fn(int $number): Page => $this->get($number, $perPage),
        );
    }

    /**
     * @return T|null null if the list is empty
     *
     * @throws TheKofException
     */
    public function first(): ?Model
    {
        return $this->get(1, 1)->first();
    }

    /**
     * All items of all pages, one page in memory at a time. Every page is one request.
     *
     * @return \Generator<int, T>
     *
     * @throws TheKofException
     */
    public function each(?int $perPage = null): \Generator
    {
        $index = 0;
        $page = $this->get(perPage: $perPage);
        $last = 0;
        // An empty or repeated page ends it too, so a next link that never stops cannot use up the quota.
        while ($page !== null && $page->items !== [] && $page->number > $last) {
            $last = $page->number;
            foreach ($page->items as $item) {
                yield $index++ => $item;
            }
            $page = $page->next();
        }
    }

    /**
     * @return T
     */
    abstract protected function hydrate(Json $json): Model;

    private function withRequest(ApiRequest $request): static
    {
        return clone($this, ['request' => $request]);
    }
}
