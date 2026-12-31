<?php

declare(strict_types=1);

namespace TheKof;

/**
 * Where the SurveyMonkey account lives. Config also takes the "access_url" of the OAuth token response.
 */
enum DataCenter: string
{
    case UnitedStates = 'https://api.surveymonkey.com/v3';
    case Europe = 'https://api.eu.surveymonkey.com/v3';
    case Canada = 'https://api.surveymonkey.ca/v3';
}
