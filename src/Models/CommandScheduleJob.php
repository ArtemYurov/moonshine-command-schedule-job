<?php

namespace ArtemYurov\CommandScheduleJob\Models;

use ArtemYurov\CommandScheduleJob\CommandScheduleJobService;
use ArtemYurov\CommandScheduleJob\CommandScheduleJobServiceRegistry;
use ArtemYurov\CommandScheduleJob\Support\FrequencyHelper;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class CommandScheduleJob extends Model
{
    protected $fillable = [
        'service_class',
        'schedule_enabled',
        'schedule_console_args',
        'frequency',
        'frequency_args',
        'last_run_at',
        'description',
        'should_be_unique_job',
    ];

    public function getTable(): string
    {
        return config('command-schedule-job.table', 'command_schedule_jobs');
    }

    protected $casts = [
        'schedule_enabled' => 'boolean',
        'frequency_args' => 'array',
        'last_run_at' => 'datetime',
        'should_be_unique_job' => 'boolean',
    ];

    /**
     * Why the stored schedule cannot be registered, or null when it is valid or absent.
     */
    public function getScheduleError(): ?string
    {
        return $this->frequency
            ? FrequencyHelper::validateFrequencyArgs($this->frequency, $this->frequency_args ?? [])
            : null;
    }

    public function updateLastRunAt(?Carbon $lastRun = null): void
    {
        $this->update(['last_run_at' => $lastRun ?? now()]);
    }

    public static function findOrCreateForService(string $serviceClass): self
    {
        $service = null;

        try {
            $service = app($serviceClass);
            $data = $service->getDefaults();
        } catch (\Exception $e) {
            $data = [];
        }

        $existing = self::where('service_class', $serviceClass)->first();

        if (!$existing) {
            $data['schedule_enabled'] = false;
        } else {
            $data['schedule_enabled'] = $existing->schedule_enabled && !empty($data['frequency']);

            unset($data['frequency'], $data['frequency_args'], $data['should_be_unique_job']);
        }

        // A non-schedulable service keeps its row but can never carry an enabled
        // schedule — gracefully extinguish any previously enabled cron. Frequency is
        // cleared too: the admin list shows the toggle and "every N" for any row
        // with a frequency, so a stale value would advertise a schedule that never runs.
        if ($service instanceof CommandScheduleJobService && !$service->isSchedulable()) {
            $data['schedule_enabled'] = false;
            $data['frequency'] = null;
            $data['frequency_args'] = null;
        }

        return self::updateOrCreate(
            ['service_class' => $serviceClass],
            $data
        );
    }

    public static function syncWithRegistry(): void
    {
        $serviceClasses = app(CommandScheduleJobServiceRegistry::class)->all();

        foreach ($serviceClasses as $serviceClass) {
            self::findOrCreateForService($serviceClass);
        }

        self::whereNotIn('service_class', $serviceClasses)->delete();
    }

}
