<?php

declare(strict_types=1);

namespace TheKof\Exception;

/**
 * The questions of a survey were asked for before its details were loaded.
 */
final class DetailsNotLoadedException extends \LogicException implements TheKofException {}
