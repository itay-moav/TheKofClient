<?php

declare(strict_types=1);

namespace TheKof\Model;

enum CollectorType: string
{
    case WebLink = 'weblink';
    case Email = 'email';
    case Sms = 'sms';
    case PopupInvitation = 'popup_invitation';
    case PopupSurvey = 'popup_survey';
    case EmbeddedSurvey = 'embedded_survey';
}
