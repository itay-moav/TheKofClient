# Contributing

Bug reports and pull requests are welcome. For a larger change, open an issue first.

## Setup

You need PHP 8.5.14 or newer, Composer and the [PCOV](https://github.com/krakjoe/pcov) extension, which measures the coverage.

```bash
git clone https://github.com/itay-moav/TheKofClient.git
cd TheKofClient
composer install
composer check
```

`composer check` is what CI runs: code style, PHPStan and the tests with coverage. The parts:

| Command             | What it does                                  |
| ------------------- | --------------------------------------------- |
| `composer cs-fix`   | Fixes the code style                          |
| `composer stan`     | PHPStan at the highest level                  |
| `composer test`     | The tests                                     |
| `composer coverage` | The tests, fails below 100% line coverage     |

## Rules

- Add a test for every change. Tests never call SurveyMonkey.
- Fix what PHPStan reports. No baseline, no ignores.
- Never commit access tokens or real survey data.
- Everything that the library throws implements `TheKofException`.
- If users will notice the change, add it to `CHANGELOG.md`.
