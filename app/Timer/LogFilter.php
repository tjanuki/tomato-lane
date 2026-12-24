<?php

namespace App\Timer;

use App\Enums\EntryType;
use App\Enums\TaskColor;
use Carbon\CarbonImmutable;

/** Which finished time to look at. */
final readonly class LogFilter
{
    public function __construct(
        /** In UTC, like $until: query bindings carry no timezone. */
        public ?CarbonImmutable $from = null,
        /** The first moment after the period. */
        public ?CarbonImmutable $until = null,
        public ?EntryType $type = null,
        public ?int $taskId = null,
        /** Only cards of projects that count toward the weekly report. */
        public bool $defaultProjects = false,
        /** Only cards of this colour, so of one project. */
        public ?TaskColor $color = null,
    ) {}
}
