<?php

namespace App\Statistics;

/**
 * A small table shown under a report's charts, such as a yearly summary. Kept as plain data, like
 * Chart, so a report's numbers can be tested without a browser.
 */
final class Table
{
    /**
     * @param  list<string>  $headers
     * @param  list<list<string|int|float|null>>  $rows
     */
    public function __construct(
        public readonly string $title,
        public readonly array $headers,
        public readonly array $rows,
        public readonly ?string $note = null,
    ) {}

    /** @return array{title: string, headers: list<string>, rows: list<list<string|int|float|null>>, note: string|null} */
    public function toArray(): array
    {
        return ['title' => $this->title, 'headers' => $this->headers, 'rows' => $this->rows, 'note' => $this->note];
    }
}
