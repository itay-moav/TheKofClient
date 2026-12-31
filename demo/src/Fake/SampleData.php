<?php

declare(strict_types=1);

namespace TheKof\Demo\Fake;

use TheKof\Model\CollectorStatus;
use TheKof\Model\CollectorType;

/**
 * Everything here is made up.
 */
final class SampleData
{
    private const array QUALITY = ['Poor' => 4, 'Fair' => 13, 'Good' => 41, 'Very good' => 42];
    private const array AGREEMENT = ['Disagree' => 9, 'Neutral' => 20, 'Agree' => 45, 'Strongly agree' => 26];
    private const array RECOMMEND = ['Very likely' => 46, 'Likely' => 31, 'Not sure' => 14, 'Unlikely' => 9];

    /**
     * @return list<Survey>
     */
    public static function surveys(): array
    {
        $link = CollectorType::WebLink;
        $email = CollectorType::Email;
        $closed = CollectorStatus::Closed;

        return [
            new Survey(518204417, 'Autumn conference feedback', 'conf-2026', '2026-11-19 16:30:00', 24, 214, [
                'The day' => [
                    Question::introduction('<p>Thank you for coming! This takes about <b>three minutes</b>.</p>'),
                    Question::single('How would you rate the conference <strong>overall</strong>?', ['Excellent' => 38, 'Good' => 44, 'Fair' => 13, 'Poor' => 5]),
                    Question::matrix('How good were these parts of the day?', ['Opening talk', 'Workshops', 'Food and drinks', 'Finding your way'], self::QUALITY),
                ],
                'Next time' => [
                    Question::multiple('Which topics do you want to see next year?', ['Testing in practice' => 58, 'Accessibility' => 47, 'Databases' => 39, 'Security' => 36, 'Working remotely' => 18]),
                    Question::single('How did you hear about us?', ['A colleague' => 41, 'The newsletter' => 27, 'A search engine' => 17, 'Social media' => 15], 'Somewhere else', ['A poster at the library', 'My manager signed me up', 'I spoke here last year']),
                    Question::open('What should we change?', [
                        'More time between the sessions, please.',
                        'The workshop rooms were too small. I could not get into two of them.',
                        'Label the vegan food. "Probably vegan" is not a label :)',
                        'The <form> on the sign-up page lost my input twice.',
                        'Nothing, see you next year!',
                        'Put the slides online on the same day.',
                    ]),
                ],
            ], ['Thank-you email' => [$email, 5], 'QR code at the exit' => [$link, 3], 'Closing slide' => [$link, 1]]),
            new Survey(518190362, 'New employee onboarding', 'hr-onboarding', '2026-09-01 08:00:00', 98, 63, [
                'Your first weeks' => [
                    Question::matrix('How much do you agree?', ['My laptop and accounts were ready', 'I know who to ask for help', 'My goals are clear'], self::AGREEMENT),
                    Question::single('How long did it take until you felt productive?', ['Less than a week' => 14, '1 to 2 weeks' => 38, '3 to 4 weeks' => 33, 'Longer than a month' => 15]),
                    Question::open('What surprised you?', ['How quickly people answer questions.', 'Three different systems for vacation requests.', 'That I got a real project in my first week.']),
                ],
            ], ['HR welcome email' => [$email, 1]]),
            new Survey(517988041, 'Website redesign: first impressions', 'web-beta', '2026-11-02 10:15:00', 30, 156, [
                'The new site' => [
                    Question::single('Did you find what you were looking for?', ['Yes, right away' => 52, 'Yes, after a while' => 31, 'No' => 17]),
                    Question::multiple('What did you come for?', ['Prices' => 44, 'Opening hours' => 35, 'Support' => 28, 'Jobs' => 9]),
                    Question::open('Tell us what did not work', ['The search box is hard to find on my phone.', 'Grey text on a grey background.', 'All good.', 'The menu closes when I scroll.']),
                ],
            ], ['Banner on the beta site' => [$link, 4], 'Footer link' => [$link, 1]]),
            new Survey(517820955, 'Customer support, Q4', 'support-q4', '2026-10-01 07:00:00', 60, 247, [
                'Your last request' => [
                    Question::single('Was your problem solved?', ['Yes' => 74, 'Partly' => 17, 'No' => 9]),
                    Question::matrix('How was our answer?', ['Speed', 'Clarity', 'Friendliness'], self::QUALITY),
                    Question::single('How likely are you to recommend us?', self::RECOMMEND),
                    Question::open('Anything else?', ['Quick and friendly, thank you.', 'I had to explain the same thing twice.', 'Please offer a chat in the evening.']),
                ],
            ], ['Link in every reply' => [$link, 1]]),
            new Survey(517644270, 'Community garden: what shall we plant?', 'garden', '2026-10-12 12:00:00', 21, 88, [
                'Spring' => [
                    Question::multiple('Pick everything that you would eat', ['Tomatoes' => 81, 'Strawberries' => 74, 'Beans' => 43, 'Pumpkins' => 38, 'Kale' => 16]),
                    Question::single('When can you help?', ['Weekday mornings' => 14, 'Weekday evenings' => 36, 'Weekends' => 50]),
                    Question::open('How many hours a month?', ['2', '4', '4', '6', '8', '10'], 'numerical'),
                ],
            ], ['Notice board' => [$link, 2], 'Neighbours mailing list' => [$email, 3]], $closed),
            new Survey(517401138, 'Course evaluation: Data analysis 101', 'course-da101', '2026-09-28 09:00:00', 14, 42, [
                'The course' => [
                    Question::matrix('How much do you agree?', ['The pace was right', 'The exercises helped me', 'The teacher was well prepared'], self::AGREEMENT),
                    Question::single('How likely are you to take the next course?', self::RECOMMEND),
                    Question::open('What was missing?', ['More real data sets.', 'A recording of the lessons.', 'A cheat sheet for the formulas.']),
                ],
            ], ['Course page' => [$link, 1]], $closed),
            new Survey(517233806, 'Office lunch preferences', 'lunch', '2026-09-15 11:30:00', 10, 71, [
                'Lunch' => [
                    Question::single('How often do you eat at the office?', ['Every day' => 28, '2 to 4 times a week' => 47, 'Once a week' => 16, 'Never' => 9]),
                    Question::multiple('What do you eat?', ['Vegetarian' => 48, 'Meat' => 52, 'Fish' => 39, 'Vegan' => 17, 'Gluten free' => 8]),
                ],
            ], ['Kitchen tablet' => [$link, 1]], $closed),
            new Survey(516950724, 'Mobile app: feature vote', 'app-vote', '2026-08-20 13:00:00', 28, 193, [
                'Features' => [
                    Question::multiple('Which features would you use every week?', ['Offline mode' => 61, 'Dark mode' => 55, 'Shared lists' => 34, 'Widgets' => 27, 'Export to PDF' => 12]),
                    Question::single('Which phone do you have?', ['Android' => 54, 'iPhone' => 45], 'Something else', ['An old flip phone', 'Two phones, one of each']),
                ],
            ], ['In the app' => [$link, 5], 'Newsletter' => [$email, 1]], $closed),
            new Survey(516702913, 'Remote work check-in', 'remote-h2', '2026-07-06 08:30:00', 20, 118, [
                'Working from home' => [
                    Question::single('How many days a week do you work from home?', ['0 to 1' => 15, '2 to 3' => 56, '4 to 5' => 29]),
                    Question::matrix('How much do you agree?', ['I have a good place to work', 'I feel part of the team', 'Our meetings are worth the time'], self::AGREEMENT),
                ],
            ], ['Team newsletter' => [$email, 1]], $closed),
            new Survey(516488250, 'Library opening hours', 'library', '2026-06-01 09:00:00', 45, 236, [
                'Your visits' => [
                    Question::single('When do you usually visit?', ['Mornings' => 22, 'Afternoons' => 41, 'Evenings' => 26, 'Weekends' => 11]),
                    Question::single('Would you visit us on Sundays?', ['Yes' => 63, 'Maybe' => 21, 'No' => 16]),
                ],
            ], ['Front desk' => [$link, 3], 'Library website' => [$link, 2]], $closed),
            new Survey(516120077, 'Running club: pick the date', 'run-date', '2026-05-11 18:00:00', 9, 34, [
                'The spring run' => [
                    Question::multiple('Which dates work for you?', ['Saturday 6 June' => 58, 'Sunday 7 June' => 41, 'Saturday 13 June' => 66]),
                    Question::single('Which distance?', ['5 km' => 44, '10 km' => 38, 'Half marathon' => 18]),
                ],
            ], ['Club chat' => [$link, 1]], $closed),
            new Survey(515873349, 'Spring newsletter: reader survey', 'news-readers', '2026-04-02 07:45:00', 25, 129, [
                'Reading' => [
                    Question::single('How much of the newsletter do you read?', ['All of it' => 24, 'Most of it' => 39, 'Only the headlines' => 37]),
                    Question::single('How likely are you to forward it to a friend?', self::RECOMMEND),
                ],
            ], ['Newsletter' => [$email, 1]], $closed),
            new Survey(515604481, 'Volunteer sign-up', 'volunteers', '2026-03-09 15:00:00', 40, 57, [
                'About you' => [
                    Question::multiple('What would you like to do?', ['Set up' => 46, 'Welcome guests' => 51, 'Take photos' => 19, 'Clean up' => 28]),
                    Question::open('Do you have experience?', ['Two summer festivals.', 'None, but I learn fast.', 'First aid certificate.']),
                ],
            ], ['Website' => [$link, 1]], $closed),
        ];
    }
}
