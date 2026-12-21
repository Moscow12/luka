<?php

namespace App\Support\StaffAward;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/** Converts campaign times between UTC storage and hospital local time for forms and screens. */
class LocalTime
{
    public static function zone(): string
    {
        return config('staff_award.timezone', 'Africa/Dar_es_Salaam');
    }

    /** Stored UTC time shown in local time. */
    public static function show(?CarbonInterface $value, string $format = 'd M Y, H:i'): string
    {
        return $value ? $value->copy()->timezone(self::zone())->format($format) : '—';
    }

    /** Value for an <input type="datetime-local">. */
    public static function toInput(?CarbonInterface $value): string
    {
        return $value ? self::show($value, 'Y-m-d\TH:i') : '';
    }

    /** A datetime-local value typed in local time, as UTC for storage. */
    public static function fromInput(?string $value): ?Carbon
    {
        return $value ? Carbon::parse($value, self::zone())->utc() : null;
    }
}
