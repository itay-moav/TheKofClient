<?php

declare(strict_types=1);

namespace TheKof\Model;

/**
 * What happens at the end of the survey.
 */
enum RedirectType: string
{
    /** Go to the redirect URL. */
    case Url = 'url';

    /** Close the window. */
    case Close = 'close';

    /** Start the survey again. Only for web links. */
    case Loop = 'loop';
}
