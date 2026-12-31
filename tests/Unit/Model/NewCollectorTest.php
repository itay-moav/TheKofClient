<?php

declare(strict_types=1);

namespace TheKof\Tests\Unit\Model;

use PHPUnit\Framework\TestCase;
use TheKof\Model\CollectorType;
use TheKof\Model\NewCollector;
use TheKof\Model\RedirectType;

final class NewCollectorTest extends TestCase
{
    public function testIsAWebLinkAndSendsOnlyWhatWasGiven(): void
    {
        self::assertSame(['type' => 'weblink', 'name' => 'Web'], new NewCollector('Web')->toArray());
    }

    public function testSendsEveryArgument(): void
    {
        self::assertSame(
            [
                'type' => 'popup_survey',
                'name' => 'Popup',
                'redirect_url' => 'https://www.example.com',
                'redirect_type' => 'url',
                'allow_multiple_responses' => true,
                'response_limit' => 100,
            ],
            new NewCollector('Popup', CollectorType::PopupSurvey, 'https://www.example.com', RedirectType::Url, true, ['response_limit' => 100])->toArray(),
        );
    }

    public function testFalseAndAnEmptyTextAreSent(): void
    {
        self::assertSame(
            ['type' => 'weblink', 'name' => 'Web', 'redirect_url' => '', 'allow_multiple_responses' => false],
            new NewCollector('Web', redirectUrl: '', allowMultipleResponses: false)->toArray(),
        );
    }

    public function testAnArgumentWinsOverAFieldButNullDoesNot(): void
    {
        $collector = new NewCollector('Argument', redirectType: RedirectType::Close, fields: [
            'name' => 'Field',
            'type' => 'email',
            'redirect_type' => 'loop',
            'redirect_url' => 'https://www.example.com/field',
        ]);

        self::assertSame(
            ['type' => 'weblink', 'name' => 'Argument', 'redirect_type' => 'close', 'redirect_url' => 'https://www.example.com/field'],
            $collector->toArray(),
        );
    }
}
