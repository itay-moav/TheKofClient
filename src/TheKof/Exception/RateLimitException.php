<?php

declare(strict_types=1);

namespace TheKof\Exception;

/**
 * 429: out of requests for this minute or this day. See $retryAfter.
 */
final class RateLimitException extends ApiException {}
