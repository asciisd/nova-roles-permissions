<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Illuminate\Console\Command;

class PrintDoneCommand extends Command
{
    protected $signature = 'fixture:done';

    protected $description = 'Prints done';

    public function handle(): int
    {
        $this->line('done');

        return self::SUCCESS;
    }
}
