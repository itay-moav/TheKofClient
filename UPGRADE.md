# 1.x to 2.0.0

Version 2 is a rewrite. What version 1 could do is still there, but almost every name changed.

## Before you start

- **Every server needs PHP 8.5.14 or later.** With an older one Composer's platform check stops every request.
- Install it with an HTTP client: `composer require director-moav/the-kof-client:^2.0 guzzlehttp/guzzle`. Zend Framework is not supported any more.
- Find what to change:

```bash
git grep -nE 'TheKof|get_one\(|get_raw_data\(|query_freeform\(|set_href\(|next_link\(|custom_variables\(|requests_counter' -- '*.php'
```

## Same name, other meaning

These do not always fail loudly, so look at them first.

| | v1 | v2 |
|---|---|---|
| `count($list)` | All items of the query | The items **on this page**. For all items use `$page->total` |
| `$list->next()` | Moves to the next item | **Sends a request** and returns the next page |
| `get()` with an id | A collection with one item | The item itself |
| `get(0, 0)` | The defaults of SurveyMonkey | Throws. Leave the arguments out, or pass `null` |
| `patch()`, `post()`, `details()`, `fully_load()` | Change the model and return it | `update()`, `create()`, `details()` and `load()` return the new data. The old model stays as it was |
| Pages and questions of a survey, URL of a collector | The methods sent a request if something was missing | They never do. Call `details()` or `load()` first |
| An error answer to `post()` or `patch()` | Ignored, the error became the data of the model | Throws |
| Values in a query | You encode them | Encoded for you. Remove your `urlencode()` |
| A failed request | Never repeated | Repeated up to 2 times. `new Config($token, maxRetries: 0)` turns it off |
| No logger | Prints everything | Logs nothing |
| Host | `api.surveymonkey.net` | `api.surveymonkey.com`. Check your firewall and proxy rules |

## Set up

```php
// v1
\TheKof\SurveyMonkey::init(['access_token' => $accessToken], new \TheKof\ThirdPartyWrappers_HTTPClient_ZendFW2($zendClient), $oldLogger);
$surveys = \TheKof\SurveyMonkey::surveys()->get();
```

```php
// v2
$surveyMonkey = \TheKof\SurveyMonkey::create($accessToken, $logger);
$surveys = $surveyMonkey->surveys()->get();
```

`$logger` is a PSR-3 logger, see [Your logger](#your-logger). You can leave it out.

### One instance for the whole app

Version 1 was static, version 2 is an object. If you have a service container, register it there. If not, a small class does it:

```php
// v2
final class MySurveyMonkey
{
    private static ?\TheKof\SurveyMonkey $client = null;

    public static function client(): \TheKof\SurveyMonkey
    {
        return self::$client ??= \TheKof\SurveyMonkey::create((string) getenv('SURVEYMONKEY_TOKEN'));
    }
}

$title = MySurveyMonkey::client()->survey(123)->get()->title;
```

Share the instance: `$requestCount` and `$rateLimit` belong to it.

## The usual flows

### A sorted list, and the next page from the browser

```php
// v1
$list = \TheKof\SurveyMonkey::surveys()->get(1, 50, new \TheKof\Client_QueryParts_SortBy('title', 'asc'));
$total = count($list);
$link = $list->next_link();
$more = \TheKof\SurveyMonkey::surveys()->set_href($link . '&title=' . $term)->get();
```

```php
// v2
$page = $surveyMonkey->surveys()->sortBy('title')->get(1, 50);
$total = $page->total;
$link = $page->nextLink;
if ($link !== null) {
    $more = $surveyMonkey->surveys()->fromLink($link)->filter('title', $term)->get();
}
```

- `fromLink()` uses only the query of the link, so links with the old `.net` host still work.
- A link with a space that is not encoded throws an `InvalidArgumentException`. Do not glue a filter to a link, use `filter()` after `fromLink()`.
- It accepts only a link to the same list. `set_href()` sent the token to any address.

### One survey and its preview

```php
// v1
$survey = \TheKof\SurveyMonkey::surveys(123)->get_one();
$title = $survey->title();
$preview = \TheKof\SurveyMonkey::surveys(123)->details()->get_one()->preview();
```

```php
// v2
$survey = $surveyMonkey->survey(123)->get();
$title = $survey->title;
$preview = $survey->previewUrl;
```

### Find a collector by name, or create it

```php
// v1
$collector = \TheKof\SurveyMonkey::surveys(123)->collectors()->query_freeform('name=' . $name)->get_one();
if (!$collector) {
    $raw = new \stdClass;
    $raw->type = \TheKof\Model_Collector::TYPE__WEBLINK;
    $raw->name = $name;
    $raw->redirect_url = 'https://example.com/thanks';
    $raw->redirect_type = \TheKof\Model_Collector::REDIRECT_TYPE__URL;
    $raw->allow_multiple_responses = true;
    $collector = \TheKof\SurveyMonkey::surveys(123)->collectors()->post(new \TheKof\Model_Collector($raw));
}
$url = $collector->url();
```

```php
// v2
use TheKof\Model\NewCollector;
use TheKof\Model\RedirectType;

$collectors = $surveyMonkey->survey(123)->collectors();
$collector = $collectors->filter('name', $name)->first() ?? $collectors->create(new NewCollector(
    name: $name,
    redirectUrl: 'https://example.com/thanks',
    redirectType: RedirectType::Url,
    allowMultipleResponses: true,
));
$url = $collector->load()->url;
```

Without `load()` the URL of a collector from a list is `null`.

### Add a custom variable

```php
// v1
$survey = \TheKof\SurveyMonkey::surveys(123)->get_one();
$raw = new \stdClass;
$raw->custom_variables = $survey->custom_variables();
$raw->custom_variables->campaign = 'spring';
$survey->patch($raw);
```

```php
// v2
$survey = $surveyMonkey->survey(123)->get();
$survey = $survey->update(['custom_variables' => ['campaign' => 'spring'] + ($survey->customVariables ?? [])]);
```

`customVariables` is an array now: `isset($vars->campaign)` becomes `isset($vars['campaign'])`.

### Responses with their questions

```php
// v1
$survey = \TheKof\SurveyMonkey::surveys(123)->get_one();
foreach ($survey->responses()->get(1, 100) as $response) {
    $raw = $response->combine_responses_with_question($survey)->get_raw_data();
    foreach ($raw->pages as $page) {
        foreach ($page->questions as $question) {
            echo $question->question_full->headings[0]->heading;
            print_r($question->answers);
        }
    }
}
```

```php
// v2
$survey = $surveyMonkey->survey(123)->details();
foreach ($survey->responses()->each(100) as $response) {
    foreach ($response->withQuestions($survey) as $answered) {
        echo $answered->question?->heading, ': ', implode(', ', $answered->texts()), "\n";
    }
}
```

`each()` reads all pages. For one page use `get(1, 100)`.

### Errors

```php
// v1
$missing = false;
try {
    $survey = \TheKof\SurveyMonkey::surveys(123)->get_one();
} catch (\RuntimeException $e) {
    $missing = $e->getCode() === 404;
}
```

```php
// v2
$missing = false;
try {
    $survey = $surveyMonkey->survey(123)->get();
} catch (\TheKof\Exception\NotFoundException) {
    $missing = true;
}
```

The old `catch` still works: an API error is a `\RuntimeException` with the HTTP status as its code. No answer at all is a `ConnectionException`, also a `\RuntimeException`, with the code 0. In version 1 the exception of your HTTP client came through instead.

## Every name

### `SurveyMonkey`

| v1 | v2 |
|---|---|
| `SurveyMonkey::init($config, $http, $logger)` | `SurveyMonkey::create($token, $logger)`, or `new SurveyMonkey(new Config($token), $http, $requests, $streams, $logger)` |
| `$config['access_token']` | The first argument of `create()` or `Config` |
| `SurveyMonkey::megatherion_init()` | Removed, same as above |
| `SurveyMonkey::surveys()` | `$surveyMonkey->surveys()` |
| `SurveyMonkey::surveys($id)` | `$surveyMonkey->survey($id)` |
| `SurveyMonkey::collectors($id)` | `$surveyMonkey->collector($id)` |
| `SurveyMonkey::$requests_counter` | `$surveyMonkey->requestCount`. Read only, per instance, and it counts the retries |
| `SurveyMonkey::$L` | Removed. Keep your logger yourself |
| `SurveyMonkey::$HttpClientWrapper` | Removed. Pass a PSR-18 client to the constructor |
| `SurveyMonkey::SURVEY_MONKEY_SERVICE_URL` | `DataCenter::UnitedStates->value`. Change it with `new Config($token, $server)` |

### `Client_Surveys`, `Client_Collectors`, `Client_Responses`

They are in `TheKof\Endpoint` now. A list and one item have different classes: `SurveysEndpoint` and `SurveyEndpoint`, `CollectorsEndpoint` and `CollectorEndpoint`, `ResponsesEndpoint` and `ResponseEndpoint`. `Client_a` became `ListEndpoint` and `ItemEndpoint`.

| v1 | v2 |
|---|---|
| `get($page, $per_page)` of a list | `get($page, $perPage)`, returns a `Page` |
| `get($page, $per_page, $query_part)` | `sortBy()` or `filter()`, then `get()` |
| `get_one()` of a list | `first()`, `null` if the list is empty. It asks for one item only |
| `get()`, `get_one()` with an id | `get()`. A missing item throws a `NotFoundException`, it is never `null` |
| `get_dry()` | `request()` with the same arguments as `get()` |
| `details()->get()`, `details()->get_one()` | `survey($id)->details()` |
| `details()->get_dry()` | `survey($id)->detailsRequest()` |
| `post($model)`, `create($model)` | `survey($id)->collectors()->create(new NewCollector(...))`, `surveys()->create($title, $fields)` |
| `post_dry($model)` | `createRequest()` with the same arguments as `create()` |
| `patch($model, $sub_structure)` | `update($changes)`, an array instead of a `stdClass` |
| `patch_dry($sub_structure)` | `updateRequest($changes)` |
| `update($model)` | `update($changes)`. In version 1 it always failed |
| `query($query_part)` | `sortBy()` or `filter()` |
| `query_freeform('title=x')` | `filter('title', 'x')`, one call for each parameter |
| `set_id($id)` | `survey($id)`, `collector($id)`, `response($id)` |
| `set_href($href)` | `fromLink($link)` on the same list. For the `href` of one item use its id |
| `surveys($id)->collectors()` | `survey($id)->collectors()` |
| `surveys($id)->collectors($collector_id)` | `collector($collector_id)` |
| `surveys($id)->responses()` | `survey($id)->responses()`. New: `collector($id)->responses()` |
| `surveys($id)->responses($response_id)` | `survey($id)->response($response_id)`. In version 1 the URL was wrong |
| Your own class that extends `Client_a` or `Model_a` (`add_url_part()`, `translate_to_model()`, `get_client()`, `set_if_fully_loaded()`) | Not possible, the classes are final. Open an issue for what is missing |
| `\LogicException` for a missing survey id | Cannot happen, `surveys()` has no `collectors()` or `responses()` |

A client of version 1 changed with every call. An endpoint never changes, so you can keep it and use it again. For the same reason, use what `filter()`, `sortBy()` and `fromLink()` return.

### `Client_QueryParts_SortBy` and `Client_QueryParts_i`

| v1 | v2 |
|---|---|
| `new Client_QueryParts_SortBy('title', 'asc')` | `sortBy('title')` |
| `new Client_QueryParts_SortBy('title', 'DESC')` | `sortBy('title', SortOrder::Descending)` |
| `QUERY_SORT_ORDER__ASC`, `QUERY_SORT_ORDER__DESC` | `SortOrder::Ascending`, `SortOrder::Descending` |
| A direction in a string, any case | `SortOrder::from(strtoupper($direction))` |
| Your own `Client_QueryParts_i` | `filter()`, one call for each parameter |

### `Util_Collection` is `Page`

| v1 | v2 |
|---|---|
| `foreach ($list as $item)` | The same |
| `count($list)`, `$list->count()` | `$page->total`. `count($page)` is the items on this page |
| `current()` | `first()` |
| `next()`, `key()`, `valid()`, `rewind()` | Use `foreach` or `$page->items`. `next()` is the next page now |
| `next_link()` | `$page->nextLink` |
| `page()` | `$page->number` |
| `page_size()` | `$page->perPage` |
| No way to go back | `$page->previousLink`, `$page->previous()` |

### `Model_a`, all models

| v1 | v2 |
|---|---|
| `new Model_Collector($raw)` | `new NewCollector(...)`. The other models come only from SurveyMonkey |
| `id()` | `$model->id` |
| `get_raw_data()` | `$model->raw`, the same `stdClass`. Do not write to it, the properties do not follow |
| `fully_load()` | `load()` of a survey and a collector. A response is always complete |
| `patch($sub_structure)` | `update($changes)` of a survey and a collector |
| `change_state($raw)` | Removed, models do not change |

Surveys, collectors and pages hold the HTTP client, so they cannot be serialized. In a cache or a session keep the values you need, or `$model->raw`.

### `Model_Survey` is `Model\Survey`

| v1 | v2 |
|---|---|
| `title()` | `$survey->title` |
| `preview()` | `$survey->previewUrl`, after `get()`, `load()` or `details()` |
| `custom_variables()` | `$survey->customVariables`, an array. `null` if not loaded |
| `custom_variables($new)` | `update(['custom_variables' => $new])` |
| `pages()` | `$survey->details()->pages`, a list of `SurveyPage`. The old objects: `$survey->details()->raw->pages` |
| `all_questions()` | `$survey->details()->questions()`, `Question` objects by id. The old object: `$question->raw` |
| `cached_questions()` | The same `questions()`. Keep the survey from `details()`, there is no hidden cache |
| `details()` | `details()`. Use what it returns |
| `collectors()`, `responses()` | The same |
| `collectors($id)` | `$surveyMonkey->collector($id)` |
| `responses($id)` | `$surveyMonkey->survey($survey->id)->response($id)` |

### `Model_Collector` is `Model\Collector`

| v1 | v2 |
|---|---|
| `url()`, sent a request if needed | `$collector->load()->url`. `null` if it is not a web link |
| `name()`, `title()` | `$collector->name` |
| `REDIRECT_TYPE__URL`, `REDIRECT_TYPE__CLOSE`, `REDIRECT_TYPE__LOOP` | `RedirectType::Url`, `RedirectType::Close`, `RedirectType::Loop` |
| `TYPE__WEBLINK`, `TYPE__EMAIL` | `CollectorType::WebLink`, `CollectorType::Email` |

### `Model_Response` is `Model\Response`

| v1 | v2 |
|---|---|
| `combine_responses_with_question($survey)` | `withQuestions($survey)`, the survey must have its details |
| `question_full` in the raw data | `$answered->question`, `null` if the question is not in the survey any more |

### `Util_DryRequest` is `Http\ApiRequest`

| v1 | v2 |
|---|---|
| `url()` | `$request->url` |
| `method()` | `$request->method->value` |
| `body()` | `$request->body`, an array, or `$request->json()` |
| `headers()` | Removed. The token is added only when the request is sent |
| `(string) $request`, JSON with the token | `GET https://...`, without the token |
| `url($url)`, `url_add()`, `set_url_param()`, `add_url_query_parts()` | `filter()`, `sortBy()` and `get()` of a list |

### `ThirdPartyWrappers_*` and `Util_RawResponse`

| v1 | v2 |
|---|---|
| `ThirdPartyWrappers_HTTPClient_ZendFW2` | Guzzle, or any PSR-18 client |
| `ThirdPartyWrappers_HTTPClient_a`, `execute_dry_request()`, `execute_dry_request_internal()` | `Psr\Http\Client\ClientInterface`, `sendRequest()` |
| `METHOD_GET`, `METHOD_POST`, `METHOD_PATCH` | `Method::Get`, `Method::Post`, `Method::Patch` in `TheKof\Http` |
| `METHOD_PUT`, `METHOD_DELETE`, `METHOD_OPTIONS`, `METHOD_HEAD` | Removed, nothing used them |
| `Util_RawResponse` with `http_code`, `http_code_message`, `headers`, `body` | `Psr\Http\Message\ResponseInterface` |
| `ThirdPartyWrappers_Logger_a` | `Psr\Log\LoggerInterface` |
| `ThirdPartyWrappers_Logger_EchoNative` | Removed. Without a logger nothing is logged |

## Your HTTP client

If you wrote a `ThirdPartyWrappers_HTTPClient_a` only for a proxy or a timeout, use the options of Guzzle, see the [README](README.md#your-own-http-client). To keep your own client, here `MyHttpClient`, wrap it in PSR-18:

```php
// v2
use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class MyPsrClient implements ClientInterface
{
    public function __construct(private readonly MyHttpClient $client) {}

    #[\Override]
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $answer = $this->client->send(
            $request->getMethod(),
            (string) $request->getUri(),
            $request->getHeaders(),
            (string) $request->getBody(),
        );

        return new Response($answer->code, $answer->headers, $answer->body);
    }
}
```

- The body goes in and out as a string. In version 1 it went in as an object and came out as decoded JSON.
- Do not throw for a 4xx or a 5xx. If there was no answer, throw a `\RuntimeException` or a `Psr\Http\Client\ClientExceptionInterface`.

## Your logger

A `ThirdPartyWrappers_Logger_a` had the methods `debug()`, `info()`, `warning()`, `error()` and `fatal()`. This adapter puts such a logger, here `MyLogger`, behind PSR-3:

```php
// v2
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;

final class MyPsrLogger extends AbstractLogger
{
    public function __construct(private readonly MyLogger $logger) {}

    #[\Override]
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $values = [];
        foreach ($context as $name => $value) {
            if (is_scalar($value)) {
                $values["{{$name}}"] = (string) $value;
            }
        }
        $text = strtr((string) $message, $values);

        match ($level) {
            LogLevel::DEBUG => $this->logger->debug($text),
            LogLevel::INFO, LogLevel::NOTICE => $this->logger->info($text),
            LogLevel::WARNING => $this->logger->warning($text),
            LogLevel::ERROR => $this->logger->error($text),
            default => $this->logger->fatal($text),
        };
    }
}
```

## Files

- `bundle/thekofclient.php` is gone. Install with Composer.
- The classes are PSR-4: `TheKof\Model_Survey` is now `TheKof\Model\Survey`. An autoloader of your own that turns `_` into `/` is not needed any more.
- `examples/` is gone, see [demo](demo) and the [README](README.md).
