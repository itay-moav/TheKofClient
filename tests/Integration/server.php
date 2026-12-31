<?php

declare(strict_types=1);

/*
 * A fake SurveyMonkey for GuzzleTest, for "php -S". The last part of the path chooses the answer. By default it sends
 * back what it received.
 */

$uri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '';
$path = (string) parse_url($uri, PHP_URL_PATH);

header('Content-Type: application/json');
switch (basename($path)) {
    case '302':
        header('Location: /v3/surveys/1', true, 302);
        break;
    case '404':
        http_response_code(404);
        echo '{"error":{"id":"1020","name":"Resource Not Found","message":"No such survey."}}';
        break;
    case '408':
        sleep(2);
        break;
    case '999':
        header('Content-Length: 1000');
        echo '{"id"';
        break;
    default:
        header('X-Ratelimit-App-Global-Day-Remaining: 321');
        echo json_encode([
            'id' => '1',
            'received' => [
                'method' => $_SERVER['REQUEST_METHOD'] ?? '',
                'uri' => $uri,
                'headers' => array_change_key_case(getallheaders()),
                'body' => file_get_contents('php://input'),
            ],
        ], JSON_THROW_ON_ERROR);
}
