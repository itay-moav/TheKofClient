<?php

declare(strict_types=1);

use TheKof\Demo\App;
use TheKof\Demo\FakeSurveyMonkey;
use TheKof\Demo\MemoryLog;
use TheKof\Demo\WebApp;
use TheKof\Demo\ZimLoggerAdapter;
use TheKof\Exception\TheKofException;
use ZimLogger\Severity;

require __DIR__ . '/../../vendor/autoload.php';

$log = new MemoryLog('demo', Severity::Debug);
$logger = new ZimLoggerAdapter($log);
$method = is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : 'GET';

try {
    if (App::isLive()) {
        // No session and no form token: nothing can be written.
        $response = new WebApp(App::fromEnvironment($logger), $log)->handle($method, $_GET, $_POST);
    } else {
        session_start(['name' => 'thekof_demo', 'cookie_httponly' => true, 'cookie_samesite' => 'Strict', 'use_strict_mode' => true]);
        $_SESSION['fake'] = $fake = ($_SESSION['fake'] ?? null) instanceof FakeSurveyMonkey ? $_SESSION['fake'] : new FakeSurveyMonkey();
        $_SESSION['token'] = $token = is_string($_SESSION['token'] ?? null) ? $_SESSION['token'] : bin2hex(random_bytes(16));
        $response = new WebApp(App::fromEnvironment($logger, $fake), $log, $token)->handle($method, $_GET, $_POST);
    }
} catch (TheKofException $e) {
    // Only a wrong environment variable gets here.
    $response = WebApp::setupError($e);
}

http_response_code($response->getStatusCode());
foreach ($response->getHeaders() as $name => $values) {
    header("{$name}: " . implode(', ', $values));
}
echo $response->getBody();
