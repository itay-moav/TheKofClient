<?php

declare(strict_types=1);

namespace TheKof\Exception;

/**
 * 401: the access token is missing, wrong, expired or revoked.
 */
final class AuthenticationException extends ApiException {}
