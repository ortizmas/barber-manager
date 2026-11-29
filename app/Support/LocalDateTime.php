<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeZone;

class LocalDateTime
{
    public const FORMAT = 'Y-m-d\TH:i';

    /**
     * Resolve a validated local date and time to its possible UTC instants.
     *
     * @return list<CarbonImmutable>
     */
    public static function instants(string $value, DateTimeZone $timezone): array
    {
        $date = CarbonImmutable::createFromFormat('!'.self::FORMAT, $value, $timezone);

        if ($date->format(self::FORMAT) !== $value) {
            return [];
        }

        $timestamp = $date->getTimestamp();
        $instants = [$timestamp => $date->utc()];

        // A different UTC offset may represent the same wall time when clocks move back.
        foreach ($timezone->getTransitions($timestamp - 86400, $timestamp + 86400) ?: [] as $transition) {
            $candidate = $date->setTimestamp($timestamp + $date->getOffset() - $transition['offset']);

            if ($candidate->format(self::FORMAT) === $value) {
                $instants[$candidate->getTimestamp()] = $candidate->utc();
            }
        }

        return array_values($instants);
    }
}
