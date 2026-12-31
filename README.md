# TheKofClient

A typed PHP client for the SurveyMonkey API v3: read surveys, questions, collectors and responses, create and update surveys and collectors, with paging, retries and rate limits done for you.

[![CI](https://github.com/itay-moav/TheKofClient/actions/workflows/ci.yml/badge.svg)](https://github.com/itay-moav/TheKofClient/actions/workflows/ci.yml)
[![Version](https://img.shields.io/packagist/v/director-moav/the-kof-client)](https://packagist.org/packages/director-moav/the-kof-client)
[![Downloads](https://img.shields.io/packagist/dt/director-moav/the-kof-client)](https://packagist.org/packages/director-moav/the-kof-client)
[![PHP version](https://img.shields.io/packagist/dependency-v/director-moav/the-kof-client/php)](composer.json)
[![License](https://img.shields.io/packagist/l/director-moav/the-kof-client)](LICENSE)
[![PHPStan level max](https://img.shields.io/badge/PHPStan-level%20max-brightgreen)](phpstan.neon.dist)
[![Coverage 100%](https://img.shields.io/badge/coverage-100%25-brightgreen)](phpunit.xml.dist)

![TheKofClient, a PHP client for the SurveyMonkey API](https://raw.githubusercontent.com/itay-moav/TheKofClient/master/.github/assets/banner.svg)

```php
use TheKof\SurveyMonkey;

$surveyMonkey = SurveyMonkey::create($accessToken);

foreach ($surveyMonkey->surveys()->each() as $survey) {
    echo "{$survey->id} {$survey->title}\n";
}
```

This is an unofficial SurveyMonkey PHP SDK. It is not affiliated with SurveyMonkey.

Coming from version 1? Read [UPGRADE.md](UPGRADE.md).

## Contents

[Install](#install) |
[Surveys](#surveys) |
[Collectors](#collectors) |
[Responses](#responses) |
[Paging](#paging) |
[Filter and sort](#filter-and-sort) |
[Update](#update) |
[Dry requests](#dry-requests) |
[Errors](#errors) |
[Retries and rate limits](#retries-and-rate-limits) |
[Logging](#logging) |
[Data centers](#data-centers) |
[Your own HTTP client](#your-own-http-client) |
[Testing your code](#testing-your-code) |
[Demo](#demo) |
[What is not covered](#what-is-not-covered) |
[Development](#development)

## Install

It needs PHP 8.5.14 or later.

```bash
composer require director-moav/the-kof-client guzzlehttp/guzzle
```

`SurveyMonkey::create()` uses Guzzle. With [another PSR-18 client](#your-own-http-client) you do not need it.

You also need an access token: create an app at [developer.surveymonkey.com](https://developer.surveymonkey.com/), give it the scopes you use (for example View Surveys and View Responses), and copy the token from its settings page. Do not commit it.

## Surveys

```php
$survey = $surveyMonkey->survey(123)->get();

echo $survey->title, ' has ', $survey->responseCount, " responses\n";
```

`survey(123)` sends nothing. `get()`, `details()`, `first()`, `each()`, `create()` and `update()` do.

SurveyMonkey sends only the id, title and nickname of a survey in a list. A property that was not loaded is `null`, and `load()` gets it:

```php
foreach ($surveyMonkey->surveys()->get() as $survey) {
    $full = $survey->load();        // all fields, one more request
    echo $full->title, ' ', $full->createdAt?->format('Y-m-d'), "\n";
}
```

The pages and questions come with `details()`:

```php
$survey = $surveyMonkey->survey(123)->details();

foreach ($survey->questions() as $question) {
    echo "{$question->heading} ({$question->family})\n";
    foreach ($question->choices as $choice) {
        echo "  - {$choice->text}\n";
    }
}
```

`$survey->pages` has the same questions page by page. On a survey without details, `questions()` throws a `DetailsNotLoadedException`.

A new survey:

```php
$survey = $surveyMonkey->surveys()->create('Customer satisfaction', ['nickname' => 'csat']);
```

## Collectors

A collector is a way to reach people, for example a web link.

```php
use TheKof\Model\NewCollector;
use TheKof\Model\RedirectType;

$collector = $surveyMonkey->survey(123)->collectors()->create(new NewCollector(
    name: 'Newsletter',
    redirectUrl: 'https://example.com/thanks',
    redirectType: RedirectType::Url,
    allowMultipleResponses: true,
));

echo $collector->url, "\n";         // send people here
```

The default type is a web link. Any other field from SurveyMonkey's docs goes into `fields: ['response_limit' => 100]`.

```php
foreach ($surveyMonkey->survey(123)->collectors()->each() as $collector) {
    echo $collector->name, ' ', $collector->load()->url, "\n";
}

$collector = $surveyMonkey->collector(456)->get();
```

## Responses

`withQuestions()` puts the questions next to the answers, and `texts()` makes them readable:

```php
$survey = $surveyMonkey->survey(123)->details();

foreach ($survey->responses()->each(perPage: 100) as $response) {
    echo "Response {$response->id}, {$response->status?->value}\n";
    foreach ($response->withQuestions($survey) as $answered) {
        echo '  ', $answered->question?->heading, ': ', implode(', ', $answered->texts()), "\n";
    }
}
```

The ids are in `$response->answers`. Each answer has a `questionId`, `choiceId`, `rowId`, `columnId`, `otherId` and `text`.

One response, or the responses of one collector:

```php
$response = $surveyMonkey->survey(123)->response(789)->get();
$responses = $surveyMonkey->collector(456)->responses()->get();
```

## Paging

All items, one page in memory at a time. Every page is one request:

```php
foreach ($surveyMonkey->surveys()->each(perPage: 100) as $survey) {
    echo $survey->title, "\n";
}
```

One page:

```php
$page = $surveyMonkey->surveys()->get(page: 2, perPage: 20);

echo count($page), " surveys on page {$page->number}, {$page->total} in total\n";

$next = $page->next();              // null on the last page
$previous = $page->previous();      // null on the first page
```

For a "load more" button, send `$page->nextLink` to the browser and continue from it:

```php
$link = $surveyMonkey->surveys()->get()->nextLink;      // null on the last page

// in the next web request
if ($link !== null) {
    $page = $surveyMonkey->surveys()->fromLink($link)->get();
}
```

Only the query of the link is used. The host is ignored, so a changed link cannot send your access token to another server. A link to something other than this list throws an `InvalidArgumentException`.

## Filter and sort

```php
use TheKof\Model\ResponseStatus;
use TheKof\SortOrder;

$surveys = $surveyMonkey->surveys()
    ->filter('title', 'customer')
    ->sortBy('date_modified', SortOrder::Descending);

$responses = $surveyMonkey->survey(123)->responses()
    ->filter('status', ResponseStatus::Completed)
    ->filter('start_created_at', new DateTimeImmutable('-7 days'));

echo $surveys->first()?->title, "\n";
```

The names are the query parameters from [SurveyMonkey's docs](https://api.surveymonkey.com/v3/docs). Pass plain values, they are encoded for you. Dates are sent in UTC.

`filter()`, `sortBy()` and `fromLink()` return a new list and do not change the old one.

## Update

Only the fields that you pass change. The names are SurveyMonkey's.

```php
$survey = $surveyMonkey->survey(123)->update(['title' => 'Customer satisfaction 2027']);
$collector = $surveyMonkey->collector(456)->update(['status' => 'closed']);
```

`custom_variables` is replaced as a whole, so send the old ones too:

```php
$survey = $surveyMonkey->survey(123)->get();
$survey = $survey->update(['custom_variables' => ['campaign' => 'spring'] + ($survey->customVariables ?? [])]);
```

Models never change. `update()`, `load()` and `details()` return a model with the new data, so use what they return.

## Dry requests

Every call has a version that builds the request and does not send it:

```php
$request = $surveyMonkey->surveys()->filter('title', 'a & b')->request(page: 1, perPage: 10);

echo $request, "\n";                // GET https://api.surveymonkey.com/v3/surveys?title=a%20%26%20b&page=1&per_page=10

$request = $surveyMonkey->survey(123)->updateRequest(['title' => 'New title']);

echo $request->method->value, ' ', $request->path, ' ', $request->json(), "\n";
```

| Sends | Dry |
|---|---|
| `get()` | `request()` |
| `details()` | `detailsRequest()` |
| `create()` | `createRequest()` |
| `update()` | `updateRequest()` |

The access token is not in the request object.

## Errors

Everything that this library throws implements `TheKof\Exception\TheKofException`.

```php
use TheKof\Exception\NotFoundException;
use TheKof\Exception\RateLimitException;
use TheKof\Exception\TheKofException;

try {
    $survey = $surveyMonkey->survey(123)->get();
} catch (NotFoundException) {
    echo "No such survey\n";
} catch (RateLimitException $e) {
    echo 'Try again in ', $e->retryAfter ?? 60, " seconds\n";
} catch (TheKofException $e) {
    echo $e->getMessage(), "\n";
}
```

| Exception | When |
|---|---|
| `AuthenticationException` | 401: the access token is missing, wrong, expired or revoked |
| `PermissionException` | 403: a scope is missing, the plan does not include it, or the account is in another data center |
| `NotFoundException` | 404: it does not exist, or this account cannot see it |
| `RateLimitException` | 429: out of requests for this minute or this day |
| `ServerException` | 5xx: a problem on the side of SurveyMonkey |
| `ApiException` | Any other error status. It is also the parent of the five above |
| `ConnectionException` | There was no answer. A POST or a PATCH may still have worked |
| `InvalidResponseException` | The answer is not a JSON object, a list has no `data`, or an item has no id |
| `InvalidArgumentException` | You passed a value that cannot work. Nothing was sent |
| `DetailsNotLoadedException` | You asked for the questions of a survey without `details()` |

An `ApiException` has `$status`, `$errorId`, `$errorName`, `$docs` and `$retryAfter`.

## Retries and rate limits

A request is repeated up to 2 times, after 1 and then 2 seconds, or after the time that SurveyMonkey asks for:

| Failure | Repeated |
|---|---|
| 429 | Always |
| 500, 502, 503, 504, no answer | Only a GET. A POST could create the same thing twice |
| Anything else | Never |

If SurveyMonkey asks to wait longer than 10 seconds, the request fails at once. To change that:

```php
use TheKof\Config;
use TheKof\SurveyMonkey;

$surveyMonkey = SurveyMonkey::create(
    new Config($accessToken, maxRetries: 5, maxRetryDelay: 60),
    timeout: 10.0,                  // of one attempt, in seconds. The default is 30
);
```

Your user waits while a web request retries. `maxRetries: 0` turns it off.

```php
echo $surveyMonkey->requestCount, " requests sent, with the retries\n";
echo $surveyMonkey->rateLimit?->dayRemaining, " left today\n";      // null before the first response
```

## Logging

Pass any PSR-3 logger, for example Monolog:

```php
$surveyMonkey = SurveyMonkey::create($accessToken, $logger);
```

Every attempt is a `debug` entry and every failure a `warning`, with the method and the path. The query is left out, because it can have the name or the email of a respondent.

A warning has the exception in its context, under `exception`. The access token is not in it.

## Data centers

```php
use TheKof\Config;
use TheKof\DataCenter;
use TheKof\SurveyMonkey;

$surveyMonkey = SurveyMonkey::create(new Config($accessToken, DataCenter::Europe));
```

There is `UnitedStates` (the default), `Europe` and `Canada`. With OAuth, pass the `access_url` of the token response instead. You can also pass the full URL of a proxy or a fake server, with its `/v3`. It must use https, except on localhost.

## Your own HTTP client

The constructor takes any PSR-18 client with its PSR-17 factories:

```php
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use TheKof\Config;
use TheKof\SurveyMonkey;

$factory = new HttpFactory();

$surveyMonkey = new SurveyMonkey(
    new Config($accessToken),
    new Client(['timeout' => 10, 'proxy' => 'http://proxy.example.com:3128']),
    $factory,                       // RequestFactoryInterface
    $factory,                       // StreamFactoryInterface
);
```

Set a timeout on your client, this library cannot do it for you.

There is no global state. Use one object per account.

## Testing your code

Give it an HTTP client that answers from a list. Nothing is sent:

```php
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use TheKof\Config;
use TheKof\SurveyMonkey;

$answers = new MockHandler([
    new Response(200, [], '{"id": "123", "title": "Lunch"}'),
]);
$factory = new HttpFactory();

$fake = new SurveyMonkey(new Config('any-token'), new Client(['handler' => $answers]), $factory, $factory);

echo $fake->survey(123)->get()->title, "\n";                        // Lunch
echo $answers->getLastRequest()?->getUri()->getPath(), "\n";        // /v3/surveys/123
```

To test retries without waiting, add `sleep: function (int $seconds): void {}` to the constructor.

## Demo

[![The demo app, a list of surveys](https://raw.githubusercontent.com/itay-moav/TheKofClient/master/demo/screenshots/surveys.png)](demo)

```bash
git clone https://github.com/itay-moav/TheKofClient.git
cd TheKofClient
composer install
composer demo           # in the terminal
composer demo-web       # http://127.0.0.1:8080
```

It runs offline with sample data. Set `SURVEYMONKEY_TOKEN` to see your own surveys.

## What is not covered

Contacts, webhooks, messages and recipients of a collector, adding or changing pages and questions, trends and rollups, groups, users, and deleting anything.

A field without a property is in `$raw`, on every model:

```php
$category = $surveyMonkey->survey(123)->get()->raw->category ?? null;
```

## Development

```bash
composer test           # PHPUnit
composer stan           # PHPStan, level max
composer cs-fix         # fix the code style
composer check          # code style, PHPStan, and the tests with 100% line coverage (needs pcov)
```

[Contributing](CONTRIBUTING.md) | [Security](SECURITY.md) | [Changelog](CHANGELOG.md) | [MIT license](LICENSE)
