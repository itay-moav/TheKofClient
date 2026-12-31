<?php

declare(strict_types=1);

namespace TheKof;

/**
 * Where the SurveyMonkey account lives. The OAuth token response has it as "access_url".
 */
enum DataCenter: string
{
    case UnitedStates = 'https://api.surveymonkey.com/v3';
    case Europe = 'https://api.eu.surveymonkey.com/v3';
    case Canada = 'https://api.surveymonkey.ca/v3';
}
