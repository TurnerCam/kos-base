<?php

namespace App\Watchdog;

use LogicException;

/** Thrown when code tries to change or remove a watchdog record: the watchdog only ever adds. */
final class InsertOnly extends LogicException
{
    public static function refuse(string $what): self
    {
        return new self("The watchdog only adds records; it never changes or removes them ($what).");
    }
}
