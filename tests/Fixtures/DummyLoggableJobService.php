<?php

namespace ArtemYurov\CommandScheduleJob\Tests\Fixtures;

use ArtemYurov\CommandScheduleJob\CommandScheduleJobService;

class DummyLoggableJobService extends CommandScheduleJobService
{
    protected string $commandSignature = 'test:loggable-job-service';
    protected string $commandDescription = 'Service with a Loggable job class';
    protected ?string $scheduleFrequency = 'daily';
    protected ?string $jobClass = DummyLoggableJob::class;

    protected function handle(array $params = []): void
    {
        //
    }
}
