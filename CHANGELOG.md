# Changelog

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [2.0.0] - 2026-12-31

A rewrite for PHP 8.5. Almost every name changed, see [UPGRADE.md](https://github.com/itay-moav/TheKofClient/blob/master/UPGRADE.md).

### Added

- Typed, immutable models for surveys, pages, questions, answer options, collectors, responses and answers. `$raw` has everything that SurveyMonkey sent.
- `each()` reads all pages of a list. `Page::next()` and `Page::previous()` load one more page.
- `filter()` for the parameters of a list.
- The responses of one collector.
- `Response::withQuestions()` and `AnsweredQuestion::texts()` for readable answers.
- Exceptions for the common errors. All of them implement `TheKofException`.
- Retries with a delay after a 429, 500, 502, 503, 504 or no answer. A POST or a PATCH is repeated only after a 429.
- `$rateLimit`: what is left of the quota.
- The data centers in Europe and Canada, and any other server through `Config`.
- Any PSR-18 HTTP client and any PSR-3 logger.
- A demo app, a new test suite with 100% line coverage, and PHPStan at level max.

### Changed

- PHP 8.5.14 or later is required.
- `SurveyMonkey` is an object without global state, so several accounts can be used side by side.
- `count()` of a page is the number of items on it. The number of all items is `$total`.
- The default host is `api.surveymonkey.com`, it was `api.surveymonkey.net`.
- Nothing is logged by default. Before, the default logger printed every request.
- PSR-4 autoloading, it was PSR-0.

### Removed

- The bundled single file `bundle/thekofclient.php`.
- The Zend Framework 2 adapter, and the base classes for HTTP clients and loggers.
- `examples/`, replaced by the demo.

### Fixed

- `update()` of a client always failed with an `ArgumentCountError`.
- `cached_questions()` returned the questions of the first survey for every other survey in the same process, so `combine_responses_with_question()` used the wrong questions.
- `post()` and `patch()` ignored HTTP errors, and put the error into the model as if it were its data.
- The URL of a single response was wrong: `/responses/bulk/{id}`.
- Values in a query were not encoded, so a space or an `&` broke the request.
- Calling `collectors()` and then `responses()` on the same client built `/collectors/responses/bulk`, because all calls changed one shared request.
- `get_one()` failed with a `TypeError` on an empty page after the end of a list.
- `url()` of a collector without a URL, and `custom_variables()` of a survey from a list, failed with a `TypeError`.
- An answer that is not JSON ended in a `TypeError`.

### Security

- `set_href()` sent the access token to any address. `fromLink()` uses only the query of a link.
- A dry request had the access token in it, also when it was printed or logged.
- URLs were logged with their query, which can have the name or the email of a respondent.

## 1.0.5 and earlier

See the [tags](https://github.com/itay-moav/TheKofClient/tags).

[Unreleased]: https://github.com/itay-moav/TheKofClient/compare/v2.0.0...HEAD
[2.0.0]: https://github.com/itay-moav/TheKofClient/compare/v1.0.5...v2.0.0
