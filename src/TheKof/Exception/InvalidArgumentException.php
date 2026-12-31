<?php

declare(strict_types=1);

namespace TheKof\Exception;

/**
 * You passed a value that cannot work. Nothing was sent.
 */
final class InvalidArgumentException extends \InvalidArgumentException implements TheKofException {}
