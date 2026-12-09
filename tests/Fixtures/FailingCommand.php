<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Illuminate\Console\Command;

class FailingCommand extends Command
{
    protected $signature = 'fixture:fail';

    protected $description = 'Prints a message and fails';

    public function handle(): int
    {
        $this->line('partial');

        return self::FAILURE;
    }
}
