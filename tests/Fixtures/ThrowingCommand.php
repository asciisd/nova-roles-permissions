<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Illuminate\Console\Command;
use RuntimeException;

class ThrowingCommand extends Command
{
    protected $signature = 'fixture:throw';

    protected $description = 'Throws';

    public function handle(): int
    {
        throw new RuntimeException('boom');
    }
}
