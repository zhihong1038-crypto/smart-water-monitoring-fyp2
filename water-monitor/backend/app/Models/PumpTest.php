<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A timed leak demonstration.
 *
 * Phase 1 "normal": the relay is commanded ON and the installation is expected
 * to be leak free. Phase 2 "leak": the relay is commanded OFF, so any flow the
 * demonstrator opens physically shows up as flow-with-relay-off and raises a
 * leak alert within a minute. Nothing here runs unless a houseowner starts it.
 */
class PumpTest extends Model
{
    public const RUNNING = 'running';

    public const FINISHED = 'finished';

    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'device_id', 'sub_unit_id', 'created_by',
        'normal_seconds', 'leak_seconds',
        'started_at', 'finished_at', 'status',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'normal_seconds' => 'integer',
            'leak_seconds' => 'integer',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function subUnit(): BelongsTo
    {
        return $this->belongsTo(SubUnit::class);
    }

    public function totalSeconds(): int
    {
        return $this->normal_seconds + $this->leak_seconds;
    }

    public function elapsedSeconds(): int
    {
        return max(0, (int) $this->started_at->diffInSeconds(now(), false));
    }

    public function endsAt(): Carbon
    {
        return $this->started_at->copy()->addSeconds($this->totalSeconds());
    }

    /**
     * Current phase for a running test, or "finished" once time is up.
     */
    public function phase(): string
    {
        if ($this->status !== self::RUNNING) {
            return 'finished';
        }

        $elapsed = $this->elapsedSeconds();

        if ($elapsed < $this->normal_seconds) {
            return 'normal';
        }

        if ($elapsed < $this->totalSeconds()) {
            return 'leak';
        }

        return 'finished';
    }

    public function isFinished(): bool
    {
        return $this->phase() === 'finished';
    }

    /**
     * Relay state this phase wants, or null when the test is over and normal
     * manual control should resume.
     */
    public function relayCommand(): ?bool
    {
        return match ($this->phase()) {
            'normal' => true,
            'leak' => false,
            default => null,
        };
    }

    /**
     * Serialisable countdown state for the web page and the app.
     *
     * @return array<string, mixed>
     */
    public function state(): array
    {
        $phase = $this->phase();
        $phaseEnd = $phase === 'leak'
            ? $this->endsAt()
            : $this->started_at->copy()->addSeconds($this->normal_seconds);
        $left = max(0, (int) now()->diffInSeconds($phaseEnd, false));

        return [
            'id' => $this->id,
            'status' => $this->status,
            'phase' => $phase,
            'normal_seconds' => $this->normal_seconds,
            'leak_seconds' => $this->leak_seconds,
            'phase_seconds' => $phase === 'leak' ? $this->leak_seconds : $this->normal_seconds,
            'seconds_left' => $left,
            'total_seconds_left' => max(0, (int) now()->diffInSeconds($this->endsAt(), false)),
            'phase_ends_at' => $phaseEnd->toIso8601String(),
            'ends_at' => $this->endsAt()->toIso8601String(),
            'started_at' => $this->started_at->toIso8601String(),
        ];
    }

    /**
     * The running test for a device, finishing it lazily when its time is up.
     * Keeps working without a queue worker or cron entry.
     */
    public static function activeFor(Device $device): ?self
    {
        $test = static::query()
            ->where('device_id', $device->id)
            ->where('status', self::RUNNING)
            ->latest('id')
            ->first();

        if (! $test) {
            return null;
        }

        if ($test->isFinished()) {
            $test->finish();

            return null;
        }

        return $test;
    }

    /**
     * Close the test and clear the alerts it produced, so a demo never leaves
     * a fake leak behind on the dashboard.
     */
    public function finish(string $status = self::FINISHED): void
    {
        if ($this->status !== self::RUNNING) {
            return;
        }

        $this->forceFill([
            'status' => $status,
            'finished_at' => now(),
        ])->save();

        $this->device?->alerts()
            ->where('status', 'active')
            ->get()
            ->filter(fn (Alert $alert) => (bool) data_get($alert->meta, 'demo'))
            ->each(fn (Alert $alert) => $alert->update([
                'status' => 'resolved',
                'message' => 'Test run finished — '.$alert->message,
            ]));
    }
}
