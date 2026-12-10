<?php

namespace ArtemYurov\CommandScheduleJob\Tests\Fixtures;

use ArtemYurov\CommandScheduleJob\CommandScheduleJobService;
use Illuminate\Console\Command;

class DummyExitCodeService extends CommandScheduleJobService
{
    protected string $commandSignature = 'test:exit-code';
    protected string $commandDescription = 'Dummy service that reports an invalid input';

    protected function handle(array $params = []): int
    {
        return Command::INVALID;
    }
}
