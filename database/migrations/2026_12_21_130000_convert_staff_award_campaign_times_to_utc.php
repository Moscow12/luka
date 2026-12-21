<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Campaign times were saved exactly as HR typed them (hospital local time) while the app
 * compares in UTC, so a release at "11:16" only happened at 11:16 UTC. The form now converts;
 * this shifts campaigns saved before that into UTC once.
 */
return new class extends Migration
{
    private const COLUMNS = ['starts_at', 'ends_at', 'results_visible_at'];

    public function up(): void
    {
        $this->shift(fn (string $value, string $zone) => Carbon::parse($value, $zone)->utc());
    }

    public function down(): void
    {
        $this->shift(fn (string $value, string $zone) => Carbon::parse($value, 'UTC')->timezone($zone));
    }

    private function shift(callable $convert): void
    {
        $zone = config('staff_award.timezone', 'Africa/Dar_es_Salaam');

        DB::table('staff_award_campaigns')->orderBy('id')->each(function ($campaign) use ($convert, $zone) {
            $changes = [];
            foreach (self::COLUMNS as $column) {
                if ($campaign->{$column}) {
                    $changes[$column] = $convert($campaign->{$column}, $zone)->format('Y-m-d H:i:s');
                }
            }
            DB::table('staff_award_campaigns')->where('id', $campaign->id)->update($changes);
        });
    }
};
