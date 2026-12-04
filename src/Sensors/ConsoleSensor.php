<?php

namespace Vigil\Relay\Sensors;

use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Vigil\Relay\Telemetry;

class ConsoleSensor
{
    /** @var array<int, float> */
    private array $started = [];

    public function __construct(private readonly Telemetry $telemetry) {}

    public function starting(CommandStarting $event): void
    {
        $this->started[spl_object_id($event->input)] = microtime(true);
    }

    public function finished(CommandFinished $event): void
    {
        $key = spl_object_id($event->input);
        $duration = isset($this->started[$key])
            ? (microtime(true) - $this->started[$key]) * 1000
            : null;
        unset($this->started[$key]);

        $this->telemetry->record('command', [
            'command' => $event->command,
            'exit_code' => $event->exitCode,
        ], $duration);
    }

    public function taskStarting(ScheduledTaskStarting $event): void
    {
        $this->started[spl_object_id($event->task)] = microtime(true);
    }

    public function taskFinished(ScheduledTaskFinished $event): void
    {
        $key = spl_object_id($event->task);
        unset($this->started[$key]);

        $this->telemetry->record('scheduled_task', [
            'task' => $event->task->command ?: $event->task->description,
            'expression' => $event->task->expression,
        ], $event->runtime * 1000);
    }
}
