<?php

declare(strict_types=1);

namespace TheKof\Exception;

/**
 * 403: a scope is missing, the plan does not include it, or the account is in another data center.
 */
final class PermissionException extends ApiException {}
