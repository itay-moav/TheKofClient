# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

PHP 8.5 client library for the SurveyMonkey API v3, published on Packagist as `director-moav/the-kof-client`. The repo is public.

## Commands

```bash
composer check          # what CI runs: cs, stan, coverage
composer stan           # PHPStan level max over src, tests, demo, bin
composer cs-fix         # php-cs-fixer, "composer cs" only checks
composer test
composer coverage       # needs pcov, fails below 100% line coverage of src/
composer demo           # demo app in the terminal
composer demo-web       # demo app on http://127.0.0.1:8080

vendor/bin/phpunit tests/Unit/PageTest.php          # one file
vendor/bin/phpunit --filter testName                # one test
```

Tests never call SurveyMonkey. `KofTestCase` gives a `$this->surveyMonkey` that talks to `FakeHttp`: queue answers with `$this->http->json([...])`, look at `$this->http->sent`, `$this->logger` and `$this->slept`. `tests/Integration` uses the real Guzzle against a `php -S` server on this machine.

## Architecture

A call goes through these layers, for example `$surveyMonkey->survey(1)->get()`:

1. `SurveyMonkey` holds one `Http\Transport` and hands it to the endpoints. There is no static state.
2. `Endpoint\*` knows the paths and parameters. It builds an `Http\ApiRequest`, which has no token, so it is safe to show. Every method that sends has a twin that only builds: `get()`/`request()`, `update()`/`updateRequest()`.
3. `Http\Transport::send()` makes the PSR-7 request, adds the token, sends, retries, logs, and returns a `stdClass` or throws a `TheKofException`. It is the only place that touches HTTP.
4. `hydrate()` of the endpoint wraps the `stdClass` in `Json` and makes a `Model\*`. `Json` turns a missing or wrong value into `null`, and only a missing id throws. `$raw` keeps the original.

`ItemEndpoint` is one item by id, `ListEndpoint` a list that returns a `Page`. `Survey` and `Collector` hold their endpoint, for `load()`, `update()` and drilling down. The other models are plain data.

A list from SurveyMonkey has only a few fields of each item. The rest is `null` until `load()` or `details()`. A property or `questions()` never sends a request by itself.

Internal, may change in a minor version: `Transport`, `Json`, and everything marked `@internal`, which includes the constructors of endpoints, models and `Page`.

### To add an endpoint

1. Add the model in `Model/`, extending `Model`, with a constructor that reads from `Json`. Use an enum with `tryFrom()` for a fixed set of values, so a new value becomes `null`.
2. Extend `ItemEndpoint` (`path()`, `hydrate()`) or `ListEndpoint` (`hydrate()`). For a call that writes, add the `...Request()` twin.
3. Make it reachable from `SurveyMonkey` or from the parent endpoint and model.
4. A new HTTP verb goes into `Http\Method`. Then check `Transport::retryDelay()`: only a GET is repeated after a 5xx or without an answer.
5. Update the README ("What is not covered") and `CHANGELOG.md`.

## House rules

- PHPStan: no ignores, no baseline, no inline `@var` to silence it. `#[\Override]` on every override.
- 100% line coverage of `src/`.
- An exception never keeps the HTTP client's exception as its previous one: that one holds the token.
- Never log the query, the body or the token. The query can have the name or the email of a respondent. Error messages have the method and the path only.
- Everything thrown implements `TheKofException`.
- Models, endpoints and `Page` are readonly. Methods that change something return a new object, with `#[\NoDiscard]` on `filter()`, `sortBy()` and `fromLink()`.
- A link from outside never chooses the host. `ApiRequest::withLink()` takes only its query and refuses a link to another path.
- Every sample in the README and in `UPGRADE.md` must run against the current code.

## Release

1. In `CHANGELOG.md` move `[Unreleased]` to `[X.Y.Z] - date` and update the links at the end.
2. Merge to `master`, with CI green.
3. Tag `vX.Y.Z` on `master` and push the tag. `.github/workflows/release.yml` runs the checks and makes the GitHub release from the changelog section. Links in that section must be absolute.
4. Packagist follows the tags. There is no version in `composer.json`.
