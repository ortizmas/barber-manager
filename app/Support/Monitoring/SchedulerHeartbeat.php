<?php

namespace App\Support\Monitoring;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;

/**
 * Platform-wide record of the last `schedule:run` execution.
 *
 * The heartbeat belongs to the platform, not to a tenant: a single key in the
 * shared cache store, written every minute by the Laravel scheduler.
 */
class SchedulerHeartbeat
{
    public const CACHE_KEY = 'platform:scheduler-heartbeat';

    public const STALE_AFTER_MINUTES = 5;

    public function __construct(private readonly Repository $cache) {}

    public function beat(): void
    {
        $this->cache->forever(self::CACHE_KEY, CarbonImmutable::now()->getTimestamp());
    }

    public function lastBeatAt(): ?CarbonImmutable
    {
        $timestamp = $this->cache->get(self::CACHE_KEY);

        return is_numeric($timestamp) ? CarbonImmutable::createFromTimestamp((int) $timestamp) : null;
    }

    public function isStale(): bool
    {
        $last = $this->lastBeatAt();

        return $last === null || $last->lt(CarbonImmutable::now()->subMinutes(self::STALE_AFTER_MINUTES));
    }
}
