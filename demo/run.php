<?php

declare(strict_types=1);

use TheKof\Demo\App;
use TheKof\Demo\CliTour;
use TheKof\Demo\ZimLoggerAdapter;
use TheKof\Exception\TheKofException;
use ZimLogger\MainZim;
use ZimLogger\Severity;

require __DIR__ . '/../vendor/autoload.php';

const USAGE = <<<'TXT'
    Usage: php demo/run.php [--survey=ID] [--write] [--log]

      --survey=ID  use this survey, not the one that changed last
      --write      with a token: also create a collector in the survey, and change its custom variables. Needs --survey
      --log        show the log. Without it the log goes to demo/var

    TXT;

$arguments = is_array($_SERVER['argv'] ?? null) ? array_slice($_SERVER['argv'], 1) : [];
$unknown = array_filter($arguments, static fn(mixed $argument): bool => !is_string($argument) || preg_match('/^--(survey=[1-9]\d{0,17}|write|log|help)$/D', $argument) !== 1);
$options = getopt('', ['survey:', 'write', 'log', 'help']);
$surveyId = isset($options['survey']) && is_string($options['survey']) ? (int) $options['survey'] : null;

if ($unknown !== [] || (App::isLive() && isset($options['write']) && $surveyId === null)) {
    fwrite(STDERR, USAGE);
    exit(2);
}
if (isset($options['help'])) {
    echo USAGE;
    exit(0);
}

$folder = __DIR__ . '/var/';
if (!isset($options['log']) && !is_dir($folder)) {
    mkdir($folder);
}
$zim = MainZim::factory('demo_', isset($options['log']) ? 'StdError' : 'File', Severity::Debug, $folder);

try {
    $app = App::fromEnvironment(new ZimLoggerAdapter($zim));
    $hasColors = stream_isatty(STDOUT) && (string) getenv('NO_COLOR') === '';
    new CliTour($app, $surveyId, canWrite: !$app->isLive || isset($options['write']), hasColors: $hasColors)->run();
} catch (TheKofException $e) {
    fwrite(STDERR, PHP_EOL . $e->getMessage() . PHP_EOL);
    exit(1);
}
