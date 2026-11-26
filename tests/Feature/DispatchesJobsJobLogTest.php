<?php

namespace ArtemYurov\CommandScheduleJob\Tests\Feature;

use ArtemYurov\CommandScheduleJob\DTO\JobInfo;
use ArtemYurov\CommandScheduleJob\Enums\JobStatus;
use ArtemYurov\CommandScheduleJob\Tests\Fixtures\DummyJob;
use ArtemYurov\CommandScheduleJob\Tests\Fixtures\DummyLoggableJob;
use ArtemYurov\CommandScheduleJob\Tests\Fixtures\DummyLoggableJobService;
use ArtemYurov\CommandScheduleJob\Tests\TestCase;
use ArtemYurov\JobLog\Database\JobLogModelResolver;
use ArtemYurov\JobLog\Enums\JobLogStatus;
use ArtemYurov\JobLog\JobLogServiceProvider;
use ArtemYurov\JobLog\Middleware\JobLogWithoutOverlapping;
use Illuminate\Support\Str;

/**
 * The moonshine-db-joblog branch of DispatchesJobs, against real job_logs rows on SQLite.
 */
class DispatchesJobsJobLogTest extends TestCase
{
    private DummyLoggableJobService $service;

    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), JobLogServiceProvider::class];
    }

    // Testbench ignores package discovery and the provider does not create the tables itself.
    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();

        $this->loadMigrationsFrom(
            dirname((new \ReflectionClass(JobLogServiceProvider::class))->getFileName(), 2) . '/database/migrations/sql'
        );
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(DummyLoggableJobService::class);
        $this->service = $this->app->make(DummyLoggableJobService::class);
    }

    public function test_finds_queued_row_with_matching_tags(): void
    {
        $this->makeRow(['status' => JobLogStatus::QUEUED]);

        $jobs = $this->activeJobs(['loggable', 'x:1']);

        $this->assertCount(1, $jobs);
        $this->assertSame(JobStatus::QUEUED, $jobs->first()->status);
    }

    public function test_finds_processing_row_with_live_pid_as_int(): void
    {
        $this->makeRow(['status' => JobLogStatus::PROCESSING, 'pid' => getmypid()]);

        $jobs = $this->activeJobs(['loggable', 'x:1']);

        $this->assertCount(1, $jobs);
        $this->assertSame(getmypid(), $jobs->first()->pid);
    }

    public function test_drops_processing_row_with_dead_pid(): void
    {
        if (!extension_loaded('posix')) {
            $this->markTestSkipped('ext-posix is required to tell a dead pid from a live one');
        }

        $pid = 999999;
        if (posix_getpgid($pid) !== false) {
            $this->markTestSkipped("pid {$pid} is in use on this machine");
        }

        $this->makeRow(['status' => JobLogStatus::PROCESSING, 'pid' => $pid]);

        $this->assertTrue($this->activeJobs(['loggable', 'x:1'])->isEmpty());
    }

    public function test_requires_every_searched_tag(): void
    {
        $this->makeRow(['tags' => ['loggable']]);

        $this->assertTrue($this->activeJobs(['loggable', 'x:1'])->isEmpty());
    }

    public function test_ignores_other_job_class(): void
    {
        $this->makeRow(['job_class' => DummyJob::class]);

        $this->assertTrue($this->activeJobs(['loggable', 'x:1'])->isEmpty());
    }

    public function test_ignores_row_queued_before_unique_expiry(): void
    {
        $this->makeRow(['queued_at' => now()->subSeconds($this->service->getShouldBeUniqueJobExpiresAfter() + 60)]);

        $this->assertTrue($this->activeJobs(['loggable', 'x:1'])->isEmpty());
    }

    public function test_sync_row_without_queue_maps_to_null_queue(): void
    {
        $this->makeRow([
            'status' => JobLogStatus::PROCESSING,
            'pid' => getmypid(),
            'connection' => 'sync',
            'queue' => null,
        ]);

        $jobs = $this->activeJobs(['loggable', 'x:1']);

        $this->assertCount(1, $jobs);
        $this->assertNull($jobs->first()->queue);
    }

    public function test_empty_tag_set_matches_by_job_class_only(): void
    {
        $this->makeRow();

        $this->assertCount(1, $this->activeJobs([]));
    }

    public function test_resolve_overlap_middleware_uses_joblog_for_loggable_job(): void
    {
        $middleware = $this->callProtected($this->service, 'resolveOverlapMiddleware', [new DummyLoggableJob()]);

        $this->assertInstanceOf(JobLogWithoutOverlapping::class, $middleware);
    }

    public function test_terminate_marks_row_interrupted(): void
    {
        $row = $this->makeRow();

        // pid stays null: a live pid would make TerminatesJobs signal that process.
        $result = $this->callProtected($this->service, 'terminateActiveJobs', [collect([
            new JobInfo(
                jobUuid: $row->job_uuid,
                status: JobStatus::QUEUED,
                connection: 'non-horizon-connection',
                queue: 'default',
                pid: null,
            ),
        ])]);

        $this->assertTrue($result);
        $this->assertSame(JobLogStatus::INTERRUPTED, $row->fresh()->status);
    }

    private function activeJobs(array $tags)
    {
        return $this->callProtected($this->service, 'getActiveJobsByTags', [$tags]);
    }

    private function makeRow(array $overrides = [])
    {
        return JobLogModelResolver::log()::create(array_merge([
            'job_uuid' => (string) Str::uuid(),
            'job_class' => DummyLoggableJob::class,
            'status' => JobLogStatus::QUEUED,
            'tags' => ['loggable', 'x:1'],
            'queued_at' => now(),
            'pid' => null,
            'connection' => 'database',
            'queue' => 'default',
        ], $overrides));
    }

    private function callProtected(object $object, string $method, array $args = []): mixed
    {
        $reflection = new \ReflectionMethod($object, $method);
        $reflection->setAccessible(true);

        return $reflection->invoke($object, ...$args);
    }
}
