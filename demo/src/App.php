<?php

declare(strict_types=1);

namespace TheKof\Demo;

use GuzzleHttp\Psr7\HttpFactory;
use Psr\Log\LoggerInterface;
use TheKof\Config;
use TheKof\DataCenter;
use TheKof\Exception\InvalidArgumentException;
use TheKof\SurveyMonkey;

/**
 * What the terminal and the web demo share: the client, and if it talks to SurveyMonkey or to the sample data.
 */
final readonly class App
{
    private function __construct(public SurveyMonkey $surveyMonkey, public bool $isLive) {}

    /**
     * Live if SURVEYMONKEY_TOKEN is set. SURVEYMONKEY_SERVER can be us, eu, ca or a full URL.
     *
     * @throws InvalidArgumentException if one of them cannot work
     */
    public static function fromEnvironment(LoggerInterface $logger, FakeSurveyMonkey $fake = new FakeSurveyMonkey()): self
    {
        if (self::isLive()) {
            $server = (string) getenv('SURVEYMONKEY_SERVER');
            $config = new Config((string) getenv('SURVEYMONKEY_TOKEN'), match (strtolower($server)) {
                '', 'us' => DataCenter::UnitedStates,
                'eu' => DataCenter::Europe,
                'ca' => DataCenter::Canada,
                default => $server,
            });

            return new self(SurveyMonkey::create($config, $logger), true);
        }

        $factory = new HttpFactory();

        return new self(new SurveyMonkey(new Config('sample-data-needs-no-token'), $fake, $factory, $factory, $logger), false);
    }

    public static function isLive(): bool
    {
        return (string) getenv('SURVEYMONKEY_TOKEN') !== '';
    }

    /**
     * Headings can have HTML. The rest can have anything, also control characters that a terminal would obey.
     */
    public static function plainText(string $html): string
    {
        return self::oneLine(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public static function oneLine(string $text): string
    {
        return trim(preg_replace('/[\p{Cc}\s]+/u', ' ', $text) ?? '');
    }
}
