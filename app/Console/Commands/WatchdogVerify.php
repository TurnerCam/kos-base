<?php

namespace App\Console\Commands;

use App\Watchdog\Watchdog;
use Illuminate\Console\Command;

class WatchdogVerify extends Command
{
    protected $signature = 'watchdog:verify';

    protected $description = 'Check that no watchdog entry was changed or removed, and print the head of the chain';

    public function handle(): int
    {
        $result = Watchdog::verify();

        $this->line('Entries: '.$result['entries']);
        $this->line('Head:    '.$result['head']);
        $this->line('Compare the head with a copy kept outside kOS: if an older copy is no longer in the chain, history was rewritten.');

        if (! $result['ok']) {
            $where = $result['entry_id'] !== null ? 'Entry '.$result['entry_id'].': ' : '';
            $this->error('The watchdog has been tampered with. '.$where.$result['problem'].'.');

            return self::FAILURE;
        }

        $this->info('Every entry matches its hash and the chain is unbroken.');

        return self::SUCCESS;
    }
}
