<?php

declare(strict_types=1);

namespace TheKof\Demo;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use TheKof\Exception\ApiException;
use TheKof\Exception\InvalidArgumentException;
use TheKof\Exception\TheKofException;
use TheKof\Model\Collector;
use TheKof\Model\NewCollector;
use TheKof\Model\Survey;
use TheKof\Page;
use TheKof\SortOrder;
use TheKof\SurveyMonkey;

/**
 * Two pages: the surveys, and one survey. Everything that comes from a visitor or from SurveyMonkey goes through e().
 */
final readonly class WebApp
{
    private const array HEADERS = [
        'Content-Type' => 'text/html; charset=utf-8',
        'Content-Security-Policy' => "default-src 'none'; style-src 'self'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'",
        'Referrer-Policy' => 'no-referrer',
        'X-Content-Type-Options' => 'nosniff',
        'Cache-Control' => 'no-store',
    ];

    private const array SORTS = [
        'date_modified' => 'Last change',
        'num_responses' => 'Most responses',
        'title' => 'Title',
    ];

    private const int NAME_LENGTH = 80;

    private SurveyMonkey $surveyMonkey;

    /**
     * @param string|null $token against forged forms. Null: the demo is read only
     */
    public function __construct(private App $app, private MemoryLog $log, private ?string $token = null)
    {
        $this->surveyMonkey = $app->surveyMonkey;
    }

    public static function setupError(\Throwable $e): ResponseInterface
    {
        return self::html(500, 'Check your settings', '<main><h1>Check your settings</h1><p class="notice" role="alert">' . self::e($e->getMessage()) . '</p><p>The demo reads SURVEYMONKEY_TOKEN and SURVEYMONKEY_SERVER. Without a token it uses sample data.</p></main>');
    }

    /**
     * @param array<array-key, mixed> $get
     * @param array<array-key, mixed> $post
     */
    public function handle(string $method, array $get, array $post): ResponseInterface
    {
        $id = filter_var($get['survey'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        try {
            return match (true) {
                $method === 'POST' => $id === false ? $this->problem(400, 'Choose a survey first') : $this->createCollector($id, $post),
                !in_array($method, ['GET', 'HEAD'], true) => $this->problem(405, 'This page can only be read')->withHeader('Allow', 'GET, HEAD, POST'),
                $id !== false => $this->survey($id),
                isset($get['survey']) => $this->problem(400, 'This is not the id of a survey'),
                default => $this->surveys($get),
            };
        } catch (InvalidArgumentException $e) {
            return $this->problem(400, 'This link does not work', $e->getMessage());
        } catch (ApiException $e) {
            return $this->problem($e->status, $e->status === 404 ? 'This survey does not exist' : 'SurveyMonkey refused the request', $e->getMessage());
        } catch (TheKofException $e) {
            return $this->problem(502, 'SurveyMonkey did not answer', $e->getMessage());
        }
    }

    /**
     * @param array<array-key, mixed> $get
     */
    private function surveys(array $get): ResponseInterface
    {
        $list = $this->surveyMonkey->surveys();
        $link = self::text($get, 'link');
        if ($link === '') {
            $search = trim(self::text($get, 'title'));
            $sort = self::text($get, 'sort');
            $sort = isset(self::SORTS[$sort]) ? $sort : 'date_modified';
            $list = $list->sortBy($sort, $sort === 'title' ? SortOrder::Ascending : SortOrder::Descending);
            $list = $search === '' ? $list : $list->filter('title', $search);
            $perPage = 8;
        } else {
            // The link of another page of this list has the search and the order in it.
            $list = $list->fromLink($link);
            $query = $list->request()->query;
            $search = self::text($query, 'title');
            $sort = self::text($query, 'sort_by');
            $perPage = null;
        }
        $page = $list->filter('include', ['response_count', 'question_count', 'date_modified'])->get(perPage: $perPage);

        $options = '';
        foreach (self::SORTS as $value => $label) {
            $options .= '<option value="' . $value . '"' . ($value === $sort ? ' selected' : '') . ">{$label}</option>";
        }
        $rows = '';
        foreach ($page as $survey) {
            $rows .= $this->surveyRow($survey);
        }
        $list = $rows === '' ? '<p class="empty">No survey has this in its title. <a href="/">Show all surveys</a></p>' : <<<HTML
            <table class="surveys">
            <thead><tr><th scope="col">Survey</th><th scope="col" class="number">Questions</th><th scope="col" class="number">Responses</th><th scope="col">Last change</th></tr></thead>
            <tbody>{$rows}</tbody>
            </table>
            HTML;

        return $this->page(200, 'Surveys', <<<HTML
            <h1>Surveys</h1>
            <form class="search" action="/" method="get" role="search">
            <label>Title <input type="search" name="title" value="{$this->escaped($search)}" placeholder="Part of the title"></label>
            <label>Order by <select name="sort">{$options}</select></label>
            <button>Show</button>
            </form>
            {$list}
            {$this->paging($page)}
            HTML);
    }

    private function surveyRow(Survey $survey): string
    {
        $title = self::e($survey->title === '' ? 'Untitled' : $survey->title);
        $nickname = $survey->nickname === '' ? '' : '<small>' . self::e($survey->nickname) . '</small>';

        return <<<HTML
            <tr>
            <th scope="row"><a href="/?survey={$survey->id}">{$title}</a>{$nickname}</th>
            <td class="number">{$this->number($survey->questionCount)}</td>
            <td class="number">{$this->number($survey->responseCount)}</td>
            <td>{$this->date($survey->modifiedAt)}</td>
            </tr>
            HTML;
    }

    /**
     * @param Page<Survey> $page
     */
    private function paging(Page $page): string
    {
        if ($page->items === []) {
            return '';
        }
        $from = ($page->number - 1) * $page->perPage + 1;
        $to = $from + count($page) - 1;
        $links = '';
        foreach (['Previous' => $page->previousLink, 'Next' => $page->nextLink] as $label => $link) {
            $links .= $link === null
                ? "<span class=\"button\" aria-disabled=\"true\">{$label}</span>"
                : '<a class="button" href="/?' . self::e(http_build_query(['link' => $link])) . "\">{$label}</a>";
        }

        return "<nav class=\"paging\" aria-label=\"Pages\"><p>{$from} to {$to} of {$page->total} surveys</p>{$links}</nav>";
    }

    private function survey(int $id, string $problem = ''): ResponseInterface
    {
        $survey = $this->surveyMonkey->survey($id)->details();
        $responses = $survey->responses()->sortBy('date_modified', SortOrder::Descending)->get(perPage: 100);
        $collectors = $survey->collectors()->filter('include', ['type', 'status', 'response_count', 'url'])->get(perPage: 20);
        $results = QuestionResult::of($survey, $responses);

        $number = 0;
        $questions = '';
        foreach ($survey->pages ?? [] as $surveyPage) {
            $questions .= $surveyPage->title === '' ? '' : '<h2>' . self::e(App::plainText($surveyPage->title)) . '</h2>';
            foreach ($surveyPage->questions as $question) {
                $result = $results[$question->id] ?? null;
                if ($question->family === 'presentation' || $result === null) {
                    $questions .= '<p class="introduction">' . self::e(App::plainText($question->heading ?? '')) . '</p>';
                } else {
                    $questions .= $this->question(++$number, $result);
                }
            }
        }

        $title = self::e($survey->title);
        $total = $responses->total;
        $basis = match (true) {
            $total === 0 => 'Nobody answered yet.',
            count($responses) < $total => 'The results are from the latest ' . count($responses) . " of {$total} responses.",
            default => "The results are from all {$total} responses.",
        };
        $rows = implode('', array_map($this->collectorRow(...), $collectors->items));

        return $this->page($problem === '' ? 200 : 422, $survey->title, <<<HTML
            <p class="back"><a href="/">All surveys</a></p>
            <h1>{$title}</h1>
            <p class="basis">{$basis} Last change on {$this->date($survey->modifiedAt)}.</p>
            {$questions}
            <h2 id="collectors">Collectors</h2>
            <table>
            <thead><tr><th scope="col">Name</th><th scope="col">Type</th><th scope="col">Status</th><th scope="col" class="number">Responses</th></tr></thead>
            <tbody>{$rows}</tbody>
            </table>
            {$this->collectorForm($id, $problem)}
            HTML);
    }

    private function question(int $number, QuestionResult $result): string
    {
        $heading = self::e(App::plainText($result->question->heading ?? 'A question with an image'));
        $body = match (count($result->groups)) {
            0 => '',
            1 => $this->bars($result->groups[0]),
            default => $this->matrix($result->groups),
        };
        $people = $result->answered === 1 ? '1 answer' : "{$result->answered} answers";
        $note = $result->question->family === 'multiple_choice' ? "{$people}, more than one choice possible" : $people;

        return <<<HTML
            <section class="question">
            <h3><span class="ordinal">{$number}</span> {$heading}</h3>
            <p class="note">{$note}</p>
            {$body}
            {$this->texts($result->texts)}
            </section>
            HTML;
    }

    private function bars(ResultGroup $group): string
    {
        $items = '';
        foreach ($group->choices as $choice) {
            $percent = $group->percent($choice['count']);
            $label = self::e($choice['label']);
            // An SVG, because the Content-Security-Policy does not allow style attributes.
            $items .= <<<HTML
                <li><span class="label">{$label}</span>
                <svg class="bar" aria-hidden="true"><rect class="track" width="100%" height="100%"/><rect class="fill" width="{$percent}%" height="100%"/></svg>
                <span class="value"><b>{$percent}%</b> <span class="count">{$choice['count']}</span></span></li>
                HTML;
        }

        return "<ul class=\"bars\">{$items}</ul>";
    }

    /**
     * @param list<ResultGroup> $groups
     */
    private function matrix(array $groups): string
    {
        $head = implode('', array_map(static fn(array $choice): string => '<th scope="col">' . self::e($choice['label']) . '</th>', $groups[0]->choices ?? []));
        $rows = '';
        foreach ($groups as $group) {
            $cells = '';
            foreach ($group->choices as $choice) {
                $percent = $group->percent($choice['count']);
                $shade = min(5, intdiv($percent + 9, 10));
                $cells .= "<td class=\"shade-{$shade}\">{$percent}%</td>";
            }
            $rows .= '<tr><th scope="row">' . self::e($group->label) . "</th>{$cells}</tr>";
        }

        return "<div class=\"scroll\"><table class=\"matrix\"><thead><tr><td></td>{$head}</tr></thead><tbody>{$rows}</tbody></table></div>";
    }

    /**
     * @param list<string> $texts
     */
    private function texts(array $texts): string
    {
        $counts = array_count_values($texts);
        arsort($counts);
        $items = [];
        foreach ($counts as $text => $count) {
            $items[] = '<li>' . self::e("{$text}") . ($count > 1 ? " <span class=\"count\">{$count} times</span>" : '') . '</li>';
        }
        if ($items === []) {
            return '';
        }
        $first = '<ul class="texts">' . implode('', array_slice($items, 0, 4)) . '</ul>';
        $rest = array_slice($items, 4);

        return $rest === [] ? $first : $first . '<details><summary>Show ' . count($rest) . ' more</summary><ul class="texts">' . implode('', $rest) . '</ul></details>';
    }

    private function collectorRow(Collector $collector): string
    {
        $name = self::e($collector->name);
        $url = $collector->url ?? '';
        if (str_starts_with($url, 'https://')) {
            $name = '<a href="' . self::e($url) . "\" rel=\"noopener noreferrer\">{$name}</a>";
        }
        $type = self::e(ucfirst(strtolower(preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', $collector->type->name ?? 'Unknown') ?? '')));
        $status = self::e(ucfirst($collector->status->value ?? 'unknown'));

        return "<tr><th scope=\"row\">{$name}</th><td>{$type}</td><td>{$status}</td><td class=\"number\">{$this->number($collector->responseCount)}</td></tr>";
    }

    private function collectorForm(int $surveyId, string $problem): string
    {
        if ($this->token === null) {
            return '<p class="note">With your own account this page is read only.</p>';
        }
        $alert = $problem === '' ? '' : '<p class="notice" role="alert">' . self::e($problem) . '</p>';
        $length = self::NAME_LENGTH;

        return <<<HTML
            {$alert}
            <form class="create" action="/?survey={$surveyId}" method="post">
            <input type="hidden" name="token" value="{$this->escaped($this->token)}">
            <label>Name of a new web link <input name="name" required maxlength="{$length}" autocomplete="off"></label>
            <button>Create collector</button>
            </form>
            HTML;
    }

    /**
     * @param array<array-key, mixed> $post
     */
    private function createCollector(int $surveyId, array $post): ResponseInterface
    {
        if ($this->token === null) {
            return $this->problem(403, 'With your own account this demo is read only');
        }
        if (!hash_equals($this->token, self::text($post, 'token'))) {
            return $this->problem(403, 'The form is too old', 'Go back to the survey, load it again and create the collector there.');
        }
        $name = App::oneLine(self::text($post, 'name'));
        if ($name === '' || mb_strlen($name) > self::NAME_LENGTH) {
            return $this->survey($surveyId, 'Give the collector a name of up to ' . self::NAME_LENGTH . ' characters.');
        }
        $this->surveyMonkey->survey($surveyId)->collectors()->create(new NewCollector($name));

        // A reload of the next page must not create it again.
        return new Response(303, ['Location' => "/?survey={$surveyId}#collectors"] + self::HEADERS);
    }

    private function problem(int $status, string $title, string $details = ''): ResponseInterface
    {
        $details = $details === '' ? '' : '<p class="notice" role="alert">' . self::e($details) . '</p>';

        return $this->page($status, $title, '<h1>' . self::e($title) . "</h1>{$details}<p><a href=\"/\">Show all surveys</a></p>");
    }

    private function page(int $status, string $title, string $main): ResponseInterface
    {
        $mode = $this->app->isLive ? 'Your account, read only' : 'Sample data, works offline';

        return self::html($status, $title, <<<HTML
            <header><a href="/" class="brand"><img src="/icon.svg" alt="" width="28" height="28">TheKofClient demo</a><p class="mode">{$mode}</p></header>
            <div class="columns">
            <main>{$main}</main>
            <aside aria-label="Requests and quota">{$this->quota()}{$this->requests()}</aside>
            </div>
            HTML);
    }

    private function quota(): string
    {
        $limit = $this->surveyMonkey->rateLimit;
        $meters = '';
        foreach ([
            'Today' => [$limit?->dayRemaining, $limit?->dayLimit],
            'This minute' => [$limit?->minuteRemaining, $limit?->minuteLimit],
        ] as $label => [$remaining, $max]) {
            if ($remaining !== null && $max !== null && $max > 0) {
                $percent = min(100, intdiv(100 * $remaining, $max));
                $meters .= <<<HTML
                    <dt>{$label}</dt><dd>{$this->number($remaining)} of {$this->number($max)} left
                    <svg class="bar" aria-hidden="true"><rect class="track" width="100%" height="100%"/><rect class="fill" width="{$percent}%" height="100%"/></svg></dd>
                    HTML;
            }
        }

        return '<h2>Quota</h2>' . ($meters === '' ? '<p class="note">Not known yet.</p>' : "<dl>{$meters}</dl>");
    }

    private function requests(): string
    {
        $items = implode('', array_map(static fn(string $entry): string => '<li>' . self::e($entry) . '</li>', $this->log->entries));
        $count = $this->surveyMonkey->requestCount;
        $title = $count === 1 ? '1 request for this page' : "{$count} requests for this page";

        return "<h2>{$title}</h2>" . ($items === '' ? '' : "<ol class=\"log\">{$items}</ol>");
    }

    private function number(?int $number): string
    {
        return $number === null ? '?' : number_format($number);
    }

    private function date(?\DateTimeImmutable $date): string
    {
        return $date === null ? '?' : "<time datetime=\"{$date->format('c')}\">{$date->format('j M Y')}</time>";
    }

    private static function html(int $status, string $title, string $body): ResponseInterface
    {
        $title = self::e($title);

        return new Response($status, self::HEADERS, <<<HTML
            <!doctype html>
            <html lang="en">
            <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <meta name="color-scheme" content="light dark">
            <title>{$title} - TheKofClient demo</title>
            <link rel="icon" href="/icon.svg">
            <link rel="stylesheet" href="/style.css">
            </head>
            <body>{$body}</body>
            </html>
            HTML);
    }

    /**
     * @param array<array-key, mixed> $values
     */
    private static function text(array $values, string $name): string
    {
        $value = $values[$name] ?? null;

        return is_string($value) ? $value : '';
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    /** e() for a heredoc, which cannot call a static method. */
    private function escaped(string $text): string
    {
        return self::e($text);
    }
}
