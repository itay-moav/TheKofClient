<?php

declare(strict_types=1);

namespace TheKof\Demo;

use TheKof\Exception\ApiException;
use TheKof\Exception\NotFoundException;
use TheKof\Exception\TheKofException;
use TheKof\Model\NewCollector;
use TheKof\Model\Survey;
use TheKof\SortOrder;
use TheKof\SurveyMonkey;

/**
 * Shows every part of the library once, in the terminal.
 */
final readonly class CliTour
{
    private const int BAR_WIDTH = 24;

    private SurveyMonkey $surveyMonkey;

    /**
     * @param int|null $surveyId null for the survey that changed last
     */
    public function __construct(private App $app, private ?int $surveyId, private bool $canWrite, private bool $hasColors)
    {
        $this->surveyMonkey = $app->surveyMonkey;
    }

    /**
     * @throws TheKofException
     */
    public function run(): void
    {
        $this->line($this->app->isLive ? 'Talking to SurveyMonkey.' : 'Offline, with sample data. Set SURVEYMONKEY_TOKEN to see your own surveys.');

        $first = $this->surveys();
        $id = $this->surveyId ?? $first?->id;
        if ($id === null) {
            $this->line('This account has no surveys, so the tour ends here.');
        } else {
            $survey = $this->details($id);
            $this->responses($survey);
            $this->dryRequest($survey);
            if ($this->canWrite) {
                $this->createCollector($survey);
                $this->updateVariables($survey);
            }
        }
        $this->notFound();
        $this->quota();
    }

    private function surveys(): ?Survey
    {
        $this->title('Surveys, the last change first');
        $page = $this->surveyMonkey->surveys()
            ->sortBy('date_modified', SortOrder::Descending)
            ->filter('include', ['response_count', 'date_modified'])
            ->get(perPage: 5);
        foreach ($page as $survey) {
            $this->line(sprintf(
                '%-11d %s %5s responses  %s',
                $survey->id,
                mb_str_pad(mb_strimwidth(App::oneLine($survey->title), 0, 42, '...'), 42),
                $survey->responseCount ?? '?',
                $survey->modifiedAt?->format('j M Y') ?? '',
            ));
        }
        $this->line("Page {$page->number}: {$page->count()} of {$page->total} surveys. next() gets more, each() gets all.");

        return $page->first();
    }

    private function details(int $id): Survey
    {
        $survey = $this->surveyMonkey->survey($id)->details();
        $this->title('Questions of "' . App::oneLine($survey->title) . '"');
        foreach ($survey->pages ?? [] as $page) {
            $this->line('Page ' . $page->position . ': ' . App::plainText($page->title));
            foreach ($page->questions as $question) {
                $this->line(sprintf('  %-16s %s', $question->family ?? '', App::plainText($question->heading ?? '(an image)')));
            }
        }

        return $survey;
    }

    private function responses(Survey $survey): void
    {
        $page = $survey->responses()->sortBy('date_modified', SortOrder::Descending)->get(perPage: 100);
        $latest = $page->first();
        if ($latest === null) {
            $this->line('Nobody answered yet.');

            return;
        }

        $this->title("The latest response, {$latest->createdAt?->format('j M Y H:i')} UTC");
        foreach ($latest->withQuestions($survey) as $item) {
            $this->line(App::plainText($item->question->heading ?? '(a deleted question)'));
            foreach ($item->texts() as $text) {
                $this->line('  ' . App::oneLine($text));
            }
        }

        $this->title("Results of the latest {$page->count()} of {$page->total} responses");
        foreach (QuestionResult::of($survey, $page) as $result) {
            // The matrix is easier to read in the web demo.
            if (count($result->groups) === 1) {
                $this->chart($result, $result->groups[0]);
            }
        }
    }

    private function chart(QuestionResult $result, ResultGroup $group): void
    {
        $this->line(App::plainText($result->question->heading ?? '(an image)'));
        $width = max(0, ...array_map(static fn(array $choice): int => mb_strwidth($choice['label']), $group->choices));
        $width = min($width, 30);
        foreach ($group->choices as $choice) {
            $percent = $group->percent($choice['count']);
            $filled = (int) round(self::BAR_WIDTH * $percent / 100);
            $this->line(sprintf(
                '  %s %s%s %3d%%',
                mb_str_pad(mb_strimwidth(App::oneLine($choice['label']), 0, $width, '...'), $width),
                str_repeat('█', $filled),
                str_repeat('░', max(0, self::BAR_WIDTH - $filled)),
                $percent,
            ));
        }
    }

    private function dryRequest(Survey $survey): void
    {
        $this->title('A dry request: built, but not sent');
        $request = $survey->collectors()->createRequest(new NewCollector('Lobby screen', redirectUrl: 'https://www.example.com/thanks'));
        $this->line((string) $request);
        $this->line($request->json());
    }

    private function createCollector(Survey $survey): void
    {
        $this->title('Create a collector');
        $collector = $survey->collectors()->create(new NewCollector('Demo ' . date('j M Y H:i')));
        $this->line("Created \"{$collector->name}\" with the id {$collector->id}");
        $this->line('Link: ' . ($collector->url ?? 'none'));
    }

    private function updateVariables(Survey $survey): void
    {
        $this->title('Update the custom variables');
        $updated = $survey->update(['custom_variables' => ['thekof_demo' => 'yes'] + ($survey->customVariables ?? [])]);
        foreach ($updated->customVariables ?? [] as $name => $value) {
            $this->line(App::oneLine("{$name} = {$value}"));
        }
    }

    private function notFound(): void
    {
        $this->title('An error: ask for a survey that does not exist');
        try {
            $this->surveyMonkey->survey(1)->get();
        } catch (NotFoundException $e) {
            $this->line("NotFoundException: {$e->getMessage()}");
        } catch (ApiException $e) {
            $this->line($e::class . ": {$e->getMessage()}");
        }
    }

    private function quota(): void
    {
        $this->title('Your quota');
        $limit = $this->surveyMonkey->rateLimit;
        $this->line("Requests of this tour: {$this->surveyMonkey->requestCount}");
        $this->line('Left today: ' . ($limit->dayRemaining ?? '?') . ' of ' . ($limit->dayLimit ?? '?'));
        $this->line('Left this minute: ' . ($limit->minuteRemaining ?? '?') . ' of ' . ($limit->minuteLimit ?? '?'));
    }

    private function title(string $text): void
    {
        $this->line('');
        $this->line($this->hasColors ? "\033[1;35m{$text}\033[0m" : $text);
        $this->line(str_repeat('-', mb_strwidth($text)));
    }

    private function line(string $text): void
    {
        echo $text, PHP_EOL;
    }
}
