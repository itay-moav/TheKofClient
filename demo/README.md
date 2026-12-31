# Demo

A tour in the terminal and a small web app. Both work offline with made-up data, no SurveyMonkey account needed.

```bash
composer install
composer demo        # the tour in the terminal
composer demo-web    # http://127.0.0.1:8080, stop it with Ctrl+C
```

![The list of surveys](screenshots/surveys.png)

![One survey with its results](screenshots/survey.png)

## With your own account

```bash
export SURVEYMONKEY_TOKEN='your access token'
export SURVEYMONKEY_SERVER=eu    # optional: us (default), eu, ca, or a full URL with /v3
composer demo
```

The token needs the scopes to view surveys, collectors, responses and response details. Every page and every tour uses some requests of your daily quota.

The demo only reads your account. The web app cannot write to it at all. The tour writes only if you ask for it and name the survey:

```bash
php demo/run.php --survey=123456789 --write
```

This creates a collector in that survey and adds the custom variable `thekof_demo`. The token needs the scopes to create or modify surveys and collectors for it.

To go back to the sample data: `unset SURVEYMONKEY_TOKEN`.

## Options of the tour

| Option | |
|---|---|
| `--survey=ID` | Use this survey, not the one that changed last |
| `--write` | Only with a token, see above. The sample data is always written, in memory |
| `--log` | Show the log. Without it the log goes to `demo/var` |

## Files

| File | |
|---|---|
| `run.php`, `src/CliTour.php` | The tour: lists, details, readable answers, a dry request, a new collector, an update, an error, the quota |
| `public/index.php`, `src/WebApp.php` | The web app: search, paging with the links of a `Page`, results, collectors |
| `src/App.php` | Chooses between SurveyMonkey and the sample data |
| `src/QuestionResult.php` | Counts the answers per choice |
| `src/FakeSurveyMonkey.php`, `src/Fake/` | SurveyMonkey in memory, as a PSR-18 client. Useful as an example for your own tests |
| `src/ZimLoggerAdapter.php` | PSR-3 to [ZimLogger](https://github.com/itay-moav/ZimLogger) |
