<?php

declare(strict_types=1);

namespace TheKof\Tests\Integration;

use GuzzleHttp\Client;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Runs the demo as a user does: in processes of their own.
 */
#[CoversNothing]
final class DemoTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';
    private const string SURVEY = '/?survey=518204417';

    /** @var list<resource> */
    private array $servers = [];

    private string $folder = '';

    #[\Override]
    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/thekof-demo-' . bin2hex(random_bytes(6));
        mkdir($this->folder);
    }

    #[\Override]
    protected function tearDown(): void
    {
        foreach ($this->servers as $server) {
            proc_terminate($server);
            proc_close($server);
        }
        array_map(unlink(...), glob("{$this->folder}/*") ?: []);
        rmdir($this->folder);
    }

    public function testCliTour(): void
    {
        [$status, $output, $errors] = $this->runCli([]);

        self::assertSame(0, $status, $errors);
        self::assertSame('', $errors);
        self::assertStringContainsString('Offline, with sample data', $output);
        self::assertStringContainsString('Page 1: 5 of 13 surveys.', $output);
        self::assertStringContainsString('How would you rate the conference overall?', $output);
        self::assertStringNotContainsString('<strong>', $output);
        self::assertStringContainsString('Results of the latest 100 of 214 responses', $output);
        self::assertMatchesRegularExpression('/^  Excellent █+░+ +\d+%$/mu', $output);
        self::assertStringContainsString('POST https://api.surveymonkey.com/v3/surveys/518204417/collectors', $output);
        self::assertMatchesRegularExpression('/^Created "Demo .+" with the id 5182044174$/m', $output);
        self::assertStringContainsString('thekof_demo = yes', $output);
        self::assertStringContainsString('NotFoundException: 404 Resource Not Found [1020]', $output);
        self::assertStringContainsString("Requests of this tour: 6\nLeft today: 494 of 500", $output);
    }

    public function testCliLogsThroughZimLogger(): void
    {
        [$status, $output, $errors] = $this->runCli(['--log', '--survey=517644270']);

        self::assertSame(0, $status, $errors);
        self::assertStringContainsString('Questions of "Community garden: what shall we plant?"', $output);
        self::assertMatchesRegularExpression('~^\[4\]\[[\d:]+\] \[\] SurveyMonkey GET /surveys/517644270/details$~m', $errors);
        self::assertMatchesRegularExpression('~^\[2\]\[[\d:]+\] \[\] SurveyMonkey GET /surveys/1 failed: 404 ~m', $errors);
    }

    public function testCliRejectsWhatItDoesNotKnow(): void
    {
        [$status, $output, $errors] = $this->runCli(['--wirte']);

        self::assertSame(2, $status);
        self::assertSame('', $output);
        self::assertStringContainsString('Usage:', $errors);
    }

    public function testCliDoesNotWriteToALiveAccountWithoutASurvey(): void
    {
        [$status, , $errors] = $this->runCli(['--write'], $this->deadServer());

        self::assertSame(2, $status);
        self::assertStringContainsString('Needs --survey', $errors);
    }

    public function testCliExplainsAFailure(): void
    {
        [$status, , $errors] = $this->runCli([], ['SURVEYMONKEY_TOKEN' => 'not-real', 'SURVEYMONKEY_SERVER' => 'http://api.example.com/v3']);

        self::assertSame(1, $status);
        self::assertStringContainsString('must use https', $errors);
        self::assertStringNotContainsString('not-real', $errors);
    }

    public function testWebListSearchAndPaging(): void
    {
        $web = $this->startWeb();

        $first = (string) $web->get('/')->getBody();
        self::assertStringContainsString('1 to 8 of 13 surveys', $first);
        self::assertStringContainsString('499 of 500 left', $first);
        self::assertStringContainsString('Debug: SurveyMonkey GET /surveys', $first);
        self::assertMatchesRegularExpression('/href="([^"]+)">Next</', $first);

        preg_match('/href="([^"]+)">Next</', $first, $next);
        $second = (string) $web->get(html_entity_decode($next[1] ?? ''))->getBody();
        self::assertStringContainsString('9 to 13 of 13 surveys', $second);
        self::assertStringContainsString('Volunteer sign-up', $second);
        self::assertMatchesRegularExpression('/href="[^"]+">Previous</', $second);

        $found = (string) $web->get('/?title=garden&sort=title')->getBody();
        self::assertStringContainsString('1 to 1 of 1 surveys', $found);
        self::assertStringContainsString('<option value="title" selected>', $found);

        self::assertStringContainsString('text/css', $web->get('/style.css')->getHeaderLine('Content-Type'));
    }

    public function testWebSurvey(): void
    {
        $response = $this->startWeb()->get(self::SURVEY);
        $html = (string) $response->getBody();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString("default-src 'none'", $response->getHeaderLine('Content-Security-Policy'));
        self::assertStringContainsString('How would you rate the conference overall?', $html);
        self::assertStringContainsString('latest 100 of 214 responses', $html);
        self::assertMatchesRegularExpression('/<rect class="fill" width="\d+%"/', $html);
        self::assertStringContainsString('<th scope="row">Workshops</th>', $html);
        self::assertStringContainsString('The &lt;form&gt; on the sign-up page', $html);
        self::assertStringContainsString('QR code at the exit', $html);
        self::assertStringContainsString('3 requests for this page', $html);
    }

    public function testWebEscapesWhatAVisitorSends(): void
    {
        $web = $this->startWeb();
        $attack = '"><script>alert(1)</script>';

        $search = (string) $web->get('/', ['query' => ['title' => $attack]])->getBody();
        self::assertStringContainsString('value="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"', $search);

        $html = (string) $web->get(self::SURVEY)->getBody();
        $created = $web->post(self::SURVEY, ['form_params' => ['token' => self::token($html), 'name' => $attack]]);
        self::assertSame(303, $created->getStatusCode());
        self::assertSame(self::SURVEY . '#collectors', $created->getHeaderLine('Location'));

        $after = (string) $web->get(self::SURVEY)->getBody();
        self::assertStringContainsString('&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;</a>', $after);

        $badLink = $web->get('/', ['query' => ['link' => "https://evil.example.com/{$attack}"]]);
        self::assertSame(400, $badLink->getStatusCode());

        foreach ([$search, $after, (string) $badLink->getBody()] as $page) {
            self::assertStringNotContainsString('<script', $page);
        }
    }

    public function testWebRejectsAForgedOrEmptyForm(): void
    {
        $web = $this->startWeb();
        $html = (string) $web->get(self::SURVEY)->getBody();

        self::assertSame(403, $web->post(self::SURVEY, ['form_params' => ['name' => 'Forged']])->getStatusCode());
        self::assertSame(403, $web->post(self::SURVEY, ['form_params' => ['name' => 'Forged', 'token' => 'wrong']])->getStatusCode());

        $empty = $web->post(self::SURVEY, ['form_params' => ['name' => ' ', 'token' => self::token($html)]]);
        self::assertSame(422, $empty->getStatusCode());
        self::assertStringContainsString('Give the collector a name', (string) $empty->getBody());

        // The same as the form, but as a link.
        $web->get(self::SURVEY . '&name=Forged&token=' . self::token($html));
        self::assertStringNotContainsString('Forged', (string) $web->get(self::SURVEY)->getBody());
    }

    public function testWebErrors(): void
    {
        $web = $this->startWeb();

        $missing = $web->get('/?survey=1');
        self::assertSame(404, $missing->getStatusCode());
        self::assertStringContainsString('This survey does not exist', (string) $missing->getBody());
        self::assertSame(400, $web->get('/?survey=abc')->getStatusCode());
        self::assertSame(405, $web->delete('/')->getStatusCode());
    }

    public function testWebIsReadOnlyWithAToken(): void
    {
        $web = $this->startWeb($this->deadServer());

        $write = $web->post(self::SURVEY, ['form_params' => ['name' => 'x', 'token' => '']]);
        self::assertSame(403, $write->getStatusCode());
        self::assertStringContainsString('read only', (string) $write->getBody());
        self::assertSame('', $write->getHeaderLine('Set-Cookie'));
    }

    private static function token(string $html): string
    {
        self::assertSame(1, preg_match('/name="token" value="([0-9a-f]{32})"/', $html, $match));

        return $match[1];
    }

    /**
     * @return array<string, string> live mode, but nothing listens there
     */
    private function deadServer(): array
    {
        return ['SURVEYMONKEY_TOKEN' => 'not-real', 'SURVEYMONKEY_SERVER' => 'http://127.0.0.1:' . self::freePort() . '/v3'];
    }

    /**
     * @param array<string, string> $env
     *
     * @return array<string, string>
     */
    private static function environment(array $env): array
    {
        // Never use a token of the person who runs the tests.
        return $env + array_diff_key(getenv(), ['SURVEYMONKEY_TOKEN' => '', 'SURVEYMONKEY_SERVER' => '']);
    }

    /**
     * @param list<string>          $arguments
     * @param array<string, string> $env
     *
     * @return array{int, string, string} the exit code, the output and the errors
     */
    private function runCli(array $arguments, array $env = []): array
    {
        $output = "{$this->folder}/output";
        $errors = "{$this->folder}/errors";
        $process = proc_open(
            [PHP_BINARY, 'demo/run.php', ...$arguments],
            [['file', '/dev/null', 'r'], ['file', $output, 'w'], ['file', $errors, 'w']],
            $pipes,
            self::ROOT,
            self::environment($env),
        );
        self::assertIsResource($process);

        return [proc_close($process), (string) file_get_contents($output), (string) file_get_contents($errors)];
    }

    /**
     * @param array<string, string> $env
     */
    private function startWeb(array $env = []): Client
    {
        $port = self::freePort();
        $process = proc_open(
            [PHP_BINARY, '-d', "session.save_path={$this->folder}", '-S', "127.0.0.1:{$port}", '-t', 'demo/public'],
            [['file', '/dev/null', 'r'], ['file', "{$this->folder}/server", 'a'], ['file', "{$this->folder}/server", 'a']],
            $pipes,
            self::ROOT,
            self::environment($env),
        );
        self::assertIsResource($process);
        $this->servers[] = $process;

        for ($try = 0; $try < 100; $try++) {
            $socket = @fsockopen('127.0.0.1', $port, timeout: 0.1);
            if ($socket !== false) {
                fclose($socket);

                return new Client(['base_uri' => "http://127.0.0.1:{$port}", 'cookies' => true, 'http_errors' => false, 'allow_redirects' => false, 'timeout' => 20]);
            }
            usleep(50_000);
        }
        self::fail('The web demo did not start: ' . file_get_contents("{$this->folder}/server"));
    }

    private static function freePort(): int
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($server);
        $name = (string) stream_socket_get_name($server, false);
        fclose($server);

        return (int) substr((string) strrchr($name, ':'), 1);
    }
}
