<?php

declare(strict_types=1);

namespace TheKof\Model;

use TheKof\Json;

/**
 * An item from SurveyMonkey. It never changes: update() and load() return a new one.
 */
abstract readonly class Model
{
    public int $id;

    /** Everything that SurveyMonkey sent, also the fields without a property here. */
    public \stdClass $raw;

    /**
     * @internal
     */
    public function __construct(Json $json)
    {
        $this->id = $json->id();
        $this->raw = $json->data;
    }
}
