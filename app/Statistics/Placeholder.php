<?php

namespace App\Statistics;

/**
 * A report that is planned but not built: its page says what it will show.
 */
final class Placeholder extends Report
{
    public function __construct(
        private readonly string $name,
        private readonly string $question,
        private readonly string $group,
        private readonly string $about,
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function question(): string
    {
        return $this->question;
    }

    public function group(): string
    {
        return $this->group;
    }

    public function about(): string
    {
        return $this->about;
    }

    public function charts(Period $period): array
    {
        return [];
    }

    public function isPlaceholder(): bool
    {
        return true;
    }
}
